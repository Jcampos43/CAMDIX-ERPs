<?php

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\CierreInventario;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\User;
use App\Services\CierreInventarioService;
use App\Services\InventarioService;
use App\Services\PeriodoInventarioGuard;
use App\Services\ProvisionarAdministradorInicialService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class CierreInventarioServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 93000000000;

    public function test_cierre_guarda_snapshot_historico_y_no_modifica_el_kardex(): void
    {
        [$usuario, $empresa, $almacen, $producto] = $this->prepararEmpresaConArticulo('CIERRE-A');
        $operacion = app(InventarioService::class)->registrarSaldoInicial($empresa, $usuario, [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '10.0000',
            'costo_unitario' => '5.0000000000',
        ]);
        $movimiento = $operacion->movimientos()->firstOrFail();
        $fin = CarbonImmutable::now()->subDays(2)->toDateString();
        DB::table('movimientos_inventario')->where('id', $movimiento->id)->update([
            // 02:00 UTC del día siguiente sigue dentro del día local de Lima.
            'created_at' => CarbonImmutable::parse($fin, 'UTC')->addDay()->setTime(2, 0)->format('Y-m-d H:i:s'),
        ]);
        DB::table('operaciones_inventario')->where('id', $operacion->id)->update([
            'fecha_efectiva' => CarbonImmutable::parse($fin, 'UTC')->addDay()->setTime(2, 0)->format('Y-m-d H:i:s'),
        ]);

        $resultado = app(CierreInventarioService::class)->cerrar(
            $empresa,
            $usuario,
            CarbonImmutable::parse($fin)->subDays(2)->toDateString(),
            $fin,
        );

        $this->assertFalse($resultado['repetida']);
        $this->assertSame('cerrado', $resultado['cierre']->estado);
        $this->assertDatabaseHas('cierres_inventario_detalles', [
            'cierre_id' => $resultado['cierre']->id,
            'empresa_id' => $empresa->id,
            'version' => 1,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '10.0000',
            'costo_promedio' => '5.0000000000',
            'costo_total' => '50.0000000000',
        ]);
        $this->assertDatabaseCount('movimientos_inventario', 1);
        $this->assertDatabaseCount('operaciones_inventario', 1);
        $this->assertSame(64, strlen($resultado['cierre']->snapshot_sha256));
    }

    public function test_cierre_repetido_es_idempotente_y_reapertura_conserva_versiones(): void
    {
        [$usuario, $empresa, $almacen, $producto] = $this->prepararEmpresaConArticulo('CIERRE-B');
        $operacion = app(InventarioService::class)->registrarSaldoInicial($empresa, $usuario, [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '2.0000',
            'costo_unitario' => '4.0000000000',
        ]);
        [$inicio, $fin] = $this->periodoFinalizado($empresa);
        DB::table('movimientos_inventario')->where('id', $operacion->movimientos()->firstOrFail()->id)->update([
            'created_at' => $fin.' 12:00:00',
        ]);
        DB::table('operaciones_inventario')->where('id', $operacion->id)->update([
            'fecha_efectiva' => $fin.' 12:00:00',
        ]);
        $servicio = app(CierreInventarioService::class);

        $primero = $servicio->cerrar($empresa, $usuario, $inicio, $fin);
        $repetido = $servicio->cerrar($empresa, $usuario, $inicio, $fin);
        $this->assertFalse($primero['repetida']);
        $this->assertTrue($repetido['repetida']);
        $this->assertSame($primero['cierre']->id, $repetido['cierre']->id);

        $reabierto = $servicio->reabrir($empresa, $usuario, $primero['cierre']->id, 'Corrección de conteo físico aprobada.');
        $this->assertSame('reabierto', $reabierto->estado);
        $segundo = $servicio->cerrar($empresa, $usuario, $inicio, $fin);

        $this->assertFalse($segundo['repetida']);
        $this->assertSame(2, $segundo['cierre']->version);
        $this->assertDatabaseCount('cierres_inventario_detalles', 2);
        $this->assertDatabaseCount('cierres_inventario_eventos', 3);
        $this->assertSame(['cerrado', 'reabierto', 'cerrado'], $segundo['cierre']->eventos->pluck('evento')->all());
    }

    public function test_cierre_y_reapertura_no_cruzan_empresas_y_exigen_membresia_activa(): void
    {
        [$usuarioA, $empresaA] = $this->prepararEmpresa('CIERRE-C');
        [$usuarioB, $empresaB] = $this->prepararEmpresa('CIERRE-D');
        [$inicio, $fin] = $this->periodoFinalizado($empresaB);
        $cierreB = app(CierreInventarioService::class)->cerrar($empresaB, $usuarioB, $inicio, $fin)['cierre'];

        try {
            app(CierreInventarioService::class)->reabrir($empresaA, $usuarioA, $cierreB->id, 'Intento de reapertura ajena.');
            $this->fail('No debe encontrarse un cierre de otra empresa.');
        } catch (NotFoundHttpException) {
            $this->assertDatabaseHas('cierres_inventario', [
                'id' => $cierreB->id,
                'empresa_id' => $empresaB->id,
                'estado' => 'cerrado',
            ]);
        }

        $usuarioSinMembresia = User::factory()->create();
        $empresaA->usuarios()->attach($usuarioSinMembresia->id, ['rol' => 'usuario', 'activo' => false]);
        $this->expectException(HttpException::class);
        app(CierreInventarioService::class)->cerrar($empresaA, $usuarioSinMembresia, $inicio, $fin);
    }

    public function test_rechaza_cerrar_un_periodo_que_aun_no_termina(): void
    {
        [$usuario, $empresa] = $this->prepararEmpresa('CIERRE-E');

        $this->expectException(ValidationException::class);
        app(CierreInventarioService::class)->cerrar(
            $empresa,
            $usuario,
            CarbonImmutable::now()->subDay()->toDateString(),
            CarbonImmutable::now()->toDateString(),
        );
    }

    public function test_bloquea_movimiento_en_periodo_cerrado_y_reapertura_lo_habilita(): void
    {
        [$usuario, $empresa, $almacen, $producto] = $this->prepararEmpresaConArticulo('CIERRE-F');
        $zona = $empresa->zona_horaria ?: config('app.timezone', 'UTC');
        $ahora = CarbonImmutable::parse('2026-12-20 12:00:00', $zona);
        CarbonImmutable::setTestNow($ahora);

        try {
            $hoy = CarbonImmutable::now($zona)->toDateString();
            $cierre = CierreInventario::query()->create([
                'empresa_id' => $empresa->id,
                'periodo_inicio' => $hoy,
                'periodo_fin' => $hoy,
                'version' => 1,
                'estado' => 'cerrado',
                'cerrado_at' => $ahora,
                'snapshot_sha256' => hash('sha256', 'snapshot ficticio'),
            ]);

            try {
                app(InventarioService::class)->registrarEntrada($empresa, $usuario, [
                    'almacen_id' => $almacen->id,
                    'producto_id' => $producto->id,
                    'cantidad' => '1',
                    'costo_unitario' => '2',
                ]);
                $this->fail('El periodo cerrado debe impedir el movimiento y revertir la transacción.');
            } catch (HttpException $exception) {
                $this->assertSame(409, $exception->getStatusCode());
            }

            $this->assertDatabaseCount('movimientos_inventario', 0);
            $this->assertDatabaseCount('operaciones_inventario', 0);
            $this->assertDatabaseCount('existencias_almacen', 0);

            app(CierreInventarioService::class)->reabrir($empresa, $usuario, $cierre->id, 'Reapertura autorizada para corregir inventario.');
            app(InventarioService::class)->registrarEntrada($empresa, $usuario, [
                'almacen_id' => $almacen->id,
                'producto_id' => $producto->id,
                'cantidad' => '1',
                'costo_unitario' => '2',
            ]);

            $this->assertDatabaseCount('movimientos_inventario', 1);
            $this->assertDatabaseHas('cierres_inventario_eventos', [
                'cierre_id' => $cierre->id,
                'evento' => 'reabierto',
                'motivo' => 'Reapertura autorizada para corregir inventario.',
            ]);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_guard_rechaza_fecha_efectiva_retroactiva_dentro_de_periodo_cerrado(): void
    {
        [$usuario, $empresa] = $this->prepararEmpresa('CIERRE-G');
        [$inicio, $fin] = $this->periodoFinalizado($empresa, 3, 4);
        $cierre = app(CierreInventarioService::class)->cerrar($empresa, $usuario, $inicio, $fin)['cierre'];

        try {
            app(PeriodoInventarioGuard::class)->exigirPeriodoAbierto($empresa, CarbonImmutable::parse($fin)->subDays(1));
            $this->fail('Una fecha efectiva dentro del periodo cerrado debe rechazarse.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        app(CierreInventarioService::class)->reabrir($empresa, $usuario, $cierre->id, 'Reapertura trazable de prueba unitaria.');
        app(PeriodoInventarioGuard::class)->exigirPeriodoAbierto($empresa, CarbonImmutable::parse($fin)->subDays(1));
        $this->assertDatabaseHas('cierres_inventario', ['id' => $cierre->id, 'estado' => 'reabierto']);
    }

    /** @return array{User, Empresa, Almacen, Producto} */
    private function prepararEmpresaConArticulo(string $sufijo): array
    {
        [$usuario, $empresa] = $this->prepararEmpresa($sufijo);
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND', 'descripcion' => 'Unidad', 'simbolo' => 'und', 'activo' => true,
        ]);
        $almacen = $empresa->almacenes()->create([
            'codigo' => $sufijo, 'nombre' => 'Almacén '.$sufijo, 'activo' => true,
        ]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => 'P-'.$sufijo,
            'nombre' => 'Producto '.$sufijo,
            'tipo' => 'producto',
            'precio_venta' => '1.00',
            'controla_existencias' => true,
            'activo' => true,
        ]);

        return [$usuario, $empresa, $almacen, $producto];
    }

    /** @return array{User, Empresa} */
    private function prepararEmpresa(string $sufijo): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa '.$sufijo,
            'numero_documento' => (string) $this->documento++,
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);

        return [$usuario, $empresa];
    }

    /** @return array{string, string} */
    private function periodoFinalizado(Empresa $empresa, int $diasHastaElFin = 1, int $diasDeDuracion = 0): array
    {
        $zonaPersistida = Empresa::query()->whereKey($empresa->getKey())->value('zona_horaria');
        $zona = $zonaPersistida ?: $empresa->zona_horaria ?: config('app.timezone', 'UTC');
        $fin = CarbonImmutable::now($zona)->subDays($diasHastaElFin)->toDateString();
        $inicio = CarbonImmutable::parse($fin, $zona)->subDays($diasDeDuracion)->startOfMonth()->toDateString();

        return [$inicio, $fin];
    }
}
