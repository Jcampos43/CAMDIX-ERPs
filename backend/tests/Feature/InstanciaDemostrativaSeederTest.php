<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\PlanSuscripcion;
use App\Models\User;
use Database\Seeders\InstanciaDemostrativaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InstanciaDemostrativaSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_instancia_demo_es_reproducible_y_tiene_escenarios_operativos_ficticios(): void
    {
        $anterior = getenv('CAMDIX_DEMO_ADMIN_PASSWORD');
        $anteriorPlataforma = getenv('CAMDIX_DEMO_PLATFORM_PASSWORD');
        putenv('CAMDIX_DEMO_ADMIN_PASSWORD=PruebaDemostrativaSegura-2026-UnaVez');
        putenv('CAMDIX_DEMO_PLATFORM_PASSWORD=PruebaPlataformaSegura-2026-UnaVez');

        try {
            $seeder = app(InstanciaDemostrativaSeeder::class);
            $seeder->run();
            $seeder->run();
        } finally {
            if ($anterior === false) {
                putenv('CAMDIX_DEMO_ADMIN_PASSWORD');
            } else {
                putenv('CAMDIX_DEMO_ADMIN_PASSWORD='.$anterior);
            }

            if ($anteriorPlataforma === false) {
                putenv('CAMDIX_DEMO_PLATFORM_PASSWORD');
            } else {
                putenv('CAMDIX_DEMO_PLATFORM_PASSWORD='.$anteriorPlataforma);
            }
        }

        $empresa = Empresa::query()->where('numero_documento', '99999999999')->firstOrFail();
        $administrador = User::query()->where('email', 'administrador@demo.camdix.test')->firstOrFail();

        $this->assertSame(8, User::query()->where('email', 'like', '%@demo.camdix.test')->count());
        $this->assertSame(8, EmpresaUsuario::query()->where('empresa_id', $empresa->getKey())->where('activo', true)->count());
        $this->assertSame(8, Role::query()->where('empresa_id', $empresa->getKey())->count());
        $this->assertDatabaseHas('administradores_plataforma', [
            'email' => 'plataforma@demo.camdix.test',
            'activo' => true,
        ]);
        $this->assertSame(1, $empresa->suscripciones()->count());
        $this->assertSame('activa', $empresa->suscripciones()->firstOrFail()->estado);
        $this->assertSame(20, $empresa->suscripciones()->firstOrFail()->limites['usuarios']);
        $this->assertSame(1, $empresa->cotizacionesVenta()->where('observacion', 'CAMDIX-DEMO|COTIZACION|001')->count());
        $this->assertSame(1, $empresa->ordenesCompra()->count());
        $this->assertSame(1, $empresa->cuentasPorPagar()->count());
        $this->assertSame(1, $empresa->cuentasPorCobrar()->count());
        $this->assertGreaterThan(0, $empresa->cobros()->count());
        $this->assertGreaterThan(0, $empresa->pagos()->count());
        $this->assertSame(1, $empresa->cajas()->count());
        $this->assertSame(1, $empresa->sesionesCaja()->count());
        $this->assertGreaterThan(0, $empresa->existenciasAlmacen()->count());

        $plan = PlanSuscripcion::query()->where('codigo', 'profesional')->firstOrFail();
        $this->assertContains('ventas', $plan->limites['modulos']);
        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresa->getKey(),
            'user_id' => $administrador->getKey(),
            'activo' => true,
        ]);
    }
}
