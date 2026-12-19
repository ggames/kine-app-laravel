<?php

/**
 * CORS con credenciales. Los orígenes se toman de FRONTEND_URL separados por coma.
 * Se rechaza el comodín "*" porque es inseguro junto con credenciales.
 */
$origenes = array_values(array_filter(array_map(
    static fn (string $origen): string => trim($origen),
    explode(',', (string) env('FRONTEND_URL', 'http://localhost:5173')),
)));

$adicionales = [];
if (env('APP_ENV', 'production') !== 'production') {
    $adicionales = [
        'http://localhost:3000',
        'http://localhost:5173',
        'http://localhost:8081',
        'http://localhost:8000',
    ];
}

return [
    'paths' => ['*'],
    'allowed_methods' => ['GET', 'HEAD', 'PUT', 'PATCH', 'POST', 'DELETE', 'OPTIONS'],
    'allowed_origins' => $origenes,
    'allowed_origins_patterns' => array_map(
        static fn (string $origen): string => '#^'.preg_quote(rtrim($origen, '/'), '#').'$#',
        $adicionales,
    ),
    // No se acepta "*" en allowed_origins; en desarrollo se permiten localhost por patrón.
    'allowed_headers' => [
        'Authorization',
        'Content-Type',
        'Accept',
        'X-Requested-With',
        'X-Request-Id',
        'Idempotency-Key',
        'X-Clinic-Id',
        'x-clinic-id',
    ],
    'exposed_headers' => [
        'X-Request-Id',
        'X-API-Version',
        'X-Clinic-Id',
        'x-clinic-id',
        'X-Total-Count',
    ],
    'max_age' => 0,
    'supports_credentials' => true,
];
