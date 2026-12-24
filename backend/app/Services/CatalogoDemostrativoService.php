<?php

namespace App\Services;

use App\Models\Almacen;
use App\Models\CategoriaProducto;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\Tercero;
use App\Models\UnidadMedida;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

class CatalogoDemostrativoService
{
    private const CODIGOS_PRODUCTO = ['DEMO-PROD-001', 'DEMO-SERV-001', 'DEMO-PROD-FISICO-001'];

    public function validarEntornoAislado(): void
    {
        $nombreConexion = (string) config('database.default');
        $configuracionConexion = (array) config('database.connections.'.$nombreConexion, []);
        $driver = (string) ($configuracionConexion['driver'] ?? '');
        $base = (string) ($configuracionConexion['database'] ?? '');

        $pruebasEnMemoria = app()->environment('testing')
            && $driver === 'sqlite'
            && $base === ':memory:';
        $demoLocalAislada = app()->environment('local')
            && in_array($driver, ['mysql', 'mariadb'], true)
            && str_starts_with($base, 'camdix_erp_demo_');

        if (! $pruebasEnMemoria && ! $demoLocalAislada) {
            throw new LogicException('Los datos demostrativos solo se permiten en SQLite de pruebas o en una base MariaDB local camdix_erp_demo_* aislada.');
        }
    }

