<?php

return [
    // Deliberately disabled unless explicitly enabled in a local/test environment.
    'habilitado' => (bool) env('SAAS_SIMULADOR_HABILITADO', false),
    'clave_firma' => env('SAAS_SIMULADOR_CLAVE'),
    // Empty by default. Only list verified fictitious test/demo tenant IDs here; never target the primary tenant.
    'empresas_permitidas' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('SAAS_SIMULADOR_EMPRESAS_PERMITIDAS', '')),
    ), static fn (int $id): bool => $id > 0)),
];
