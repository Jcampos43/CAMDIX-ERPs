<?php

namespace App\Services;

use App\Models\Empresa;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;
use JsonException;

class CalculoTotalesVentaService
{
    public const CLAVE_CONFIGURACION = 'ventas_afectaciones_tributarias';

    private const MAX_TOTAL = '999999999999999999999999999999.9999999999';

    private const ESCALA_MONETARIA = 2;

    /** @var array<string, array{nombre: string, porcentaje: string, activo: bool}> */
    private const AFECTACIONES_PREDETERMINADAS = [
        'gravado' => ['nombre' => 'Gravado IGV', 'porcentaje' => '18.0000', 'activo' => true],
        'exonerado' => ['nombre' => 'Exonerado', 'porcentaje' => '0.0000', 'activo' => true],
        'inafecto' => ['nombre' => 'Inafecto', 'porcentaje' => '0.0000', 'activo' => true],
    ];

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @return array{detalles: list<array<string, mixed>>, subtotal: string, descuento_documento_porcentaje: string, total_descuento: string, base_imponible: string, total_impuesto: string, total: string}
     */
    public function calcular(Empresa $empresa, array $lineas, string $descuentoDocumentoPorcentaje): array
    {
        $porcentajeDocumento = $this->porcentaje($descuentoDocumentoPorcentaje, 'descuento_documento_porcentaje');
        $subtotalDocumento = BigDecimal::zero();
        $subtotalTrasDescuentoLinea = BigDecimal::zero();
        $lineasCalculadas = [];

        foreach ($lineas as $indice => $linea) {
            $subtotal = $this->dinero((string) $linea['subtotal']);
            $porcentajeLinea = $this->porcentaje((string) ($linea['porcentaje_descuento'] ?? '0'), "detalles.{$indice}.porcentaje_descuento");
            $descuento = $this->porcentajeDe($subtotal, $porcentajeLinea);
            $baseLinea = $subtotal->minus($descuento)->toScale(10, RoundingMode::HalfUp);
            $codigoAfectacion = $linea['tipo_afectacion_tributaria'] ?? null;

            $afectacion = $this->resolverAfectacion($empresa, $codigoAfectacion, "detalles.{$indice}.tipo_afectacion_tributaria");
            $codigoAfectacion = $codigoAfectacion === '' ? null : $codigoAfectacion;

            $subtotalDocumento = $subtotalDocumento->plus($subtotal);
            $subtotalTrasDescuentoLinea = $subtotalTrasDescuentoLinea->plus($baseLinea);
            $lineasCalculadas[] = [
                ...$linea,
                'tipo_afectacion_tributaria' => $codigoAfectacion,
                'nombre_afectacion_tributaria' => $afectacion['nombre'],
                'porcentaje_descuento' => (string) $porcentajeLinea,
                'descuento' => (string) $descuento,
                'base_tras_descuento_linea' => $baseLinea,
                'porcentaje_impuesto' => $afectacion['porcentaje'],
            ];
        }

        $subtotalDocumento = $subtotalDocumento->toScale(10, RoundingMode::HalfUp);
        if ($subtotalDocumento->isGreaterThan(self::MAX_TOTAL)) {
            throw ValidationException::withMessages(['detalles' => 'El subtotal excede la capacidad numérica permitida para el documento.']);
        }

        $descuentoDocumento = $this->porcentajeDe($subtotalTrasDescuentoLinea, $porcentajeDocumento);
        $baseDisponible = $subtotalTrasDescuentoLinea;
        $descuentoDocumentoPendiente = $descuentoDocumento;
        $ultimaLineaConBase = null;
        foreach ($lineasCalculadas as $indice => $linea) {
            if ($linea['base_tras_descuento_linea']->isGreaterThan('0')) {
                $ultimaLineaConBase = $indice;
            }
        }
        $totalDescuentos = BigDecimal::zero();
        $baseImponible = BigDecimal::zero();
        $totalImpuesto = BigDecimal::zero();
        $totalDocumento = BigDecimal::zero();
        $detalles = [];

        foreach ($lineasCalculadas as $indice => $linea) {
            /** @var BigDecimal $baseTrasDescuentoLinea */
            $baseTrasDescuentoLinea = $linea['base_tras_descuento_linea'];
            if ($baseDisponible->isZero() || $descuentoDocumentoPendiente->isZero()) {
                $descuentoAsignadoDocumento = BigDecimal::zero()->toScale(10);
            } elseif ($indice === $ultimaLineaConBase) {
                $descuentoAsignadoDocumento = $descuentoDocumentoPendiente;
            } else {
                $descuentoAsignadoDocumento = $baseTrasDescuentoLinea
                    ->multipliedBy($descuentoDocumento)
                    ->dividedBy($baseDisponible, 10, RoundingMode::HalfUp);
                $descuentoAsignadoDocumento = BigDecimal::min($descuentoAsignadoDocumento, $descuentoDocumentoPendiente);
            }

            $descuentoAsignadoDocumento = $descuentoAsignadoDocumento->toScale(self::ESCALA_MONETARIA, RoundingMode::HalfUp);
            $descuentoDocumentoPendiente = $descuentoDocumentoPendiente->minus($descuentoAsignadoDocumento)->toScale(self::ESCALA_MONETARIA, RoundingMode::HalfUp);
            $baseLinea = $baseTrasDescuentoLinea->minus($descuentoAsignadoDocumento)->toScale(self::ESCALA_MONETARIA, RoundingMode::HalfUp);
            $impuesto = $this->porcentajeDe($baseLinea, (string) $linea['porcentaje_impuesto']);
            $totalLinea = $baseLinea->plus($impuesto)->toScale(self::ESCALA_MONETARIA, RoundingMode::HalfUp);
            $descuentoLineaTotal = $this->dinero((string) $linea['descuento'])->plus($descuentoAsignadoDocumento)->toScale(self::ESCALA_MONETARIA, RoundingMode::HalfUp);

            $totalDescuentos = $totalDescuentos->plus($descuentoLineaTotal);
            $baseImponible = $baseImponible->plus($baseLinea);
            $totalImpuesto = $totalImpuesto->plus($impuesto);
            $totalDocumento = $totalDocumento->plus($totalLinea);

            unset($linea['base_tras_descuento_linea']);
            $detalles[] = [
                ...$linea,
                'descuento_documento' => (string) $descuentoAsignadoDocumento,
                'base_imponible' => (string) $baseLinea,
                'impuesto' => (string) $impuesto,
                'total' => (string) $totalLinea,
            ];
        }

        $totalDocumento = $totalDocumento->toScale(10, RoundingMode::HalfUp);
        if ($totalDocumento->isGreaterThan(self::MAX_TOTAL)) {
            throw ValidationException::withMessages(['detalles' => 'El total excede la capacidad numérica permitida para el documento.']);
        }

        return [
            'detalles' => $detalles,
            'subtotal' => (string) $subtotalDocumento->toScale(self::ESCALA_MONETARIA, RoundingMode::HalfUp),
            'descuento_documento_porcentaje' => (string) $porcentajeDocumento,
            'total_descuento' => (string) $totalDescuentos->toScale(self::ESCALA_MONETARIA, RoundingMode::HalfUp),
            'base_imponible' => (string) $baseImponible->toScale(self::ESCALA_MONETARIA, RoundingMode::HalfUp),
            'total_impuesto' => (string) $totalImpuesto->toScale(self::ESCALA_MONETARIA, RoundingMode::HalfUp),
            'total' => (string) $totalDocumento->toScale(self::ESCALA_MONETARIA, RoundingMode::HalfUp),
        ];
    }