    /**
     * Crea un catálogo demostrativo, sin usuarios, existencias ni documentos financieros.
     * Nunca actualiza registros existentes con los códigos reservados DEMO-*.
     *
     * @return array{creados: list<string>, existentes: list<string>}
     */
    public function sembrar(Empresa $empresa): array
    {
        $this->validarEntornoAislado();

        return DB::transaction(function () use ($empresa): array {
            $empresaBloqueada = Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $empresaBloqueada->activo) {
                throw new LogicException('No se generan datos demostrativos para una empresa inactiva.');
            }

            $this->validarCodigosNoArchivados($empresaBloqueada);

            $creados = [];
            $existentes = [];

            $categoriaProductos = $this->registrar('categoría de productos', fn (): CategoriaProducto => $empresaBloqueada->categoriasProductos()->firstOrCreate(
                ['codigo' => 'DEMO-MERC'],
                ['nombre' => 'Mercadería demostrativa', 'descripcion' => 'Categoría de ejemplo para pruebas de navegación.', 'activo' => true],
            ), $creados, $existentes);
            $categoriaServicios = $this->registrar('categoría de servicios', fn (): CategoriaProducto => $empresaBloqueada->categoriasProductos()->firstOrCreate(
                ['codigo' => 'DEMO-SERV'],
                ['nombre' => 'Servicios demostrativos', 'descripcion' => 'Categoría de ejemplo para servicios.', 'activo' => true],
            ), $creados, $existentes);
            $unidad = $this->registrar('unidad de medida', fn (): UnidadMedida => $empresaBloqueada->unidadesMedida()->firstOrCreate(
                ['codigo' => 'DEMO-UNID'],
                ['codigo_sunat' => null, 'descripcion' => 'Unidad demostrativa', 'simbolo' => 'unid', 'activo' => true],
            ), $creados, $existentes);

            $this->registrar('cliente demostrativo', fn (): Tercero => $empresaBloqueada->terceros()->firstOrCreate(
                ['razon_social' => 'Cliente demostrativo CAMDIX'],
                ['es_cliente' => true, 'es_proveedor' => false, 'activo' => true],
            ), $creados, $existentes);
            $this->registrar('proveedor demostrativo', fn (): Tercero => $empresaBloqueada->terceros()->firstOrCreate(
                ['razon_social' => 'Proveedor demostrativo CAMDIX'],
                ['es_cliente' => false, 'es_proveedor' => true, 'activo' => true],
            ), $creados, $existentes);

            $this->registrar('producto demostrativo', fn (): Producto => $empresaBloqueada->productos()->firstOrCreate(
                ['codigo' => self::CODIGOS_PRODUCTO[0]],
                [
                    'categoria_id' => $categoriaProductos->getKey(),
                    'unidad_medida_id' => $unidad->getKey(),
                    'nombre' => 'Producto de demostración',
                    'descripcion' => 'Artículo de catálogo sin stock inicial.',
                    'tipo' => 'producto',
                    'precio_venta' => '25.00',
                    'precio_compra_referencial' => '15.00',
                    'controla_existencias' => true,
                    'activo' => true,
                ],
            ), $creados, $existentes);
            $this->registrar('servicio demostrativo', fn (): Producto => $empresaBloqueada->productos()->firstOrCreate(
                ['codigo' => self::CODIGOS_PRODUCTO[1]],
                [
                    'categoria_id' => $categoriaServicios->getKey(),
                    'unidad_medida_id' => $unidad->getKey(),
                    'nombre' => 'Servicio de demostración',
                    'descripcion' => 'Servicio de ejemplo sin control de existencias.',
                    'tipo' => 'servicio',
                    'precio_venta' => '80.00',
                    'precio_compra_referencial' => null,
                    'controla_existencias' => false,
                    'activo' => true,
                ],
            ), $creados, $existentes);
            $productoFisico = $this->registrar('producto con mediciones físicas demostrativas', fn (): Producto => $empresaBloqueada->productos()->firstOrCreate(
                ['codigo' => self::CODIGOS_PRODUCTO[2]],
                [
                    'categoria_id' => $categoriaProductos->getKey(),
                    'unidad_medida_id' => $unidad->getKey(),
                    'nombre' => 'Repuesto demostrativo con dimensiones',
                    'descripcion' => 'Producto ficticio para ensayar distribuciones preliminares por peso y volumen.',
                    'tipo' => 'producto',
                    'precio_venta' => '40.00',
                    'precio_compra_referencial' => '24.00',
                    'peso_unitario_kg' => '2.500000',
                    'volumen_unitario_m3' => '0.012000',
                    'controla_existencias' => true,
                    'activo' => true,
                ],
            ), $creados, $existentes);
            if ($productoFisico->tipo !== 'producto'
                || ! $productoFisico->activo
                || ! $productoFisico->controla_existencias
                || (int) $productoFisico->categoria_id !== (int) $categoriaProductos->getKey()
                || (int) $productoFisico->unidad_medida_id !== (int) $unidad->getKey()
                || $productoFisico->peso_unitario_kg === null
                || ! BigDecimal::of((string) $productoFisico->peso_unitario_kg)->isEqualTo('2.500000')
                || $productoFisico->volumen_unitario_m3 === null
                || ! BigDecimal::of((string) $productoFisico->volumen_unitario_m3)->isEqualTo('0.012000')) {
                throw new LogicException('El producto físico demostrativo reservado no coincide con sus medidas; no se modificó automáticamente.');
            }
            $this->registrar('almacén demostrativo', fn (): Almacen => $empresaBloqueada->almacenes()->firstOrCreate(
                ['codigo' => 'DEMO-ALM-001'],
                ['nombre' => 'Almacén demostrativo', 'direccion' => null, 'activo' => true],
            ), $creados, $existentes);

            return compact('creados', 'existentes');
        }, 3);
    }

    /** @param list<string> $creados @param list<string> $existentes */
    private function registrar(string $etiqueta, callable $resolver, array &$creados, array &$existentes): Model
    {
        $modelo = $resolver();

        if ($modelo->wasRecentlyCreated) {
            $creados[] = $etiqueta;
        } else {
            $existentes[] = $etiqueta;
        }

        return $modelo;
    }

    private function validarCodigosNoArchivados(Empresa $empresa): void
    {
        $productoArchivado = $empresa->productos()
            ->withTrashed()
            ->whereIn('codigo', self::CODIGOS_PRODUCTO)
            ->whereNotNull('deleted_at')
            ->exists();
        $almacenArchivado = $empresa->almacenes()
            ->withTrashed()
            ->where('codigo', 'DEMO-ALM-001')
            ->whereNotNull('deleted_at')
            ->exists();

        if ($productoArchivado || $almacenArchivado) {
            throw new LogicException('Un código demostrativo ya está reservado por un registro archivado; no se restaura ni se modifica automáticamente.');
        }

        foreach (['Cliente demostrativo CAMDIX', 'Proveedor demostrativo CAMDIX'] as $nombre) {
            $terceroArchivado = $empresa->terceros()
                ->withTrashed()
                ->where('razon_social', $nombre)
                ->whereNotNull('deleted_at')
                ->exists();

            if ($terceroArchivado) {
                throw new LogicException('Un tercero demostrativo ya está archivado; no se restaura ni se duplica automáticamente.');
            }
        }
    }
}
