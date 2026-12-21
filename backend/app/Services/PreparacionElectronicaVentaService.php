<?php

namespace App\Services;

use App\Models\DocumentoFinancieroVenta;
use App\Models\Empresa;

class PreparacionElectronicaVentaService
{
    /**
     * Presenta datos y brechas de una futura integración sin emitir ni alterar registros financieros.
     *
     * @return array<string, mixed>
     */
    public function evaluar(Empresa $empresa, DocumentoFinancieroVenta $documento): array
    {
        abort_unless((int) $documento->empresa_id === (int) $empresa->getKey(), 404);

        $documento->loadMissing(['detalles', 'cuentaPorCobrar']);
        $cuenta = $documento->cuentaPorCobrar;
        $bloqueos = [];

        $emisorCompleto = filled($documento->emisor_tipo_documento)
            && filled($documento->emisor_numero_documento)
            && filled($documento->emisor_razon_social);
        $receptorCompleto = filled($documento->receptor_tipo_documento)
            && filled($documento->receptor_numero_documento)
            && filled($documento->receptor_razon_social);

        if (! $emisorCompleto || ! $receptorCompleto) {
            $bloqueos[] = [
                'codigo' => 'identidades_sin_snapshot_fiscal',
                'detalle' => 'El documento no conserva snapshots completos de emisor y receptor; no se reconstruyen desde fichas que pudieron cambiar.',
            ];
        }

        if ($cuenta === null) {
            $bloqueos[] = [
                'codigo' => 'obligacion_cxc_ausente',
                'detalle' => 'El documento comercial no tiene una cuenta por cobrar asociada.',
            ];
        }

        if ($documento->detalles->isEmpty() || $documento->detalles->contains(fn ($detalle): bool => blank($detalle->codigo_unidad_sunat))) {
            $bloqueos[] = [
                'codigo' => 'unidad_sunat_sin_snapshot',
                'detalle' => 'Una o más líneas no conservan el código de unidad configurado al cotizar o registrar el pedido.',
            ];
        }
        $bloqueos[] = [
            'codigo' => 'catalogo_unidades_sunat_no_verificado',
            'detalle' => 'El Catálogo SUNAT 03 aplicable no está versionado ni verificado; no se valida que los códigos de unidad pertenezcan a la lista vigente.',
        ];
        $bloqueos[] = [
            'codigo' => 'reglas_cpe_2027_pendientes_de_validacion',
            'detalle' => 'SUNAT publicó reglas de validación actualizadas al 17/12/2026 y cambios para 2027 con vigencia desde el 01/01/2027. Los artefactos vigentes no están integrados ni validados por esta preparación; no se confirma cumplimiento fiscal.',
        ];
        $bloqueos[] = [
            'codigo' => 'afectacion_sunat_sin_mapeo',
            'detalle' => 'La afectación tributaria actual usa códigos internos y no un mapeo oficial de emisión.',
        ];
        $bloqueos[] = [
            'codigo' => 'serie_fiscal_no_configurada',
            'detalle' => 'La numeración del documento comercial interno no representa una serie fiscal.',
        ];
        $bloqueos[] = [
            'codigo' => 'proveedor_emision_no_configurado',
            'detalle' => 'No hay un proveedor/adaptador de emisión configurado; este endpoint no envía documentos.',
        ];

        return [
            'modo' => 'solo_lectura',
            'emision_fiscal_habilitada' => false,
            'estandar_referencial' => 'UBL 2.1',
            'motivo' => 'La integración fiscal real aún no está implementada.',
            'fuente_financiera' => [
                'documento_id' => (int) $documento->getKey(),
                'numero' => $documento->numero,
                'naturaleza' => $documento->naturaleza,
                'fecha' => $documento->fecha?->format('Y-m-d'),
                'moneda' => $documento->moneda,
                'tipo_cambio' => $documento->tipo_cambio,
                'total' => $documento->total,
                'cuenta_por_cobrar_id' => $cuenta?->getKey(),
                'importe_obligacion' => $cuenta?->importe_total,
            ],
            'emisor' => [
                'tipo_documento' => $documento->emisor_tipo_documento,
                'numero_documento' => $documento->emisor_numero_documento,
                'razon_social' => $documento->emisor_razon_social,
                'direccion' => $documento->emisor_direccion,
            ],
            'receptor' => [
                'tipo_documento' => $documento->receptor_tipo_documento,
                'numero_documento' => $documento->receptor_numero_documento,
                'razon_social' => $documento->receptor_razon_social,
                'direccion' => $documento->receptor_direccion,
            ],
            'lineas' => $documento->detalles->map(fn ($detalle): array => [
                'codigo_interno' => $detalle->codigo_producto,
                'descripcion' => $detalle->nombre_producto,
                'cantidad' => $detalle->cantidad,
                'unidad_simbolo' => $detalle->simbolo_unidad,
                'unidad_codigo_sunat' => $detalle->codigo_unidad_sunat,
                'precio_unitario' => $detalle->precio_unitario,
                'base_imponible' => $detalle->base_imponible,
                'afectacion_interna' => $detalle->tipo_afectacion_tributaria,
                'impuesto' => $detalle->impuesto,
                'total' => $detalle->total,
            ])->values()->all(),
            'bloqueos' => $bloqueos,
        ];
    }
}
