<?php

namespace Tests\Feature;

use Tests\TestCase;

class CabecerasSeguridadTest extends TestCase
{
    public function test_respuestas_web_y_api_incluyen_cabeceras_http_de_seguridad(): void
    {
        $cabeceras = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ];

        $respuestaWeb = $this->get('/');
        $respuestaWeb->assertOk();

        foreach ($cabeceras as $nombre => $valor) {
            $respuestaWeb->assertHeader($nombre, $valor);
        }
        $this->assertStringContainsString('no-store', (string) $respuestaWeb->baseResponse->headers->get('Cache-Control'));

        $respuestaApi = $this->getJson('/api/auth/me');
        $respuestaApi->assertUnauthorized();

        foreach ($cabeceras as $nombre => $valor) {
            $respuestaApi->assertHeader($nombre, $valor);
        }
        $this->assertStringContainsString('no-store', (string) $respuestaApi->baseResponse->headers->get('Cache-Control'));

        $this->app['config']->set('cors.allowed_origins', ['https://erp.example.test']);

        $respuestaPreflight = $this->options('/api/empresa-activa', [], [
            'Origin' => 'https://erp.example.test',
            'Access-Control-Request-Method' => 'PUT',
            'Access-Control-Request-Headers' => 'authorization, content-type',
        ])->assertStatus(204)
            ->assertHeader('Access-Control-Allow-Origin', 'https://erp.example.test');

        foreach ($cabeceras as $nombre => $valor) {
            $respuestaPreflight->assertHeader($nombre, $valor);
        }
        $this->assertStringContainsString('no-store', (string) $respuestaPreflight->baseResponse->headers->get('Cache-Control'));
    }
}
