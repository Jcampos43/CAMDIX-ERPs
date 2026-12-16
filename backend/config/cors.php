<?php

$allowedOrigins = array_values(array_filter(array_map(
    static fn (string $origin): string => trim($origin),
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')),
), static fn (string $origin): bool => $origin !== ''));

$allowedOrigins = array_map(static function (string $origin): string {
    $parts = parse_url($origin);

    if (
        str_contains($origin, '*')
        || filter_var($origin, FILTER_VALIDATE_URL) === false
        || $parts === false
        || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
        || empty($parts['host'])
        || isset($parts['user'])
        || isset($parts['pass'])
        || isset($parts['query'])
        || isset($parts['fragment'])
        || (isset($parts['path']) && ! in_array($parts['path'], ['', '/'], true))
    ) {
        throw new InvalidArgumentException('CORS_ALLOWED_ORIGINS must contain exact HTTP(S) origins without wildcards or paths.');
    }

    $port = isset($parts['port']) ? ':'.$parts['port'] : '';

    return strtolower($parts['scheme']).'://'.strtolower($parts['host']).$port;
}, $allowedOrigins);

return [
    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => $allowedOrigins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'Origin'],

    'exposed_headers' => [],

    'max_age' => 600,

    'supports_credentials' => false,
];
