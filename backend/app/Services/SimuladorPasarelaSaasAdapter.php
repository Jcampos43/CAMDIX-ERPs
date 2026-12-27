<?php

namespace App\Services;

use App\Contracts\PasarelaSaasPruebaAdapter;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Adapter deterministic and local-only: it performs no network or payment operations. */
class SimuladorPasarelaSaasAdapter implements PasarelaSaasPruebaAdapter
{
    public function serializar(array $mensaje): string
    {
        return json_encode($mensaje, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function firmar(string $contenido): string
    {
        return hash_hmac('sha256', $contenido, $this->clave());
    }

    public function verificar(string $contenido, string $firma): bool
    {
        return preg_match('/^[a-f0-9]{64}$/i', $firma) === 1
            && hash_equals($this->firmar($contenido), strtolower($firma));
    }

    private function clave(): string
    {
        $clave = (string) config('saas_simulador.clave_firma', '');

        if (strlen($clave) < 32) {
            throw new HttpException(503, 'El simulador SaaS local no tiene una clave de firma de prueba configurada.');
        }

        return $clave;
    }
}
