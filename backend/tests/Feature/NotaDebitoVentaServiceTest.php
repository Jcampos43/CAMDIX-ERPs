<?php

namespace Tests\Feature;

use App\Models\CuentaPorCobrar;
use App\Models\Empresa;
use App\Models\User;
use App\Services\AntiguedadSaldosService;
use App\Services\LiquidacionFinancieraService;
use App\Services\NotaDebitoVentaService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class NotaDebitoVentaServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $documentoNumero = 92000000000;

    public function test_emision_agrega_un_vencimiento_a_la_cuenta_existente_sin_crear_otra_deuda_base(): void
    {
        $this->travelTo('2026-12-31 12:00:00');

        try {
            [$empresa, $usuario] = $this->prepararEmpresa();
            [$documento, $cuenta] = $this->prepararDocumentoYCuenta($empresa, $usuario);

            $nota = app(NotaDebitoVentaService::class)->emitir($empresa, $usuario, $this->datos($documento->id, '25.00', 'NDV-TEST-001'));
            $cuentaActualizada = CuentaPorCobrar::query()->findOrFail($cuenta->id)->load('cuotas.notaDebitoVenta.reversion');
            app(LiquidacionFinancieraService::class)->anexarSaldoCuenta($cuentaActualizada);

            $this->assertSame('comercial_no_fiscal', $nota->naturaleza);
            $this->assertSame('25.00', $nota->importe_total);
            $this->assertSame('25.00', $nota->cuota->importe);
            $this->assertSame('125.00', $cuentaActualizada->saldo_pendiente);
            $this->assertSame('25.00', $cuentaActualizada->importe_debitos);
            $this->assertSame('125.00', $cuentaActualizada->importe_total_ajustado);
            $antiguedad = app(AntiguedadSaldosService::class)->generar($empresa, 'cobrar', '2026-12-31');
            $this->assertSame(2, $antiguedad['paginacion']['total']);
            $this->assertSame('125.00', $antiguedad['totales_por_moneda']['PEN']['total']);
            $this->assertDatabaseCount('cuentas_por_cobrar', 1);
            $this->assertDatabaseCount('cuentas_por_cobrar_cuotas', 2);
        } finally {
            $this->travelBack();
        }
    }

    public function test_emision_es_idempotente_y_no_duplica_la_nota_ni_el_vencimiento(): void
    {
        [$empresa, $usuario] = $this->prepararEmpresa();
        [$documento] = $this->prepararDocumentoYCuenta($empresa, $usuario);
        $servicio = app(NotaDebitoVentaService::class);
        $datos = $this->datos($documento->id, '15.50', 'NDV-TEST-IDEM');

        $primera = $servicio->emitir($empresa, $usuario, $datos);
        $repetida = $servicio->emitir($empresa, $usuario, $datos);

        $this->assertSame($primera->getKey(), $repetida->getKey());
        $this->assertTrue($primera->wasRecentlyCreated);
        $this->assertFalse($repetida->wasRecentlyCreated);
        $this->assertDatabaseCount('notas_debito_venta', 1);
        $this->assertDatabaseCount('cuentas_por_cobrar_cuotas', 2);

        $datos['importe'] = '16.00';
        $this->expectException(ConflictHttpException::class);
        $servicio->emitir($empresa, $usuario, $datos);
    }

    public function test_rechaza_documentos_no_confirmados_o_de_naturaleza_fiscal(): void
    {
        [$empresa, $usuario] = $this->prepararEmpresa();
        [$documento] = $this->prepararDocumentoYCuenta($empresa, $usuario, naturaleza: 'fiscal');

        $this->expectException(ValidationException::class);
        app(NotaDebitoVentaService::class)->emitir($empresa, $usuario, $this->datos($documento->id, '10.00', 'NDV-TEST-FISCAL'));
    }

    public function test_reversion_auditada_recalcula_el_saldo_sin_eliminar_la_nota_ni_la_cuota(): void
    {
        [$empresa, $usuario] = $this->prepararEmpresa();
        [$documento, $cuenta] = $this->prepararDocumentoYCuenta($empresa, $usuario);
        $servicio = app(NotaDebitoVentaService::class);
        $nota = $servicio->emitir($empresa, $usuario, $this->datos($documento->id, '25.00', 'NDV-TEST-REV'));

        $reversion = $servicio->revertir($empresa, $usuario, $nota->getKey(), [
            'fecha' => '2026-12-24',
            'motivo' => 'Ajuste comercial incorrecto.',
            'clave_idempotencia' => 'NDV-TEST-REVERSAL',
        ]);
        $cuentaActualizada = CuentaPorCobrar::query()->findOrFail($cuenta->id)->load('cuotas.notaDebitoVenta.reversion');
        app(LiquidacionFinancieraService::class)->anexarSaldoCuenta($cuentaActualizada);
        $cuotaAnulada = $cuentaActualizada->cuotas->firstWhere('nota_debito_venta_id', $nota->getKey());

        $this->assertSame($nota->getKey(), $reversion->nota_debito_venta_id);
        $this->assertSame('100.00', $cuentaActualizada->saldo_pendiente);
        $this->assertSame('0.00', $cuotaAnulada->saldo_pendiente);
        $this->assertSame('anulada', $cuotaAnulada->estado_saldo);
        $antiguedad = app(AntiguedadSaldosService::class)->generar($empresa, 'cobrar', '2026-12-31');
        $this->assertSame(1, $antiguedad['paginacion']['total']);
        $this->assertSame('100.00', $antiguedad['totales_por_moneda']['PEN']['total']);
        $this->assertDatabaseHas('notas_debito_venta', ['id' => $nota->getKey()]);
        $this->assertDatabaseHas('cuentas_por_cobrar_cuotas', ['nota_debito_venta_id' => $nota->getKey()]);
    }

    public function test_no_revierte_una_nota_con_aplicaciones_financieras_vigentes(): void
    {
        [$empresa, $usuario] = $this->prepararEmpresa();
        [$documento, $cuenta] = $this->prepararDocumentoYCuenta($empresa, $usuario);
        $servicio = app(NotaDebitoVentaService::class);
        $nota = $servicio->emitir($empresa, $usuario, $this->datos($documento->id, '25.00', 'NDV-TEST-APPLIED'));
        $cuota = $nota->cuota;
        $this->agregarCobroAplicado($empresa, $usuario, $cuenta->id, $cuota->id, '5.00');

        $this->expectException(ValidationException::class);
        $servicio->revertir($empresa, $usuario, $nota->getKey(), [
            'fecha' => '2026-12-24',
            'motivo' => 'Ajuste comercial incorrecto.',
            'clave_idempotencia' => 'NDV-TEST-APPLIED-REV',
        ]);
    }

    public function test_no_se_puede_emitir_una_nota_en_otra_empresa(): void
    {
        [$empresaA, $usuarioA] = $this->prepararEmpresa();
        [$empresaB, $usuarioB] = $this->prepararEmpresa();
        [$documentoB] = $this->prepararDocumentoYCuenta($empresaB, $usuarioB);

        $this->expectException(ModelNotFoundException::class);
        app(NotaDebitoVentaService::class)->emitir($empresaA, $usuarioA, $this->datos($documentoB->id, '10.00', 'NDV-TEST-AJENA'));
    }

    /** @return array{Empresa, User} */
    private function prepararEmpresa(): array
    {
        $empresa = Empresa::create([
            'razon_social' => 'Empresa NDV '.$this->documentoNumero,
            'numero_documento' => (string) $this->documentoNumero++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'legado', 'activo' => true]);

        return [$empresa, $usuario];
    }

    /** @return array{object, object} */
    private function prepararDocumentoYCuenta(Empresa $empresa, User $usuario, string $naturaleza = 'comercial_no_fiscal'): array
    {
        $tercero = $empresa->terceros()->create([
            'tipo_documento' => 'RUC',
            'numero_documento' => 'NDV-'.$this->documentoNumero++,
            'razon_social' => 'Cliente nota débito '.$this->documentoNumero,
            'es_cliente' => true,
            'activo' => true,
        ]);
        $serie = $empresa->seriesDocumentos()->create([
            'tipo_documento' => 'documento_financiero_venta',
            'codigo_serie' => 'FNDV',
            'ultimo_correlativo' => 1,
            'longitud_correlativo' => 6,
            'predeterminada' => true,
            'activo' => true,
        ]);

        DB::statement('PRAGMA defer_foreign_keys = ON');
        $documentoId = DB::table('documentos_financieros_venta')->insertGetId([
            'empresa_id' => $empresa->getKey(),
            'pedido_venta_id' => 987654,
            'tercero_id' => $tercero->getKey(),
            'serie_documento_id' => $serie->getKey(),
            'correlativo' => 1,
            'usuario_confirma_id' => $usuario->getKey(),
            'naturaleza' => $naturaleza,
            'numero' => 'FNDV-000001',
            'fecha' => '2026-12-01',
            'condicion_pago' => 'credito',
            'moneda' => 'PEN',
            'tipo_cambio' => '1.0000000000',
            'subtotal' => '100.00',
            'total_descuento' => '0.00',
            'base_imponible' => '100.00',
            'total_impuesto' => '0.00',
            'total' => '100.00',
            'idempotency_key' => 'fixture-doc-'.$this->documentoNumero,
            'solicitud_hash' => hash('sha256', 'fixture-'.$this->documentoNumero),
            'confirmado_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $cuentaId = DB::table('cuentas_por_cobrar')->insertGetId([
            'empresa_id' => $empresa->getKey(),
            'documento_financiero_venta_id' => $documentoId,
            'tercero_id' => $tercero->getKey(),
            'fecha_emision' => '2026-12-01',
            'moneda' => 'PEN',
            'tipo_cambio' => '1.0000000000',
            'importe_total' => '100.00',
            'importe_total_moneda_base' => '100.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('cuentas_por_cobrar_cuotas')->insert([
            'empresa_id' => $empresa->getKey(),
            'cuenta_por_cobrar_id' => $cuentaId,
            'numero' => 1,
            'fecha_vencimiento' => '2026-12-31',
            'porcentaje' => '100.0000',
            'importe' => '100.00',
            'importe_moneda_base' => '100.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [(object) ['id' => $documentoId], (object) ['id' => $cuentaId]];
    }

    private function agregarCobroAplicado(Empresa $empresa, User $usuario, int $cuentaId, int $cuotaId, string $importe): void
    {
        $cobroId = DB::table('cobros')->insertGetId([
            'empresa_id' => $empresa->getKey(),
            'cliente_id' => $empresa->terceros()->firstOrFail()->getKey(),
            'medio_pago_id' => 333,
            'usuario_registra_id' => $usuario->getKey(),
            'fecha' => '2026-12-24',
            'moneda' => 'PEN',
            'tipo_cambio' => '1.0000000000',
            'importe_total' => $importe,
            'importe_total_moneda_base' => $importe,
            'clave_idempotencia' => 'fixture-cobro-'.$cuotaId,
            'solicitud_hash' => hash('sha256', 'fixture-cobro-'.$cuotaId),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('cobro_aplicaciones')->insert([
            'empresa_id' => $empresa->getKey(),
            'cobro_id' => $cobroId,
            'cuenta_por_cobrar_id' => $cuentaId,
            'cuenta_por_cobrar_cuota_id' => $cuotaId,
            'importe_operacion' => $importe,
            'importe_cuenta' => $importe,
            'importe_moneda_base' => $importe,
            'diferencia_cambio' => '0.00',
            'clave_idempotencia' => 'fixture-cobro-aplicacion-'.$cuotaId,
            'solicitud_hash' => hash('sha256', 'fixture-cobro-aplicacion-'.$cuotaId),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function datos(int $documentoId, string $importe, string $clave): array
    {
        return [
            'documento_financiero_venta_id' => $documentoId,
            'fecha' => '2026-12-24',
            'motivo' => 'Cargo comercial adicional.',
            'importe' => $importe,
            'clave_idempotencia' => $clave,
        ];
    }
}