    /** @return array<string, array{nombre: string, porcentaje: string, activo: bool}> */
    public function validarConfiguracion(mixed $valor): array
    {
        if (is_string($valor)) {
            try {
                $valor = json_decode($valor, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw ValidationException::withMessages(['valor' => 'La configuración debe contener JSON válido.']);
            }
        }

        if (! is_array($valor) || $valor === [] || count($valor) > 100) {
            throw ValidationException::withMessages(['valor' => 'La configuración debe ser un objeto JSON de afectaciones tributarias.']);
        }

        $normalizadas = [];
        foreach ($valor as $codigo => $afectacion) {
            if ((! is_string($codigo) && ! is_int($codigo)) || preg_match('/^[a-zA-Z0-9_-]{1,10}$/', (string) $codigo) !== 1 || ! is_array($afectacion)) {
                throw ValidationException::withMessages(['valor' => 'Cada código de afectación debe ser una clave alfanumérica de hasta 10 caracteres.']);
            }
            $codigo = (string) $codigo;

            if (! isset($afectacion['nombre']) || ! is_string($afectacion['nombre']) || trim($afectacion['nombre']) === '' || mb_strlen($afectacion['nombre']) > 100) {
                throw ValidationException::withMessages(["valor.{$codigo}.nombre" => 'Indique un nombre de hasta 100 caracteres.']);
            }

            if (! array_key_exists('activo', $afectacion) || ! is_bool($afectacion['activo'])) {
                throw ValidationException::withMessages(["valor.{$codigo}.activo" => 'El estado de la afectación debe ser booleano.']);
            }

            if (! isset($afectacion['porcentaje']) || ! is_string($afectacion['porcentaje']) || preg_match('/^\d{1,3}(?:\.\d{1,4})?$/', $afectacion['porcentaje']) !== 1) {
                throw ValidationException::withMessages(["valor.{$codigo}.porcentaje" => 'Indique una tasa entre 0 y 100 con hasta cuatro decimales.']);
            }

            $porcentaje = $this->porcentaje($afectacion['porcentaje'], "valor.{$codigo}.porcentaje");
            $normalizadas[$codigo] = [
                'nombre' => trim($afectacion['nombre']),
                'porcentaje' => (string) $porcentaje,
                'activo' => $afectacion['activo'],
            ];
        }

        return $normalizadas;
    }

    /** @return array<string, array{nombre: string, porcentaje: string, activo: bool}> */
    public function catalogo(Empresa $empresa): array
    {
        return $this->afectaciones($empresa);
    }

    /** @return array{nombre: ?string, porcentaje: string} */
    public function resolverAfectacion(Empresa $empresa, ?string $codigo, string $campo): array
    {
        if ($codigo === null || $codigo === '') {
            return ['nombre' => null, 'porcentaje' => '0.0000'];
        }

        $afectacion = $this->afectaciones($empresa)[$codigo] ?? null;
        if ($afectacion === null || ! $afectacion['activo']) {
            throw ValidationException::withMessages([
                $campo => 'La afectación tributaria no está configurada o está inactiva en la empresa.',
            ]);
        }

        return ['nombre' => $afectacion['nombre'], 'porcentaje' => $afectacion['porcentaje']];
    }

    /** @return array<string, array{nombre: string, porcentaje: string, activo: bool}> */
    private function afectaciones(Empresa $empresa): array
    {
        $configuracion = $empresa->configuraciones()->where('clave', self::CLAVE_CONFIGURACION)->value('valor');
        if ($configuracion === null) {
            return self::AFECTACIONES_PREDETERMINADAS;
        }

        try {
            $decodificada = json_decode($configuracion, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['configuracion_tributaria' => 'La configuración tributaria de la empresa no contiene JSON válido.']);
        }

        return $this->validarConfiguracion($decodificada);
    }

    private function porcentaje(string $valor, string $campo): BigDecimal
    {
        if (preg_match('/^\d{1,3}(?:\.\d{1,4})?$/', $valor) !== 1) {
            throw ValidationException::withMessages([$campo => 'El porcentaje debe estar entre 0 y 100 con hasta cuatro decimales.']);
        }

        $porcentaje = BigDecimal::of($valor)->toScale(4, RoundingMode::HalfUp);
        if ($porcentaje->isGreaterThan('100')) {
            throw ValidationException::withMessages([$campo => 'El porcentaje no puede superar 100.']);
        }

        return $porcentaje;
    }

    private function porcentajeDe(BigDecimal $base, string $porcentaje): BigDecimal
    {
        return $base
            ->multipliedBy(BigDecimal::of($porcentaje)->dividedBy('100', 10, RoundingMode::HalfUp))
            ->toScale(self::ESCALA_MONETARIA, RoundingMode::HalfUp);
    }

    private function dinero(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(self::ESCALA_MONETARIA, RoundingMode::HalfUp);
    }
}
