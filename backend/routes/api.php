<?php

use App\Http\Controllers\Api\AlmacenController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CajaController;
use App\Http\Controllers\Api\CategoriaProductoController;
use App\Http\Controllers\Api\CierreInventarioController;
use App\Http\Controllers\Api\CobroController;
use App\Http\Controllers\Api\CompraController;
use App\Http\Controllers\Api\ConciliacionBancariaController;
use App\Http\Controllers\Api\ConfiguracionEmpresaController;
use App\Http\Controllers\Api\CotizacionVentaController;
use App\Http\Controllers\Api\CuentaBancariaController;
use App\Http\Controllers\Api\CuentaPorCobrarController;
use App\Http\Controllers\Api\CuentaPorPagarController;
use App\Http\Controllers\Api\DevolucionCompraController;
use App\Http\Controllers\Api\DevolucionVentaController;
use App\Http\Controllers\Api\DocumentoFinancieroVentaController;
use App\Http\Controllers\Api\EmpresaActivaController;
use App\Http\Controllers\Api\EmpresaController;
use App\Http\Controllers\Api\FacturaProveedorController;
use App\Http\Controllers\Api\FormulaProduccionController;
use App\Http\Controllers\Api\IndicadoresSaasPlataformaController;
use App\Http\Controllers\Api\InventarioController;
use App\Http\Controllers\Api\InventarioReservaController;
use App\Http\Controllers\Api\InventarioTrazabilidadController;
use App\Http\Controllers\Api\LetraCambioController;
use App\Http\Controllers\Api\ListaPrecioController;
use App\Http\Controllers\Api\MedioPagoController;
use App\Http\Controllers\Api\MovimientoTesoreriaController;
use App\Http\Controllers\Api\NotaCreditoVentaController;
use App\Http\Controllers\Api\NotaVentaController;
use App\Http\Controllers\Api\OperacionTesoreriaController;
use App\Http\Controllers\Api\OrdenProduccionController;
use App\Http\Controllers\Api\PagoController;
use App\Http\Controllers\Api\PermisoController;
use App\Http\Controllers\Api\PlataformaController;
use App\Http\Controllers\Api\PoliticaContableController;
use App\Http\Controllers\Api\PrevisualizacionCostosContablesController;
use App\Http\Controllers\Api\ProductoController;
use App\Http\Controllers\Api\RecuperacionContrasenaController;
use App\Http\Controllers\Api\ReportesController;
use App\Http\Controllers\Api\ReportesEmpresarialesController;
use App\Http\Controllers\Api\ResultadoPreliminarProduccionController;
use App\Http\Controllers\Api\ReversionDevolucionCompraController;
use App\Http\Controllers\Api\ReversionDevolucionVentaController;
use App\Http\Controllers\Api\RolController;
use App\Http\Controllers\Api\SeguimientoImportacionController;
use App\Http\Controllers\Api\SerieDocumentoController;
use App\Http\Controllers\Api\SesionCajaController;
use App\Http\Controllers\Api\SucursalController;
use App\Http\Controllers\Api\SuscripcionEmpresaController;
use App\Http\Controllers\Api\SuscripcionesPlataformaController;
use App\Http\Controllers\Api\TerceroController;
use App\Http\Controllers\Api\TipoCambioController;
use App\Http\Controllers\Api\TrasladoInventarioController;
use App\Http\Controllers\Api\UnidadMedidaController;
use App\Http\Controllers\Api\UsuarioController;
use App\Http\Controllers\Api\UsuarioRolController;
use App\Http\Controllers\Api\VentaController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Rutas públicas de autenticación
Route::prefix('auth')->middleware('throttle:auth-publico')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [RecuperacionContrasenaController::class, 'solicitar']);
    Route::post('/reset-password', [RecuperacionContrasenaController::class, 'restablecer']);
});

// Rutas protegidas por Sanctum
Route::middleware('auth:sanctum')->prefix('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/password', [AuthController::class, 'actualizarContrasena'])->middleware('throttle:auth-password');
    Route::get('/sesiones', [AuthController::class, 'sesiones']);
    Route::delete('/sesiones', [AuthController::class, 'revocarOtrasSesiones']);
    Route::delete('/sesiones/{sesion}', [AuthController::class, 'revocarSesion'])->whereNumber('sesion');
});

