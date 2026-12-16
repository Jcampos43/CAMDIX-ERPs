<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Support\CatalogoPermisos;
use App\Support\PermisosRoles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;

class PermisoController extends Controller
{
    /** Permisos efectivos del usuario en la empresa validada para construir la navegación. */
    public function efectivos(Request $request): JsonResponse
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        $permisos = $request->user()->getAllPermissions()
            ->pluck('name')
            ->reject(fn (string $nombre): bool => PermisosRoles::esPermisoDePlataforma($nombre))
            ->unique()
            ->sort()
            ->values();

        return response()->json([
            'empresa_id' => $empresa->getKey(),
            'permisos' => $permisos,
        ]);
    }

    /** Consultar el catálogo global de permisos del guard web. */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('permisos.ver');

        $descripciones = CatalogoPermisos::permisos();
        $permisos = Permission::query()
            ->where('guard_name', 'web')
            ->where('name', 'not like', PermisosRoles::PREFIJO_PERMISOS_PLATAFORMA.'%')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->each(fn (Permission $permiso): Permission => $permiso->setAttribute(
                'descripcion',
                $descripciones[$permiso->name]['descripcion'] ?? null,
            ));

        return response()->json(['permisos' => $permisos]);
    }
}
