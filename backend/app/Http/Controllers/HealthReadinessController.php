<?php

namespace App\Http\Controllers;

use Illuminate\Database\DatabaseManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Throwable;

class HealthReadinessController
{
    public function __invoke(DatabaseManager $database): JsonResponse
    {
        $ready = $this->databaseDisponible($database)
            && $this->cacheDisponible()
            && $this->almacenLocalDisponible()
            && $this->colaDisponible($database);

        return response()->json(['ready' => $ready], $ready ? 200 : 503);
    }

    private function databaseDisponible(DatabaseManager $database): bool
    {
        try {
            $database->connection()->select('SELECT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function cacheDisponible(): bool
    {
        try {
            Cache::store()->get('camdix:readiness:probe');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function almacenLocalDisponible(): bool
    {
        $disco = config('filesystems.disks.local');
        $raiz = is_array($disco) ? ($disco['root'] ?? null) : null;

        return is_array($disco)
            && ($disco['driver'] ?? null) === 'local'
            && is_string($raiz)
            && $raiz !== ''
            && is_dir($raiz)
            && is_readable($raiz)
            && is_writable($raiz);
    }

    private function colaDisponible(DatabaseManager $database): bool
    {
        if (config('queue.default') !== 'database') {
            return true;
        }

        $configuracion = config('queue.connections.database');
        if (! is_array($configuracion) || ! is_string($configuracion['table'] ?? null)) {
            return false;
        }

        try {
            $conexion = $database->connection($configuracion['connection'] ?? null);

            return $conexion->getSchemaBuilder()->hasTable($configuracion['table']);
        } catch (Throwable) {
            return false;
        }
    }
}