// Portal SaaS separado: las rutas protegidas exigen un PAT tokenable de plataforma.
Route::prefix('plataforma')->group(function (): void {
    Route::post('/auth/login', [PlataformaController::class, 'login'])->middleware('throttle:auth-plataforma');

    Route::middleware(['auth:sanctum', 'plataforma.operador'])->group(function (): void {
        Route::post('/auth/logout', [PlataformaController::class, 'logout']);
        Route::get('/auth/me', [PlataformaController::class, 'me']);
        Route::get('/auth/sesiones', [PlataformaController::class, 'sesiones']);
        Route::delete('/auth/sesiones', [PlataformaController::class, 'revocarOtrasSesiones']);
        Route::delete('/auth/sesiones/{sesion}', [PlataformaController::class, 'revocarSesion'])->whereNumber('sesion');
        Route::get('/empresas', [PlataformaController::class, 'empresas']);
        Route::get('/auditorias', [PlataformaController::class, 'auditorias']);
        Route::patch('/empresas/{empresa}/estado', [PlataformaController::class, 'actualizarEstado']);
        Route::get('/planes', [SuscripcionesPlataformaController::class, 'planes']);
        Route::patch('/planes/{plan}', [SuscripcionesPlataformaController::class, 'actualizarPlan']);
        Route::get('/configuracion-saas', [SuscripcionesPlataformaController::class, 'configuracion']);
        Route::patch('/configuracion-saas', [SuscripcionesPlataformaController::class, 'actualizarConfiguracion']);
        Route::get('/suscripciones', [SuscripcionesPlataformaController::class, 'suscripciones']);
        Route::get('/indicadores-saas', [IndicadoresSaasPlataformaController::class, '__invoke']);
        Route::get('/auditorias-suscripcion', [SuscripcionesPlataformaController::class, 'auditorias']);
        Route::post('/empresas/{empresa}/suscripciones/activar', [SuscripcionesPlataformaController::class, 'activar']);
        Route::post('/empresas/{empresa}/suscripciones/renovar', [SuscripcionesPlataformaController::class, 'renovar']);
    });
});
(require __DIR__.'/saas_pasarela_prueba.php')();

// Ruta original de Laravel para consultar al usuario autenticado
Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Registro y consulta de empresas del usuario autenticado.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/empresas', [EmpresaController::class, 'index']);
    Route::post('/empresas', [EmpresaController::class, 'store']);
    Route::put('/empresa-activa', [EmpresaActivaController::class, 'update']);
    Route::get('/empresa-activa', [EmpresaActivaController::class, 'show']);
    Route::delete('/empresa-activa', [EmpresaActivaController::class, 'destroy']);
});

