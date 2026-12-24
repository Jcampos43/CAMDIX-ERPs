<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class VerificadorLimitesSuscripcionService
{
    /** @var list<string> */
    private const MODULOS = [
        'empresas', 'usuarios', 'roles', 'configuracion', 'terceros', 'productos', 'inventario',
        'compras', 'ventas', 'caja', 'bancos', 'cuentas_por_cobrar', 'cuentas_por_pagar', 'contabilidad', 'reportes',
    ];

    /** @var list<string> */
    private const TABLAS_DOCUMENTOS_MENSUALES = [
        'ordenes_compra', 'recepciones_compra', 'facturas_proveedor', 'cotizaciones_venta',
        'pedidos_venta', 'despachos_venta', 'entregas_servicio_venta', 'documentos_financieros_venta',
        'devoluciones_compra', 'devoluciones_venta', 'notas_credito_venta', 'ordenes_produccion', 'cobros', 'pagos',
        'reembolsos_financieros',
    ];

    public function __construct(private readonly SuscripcionSaasService $suscripciones) {}

    /** @return list<string> */
    public function modulos(): array
    {
        return self::MODULOS;
    }

    public function verificarModulo(Empresa $empresa, Request $request): void
    {
        $modulosRequeridos = $this->modulosDeRuta($request);
        if ($modulosRequeridos === []) {
            return;
        }

        $suscripcion = $this->suscripciones->suscripcionActual($empresa);
        $limites = $suscripcion?->limites ?? [];
        if (! array_key_exists('modulos', $limites) || $limites['modulos'] === null) {
            return;
        }

        $habilitados = array_fill_keys($limites['modulos'], true);
        foreach ($modulosRequeridos as $modulo) {
            if (! isset($habilitados[$modulo])) {
                throw new HttpException(403, "El plan de la empresa no incluye el módulo {$modulo}.");
            }
        }
    }

    /** @return array{clave: string, incremento: int}|null */
    public function capacidadDeSolicitud(Empresa $empresa, Request $request): ?array
    {
        if ($request->isMethod('POST')) {
            $accionesAltas = [
                'App\\Http\\Controllers\\Api\\UsuarioController@store' => ['clave' => 'usuarios', 'incremento' => 1],
                'App\\Http\\Controllers\\Api\\SucursalController@store' => ['clave' => 'sucursales', 'incremento' => 1],
                'App\\Http\\Controllers\\Api\\AlmacenController@store' => ['clave' => 'almacenes', 'incremento' => 1],
                'App\\Http\\Controllers\\Api\\ProductoController@store' => ['clave' => 'productos', 'incremento' => 1],
            ];
            $accion = $request->route()?->getActionName();
            if (isset($accionesAltas[$accion])) {
                return $accionesAltas[$accion];
            }

            if (in_array($accion, $this->accionesQueCreanDocumento(), true)) {
                return ['clave' => 'documentos_mensuales', 'incremento' => 1];
            }
        }

        if (! in_array($request->method(), ['PUT', 'PATCH'], true) || $request->input('activo') !== true && $request->input('activo') !== 1 && $request->input('activo') !== '1') {
            return null;
        }

        $ruta = $request->route();
        $accion = $ruta?->getActionName();
        $parametros = $ruta?->parameters() ?? [];
        $dimension = match ($accion) {
            'App\\Http\\Controllers\\Api\\UsuarioController@actualizarMembresia' => ['clave' => 'usuarios', 'tabla' => 'empresa_usuario', 'columna_id' => 'user_id', 'parametro' => 'usuario'],
            'App\\Http\\Controllers\\Api\\SucursalController@update' => ['clave' => 'sucursales', 'tabla' => 'sucursales', 'columna_id' => 'id', 'parametro' => 'id'],
            'App\\Http\\Controllers\\Api\\AlmacenController@update' => ['clave' => 'almacenes', 'tabla' => 'almacenes', 'columna_id' => 'id', 'parametro' => 'almacen'],
            'App\\Http\\Controllers\\Api\\ProductoController@update' => ['clave' => 'productos', 'tabla' => 'productos', 'columna_id' => 'id', 'parametro' => 'producto'],
            default => null,
        };

        if ($dimension === null || ! isset($parametros[$dimension['parametro']])) {
            return null;
        }

        $consulta = DB::table($dimension['tabla'])
            ->where('empresa_id', $empresa->getKey())
            ->where($dimension['columna_id'], $parametros[$dimension['parametro']]);
        if ($dimension['clave'] === 'usuarios') {
            $consulta->where('activo', false);
        } else {
            $consulta->where('activo', false)->whereNull('deleted_at');
        }

        return $consulta->exists() ? ['clave' => $dimension['clave'], 'incremento' => 1] : null;
    }

    public function exigirCapacidad(Empresa $empresa, string $clave, int $incremento = 1): void
    {
        $suscripcion = $this->suscripciones->suscripcionActual($empresa);
        $limites = $suscripcion?->limites ?? [];
        $limite = $limites[$clave] ?? null;
        if ($limite === null) {
            return;
        }

        $actuales = match ($clave) {
            'usuarios' => EmpresaUsuario::query()->where('empresa_id', $empresa->getKey())->where('activo', true)->count(),
            'sucursales' => $empresa->sucursales()->where('activo', true)->count(),
            'almacenes' => $empresa->almacenes()->where('activo', true)->count(),
            'productos' => $empresa->productos()->where('activo', true)->count(),
            'documentos_mensuales' => $this->contarDocumentosDelMes($empresa),
            default => null,
        };

        if ($actuales !== null && $actuales + $incremento > (int) $limite) {
            throw new HttpException(409, "Se alcanzó el límite de {$clave} del plan. Conserva los datos actuales y solicita una ampliación o renovación.");
        }
    }

    private function contarDocumentosDelMes(Empresa $empresa): int
    {
        $zona = $empresa->zona_horaria ?: 'UTC';
        $inicioLocal = CarbonImmutable::now($zona)->startOfMonth();
        $finLocal = $inicioLocal->addMonth();
        $inicio = $inicioLocal->utc();
        $fin = $finLocal->utc();

        $conexion = DB::connection();
        $esquema = $conexion->getDriverName() === 'sqlite' ? 'main' : $conexion->getDatabaseName();
        $tablasExistentes = array_fill_keys(
            $conexion->getSchemaBuilder()->getTableListing($esquema, schemaQualified: false),
            true,
        );
        $tablasContables = array_values(array_filter(
            self::TABLAS_DOCUMENTOS_MENSUALES,
            fn (string $tabla): bool => isset($tablasExistentes[$tabla]),
        ));

        return array_sum(array_map(
            fn (string $tabla): int => DB::table($tabla)
                ->where('empresa_id', $empresa->getKey())
                ->where('created_at', '>=', $inicio)
                ->where('created_at', '<', $fin)
                ->count(),
            $tablasContables,
        ));
    }

    /** @return list<string> */
    private function modulosDeRuta(Request $request): array
    {
        $ruta = trim(preg_replace('#^api/?#', '', $request->path()) ?? '', '/');
        $prefijos = [
            'usuarios' => 'usuarios',
            'roles' => 'roles',
            'permisos' => 'roles',
            'empresa' => 'empresas',
            'sucursales' => 'empresas',
            'configuracion' => 'configuracion',
            // La fabricacion consume y produce existencias, por lo que queda
            // incluida en el modulo inventario existente mientras SaaS no tenga
            // un limite de modulo independiente para fabricacion.
            'fabricacion' => 'inventario',
            'activos-fijos' => 'contabilidad',
            'terceros' => 'terceros',
            'categorias-productos' => 'productos',
            'unidades-medida' => 'productos',
            'productos' => 'productos',
            'listas-precios' => 'productos',
            'almacenes' => 'inventario',
            'inventario' => 'inventario',
            'compras' => 'compras',
            'contabilidad' => 'contabilidad',
            'facturas-proveedor' => 'compras',
            'cotizaciones' => 'ventas',
            'ventas' => 'ventas',
            'notas-venta' => 'ventas',
            'devoluciones-venta' => 'ventas',
            'notas-credito-venta' => ['ventas', 'cuentas_por_cobrar'],
            'cuentas-por-cobrar' => 'cuentas_por_cobrar',
            'cobros' => 'cuentas_por_cobrar',
            'cuentas-por-pagar' => 'cuentas_por_pagar',
            'pagos' => 'cuentas_por_pagar',
            'cajas' => 'caja',
            'sesiones-caja' => 'caja',
            'medios-pago' => 'caja',
            'cuentas-bancarias' => 'bancos',
            'conciliaciones-bancarias' => 'bancos',
            'movimientos-tesoreria' => 'bancos',
            'tesoreria' => $request->isMethod('POST') && str_contains($ruta, 'transferencias')
                ? ['caja', 'bancos']
                : ($request->input('origen_tipo') === 'banco' ? 'bancos' : 'caja'),
            'reportes' => 'reportes',
            'antiguedad-saldos' => 'reportes',
        ];

        foreach ($prefijos as $prefijo => $modulo) {
            if ($ruta === $prefijo || str_starts_with($ruta, $prefijo.'/')) {
                return is_array($modulo) ? $modulo : [$modulo];
            }
        }

        return [];
    }

    /** @return list<string> */
    private function accionesQueCreanDocumento(): array
    {
        return [
            'App\\Http\\Controllers\\Api\\CompraController@store',
            'App\\Http\\Controllers\\Api\\CompraController@storeRecepcion',
            'App\\Http\\Controllers\\Api\\DevolucionCompraController@store',
            'App\\Http\\Controllers\\Api\\FacturaProveedorController@store',
            'App\\Http\\Controllers\\Api\\CotizacionVentaController@store',
            'App\\Http\\Controllers\\Api\\CotizacionVentaController@convertir',
            'App\\Http\\Controllers\\Api\\VentaController@store',
            'App\\Http\\Controllers\\Api\\VentaController@despachar',
            'App\\Http\\Controllers\\Api\\VentaController@registrarServicio',
            'App\\Http\\Controllers\\Api\\DocumentoFinancieroVentaController@store',
            'App\\Http\\Controllers\\Api\\OrdenProduccionController@store',
            'App\\Http\\Controllers\\Api\\DevolucionVentaController@store',
            'App\\Http\\Controllers\\Api\\NotaCreditoVentaController@emitir',
            'App\\Http\\Controllers\\Api\\CobroController@store',
            'App\\Http\\Controllers\\Api\\CobroController@reembolsar',
            'App\\Http\\Controllers\\Api\\PagoController@store',
            'App\\Http\\Controllers\\Api\\PagoController@reembolsar',
        ];
    }
}
