<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\ListaPrecio;
use App\Models\User;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ListaPrecioService
{
    /** @param array<string, mixed> $datos */
    public function crear(Empresa $empresa, User $usuario, array $datos): ListaPrecio
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($datos): ListaPrecio {
            $lista = $empresaBloqueada->listasPrecios()->create(Arr::only($datos, [
                'codigo', 'nombre', 'moneda', 'vigente_desde', 'vigente_hasta', 'activo',
            ]));

            $this->sincronizarDetalles($empresaBloqueada, $lista, $datos['detalles']);

            return $this->cargar($empresaBloqueada, (int) $lista->getKey());
        });
    }

    /** @param array<string, mixed> $datos */
    public function actualizar(Empresa $empresa, User $usuario, int $listaId, array $datos): ListaPrecio
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($listaId, $datos): ListaPrecio {
            $lista = $empresaBloqueada->listasPrecios()->whereKey($listaId)->lockForUpdate()->firstOrFail();
            $vigenteDesde = $datos['vigente_desde'] ?? $lista->vigente_desde->format('Y-m-d');
            $vigenteHasta = array_key_exists('vigente_hasta', $datos)
                ? $datos['vigente_hasta']
                : $lista->vigente_hasta?->format('Y-m-d');

            if ($vigenteHasta !== null && $vigenteHasta < $vigenteDesde) {
                throw ValidationException::withMessages([
                    'vigente_hasta' => 'La fecha de término no puede ser anterior al inicio de vigencia.',
                ]);
            }

            $lista->fill(Arr::only($datos, ['codigo', 'nombre', 'moneda', 'vigente_desde', 'vigente_hasta', 'activo']))->save();

            if (array_key_exists('detalles', $datos)) {
                $this->sincronizarDetalles($empresaBloqueada, $lista, $datos['detalles']);
            }

            return $this->cargar($empresaBloqueada, $listaId);
        });
    }

    public function eliminar(Empresa $empresa, User $usuario, int $listaId): void
    {
        $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($listaId): void {
            $lista = $empresaBloqueada->listasPrecios()->whereKey($listaId)->lockForUpdate()->firstOrFail();
            $lista->delete();
        });
    }

    /** @param list<array{producto_id: int|string, precio_unitario: string}> $lineas */
    private function sincronizarDetalles(Empresa $empresa, ListaPrecio $lista, array $lineas): void
    {
        $ids = collect($lineas)->pluck('producto_id')->map(fn ($id): int => (int) $id)->all();
        $lista->detalles()->whereNotIn('producto_id', $ids)->delete();

        foreach ($lineas as $linea) {
            $detalle = $lista->detalles()->firstOrNew(['producto_id' => $linea['producto_id']]);
            $detalle->fill(['precio_unitario' => $linea['precio_unitario']]);
            $detalle->forceFill([
                'empresa_id' => $empresa->getKey(),
                'lista_precio_id' => $lista->getKey(),
            ])->save();
        }
    }

    private function cargar(Empresa $empresa, int $listaId): ListaPrecio
    {
        return $empresa->listasPrecios()->with('detalles.producto')->whereKey($listaId)->firstOrFail();
    }

    /**
     * @template T
     *
     * @param  Closure(Empresa): T  $operacion
     * @return T
     */
    private function transaccionDeEmpresa(Empresa $empresa, User $usuario, Closure $operacion): mixed
    {
        return DB::transaction(function () use ($empresa, $usuario, $operacion): mixed {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa activa no admite cambios comerciales.');

            $membresia = EmpresaUsuario::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('user_id', $usuario->getKey())
                ->lockForUpdate()
                ->first();
            abort_unless($membresia?->activo, 403, 'Se requiere una membresía activa en la empresa.');

            return $operacion($bloqueada);
        });
    }
}
