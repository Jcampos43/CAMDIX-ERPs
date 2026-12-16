<?php

namespace Tests\Feature;

use Tests\TestCase;

class CorsApiTest extends TestCase
{
    public function test_preflight_permite_origen_configurado_y_cabeceras_bearer(): void
    {
        $this->app['config']->set('cors.allowed_origins', ['https://erp.example.test']);

        $this->options('/api/empresa-activa', [], [
            'Origin' => 'https://erp.example.test',
            'Access-Control-Request-Method' => 'PUT',
            'Access-Control-Request-Headers' => 'authorization, content-type, x-empresa-id',
        ])->assertStatus(204)
            ->assertHeader('Access-Control-Allow-Origin', 'https://erp.example.test')
            ->assertHeader('Access-Control-Allow-Methods', 'GET, HEAD, POST, PUT, PATCH, DELETE, OPTIONS')
            ->assertHeader('Access-Control-Allow-Headers', 'Accept, Authorization, Content-Type, Origin');

        $this->assertFalse($this->app['config']->get('cors.supports_credentials'));
    }

    public function test_preflight_rechaza_origen_no_configurado_y_no_permite_cambiar_empresa_por_cabecera(): void
    {
        $this->app['config']->set('cors.allowed_origins', [
            'https://erp.example.test',
            'https://admin.example.test',
        ]);

        $respuesta = $this->options('/api/empresa-activa', [], [
            'Origin' => 'https://atacante.example.test',
            'Access-Control-Request-Method' => 'PUT',
            'Access-Control-Request-Headers' => 'authorization, content-type, x-empresa-id',
        ])->assertStatus(204)
            ->assertHeaderMissing('Access-Control-Allow-Origin')
            ->assertHeaderMissing('Access-Control-Allow-Headers');

        $this->assertStringNotContainsString(
            'x-empresa-id',
            strtolower((string) $respuesta->baseResponse->headers->get('Access-Control-Allow-Headers')),
        );
    }

    public function test_solicitud_real_expone_cors_solo_al_origen_permitido(): void
    {
        $this->app['config']->set('cors.allowed_origins', [
            'https://erp.example.test',
            'https://admin.example.test',
        ]);

        $this->getJson('/api/empresa-activa', ['Origin' => 'https://erp.example.test'])
            ->assertUnauthorized()
            ->assertHeader('Access-Control-Allow-Origin', 'https://erp.example.test');

        $this->getJson('/api/empresa-activa', ['Origin' => 'https://atacante.example.test'])
            ->assertUnauthorized()
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
