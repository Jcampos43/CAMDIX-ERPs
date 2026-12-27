<?php

return [
    // Disabled by default. Only local/testing runtimes may run the in-memory simulator.
    'habilitada' => env('CAMDIX_CPE_PRUEBA_HABILITADA', false),
    // Empty by default: only explicitly listed fictitious tenants can use persistent history.
    'empresas_permitidas' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('CAMDIX_CPE_PRUEBA_EMPRESAS_PERMITIDAS', '')),
    ), static fn (int $empresaId): bool => $empresaId > 0)),
    'tamano_maximo_xml_bytes' => 5 * 1024 * 1024,
    'tamano_maximo_respuesta_bytes' => 1024 * 1024,
    'intentos_maximos' => 5,
    'secuencia_estados' => ['aceptado_simulado'],
];
