<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\PeriodoContable;
use App\Models\PresentacionFinancieraPreliminar;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class PresentacionFinancieraPreliminarService
{
    public function vigente(Empresa $empresa): ?PresentacionFinancieraPreliminar
    {
        return PresentacionFinancieraPreliminar::query()->where('empresa_id', $empresa->getKey())
            ->orderByDesc('version')->first();
    }

    /**
     * Cada guardado es una versión inmutable con el código/nombre de las cuentas como snapshot.
     * La clave idempotente evita duplicados por reintentos del navegador.
     *
     * @param  array{grupos:list<array{codigo:string,nombre:string,descripcion?:?string,orden:int,cuenta_ids:list<int|string>}>}  $datos
     * @return array{presentacion:PresentacionFinancieraPreliminar,repetida:bool}
     */
    public function crearVersion(Empresa $empresa, User $usuario, array $datos): array
    {
        $normalizados = $this->normalizarGrupos($empresa, $datos['grupos']);
        $hashConfiguracion = hash('sha256', json_encode(['grupos' => $normalizados], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $hashSolicitud = hash('sha256', json_encode([
            'grupos' => $datos['grupos'],
            'clave_idempotencia' => $datos['clave_idempotencia'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($empresa, $usuario, $normalizados, $hashConfiguracion, $hashSolicitud, $datos): array {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $existente = PresentacionFinancieraPreliminar::query()->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $datos['clave_idempotencia'])->lockForUpdate()->first();
            if ($existente !== null) {
                if (! hash_equals($existente->hash_solicitud, $hashSolicitud)) {
                    throw new ConflictHttpException('La clave de idempotencia ya se usó para otra configuración.');
                }

                return ['presentacion' => $existente, 'repetida' => true];
            }

            $version = ((int) PresentacionFinancieraPreliminar::query()->where('empresa_id', $bloqueada->getKey())->max('version')) + 1;
            $presentacion = PresentacionFinancieraPreliminar::query()->create([
                'empresa_id' => $bloqueada->getKey(),
                'version' => $version,
                'configuracion' => ['grupos' => $normalizados],
                'hash_configuracion' => $hashConfiguracion,
                'clave_idempotencia' => $datos['clave_idempotencia'],
                'hash_solicitud' => $hashSolicitud,
                'usuario_crea_id' => $usuario->getKey(),
            ]);

            return ['presentacion' => $presentacion, 'repetida' => false];
        });
    }

    /**
     * Agrupa importes brutos debe/haber de borradores según mapeos explícitos de la empresa.
     * Nunca calcula naturaleza, saldo acreedor/deudor ni cruza monedas.
     *
     * @return array<string, mixed>
     */
    public function simular(Empresa $empresa, int $periodoId): array
    {
        $periodo = PeriodoContable::query()->where('empresa_id', $empresa->getKey())->whereKey($periodoId)->firstOrFail();
        $presentacion = $this->vigente($empresa);
        $grupos = $presentacion?->configuracion['grupos'] ?? [];
        $mapeos = [];
        foreach ($grupos as $grupo) {
            foreach ($grupo['cuentas'] as $cuenta) {
                $mapeos[(int) $cuenta['id']] = [
                    'codigo_grupo' => $grupo['codigo'],
                    'cuenta' => $cuenta,
                ];
            }
        }

        $porMoneda = [];
        $consulta = DB::table('comprobante_contable_borrador_lineas as linea')
            ->join('comprobantes_contables_borrador as comprobante', function ($join): void {
                $join->on('comprobante.empresa_id', '=', 'linea.empresa_id')
                    ->on('comprobante.id', '=', 'linea.comprobante_contable_borrador_id');
            })
            ->join('cuentas_contables as cuenta', function ($join): void {
                $join->on('cuenta.empresa_id', '=', 'linea.empresa_id')
                    ->on('cuenta.id', '=', 'linea.cuenta_contable_id');
            })
            ->where('comprobante.empresa_id', $empresa->getKey())
            ->where('comprobante.periodo_contable_id', $periodo->getKey())
            ->where('comprobante.estado', 'borrador')
            ->select([
                'comprobante.id as comprobante_id', 'comprobante.codigo_moneda',
                'cuenta.id as cuenta_id', 'cuenta.codigo', 'cuenta.nombre', 'linea.debe', 'linea.haber',
            ])
            ->orderBy('comprobante.codigo_moneda')->orderBy('cuenta.codigo')->orderBy('linea.id');

        foreach ($consulta->cursor() as $linea) {
            $moneda = (string) $linea->codigo_moneda;
            $cuentaId = (int) $linea->cuenta_id;
            $porMoneda[$moneda] ??= ['cuentas' => [], 'comprobantes' => []];
            if (! isset($porMoneda[$moneda]['cuentas'][$cuentaId])) {
                $mapeo = $mapeos[$cuentaId]['cuenta'] ?? null;
                $porMoneda[$moneda]['cuentas'][$cuentaId] = [
                    'cuenta_contable_id' => $cuentaId,
                    'codigo' => $mapeo['codigo'] ?? (string) $linea->codigo,
                    'nombre' => $mapeo['nombre'] ?? (string) $linea->nombre,
                    'grupo_codigo' => $mapeos[$cuentaId]['codigo_grupo'] ?? null,
                    'debe' => BigDecimal::zero()->toScale(2),
                    'haber' => BigDecimal::zero()->toScale(2),
                ];
            }
            $porMoneda[$moneda]['cuentas'][$cuentaId]['debe'] = $porMoneda[$moneda]['cuentas'][$cuentaId]['debe']->plus((string) $linea->debe)->toScale(2);
            $porMoneda[$moneda]['cuentas'][$cuentaId]['haber'] = $porMoneda[$moneda]['cuentas'][$cuentaId]['haber']->plus((string) $linea->haber)->toScale(2);
            $porMoneda[$moneda]['comprobantes'][(int) $linea->comprobante_id] = true;
        }

        ksort($porMoneda);
        $monedas = [];
        foreach ($porMoneda as $codigoMoneda => $resumen) {
            $secciones = [];
            $totalDebe = BigDecimal::zero()->toScale(2);
            $totalHaber = BigDecimal::zero()->toScale(2);
            foreach ($grupos as $grupo) {
                $cuentas = [];
                $debeGrupo = BigDecimal::zero()->toScale(2);
                $haberGrupo = BigDecimal::zero()->toScale(2);
                foreach ($grupo['cuentas'] as $snapshotCuenta) {
                    $fila = $resumen['cuentas'][(int) $snapshotCuenta['id']] ?? null;
                    $debe = $fila['debe'] ?? BigDecimal::zero()->toScale(2);
                    $haber = $fila['haber'] ?? BigDecimal::zero()->toScale(2);
                    $cuentas[] = [
                        'cuenta_contable_id' => (int) $snapshotCuenta['id'],
                        'codigo' => $snapshotCuenta['codigo'], 'nombre' => $snapshotCuenta['nombre'],
                        'debe' => $debe->__toString(), 'haber' => $haber->__toString(),
                    ];
                    $debeGrupo = $debeGrupo->plus($debe);
                    $haberGrupo = $haberGrupo->plus($haber);
                }
                $secciones[] = [
                    'codigo' => $grupo['codigo'], 'nombre' => $grupo['nombre'],
                    'descripcion' => $grupo['descripcion'], 'orden' => (int) $grupo['orden'],
                    'cuentas' => $cuentas, 'total_debe' => $debeGrupo->__toString(), 'total_haber' => $haberGrupo->__toString(),
                ];
            }

            $sinClasificar = [];
            foreach ($resumen['cuentas'] as $cuenta) {
                if ($cuenta['grupo_codigo'] !== null) {
                    continue;
                }
                $sinClasificar[] = [
                    'cuenta_contable_id' => $cuenta['cuenta_contable_id'], 'codigo' => $cuenta['codigo'], 'nombre' => $cuenta['nombre'],
                    'debe' => $cuenta['debe']->__toString(), 'haber' => $cuenta['haber']->__toString(),
                ];
            }

            foreach ($resumen['cuentas'] as $cuenta) {
                $totalDebe = $totalDebe->plus($cuenta['debe']);
                $totalHaber = $totalHaber->plus($cuenta['haber']);
            }
            $descuadre = $totalDebe->minus($totalHaber)->abs();
            $monedas[] = [
                'codigo_moneda' => $codigoMoneda,
                'secciones' => $secciones,
                'sin_clasificar' => $sinClasificar,
                'total_debe' => $totalDebe->__toString(),
                'total_haber' => $totalHaber->__toString(),
                'descuadre' => $descuadre->__toString(),
                'cuadrada' => $descuadre->isZero(),
                'cantidad_comprobantes' => count($resumen['comprobantes']),
            ];
        }

        return [
            'periodo' => ['id' => (int) $periodo->getKey(), 'anio' => (int) $periodo->anio, 'mes' => (int) $periodo->mes, 'estado' => $periodo->estado],
            'presentacion' => $presentacion === null ? null : [
                'id' => (int) $presentacion->getKey(), 'version' => (int) $presentacion->version,
                'hash_configuracion' => $presentacion->hash_configuracion,
                'configuracion_snapshot' => $presentacion->configuracion,
            ],
            'monedas' => $monedas,
            'solo_borradores' => true,
            'oficial' => false,
            'publicable' => false,
            'asiento_generado' => false,
            'saldos_modificados' => false,
            'inventario_modificado' => false,
            'alcance' => 'Agrupación informativa por clasificación explícita de la empresa, con importes brutos debe/haber por moneda. No infiere naturaleza ni saldo; no es estado financiero oficial ni se puede publicar.',
        ];
    }

    /** @param list<array<string, mixed>> $grupos @return list<array<string, mixed>> */
    private function normalizarGrupos(Empresa $empresa, array $grupos): array
    {
        $cuentasSolicitadas = [];
        foreach ($grupos as $grupo) {
            foreach ($grupo['cuenta_ids'] as $cuentaId) {
                $cuentasSolicitadas[] = (int) $cuentaId;
            }
        }
        if (count($cuentasSolicitadas) !== count(array_unique($cuentasSolicitadas))) {
            throw ValidationException::withMessages(['grupos' => 'Cada cuenta solo puede pertenecer a una sección de esta versión.']);
        }

        $cuentas = DB::table('cuentas_contables')->where('empresa_id', $empresa->getKey())
            ->whereIn('id', $cuentasSolicitadas)->get(['id', 'codigo', 'nombre'])->keyBy('id');
        if ($cuentas->count() !== count(array_unique($cuentasSolicitadas))) {
            throw ValidationException::withMessages(['grupos' => 'Todas las cuentas deben pertenecer a la empresa activa.']);
        }

        $resultado = [];
        foreach ($grupos as $grupo) {
            $snapshotCuentas = [];
            foreach ($grupo['cuenta_ids'] as $cuentaId) {
                $cuenta = $cuentas->get((int) $cuentaId);
                $snapshotCuentas[] = ['id' => (int) $cuenta->id, 'codigo' => (string) $cuenta->codigo, 'nombre' => (string) $cuenta->nombre];
            }
            $resultado[] = [
                'codigo' => strtoupper(trim($grupo['codigo'])), 'nombre' => trim($grupo['nombre']),
                'descripcion' => isset($grupo['descripcion']) ? trim((string) $grupo['descripcion']) : null,
                'orden' => (int) $grupo['orden'], 'cuentas' => $snapshotCuentas,
            ];
        }

        usort($resultado, static fn (array $a, array $b): int => [$a['orden'], $a['codigo']] <=> [$b['orden'], $b['codigo']]);

        return $resultado;
    }
}