// Agregar en este grupo las futuras rutas que operen sobre datos empresariales.
Route::middleware(['auth:sanctum', 'empresa.contexto', 'suscripcion.escritura', 'suscripcion.limites'])->group(function (): void {
    Route::get('/suscripcion', [SuscripcionEmpresaController::class, 'show']);
    Route::get('/cajas', [CajaController::class, 'index']);
    Route::post('/cajas', [CajaController::class, 'store']);
    Route::get('/cajas/{caja}', [CajaController::class, 'show']);
    Route::patch('/cajas/{caja}', [CajaController::class, 'update']);
    Route::get('/cuentas-bancarias', [CuentaBancariaController::class, 'index']);
    Route::post('/cuentas-bancarias', [CuentaBancariaController::class, 'store']);
    Route::get('/cuentas-bancarias/{cuentaBancaria}', [CuentaBancariaController::class, 'show']);
    Route::patch('/cuentas-bancarias/{cuentaBancaria}', [CuentaBancariaController::class, 'update']);
    Route::get('/conciliaciones-bancarias/extractos', [ConciliacionBancariaController::class, 'index']);
    Route::post('/conciliaciones-bancarias/extractos', [ConciliacionBancariaController::class, 'store']);
    Route::get('/conciliaciones-bancarias/extractos/{extracto}', [ConciliacionBancariaController::class, 'show']);
    Route::get('/conciliaciones-bancarias/extractos/{extracto}/lineas/{linea}/candidatos', [ConciliacionBancariaController::class, 'candidatos']);
    Route::post('/conciliaciones-bancarias/extractos/{extracto}/lineas/{linea}/conciliacion', [ConciliacionBancariaController::class, 'conciliar']);
    Route::delete('/conciliaciones-bancarias/extractos/{extracto}/lineas/{linea}/conciliacion', [ConciliacionBancariaController::class, 'desconciliar']);
    Route::post('/conciliaciones-bancarias/extractos/{extracto}/cerrar', [ConciliacionBancariaController::class, 'cerrar']);
    Route::get('/medios-pago', [MedioPagoController::class, 'index']);
    Route::post('/medios-pago', [MedioPagoController::class, 'store']);
    Route::get('/medios-pago/{medioPago}', [MedioPagoController::class, 'show']);
    Route::patch('/medios-pago/{medioPago}', [MedioPagoController::class, 'update']);
    Route::get('/sesiones-caja', [SesionCajaController::class, 'index']);
    Route::get('/sesiones-caja/{sesion}/movimientos', [SesionCajaController::class, 'movimientos']);
    Route::get('/sesiones-caja/{sesion}/movimientos/exportar', [SesionCajaController::class, 'exportarMovimientos']);
    Route::post('/cajas/{caja}/sesiones', [SesionCajaController::class, 'abrir']);
    Route::post('/sesiones-caja/{sesion}/cerrar', [SesionCajaController::class, 'cerrar']);
    Route::get('/movimientos-tesoreria', [MovimientoTesoreriaController::class, 'index']);
    Route::get('/tesoreria/saldos', [OperacionTesoreriaController::class, 'saldos']);
    Route::post('/tesoreria/movimientos/ingresos', [OperacionTesoreriaController::class, 'ingreso']);
    Route::post('/tesoreria/movimientos/egresos', [OperacionTesoreriaController::class, 'egreso']);
    Route::post('/tesoreria/movimientos/{movimiento}/revertir', [OperacionTesoreriaController::class, 'revertirMovimientoManual']);
    Route::post('/tesoreria/transferencias', [OperacionTesoreriaController::class, 'transferencia']);
    Route::post('/tesoreria/transferencias/{transferencia}/revertir', [OperacionTesoreriaController::class, 'revertirTransferencia']);
    Route::get('/cobros', [CobroController::class, 'index']);
    Route::post('/cobros', [CobroController::class, 'store']);
    Route::get('/cobros/{cobro}', [CobroController::class, 'show']);
    Route::post('/cobros/{cobro}/aplicaciones', [CobroController::class, 'aplicar']);
    Route::post('/cobros/{cobro}/revertir', [CobroController::class, 'revertir']);
    Route::post('/cobros/{cobro}/reembolsos', [CobroController::class, 'reembolsar']);
    Route::get('/pagos', [PagoController::class, 'index']);
    Route::post('/pagos', [PagoController::class, 'store']);
    Route::get('/pagos/{pago}', [PagoController::class, 'show']);
    Route::post('/pagos/{pago}/aplicaciones', [PagoController::class, 'aplicar']);
    Route::post('/pagos/{pago}/revertir', [PagoController::class, 'revertir']);
    Route::post('/pagos/{pago}/reembolsos', [PagoController::class, 'reembolsar']);

    Route::get('/cuentas-por-cobrar', [CuentaPorCobrarController::class, 'index']);
    Route::get('/cuentas-por-cobrar/{cuenta}', [CuentaPorCobrarController::class, 'show']);
    Route::get('/notas-credito-venta', [NotaCreditoVentaController::class, 'index']);
    Route::get('/notas-credito-venta/{nota}', [NotaCreditoVentaController::class, 'show']);
    Route::post('/devoluciones-venta/{devolucion}/nota-credito', [NotaCreditoVentaController::class, 'emitir']);
    Route::post('/notas-credito-venta/{nota}/aplicaciones', [NotaCreditoVentaController::class, 'aplicar']);
    Route::post('/notas-credito-venta/{nota}/revertir', [NotaCreditoVentaController::class, 'revertir']);
    Route::get('/cuentas-por-pagar', [CuentaPorPagarController::class, 'index']);
    Route::get('/cuentas-por-pagar/{cuenta}', [CuentaPorPagarController::class, 'show']);
    Route::get('/letras-por-cobrar', [LetraCambioController::class, 'indexPorCobrar']);
    Route::post('/letras-por-cobrar', [LetraCambioController::class, 'crearPorCobrar']);
    Route::get('/letras-por-cobrar/{letra}', [LetraCambioController::class, 'mostrarPorCobrar'])->whereNumber('letra');
    Route::post('/letras-por-cobrar/{letra}/aceptar', [LetraCambioController::class, 'aceptarPorCobrar'])->whereNumber('letra');
    Route::post('/letras-por-cobrar/{letra}/protestar', [LetraCambioController::class, 'protestarPorCobrar'])->whereNumber('letra');
    Route::post('/letras-por-cobrar/{letra}/anular', [LetraCambioController::class, 'anularPorCobrar'])->whereNumber('letra');
    Route::get('/letras-por-pagar', [LetraCambioController::class, 'indexPorPagar']);
    Route::post('/letras-por-pagar', [LetraCambioController::class, 'crearPorPagar']);
    Route::get('/letras-por-pagar/{letra}', [LetraCambioController::class, 'mostrarPorPagar'])->whereNumber('letra');
    Route::post('/letras-por-pagar/{letra}/aceptar', [LetraCambioController::class, 'aceptarPorPagar'])->whereNumber('letra');
    Route::post('/letras-por-pagar/{letra}/protestar', [LetraCambioController::class, 'protestarPorPagar'])->whereNumber('letra');
    Route::post('/letras-por-pagar/{letra}/anular', [LetraCambioController::class, 'anularPorPagar'])->whereNumber('letra');
    Route::get('/facturas-proveedor', [FacturaProveedorController::class, 'index']);
    Route::post('/facturas-proveedor', [FacturaProveedorController::class, 'store']);
    Route::get('/facturas-proveedor/{factura}', [FacturaProveedorController::class, 'show']);
    Route::put('/facturas-proveedor/{factura}', [FacturaProveedorController::class, 'update']);
    Route::patch('/facturas-proveedor/{factura}', [FacturaProveedorController::class, 'update']);
    Route::post('/facturas-proveedor/{factura}/confirmar', [FacturaProveedorController::class, 'confirmar']);
    Route::post('/facturas-proveedor/{factura}/anular', [FacturaProveedorController::class, 'anular']);
    Route::post('/compras/costos-importacion/previsualizar', [PrevisualizacionCostosContablesController::class, 'importacion']);
    Route::post('/compras/embarques/{embarque}/costos-importacion/previsualizar', [PrevisualizacionCostosContablesController::class, 'importacionDesdeEmbarque']);
    Route::get('/documentos-financieros-venta', [DocumentoFinancieroVentaController::class, 'index']);
    Route::get('/documentos-financieros-venta/{documento}/preparacion-electronica', [DocumentoFinancieroVentaController::class, 'preparacionElectronica']);
    Route::post('/documentos-financieros-venta/{documento}/preparacion-electronica/validar-xml', [DocumentoFinancieroVentaController::class, 'validarXmlUbl']);
    Route::get('/documentos-financieros-venta/{documento}', [DocumentoFinancieroVentaController::class, 'show']);

    Route::get('/empresa', [ConfiguracionEmpresaController::class, 'empresa']);
    Route::patch('/empresa', [ConfiguracionEmpresaController::class, 'actualizarEmpresa']);
    Route::get('/configuracion', [ConfiguracionEmpresaController::class, 'index']);
    Route::get('/tipos-cambio', [TipoCambioController::class, 'index']);
    Route::post('/tipos-cambio/actualizar', [TipoCambioController::class, 'actualizar'])->middleware('throttle:30,1');
    Route::get('/configuracion/afectaciones-tributarias', [ConfiguracionEmpresaController::class, 'afectacionesTributarias']);
    Route::put('/configuracion/afectaciones-tributarias', [ConfiguracionEmpresaController::class, 'actualizarAfectacionesTributarias']);
    Route::get('/configuracion/politica-contable', [PoliticaContableController::class, 'show']);
    Route::put('/configuracion/politica-contable', [PoliticaContableController::class, 'store']);
    Route::get('/configuracion/{clave}', [ConfiguracionEmpresaController::class, 'show']);
    Route::put('/configuracion/{clave}', [ConfiguracionEmpresaController::class, 'store']);
    Route::delete('/configuracion/{clave}', [ConfiguracionEmpresaController::class, 'destroy']);
    Route::get('/usuarios', [UsuarioController::class, 'index']);
    Route::post('/usuarios', [UsuarioController::class, 'store']);
    Route::get('/usuarios/{usuario}', [UsuarioController::class, 'show']);
    Route::get('/usuarios/{usuario}/empresas', [UsuarioController::class, 'empresas']);
    Route::patch('/usuarios/{usuario}/membresia', [UsuarioController::class, 'actualizarMembresia']);
    Route::get('/roles', [RolController::class, 'index']);
    Route::post('/roles', [RolController::class, 'store']);
    Route::get('/roles/{rol}', [RolController::class, 'show']);
    Route::put('/roles/{rol}', [RolController::class, 'update']);
    Route::patch('/roles/{rol}', [RolController::class, 'update']);
    Route::delete('/roles/{rol}', [RolController::class, 'destroy']);
    Route::get('/roles/{rol}/permisos', [RolController::class, 'permisos']);
    Route::put('/roles/{rol}/permisos', [RolController::class, 'actualizarPermisos']);
    Route::get('/permisos', [PermisoController::class, 'index']);
    Route::get('/permisos/efectivos', [PermisoController::class, 'efectivos']);
    Route::get('/usuarios/{usuario}/roles', [UsuarioRolController::class, 'index']);
    Route::post('/usuarios/{usuario}/roles', [UsuarioRolController::class, 'store']);
    Route::delete('/usuarios/{usuario}/roles/{rol}', [UsuarioRolController::class, 'destroy']);

    Route::get('/sucursales', [SucursalController::class, 'index']);
    Route::post('/sucursales', [SucursalController::class, 'store']);
    Route::get('/sucursales/{id}', [SucursalController::class, 'show']);
    Route::put('/sucursales/{id}', [SucursalController::class, 'update']);
    Route::patch('/sucursales/{id}', [SucursalController::class, 'update']);
    Route::delete('/sucursales/{id}', [SucursalController::class, 'destroy']);

    Route::get('/terceros', [TerceroController::class, 'index']);
    Route::post('/terceros', [TerceroController::class, 'store']);
    Route::post('/terceros/consulta-ruc', [TerceroController::class, 'consultarRuc'])->middleware('throttle:8,1');
    Route::get('/terceros/exportar', [TerceroController::class, 'exportar']);
    Route::get('/terceros/{tercero}', [TerceroController::class, 'show']);
    Route::put('/terceros/{tercero}', [TerceroController::class, 'update']);
    Route::patch('/terceros/{tercero}', [TerceroController::class, 'update']);
    Route::delete('/terceros/{tercero}', [TerceroController::class, 'destroy']);

    Route::get('/categorias-productos', [CategoriaProductoController::class, 'index']);
    Route::post('/categorias-productos', [CategoriaProductoController::class, 'store']);
    Route::get('/categorias-productos/{categoria}', [CategoriaProductoController::class, 'show']);
    Route::put('/categorias-productos/{categoria}', [CategoriaProductoController::class, 'update']);
    Route::patch('/categorias-productos/{categoria}', [CategoriaProductoController::class, 'update']);
    Route::delete('/categorias-productos/{categoria}', [CategoriaProductoController::class, 'destroy']);

    Route::get('/unidades-medida', [UnidadMedidaController::class, 'index']);
    Route::post('/unidades-medida', [UnidadMedidaController::class, 'store']);
    Route::get('/unidades-medida/{unidad}', [UnidadMedidaController::class, 'show']);
    Route::put('/unidades-medida/{unidad}', [UnidadMedidaController::class, 'update']);
    Route::patch('/unidades-medida/{unidad}', [UnidadMedidaController::class, 'update']);
    Route::delete('/unidades-medida/{unidad}', [UnidadMedidaController::class, 'destroy']);

    Route::get('/productos', [ProductoController::class, 'index']);
    Route::post('/productos', [ProductoController::class, 'store']);
    Route::get('/productos/exportar', [ProductoController::class, 'exportar']);
    Route::get('/productos/{producto}', [ProductoController::class, 'show']);
    Route::put('/productos/{producto}', [ProductoController::class, 'update']);
    Route::patch('/productos/{producto}', [ProductoController::class, 'update']);
    Route::delete('/productos/{producto}', [ProductoController::class, 'destroy']);

    Route::get('/listas-precios', [ListaPrecioController::class, 'index']);
    Route::post('/listas-precios', [ListaPrecioController::class, 'store']);
    Route::get('/listas-precios/{lista}', [ListaPrecioController::class, 'show']);
    Route::put('/listas-precios/{lista}', [ListaPrecioController::class, 'update']);
    Route::patch('/listas-precios/{lista}', [ListaPrecioController::class, 'update']);
    Route::delete('/listas-precios/{lista}', [ListaPrecioController::class, 'destroy']);

    Route::get('/almacenes', [AlmacenController::class, 'index']);
    Route::post('/almacenes', [AlmacenController::class, 'store']);
    Route::get('/almacenes/{almacen}', [AlmacenController::class, 'show']);
    Route::put('/almacenes/{almacen}', [AlmacenController::class, 'update']);
    Route::patch('/almacenes/{almacen}', [AlmacenController::class, 'update']);
    Route::delete('/almacenes/{almacen}', [AlmacenController::class, 'destroy']);

    Route::get('/inventario/existencias', [InventarioController::class, 'existencias']);
    Route::get('/inventario/cierres', [CierreInventarioController::class, 'index']);
    Route::post('/inventario/cierres', [CierreInventarioController::class, 'store']);
    Route::get('/inventario/cierres/{cierre}/detalles', [CierreInventarioController::class, 'detalles'])->whereNumber('cierre');
    Route::get('/inventario/cierres/{cierre}', [CierreInventarioController::class, 'show'])->whereNumber('cierre');
    Route::post('/inventario/cierres/{cierre}/reabrir', [CierreInventarioController::class, 'reabrir'])->whereNumber('cierre');
    Route::get('/inventario/lotes', [InventarioTrazabilidadController::class, 'lotes']);
    Route::get('/inventario/lotes/{lote}', [InventarioTrazabilidadController::class, 'verLote'])->whereNumber('lote');
    Route::get('/inventario/series', [InventarioTrazabilidadController::class, 'series']);
    Route::get('/inventario/vencimientos', [InventarioTrazabilidadController::class, 'vencimientos']);
    Route::get('/inventario/movimientos/{movimiento}/trazabilidad', [InventarioTrazabilidadController::class, 'trazabilidadMovimiento'])->whereNumber('movimiento');
    Route::put('/inventario/vencimientos/alertas', [InventarioTrazabilidadController::class, 'actualizarAlertas']);
    Route::patch('/inventario/lotes/{lote}/estado', [InventarioTrazabilidadController::class, 'cambiarEstado'])->whereNumber('lote');
    Route::post('/inventario/lotes/{lote}/bajas', [InventarioTrazabilidadController::class, 'darBaja'])->whereNumber('lote');
    Route::post('/inventario/trazabilidad/transiciones', [InventarioTrazabilidadController::class, 'transicionar']);
    Route::get('/inventario/niveles', [InventarioController::class, 'nivelesStock']);
    Route::put('/inventario/niveles/{almacen}/{producto}', [InventarioController::class, 'guardarNivelStock'])
        ->whereNumber(['almacen', 'producto']);
    Route::delete('/inventario/niveles/{almacen}/{producto}', [InventarioController::class, 'eliminarNivelStock'])
        ->whereNumber(['almacen', 'producto']);
    Route::get('/inventario/kardex/exportar', [InventarioController::class, 'exportarKardex']);
    Route::get('/inventario/kardex', [InventarioController::class, 'kardex']);
    Route::post('/inventario/saldos-iniciales', [InventarioController::class, 'storeSaldoInicial']);
    Route::post('/inventario/entradas', [InventarioController::class, 'storeEntrada']);
    Route::post('/inventario/salidas', [InventarioController::class, 'storeSalida']);
    Route::get('/inventario/transferencias', [InventarioController::class, 'transferencias']);
    Route::get('/inventario/transferencias/{transferencia}', [InventarioController::class, 'verTransferencia'])->whereNumber('transferencia');
    Route::post('/inventario/transferencias', [InventarioController::class, 'storeTransferencia']);
    Route::get('/inventario/transferencias-en-transito/exportar', [TrasladoInventarioController::class, 'exportar']);
    Route::get('/inventario/transferencias-en-transito', [TrasladoInventarioController::class, 'index']);
    Route::post('/inventario/transferencias-en-transito', [TrasladoInventarioController::class, 'store']);
    Route::get('/inventario/transferencias-en-transito/{traslado}', [TrasladoInventarioController::class, 'show'])->whereNumber('traslado');
    Route::post('/inventario/transferencias-en-transito/{traslado}/recepciones', [TrasladoInventarioController::class, 'recibir'])->whereNumber('traslado');
    Route::get('/inventario/ajustes/exportar', [InventarioController::class, 'exportarAjustes']);
    Route::get('/inventario/ajustes', [InventarioController::class, 'indexAjustes']);
    Route::post('/inventario/ajustes', [InventarioController::class, 'storeAjuste']);
    Route::get('/inventario/ajustes/{ajuste}', [InventarioController::class, 'showAjuste']);
    Route::post('/inventario/ajustes/{ajuste}/aprobar', [InventarioController::class, 'aprobarAjuste']);
    Route::post('/inventario/ajustes/{ajuste}/rechazar', [InventarioController::class, 'rechazarAjuste']);

    Route::get('/fabricacion/formulas', [FormulaProduccionController::class, 'index']);
    Route::post('/fabricacion/formulas', [FormulaProduccionController::class, 'store']);
    Route::get('/fabricacion/formulas/{formula}', [FormulaProduccionController::class, 'show'])->whereNumber('formula');
    Route::post('/fabricacion/formulas/{formula}/versiones', [FormulaProduccionController::class, 'storeVersion'])->whereNumber('formula');
    Route::post('/fabricacion/formulas/{formula}/versiones/{version}/publicar', [FormulaProduccionController::class, 'publicar'])
        ->whereNumber(['formula', 'version']);

    Route::get('/fabricacion/ordenes', [OrdenProduccionController::class, 'index']);
    Route::post('/fabricacion/ordenes', [OrdenProduccionController::class, 'store']);
    Route::get('/fabricacion/ordenes/{orden}', [OrdenProduccionController::class, 'show'])->whereNumber('orden');
    Route::get('/fabricacion/ordenes/{orden}/resultados-preliminares', [ResultadoPreliminarProduccionController::class, 'index'])->whereNumber('orden');
    Route::get('/fabricacion/ordenes/{orden}/resultados-preliminares/exportar', [ResultadoPreliminarProduccionController::class, 'exportar'])->whereNumber('orden');
    Route::post('/fabricacion/ordenes/{orden}/resultados-preliminares', [ResultadoPreliminarProduccionController::class, 'store'])->whereNumber('orden');
    Route::post('/fabricacion/ordenes/{orden}/resultados-preliminares/{resultado}/revertir', [ResultadoPreliminarProduccionController::class, 'revertir'])
        ->whereNumber(['orden', 'resultado']);
    Route::get('/fabricacion/ordenes/{orden}/costos-operativos', [OrdenProduccionController::class, 'costosOperativos'])->whereNumber('orden');
    Route::post('/fabricacion/ordenes/{orden}/costos-preliminares', [PrevisualizacionCostosContablesController::class, 'produccion'])->whereNumber('orden');
    Route::get('/fabricacion/ordenes/{orden}/reservas', [OrdenProduccionController::class, 'reservas'])->whereNumber('orden');
    Route::post('/fabricacion/ordenes/{orden}/reservas', [OrdenProduccionController::class, 'reservarMateriales'])->whereNumber('orden');
    Route::post('/fabricacion/ordenes/{orden}/reservas/{reserva}/liberar', [OrdenProduccionController::class, 'liberarReservaMateriales'])
        ->whereNumber(['orden', 'reserva']);
    Route::post('/fabricacion/ordenes/{orden}/reservas/{reserva}/consumir', [OrdenProduccionController::class, 'consumirMaterial'])
        ->whereNumber(['orden', 'reserva']);
    Route::post('/fabricacion/ordenes/{orden}/reservas/{reserva}/mermas', [OrdenProduccionController::class, 'registrarMermaMaterial'])
        ->whereNumber(['orden', 'reserva']);
    Route::get('/fabricacion/mermas', [OrdenProduccionController::class, 'mermas']);
    Route::get('/fabricacion/mermas/exportar', [OrdenProduccionController::class, 'exportarMermas']);
    Route::post('/fabricacion/ordenes/{orden}/cancelar', [OrdenProduccionController::class, 'cancelar'])->whereNumber('orden');

    Route::get('/compras/embarques', [SeguimientoImportacionController::class, 'index']);
    Route::post('/compras/embarques', [SeguimientoImportacionController::class, 'store']);
    Route::get('/compras/embarques/exportar', [SeguimientoImportacionController::class, 'exportar']);
    Route::get('/compras/embarques/{embarque}', [SeguimientoImportacionController::class, 'show'])->whereNumber('embarque');
    Route::post('/compras/embarques/{embarque}/eventos', [SeguimientoImportacionController::class, 'registrarEvento'])->whereNumber('embarque');
    Route::post('/compras/embarques/{embarque}/recepciones', [SeguimientoImportacionController::class, 'asociarRecepciones'])->whereNumber('embarque');
    Route::get('/compras', [CompraController::class, 'index']);
    Route::post('/compras', [CompraController::class, 'store']);
    Route::get('/compras/{compra}', [CompraController::class, 'show']);
    Route::put('/compras/{compra}', [CompraController::class, 'update']);
    Route::patch('/compras/{compra}', [CompraController::class, 'update']);
    Route::post('/compras/{compra}/aprobar', [CompraController::class, 'aprobar']);
    Route::get('/compras/{compra}/recepciones', [CompraController::class, 'recepciones']);
    Route::post('/compras/{compra}/recepciones', [CompraController::class, 'storeRecepcion']);
    Route::get('/compras/{compra}/recepciones/{recepcion}/devoluciones', [DevolucionCompraController::class, 'index']);
    Route::post('/compras/{compra}/recepciones/{recepcion}/devoluciones', [DevolucionCompraController::class, 'store']);
    Route::post('/compras/{compra}/recepciones/{recepcion}/devoluciones/{devolucion}/revertir', [ReversionDevolucionCompraController::class, 'store']);
    Route::post('/compras/{compra}/anular', [CompraController::class, 'anular']);

    Route::get('/ventas/series', [SerieDocumentoController::class, 'index']);
    Route::get('/ventas/tipo-cambio/sunat', [TipoCambioController::class, 'sunat']);
    Route::post('/ventas/series', [SerieDocumentoController::class, 'store']);
    Route::patch('/ventas/series/{serie}', [SerieDocumentoController::class, 'update']);
    Route::get('/ventas', [VentaController::class, 'index']);
    Route::post('/ventas', [VentaController::class, 'store']);
    Route::get('/ventas/{pedido}', [VentaController::class, 'show']);
    Route::put('/ventas/{pedido}', [VentaController::class, 'update']);
    Route::patch('/ventas/{pedido}', [VentaController::class, 'update']);
    Route::post('/ventas/{pedido}/documentos-financieros/confirmar', [DocumentoFinancieroVentaController::class, 'store']);
    Route::post('/ventas/{pedido}/aprobar', [VentaController::class, 'aprobar']);
    Route::get('/ventas/{pedido}/reservas', [InventarioReservaController::class, 'index'])->whereNumber('pedido');
    Route::post('/ventas/{pedido}/detalles/{detalle}/reservas', [InventarioReservaController::class, 'store'])
        ->whereNumber(['pedido', 'detalle']);
    Route::post('/ventas/{pedido}/reservas/{reserva}/liberar', [InventarioReservaController::class, 'liberar'])
        ->whereNumber(['pedido', 'reserva']);
    Route::get('/ventas/{pedido}/despachos', [VentaController::class, 'despachos']);
    Route::post('/ventas/{pedido}/despachos', [VentaController::class, 'despachar']);
    Route::get('/ventas/{pedido}/despachos/{despacho}/devoluciones', [DevolucionVentaController::class, 'index']);
    Route::post('/ventas/{pedido}/despachos/{despacho}/devoluciones', [DevolucionVentaController::class, 'store']);
    Route::post('/ventas/{pedido}/despachos/{despacho}/devoluciones/{devolucion}/revertir', [ReversionDevolucionVentaController::class, 'store']);
    Route::get('/ventas/{pedido}/servicios', [VentaController::class, 'servicios']);
    Route::post('/ventas/{pedido}/servicios', [VentaController::class, 'registrarServicio']);
    Route::get('/ventas/{pedido}/nota-venta', [NotaVentaController::class, 'porPedido']);
    Route::post('/ventas/{pedido}/anular', [VentaController::class, 'anular']);

    Route::get('/notas-venta', [NotaVentaController::class, 'index']);
    Route::get('/notas-venta/{nota}', [NotaVentaController::class, 'show']);

    Route::get('/cotizaciones', [CotizacionVentaController::class, 'index']);
    Route::post('/cotizaciones/previsualizar', [CotizacionVentaController::class, 'previsualizar']);
    Route::post('/cotizaciones', [CotizacionVentaController::class, 'store']);
    Route::get('/cotizaciones/{cotizacion}', [CotizacionVentaController::class, 'show']);
    Route::put('/cotizaciones/{cotizacion}', [CotizacionVentaController::class, 'update']);
    Route::patch('/cotizaciones/{cotizacion}', [CotizacionVentaController::class, 'update']);
    Route::post('/cotizaciones/{cotizacion}/aceptar', [CotizacionVentaController::class, 'aceptar']);
    Route::post('/cotizaciones/{cotizacion}/rechazar', [CotizacionVentaController::class, 'rechazar']);
    Route::post('/cotizaciones/{cotizacion}/anular', [CotizacionVentaController::class, 'anular']);
    Route::post('/cotizaciones/{cotizacion}/convertir', [CotizacionVentaController::class, 'convertir']);

    Route::get('/reportes/resumen', [ReportesController::class, 'resumen']);
    Route::get('/reportes/saldos-favor', [ReportesController::class, 'saldosFavor']);
    Route::get('/reportes/saldos-favor/exportar', [ReportesController::class, 'exportarSaldosFavor']);
    Route::get('/reportes/tesoreria/movimientos/exportar', [MovimientoTesoreriaController::class, 'exportar']);
    Route::get('/reportes/antiguedad-saldos', [ReportesController::class, 'antiguedadSaldos']);
    Route::get('/reportes/antiguedad-saldos/exportar', [ReportesController::class, 'exportarAntiguedadSaldos']);
    Route::get('/reportes/vencimientos', [ReportesController::class, 'vencimientos']);
    Route::get('/reportes/vencimientos/exportar', [ReportesController::class, 'exportarVencimientos']);
    Route::get('/reportes/ventas', [ReportesController::class, 'ventas']);
    Route::get('/reportes/ventas/dimensiones', [ReportesEmpresarialesController::class, 'ventasPorDimension']);
    Route::get('/reportes/ventas/dimensiones/exportar', [ReportesEmpresarialesController::class, 'exportarVentasPorDimension']);
    Route::get('/reportes/pendientes-operativos', [ReportesEmpresarialesController::class, 'pendientesOperativos']);
    Route::get('/reportes/pendientes-operativos/exportar', [ReportesEmpresarialesController::class, 'exportarPendientesOperativos']);
    Route::get('/reportes/tesoreria/flujo', [ReportesEmpresarialesController::class, 'flujoTesoreria']);
    Route::get('/reportes/tesoreria/flujo/exportar', [ReportesEmpresarialesController::class, 'exportarFlujoTesoreria']);
    Route::get('/reportes/compras/dimensiones', [ReportesEmpresarialesController::class, 'comprasPorDimension']);
    Route::get('/reportes/compras/dimensiones/exportar', [ReportesEmpresarialesController::class, 'exportarComprasPorDimension']);
    Route::get('/reportes/inventario/rotacion-reposicion', [ReportesEmpresarialesController::class, 'rotacionYReposicion']);
    Route::get('/reportes/inventario/rotacion-reposicion/exportar', [ReportesEmpresarialesController::class, 'exportarRotacionYReposicion']);
    Route::get('/reportes/ventas/exportar', [ReportesController::class, 'exportarVentas']);
    Route::get('/reportes/documentos-financieros-venta', [ReportesController::class, 'documentosFinancierosVenta']);
    Route::get('/reportes/documentos-financieros-venta/exportar', [ReportesController::class, 'exportarDocumentosFinancierosVenta']);
    Route::get('/reportes/notas-credito-venta', [ReportesController::class, 'notasCreditoVenta']);
    Route::get('/reportes/notas-credito-venta/exportar', [ReportesController::class, 'exportarNotasCreditoVenta']);
    Route::get('/reportes/facturas-proveedor-confirmadas', [ReportesController::class, 'facturasProveedorConfirmadas']);
    Route::get('/reportes/facturas-proveedor-confirmadas/exportar', [ReportesController::class, 'exportarFacturasProveedorConfirmadas']);
    Route::get('/reportes/servicios', [ReportesController::class, 'serviciosAtendidos']);
    Route::get('/reportes/servicios/exportar', [ReportesController::class, 'exportarServiciosAtendidos']);
    Route::get('/reportes/compras', [ReportesController::class, 'compras']);
    Route::get('/reportes/compras/exportar', [ReportesController::class, 'exportarCompras']);
    Route::get('/reportes/inventario', [ReportesController::class, 'inventario']);
    Route::get('/reportes/inventario/exportar', [ReportesController::class, 'exportarInventario']);
});

(require __DIR__.'/importaciones_gastos.php')();
(require __DIR__.'/importaciones_liquidaciones.php')();
(require __DIR__.'/notas_debito_venta.php')();
(require __DIR__.'/contabilidad_borradores.php')();
(require __DIR__.'/fabricacion_costos_preliminares.php')();
(require __DIR__.'/invitaciones_empresa.php')();
(require __DIR__.'/solicitudes_compra.php')();
(require __DIR__.'/activos_fijos.php')();
require __DIR__.'/reportes_fabricacion.php';
require __DIR__.'/inventario_recalculos.php';

// Los informes operativos siguen disponibles en modo de solo lectura al vencer la suscripción.
Route::middleware(['auth:sanctum', 'empresa.contexto'])->group(function (): void {
    (require __DIR__.'/reportes_diferencias_cambio_operativo.php')();
    (require __DIR__.'/contabilidad_libro_simulado.php')();
});
(require __DIR__.'/bonificaciones_venta.php')();
