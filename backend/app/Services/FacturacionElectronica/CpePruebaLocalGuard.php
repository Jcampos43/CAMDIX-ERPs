<?php

namespace App\Services\FacturacionElectronica;

use App\Models\Empresa;

class CpePruebaLocalGuard
{
    public function exigirHabilitado(): void
    {
        $flagExplicito = filter_var(config('cpe_prueba.habilitada', false), FILTER_VALIDATE_BOOL);
        $conexion = (string) config('database.default');
        $base = strtolower(trim((string) config("database.connections.{$conexion}.database", '')));

        abort_unless(
            app()->environment(['local', 'testing']) && $flagExplicito && $base !== 'camdix_erp',
            404,
            'La simulación CPE está deshabilitada en este entorno o base de datos.',
        );
    }

    public function exigirEmpresaPermitida(Empresa $empresa): void
    {
        abort_unless(
            $this->habilitadaPara($empresa),
            404,
            'La simulación CPE no está habilitada para esta empresa.',
        );
    }

    public function habilitadaPara(Empresa $empresa): bool
    {
        $flagExplicito = filter_var(config('cpe_prueba.habilitada', false), FILTER_VALIDATE_BOOL);
        $conexion = (string) config('database.default');
        $base = strtolower(trim((string) config("database.connections.{$conexion}.database", '')));
        $permitidas = array_map('intval', (array) config('cpe_prueba.empresas_permitidas', []));

        return app()->environment(['local', 'testing'])
            && $flagExplicito
            && $base !== 'camdix_erp'
            && in_array((int) $empresa->getKey(), $permitidas, true);
    }
}
