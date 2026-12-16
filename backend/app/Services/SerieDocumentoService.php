<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\SerieDocumento;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SerieDocumentoService
{
    /** @var list<string> */
    private const TIPOS_DOCUMENTO = ['cotizacion_venta', 'pedido_venta', 'nota_venta', 'documento_financiero_venta'];

    /** @return list<SerieDocumento> */
    public function listar(Empresa $empresa): array
    {
        return $empresa->seriesDocumentos()
            ->whereIn('tipo_documento', self::TIPOS_DOCUMENTO)
            ->orderBy('tipo_documento')
            ->orderBy('codigo_serie')
            ->get()
            ->all();
    }

    /** @param array<string, mixed> $datos */
    public function crear(Empresa $empresa, User $usuario, array $datos): SerieDocumento
    {
        return DB::transaction(function () use ($empresa, $usuario, $datos): SerieDocumento {
            $bloqueada = $this->bloquearEmpresa($empresa);
            $this->validarMembresiaActiva($bloqueada, $usuario);
            $tipo = $datos['tipo_documento'];
            $hayPredeterminada = $bloqueada->seriesDocumentos()
                ->where('tipo_documento', $tipo)
                ->where('predeterminada', true)
                ->exists();
            $predeterminada = (bool) ($datos['predeterminada'] ?? false) || ! $hayPredeterminada;
            $activa = (bool) ($datos['activo'] ?? true);

            if ($predeterminada && ! $activa) {
                throw ValidationException::withMessages(['activo' => 'Una serie predeterminada debe estar activa.']);
            }

            if ($predeterminada) {
                $bloqueada->seriesDocumentos()->where('tipo_documento', $tipo)->update(['predeterminada' => false]);
            }

            return $bloqueada->seriesDocumentos()->create([
                'tipo_documento' => $tipo,
                'codigo_serie' => strtoupper($datos['codigo_serie']),
                'ultimo_correlativo' => 0,
                'longitud_correlativo' => $datos['longitud_correlativo'] ?? 6,
                'predeterminada' => $predeterminada,
                'activo' => $activa,
            ]);
        });
    }

    /** @param array<string, mixed> $datos */
    public function actualizar(Empresa $empresa, User $usuario, int $serieId, array $datos): SerieDocumento
    {
        return DB::transaction(function () use ($empresa, $usuario, $serieId, $datos): SerieDocumento {
            $bloqueada = $this->bloquearEmpresa($empresa);
            $this->validarMembresiaActiva($bloqueada, $usuario);
            $serie = $bloqueada->seriesDocumentos()
                ->whereIn('tipo_documento', self::TIPOS_DOCUMENTO)
                ->whereKey($serieId)
                ->lockForUpdate()
                ->firstOrFail();

            $activa = (bool) ($datos['activo'] ?? $serie->activo);
            $predeterminada = (bool) ($datos['predeterminada'] ?? $serie->predeterminada);
            if ($predeterminada && ! $activa) {
                throw ValidationException::withMessages(['activo' => 'Una serie predeterminada debe estar activa.']);
            }

            if ($serie->predeterminada && (! $activa || ! $predeterminada)) {
                $otraActiva = $bloqueada->seriesDocumentos()
                    ->where('tipo_documento', $serie->tipo_documento)
                    ->where('id', '!=', $serie->getKey())
                    ->where('activo', true)
                    ->where('predeterminada', true)
                    ->exists();
                if (! $otraActiva) {
                    throw ValidationException::withMessages([
                        'predeterminada' => 'Seleccione otra serie predeterminada activa antes de desactivar esta serie.',
                    ]);
                }
            }

            if ($predeterminada) {
                $bloqueada->seriesDocumentos()
                    ->where('tipo_documento', $serie->tipo_documento)
                    ->where('id', '!=', $serie->getKey())
                    ->update(['predeterminada' => false]);
            }

            $serie->forceFill([
                'activo' => $activa,
                'predeterminada' => $predeterminada,
                'longitud_correlativo' => $datos['longitud_correlativo'] ?? $serie->longitud_correlativo,
            ])->save();

            return $serie->refresh();
        });
    }

    private function bloquearEmpresa(Empresa $empresa): Empresa
    {
        $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
        abort_unless($bloqueada->activo, 409, 'La empresa activa no admite cambios de series.');

        return $bloqueada;
    }

    private function validarMembresiaActiva(Empresa $empresa, User $usuario): void
    {
        $membresia = EmpresaUsuario::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('user_id', $usuario->getKey())
            ->lockForUpdate()
            ->first();

        abort_unless($membresia?->activo, 403, 'Se requiere una membresía activa en la empresa.');
    }
}
