<?php

namespace App\Services;

use App\Models\Empresa;
use Illuminate\Support\Facades\DB;

class CatalogoUnidadesSunatService
{
    /**
     * Snapshot del Catálogo 03 de SUNAT (unidad comercial), consultado desde
     * la página oficial de catálogos y contrastado con su tabla publicada.
     * El código SUNAT también se usa como abreviatura visible porque el
     * catálogo no define una columna de símbolo independiente.
     *
     * @var array<string, string>
     */
    private const CATALOGO = [
        '4A' => 'BOBINAS',
        'BJ' => 'BALDE',
        'BLL' => 'BARRILES',
        'BG' => 'BOLSA',
        'BO' => 'BOTELLAS',
        'BX' => 'CAJA',
        'CT' => 'CARTONES',
        'CMK' => 'CENTIMETRO CUADRADO',
        'CMQ' => 'CENTIMETRO CUBICO',
        'CMT' => 'CENTIMETRO LINEAL',
        'CEN' => 'CIENTO DE UNIDADES',
        'CY' => 'CILINDRO',
        'CJ' => 'CONOS',
        'DZN' => 'DOCENA',
        'DZP' => 'DOCENA POR 10**6',
        'BE' => 'FARDO',
        'GLI' => 'GALON INGLES (4,545956L)',
        'GRM' => 'GRAMO',
        'GRO' => 'GRUESA',
        'HLT' => 'HECTOLITRO',
        'LEF' => 'HOJA',
        'SET' => 'JUEGO',
        'KGM' => 'KILOGRAMO',
        'KTM' => 'KILOMETRO',
        'KWH' => 'KILOVATIO HORA',
        'KT' => 'KIT',
        'CA' => 'LATAS',
        'LBR' => 'LIBRAS',
        'LTR' => 'LITRO',
        'MWH' => 'MEGAWATT HORA',
        'MTR' => 'METRO',
        'MTK' => 'METRO CUADRADO',
        'MTQ' => 'METRO CUBICO',
        'MGM' => 'MILIGRAMOS',
        'MLT' => 'MILILITRO',
        'MMT' => 'MILIMETRO',
        'MMK' => 'MILIMETRO CUADRADO',
        'MMQ' => 'MILIMETRO CUBICO',
        'MLL' => 'MILLARES',
        'UM' => 'MILLON DE UNIDADES',
        'ONZ' => 'ONZAS',
        'PF' => 'PALETAS',
        'PK' => 'PAQUETE',
        'PR' => 'PAR',
        'POT' => 'PIES',
        'PTK' => 'PIES CUADRADOS',
        'PTQ' => 'PIES CUBICOS',
        'C62' => 'PIEZAS',
        'PG' => 'PLACAS',
        'ST' => 'PLIEGO',
        'INH' => 'PULGADAS',
        'RM' => 'RESMA',
        'DR' => 'TAMBOR',
        'STN' => 'TONELADA CORTA',
        'LTN' => 'TONELADA LARGA',
        'TNE' => 'TONELADAS',
        'TU' => 'TUBOS',
        'NIU' => 'UNIDAD (BIENES)',
        'ZZ' => 'UNIDAD (SERVICIOS)',
        'GLL' => 'US GALON (3,7843 L)',
        'YRD' => 'YARDA',
        'YDK' => 'YARDA CUADRADA',
    ];

    /**
     * Incorpora solo entradas faltantes para una empresa. Nunca actualiza ni
     * elimina unidades existentes, y puede repetirse de forma segura.
     */
    public function asegurarParaEmpresa(Empresa $empresa): int
    {
        $codigosExistentes = $empresa->unidadesMedida()
            ->whereIn('codigo_sunat', array_keys(self::CATALOGO))
            ->pluck('codigo_sunat')
            ->map(fn ($codigo): string => (string) $codigo)
            ->all();
        $codigosExistentes = array_fill_keys($codigosExistentes, true);

        $codigosInternos = $empresa->unidadesMedida()
            ->pluck('codigo')
            ->map(fn ($codigo): string => (string) $codigo)
            ->all();
        $codigosInternos = array_fill_keys($codigosInternos, true);
        $ahora = now();
        $faltantes = [];

        foreach (self::CATALOGO as $codigo => $descripcion) {
            if (isset($codigosExistentes[$codigo])) {
                continue;
            }

            // No pisa un código interno creado anteriormente por la empresa.
            $codigoInterno = $codigo;
            if (isset($codigosInternos[$codigoInterno])) {
                $codigoInterno = 'SUNAT-'.$codigo;
                $sufijo = 2;

                while (isset($codigosInternos[$codigoInterno])) {
                    $codigoInterno = 'SUNAT-'.$codigo.'-'.$sufijo;
                    $sufijo++;
                }
            }

            $faltantes[] = [
                'empresa_id' => $empresa->getKey(),
                'codigo' => $codigoInterno,
                'codigo_sunat' => $codigo,
                'descripcion' => $descripcion,
                'simbolo' => $codigo,
                'activo' => true,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
            $codigosInternos[$codigoInterno] = true;
        }

        if ($faltantes === []) {
            return 0;
        }

        return DB::table('unidades_medida')->insertOrIgnore($faltantes);
    }

    /** @return array<string, string> */
    public function catalogo(): array
    {
        return self::CATALOGO;
    }
}
