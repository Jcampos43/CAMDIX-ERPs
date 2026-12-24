<?php

namespace App\Models;

use App\Services\SuscripcionSaasService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Empresa extends Model
{
    use SoftDeletes;

    protected static function booted(): void
    {
        static::created(function (Empresa $empresa): void {
            app(SuscripcionSaasService::class)->iniciarPrueba($empresa);
        });
    }

    protected $table = 'empresas';

    protected $fillable = [
        'razon_social',
        'nombre_comercial',
        'tipo_documento',
        'numero_documento',
        'correo',
        'telefono',
        'direccion',
        'codigo_pais',
        'codigo_moneda',
        'zona_horaria',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    /**
     * Usuarios que pertenecen a la empresa.
     */
    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'empresa_usuario',
            'empresa_id',
            'user_id'
        )
            ->withPivot(['id', 'rol', 'activo'])
            ->withTimestamps();
    }

    /**
     * Registros de la relación empresa-usuario.
     */
    public function empresaUsuarios(): HasMany
    {
        return $this->hasMany(EmpresaUsuario::class, 'empresa_id');
    }

    /**
     * Sucursales de la empresa.
     */
    public function sucursales(): HasMany
    {
        return $this->hasMany(Sucursal::class, 'empresa_id');
    }

    /**
     * Configuraciones de la empresa.
     */
    public function configuraciones(): HasMany
    {
        return $this->hasMany(
            EmpresaConfiguracion::class,
            'empresa_id'
        );
    }

    public function politicasContables(): HasMany
    {
        return $this->hasMany(PoliticaContable::class, 'empresa_id')->orderBy('version');
    }

    public function suscripciones(): HasMany
    {
        return $this->hasMany(SuscripcionEmpresa::class, 'empresa_id');
    }

    /**
     * Clientes y proveedores de la empresa.
     */
    public function terceros(): HasMany
    {
        return $this->hasMany(Tercero::class, 'empresa_id');
    }

    public function categoriasProductos(): HasMany
    {
        return $this->hasMany(CategoriaProducto::class, 'empresa_id');
    }

    public function unidadesMedida(): HasMany
    {
        return $this->hasMany(UnidadMedida::class, 'empresa_id');
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class, 'empresa_id');
    }

    public function almacenes(): HasMany
    {
        return $this->hasMany(Almacen::class, 'empresa_id');
    }

    public function cajas(): HasMany
    {
        return $this->hasMany(Caja::class, 'empresa_id');
    }

    public function sesionesCaja(): HasMany
    {
        return $this->hasMany(SesionCaja::class, 'empresa_id');
    }

    public function cobros(): HasMany
    {
        return $this->hasMany(Cobro::class, 'empresa_id');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'empresa_id');
    }

    public function movimientosTesoreria(): HasMany
    {
        return $this->hasMany(MovimientoTesoreria::class, 'empresa_id');
    }

    public function movimientosManualesTesoreria(): HasMany
    {
        return $this->hasMany(MovimientoManualTesoreria::class, 'empresa_id');
    }

    public function transferenciasTesoreria(): HasMany
    {
        return $this->hasMany(TransferenciaTesoreria::class, 'empresa_id');
    }

    public function reversionesMovimientosManuales(): HasMany
    {
        return $this->hasMany(ReversionMovimientoManualTesoreria::class, 'empresa_id');
    }

    public function reversionesTransferenciasTesoreria(): HasMany
    {
        return $this->hasMany(ReversionTransferenciaTesoreria::class, 'empresa_id');
    }

    public function cuentasBancarias(): HasMany
    {
        return $this->hasMany(CuentaBancaria::class, 'empresa_id');
    }

    public function extractosBancarios(): HasMany
    {
        return $this->hasMany(ExtractoBancario::class, 'empresa_id');
    }

    public function mediosPago(): HasMany
    {
        return $this->hasMany(MedioPago::class, 'empresa_id');
    }

    public function existenciasAlmacen(): HasMany
    {
        return $this->hasMany(ExistenciaAlmacen::class, 'empresa_id');
    }

    public function nivelesStockInventario(): HasMany
    {
        return $this->hasMany(NivelStockInventario::class, 'empresa_id');
    }

    public function reservasInventario(): HasMany
    {
        return $this->hasMany(InventarioReserva::class, 'empresa_id');
    }

    public function operacionesInventario(): HasMany
    {
        return $this->hasMany(OperacionInventario::class, 'empresa_id');
    }

    public function trasladosInventario(): HasMany
    {
        return $this->hasMany(TrasladoInventario::class, 'empresa_id');
    }

    public function recepcionesTrasladoInventario(): HasMany
    {
        return $this->hasMany(RecepcionTrasladoInventario::class, 'empresa_id');
    }

    public function movimientosInventario(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'empresa_id');
    }

    public function ajustesInventario(): HasMany
    {
        return $this->hasMany(AjusteInventario::class, 'empresa_id');
    }

    public function lotesInventario(): HasMany
    {
        return $this->hasMany(InventarioLote::class, 'empresa_id');
    }

    public function seriesInventario(): HasMany
    {
        return $this->hasMany(InventarioSerie::class, 'empresa_id');
    }

    public function alertasVencimientoInventario(): HasMany
    {
        return $this->hasMany(InventarioAlertaVencimiento::class, 'empresa_id');
    }

    public function ordenesCompra(): HasMany
    {
        return $this->hasMany(OrdenCompra::class, 'empresa_id');
    }

    public function recepcionesCompra(): HasMany
    {
        return $this->hasMany(RecepcionCompra::class, 'empresa_id');
    }

    public function devolucionesCompra(): HasMany
    {
        return $this->hasMany(DevolucionCompra::class, 'empresa_id');
    }

    public function reversionesDevolucionCompra(): HasMany
    {
        return $this->hasMany(ReversionDevolucionCompra::class, 'empresa_id');
    }

    public function pedidosVenta(): HasMany
    {
        return $this->hasMany(PedidoVenta::class, 'empresa_id');
    }

    public function notasVenta(): HasMany
    {
        return $this->hasMany(NotaVenta::class, 'empresa_id');
    }

    public function documentosFinancierosVenta(): HasMany
    {
        return $this->hasMany(DocumentoFinancieroVenta::class, 'empresa_id');
    }

    public function cuentasPorCobrar(): HasMany
    {
        return $this->hasMany(CuentaPorCobrar::class, 'empresa_id');
    }

    public function cuentasPorPagar(): HasMany
    {
        return $this->hasMany(CuentaPorPagar::class, 'empresa_id');
    }

    public function seriesDocumentos(): HasMany
    {
        return $this->hasMany(SerieDocumento::class, 'empresa_id');
    }

    public function listasPrecios(): HasMany
    {
        return $this->hasMany(ListaPrecio::class, 'empresa_id');
    }

    public function cotizacionesVenta(): HasMany
    {
        return $this->hasMany(CotizacionVenta::class, 'empresa_id');
    }

    public function despachosVenta(): HasMany
    {
        return $this->hasMany(DespachoVenta::class, 'empresa_id');
    }

    public function devolucionesVenta(): HasMany
    {
        return $this->hasMany(DevolucionVenta::class, 'empresa_id');
    }

    public function reversionesDevolucionVenta(): HasMany
    {
        return $this->hasMany(ReversionDevolucionVenta::class, 'empresa_id');
    }

    public function notasCreditoVenta(): HasMany
    {
        return $this->hasMany(NotaCreditoVenta::class, 'empresa_id');
    }

    public function notasDebitoVenta(): HasMany
    {
        return $this->hasMany(NotaDebitoVenta::class, 'empresa_id');
    }

    public function entregasServicioVenta(): HasMany
    {
        return $this->hasMany(EntregaServicioVenta::class, 'empresa_id');
    }
}
