<?php

namespace App\Services\FacturacionElectronica;

use App\Models\Empresa;

class CpeBetaSunatGuard
{
    public function habilitadaPara(Empresa $empresa): bool
    {
        $conexion = (string) config('database.default');
        $base = strtolower(trim((string) config("database.connections.{$conexion}.database", '')));
        $driver = strtolower((string) config("database.connections.{$conexion}.driver", ''));
        $permitidas = array_map('intval', (array) config('cpe_prueba.beta.empresas_permitidas', []));
        $ruc = trim((string) config('cpe_prueba.beta.ruc_emisor_prueba', ''));
        $baseEsPrueba = app()->environment('testing') && $driver === 'sqlite'
            || app()->environment('local') && preg_match('/(?:^|_)(?:demo|test|testing)(?:_|$)/', $base) === 1;

        return app()->environment(['local', 'testing'])
            && filter_var(config('cpe_prueba.beta.habilitada', false), FILTER_VALIDATE_BOOL)
            && $baseEsPrueba
            && in_array((int) $empresa->getKey(), $permitidas, true)
            && preg_match('/\A[0-9]{11}\z/', $ruc) === 1;
    }

    public function exigirHabilitadaPara(Empresa $empresa): string
    {
        abort_unless(
            $this->habilitadaPara($empresa),
            404,
            'La validación contra SUNAT Beta no está habilitada para esta empresa de prueba.',
        );

        return trim((string) config('cpe_prueba.beta.ruc_emisor_prueba'));
    }
}
