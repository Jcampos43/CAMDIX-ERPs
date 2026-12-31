<?php

namespace App\Services;

use App\Models\Empresa;
use Illuminate\Support\Facades\DB;

class CatalogoCategoriasInicialesService
{
    private const CLAVE_VERSION = 'catalogo_categorias_iniciales_version';

    private const VERSION = 1;

    /** @var list<array{codigo: string, nombre: string, descripcion: string}> */
    private const CATEGORIAS = [
        [
            'codigo' => 'CAT-MERCADERIA',
            'nombre' => 'Mercadería',
            'descripcion' => 'Productos adquiridos para su comercialización.',
        ],
        [
            'codigo' => 'CAT-MATERIAS-PRIMAS',
            'nombre' => 'Materias primas',
            'descripcion' => 'Materiales principales utilizados en la fabricación.',
        ],
        [
            'codigo' => 'CAT-INSUMOS',
            'nombre' => 'Insumos',
            'descripcion' => 'Materiales auxiliares y suministros de operación.',
        ],
        [
            'codigo' => 'CAT-PRODUCTOS-TERMINADOS',
            'nombre' => 'Productos terminados',
            'descripcion' => 'Productos elaborados listos para su comercialización.',
        ],
        [
            'codigo' => 'CAT-SERVICIOS',
            'nombre' => 'Servicios',
            'descripcion' => 'Servicios ofrecidos por la empresa.',
        ],
    ];

    /**
     * Crea una sola vez categorías generales y editables para la empresa.
     * Mantiene intactas las categorías existentes y registra una marca de
     * versión para no volver a crear una categoría inicial que el usuario
     * haya decidido eliminar.
     */
    public function asegurarParaEmpresa(Empresa $empresa): int
    {
        return DB::transaction(function () use ($empresa): int {
            $empresaBloqueada = Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $marca = $empresaBloqueada->configuraciones()
                ->where('clave', self::CLAVE_VERSION)
                ->lockForUpdate()
                ->first();

            if ($marca !== null && (int) $marca->valor >= self::VERSION) {
                return 0;
            }

            $creadas = 0;

            foreach (self::CATEGORIAS as $datos) {
                $categoria = $empresaBloqueada->categoriasProductos()
                    ->firstOrCreate(
                        ['codigo' => $datos['codigo']],
                        [
                            'nombre' => $datos['nombre'],
                            'descripcion' => $datos['descripcion'],
                            'activo' => true,
                        ],
                    );

                if ($categoria->wasRecentlyCreated) {
                    $creadas++;
                }
            }

            $empresaBloqueada->configuraciones()->updateOrCreate(
                ['clave' => self::CLAVE_VERSION],
                ['valor' => (string) self::VERSION, 'tipo' => 'texto'],
            );

            return $creadas;
        }, 3);
    }

    /** @return list<array{codigo: string, nombre: string, descripcion: string}> */
    public function catalogoInicial(): array
    {
        return self::CATEGORIAS;
    }
}
