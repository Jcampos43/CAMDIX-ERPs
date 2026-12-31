<?php

return [
    'padron_reducido_ruc' => [
        'database_path' => storage_path('app/private/sunat/padron_reducido_ruc.sqlite'),
        'max_archive_bytes' => 650 * 1024 * 1024,
        'max_uncompressed_bytes' => 3 * 1024 * 1024 * 1024,
    ],
];
