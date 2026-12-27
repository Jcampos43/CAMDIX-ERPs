<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class HealthReadinessTest extends TestCase
{
    public function test_ready_responde_true_cuando_las_dependencias_locales_estan_disponibles(): void
    {
        $raiz = $this->crearRaizLocalTemporal();
        config(['filesystems.disks.local.root' => $raiz]);

        try {
            $this->getJson('/ready')
                ->assertOk()
                ->assertExactJson(['ready' => true]);

            $this->get('/up')->assertOk();
        } finally {
            @rmdir($raiz);
        }
    }

    public function test_ready_responde_un_estado_generico_si_la_base_de_datos_no_esta_disponible(): void
    {
        $raiz = $this->prepararDependenciasNoRelacionadas();
        config([
            'database.default' => 'readiness_invalida',
            'database.connections.readiness_invalida' => ['driver' => 'driver_no_configurado'],
        ]);

        try {
            $this->getJson('/ready')
                ->assertStatus(503)
                ->assertExactJson(['ready' => false])
                ->assertDontSee('driver_no_configurado');
        } finally {
            @rmdir($raiz);
        }
    }

    public function test_ready_responde_un_estado_generico_si_el_store_de_cache_falla(): void
    {
        $raiz = $this->prepararDependenciasNoRelacionadas();
        Cache::shouldReceive('store')->once()->andThrow(new RuntimeException('detalle interno de prueba'));

        try {
            $this->getJson('/ready')
                ->assertStatus(503)
                ->assertExactJson(['ready' => false])
                ->assertDontSee('detalle interno de prueba');
        } finally {
            @rmdir($raiz);
        }
    }

    public function test_ready_responde_un_estado_generico_si_falta_la_tabla_de_jobs_configurada(): void
    {
        $raiz = $this->prepararDependenciasNoRelacionadas();
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs_readiness_ausente',
        ]);
        Schema::connection('sqlite')->dropIfExists('jobs_readiness_ausente');

        try {
            $this->getJson('/ready')
                ->assertStatus(503)
                ->assertExactJson(['ready' => false])
                ->assertDontSee('jobs_readiness_ausente');
        } finally {
            @rmdir($raiz);
        }
    }

    public function test_ready_verifica_la_tabla_de_jobs_sin_consumir_registros(): void
    {
        $raiz = $this->prepararDependenciasNoRelacionadas();
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs_readiness_presente',
        ]);
        Schema::connection('sqlite')->create('jobs_readiness_presente', function ($tabla): void {
            $tabla->increments('id');
        });
        DB::connection('sqlite')->table('jobs_readiness_presente')->insert(['id' => 1]);

        try {
            $this->getJson('/ready')
                ->assertOk()
                ->assertExactJson(['ready' => true]);

            $this->assertSame(1, DB::connection('sqlite')->table('jobs_readiness_presente')->count());
        } finally {
            Schema::connection('sqlite')->dropIfExists('jobs_readiness_presente');
            @rmdir($raiz);
        }
    }

    public function test_ready_responde_un_estado_generico_si_storage_local_no_esta_disponible(): void
    {
        config(['filesystems.disks.local.root' => sys_get_temp_dir().DIRECTORY_SEPARATOR.'camdix-ready-ausente-'.bin2hex(random_bytes(8))]);

        $this->getJson('/ready')
            ->assertStatus(503)
            ->assertExactJson(['ready' => false]);
    }

    private function prepararDependenciasNoRelacionadas(): string
    {
        $raiz = $this->crearRaizLocalTemporal();
        config([
            'filesystems.disks.local.root' => $raiz,
            'cache.default' => 'array',
            'queue.default' => 'sync',
        ]);

        return $raiz;
    }

    private function crearRaizLocalTemporal(): string
    {
        $raiz = sys_get_temp_dir().DIRECTORY_SEPARATOR.'camdix-ready-'.bin2hex(random_bytes(8));
        mkdir($raiz, 0700, true);

        return $raiz;
    }
}
