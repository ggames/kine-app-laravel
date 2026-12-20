<?php

/**
 * Configuración de dominio del sistema de kinesiología.
 *
 * Conserva los nombres exactos de las variables de entorno del proyecto
 * original (NestJS) para facilitar la migración y el despliegue.
 */
return [
    'node_env' => env('NODE_ENV', env('APP_ENV', 'production')),

    'jwt' => [
        'secret' => env('JWT_SECRET'),
        'access_ttl' => env('JWT_ACCESS_TTL', '15m'),
    ],

    'refresh' => [
        'ttl_days' => (int) env('REFRESH_TOKEN_TTL_DAYS', 30),
        // Interruptor opcional de compatibilidad: por defecto el refresh token
        // sólo viaja en la cookie HttpOnly.
        'exponer_en_respuesta' => filter_var(env('REFRESH_TOKEN_IN_BODY', false), FILTER_VALIDATE_BOOLEAN),
        'cookie' => [
            'nombre' => env('REFRESH_COOKIE_NAME', 'refresh_token'),
            'ruta' => env('REFRESH_COOKIE_PATH', '/auth'),
            'dominio' => env('REFRESH_COOKIE_DOMAIN'),
            'segura' => env('REFRESH_COOKIE_SECURE'),
            'same_site' => env('REFRESH_COOKIE_SAME_SITE', 'lax'),
        ],
    ],

    'login_attempts' => [
        'max' => (int) env('LOGIN_MAX_ATTEMPTS', 10),
        'window_minutes' => (int) env('LOGIN_WINDOW_MINUTES', 15),
        'lock_minutes' => (int) env('LOGIN_LOCK_MINUTES', 15),
        'cleanup_after_days' => 30,
        'secret' => env('LOGIN_ATTEMPT_SECRET') ?: env('JWT_SECRET'),
    ],

    'password' => [
        'min_length' => 12,
        'bcrypt_max_bytes' => 72,
        'bcrypt_cost' => 10,
        'activation_token_ttl_minutes' => 24 * 60,
        'reset_token_ttl_minutes' => 60,
    ],

    'audit' => [
        'secret' => env('AUDIT_HASH_SECRET') ?: env('JWT_SECRET'),
        'retention_days' => (int) env('AUDIT_RETENTION_DAYS', 365),
        'login_attempt_retention_days' => (int) env('LOGIN_ATTEMPT_RETENTION_DAYS', 30),
        'outbox_retention_days' => (int) env('OUTBOX_RETENTION_DAYS', 90),
    ],

    'mail' => [
        'encryption_key' => env('MAIL_ENCRYPTION_KEY') ?: env('JWT_SECRET'),
        'enabled' => filter_var(env('MAIL_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'host' => env('MAIL_HOST', 'localhost'),
        'port' => (int) env('MAIL_PORT', 1025),
        'secure' => filter_var(env('MAIL_SECURE', false), FILTER_VALIDATE_BOOLEAN),
        'user' => env('MAIL_USER'),
        'pass' => env('MAIL_PASS'),
        'from' => env('MAIL_FROM', 'no-reply@kinesiology.local'),
        'from_name' => env('MAIL_FROM_NAME', 'Kinesiology Scheduler'),
        'max_attempts' => (int) env('MAIL_MAX_ATTEMPTS', 5),
    ],

    'rate_limit' => [
        'store' => env('RATE_LIMIT_STORE', env('APP_ENV') === 'testing' ? 'memory' : 'postgres'),
        'global_limit' => (int) env('THROTTLE_LIMIT', 100),
        'global_ttl_ms' => (int) env('THROTTLE_TTL_MS', 60000),
    ],

    'clinical' => [
        'cancellation_window_hours' => (int) env('CANCELLATION_WINDOW_HOURS', 24),
        'reminder_hours' => (int) env('REMINDER_HOURS', 24),
    ],

    'attachments' => [
        'upload_dir' => env('UPLOAD_DIR', storage_path('app/private/clinical-attachments')),
    ],

    'metrics' => [
        'enabled' => filter_var(env('METRICS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'token' => env('METRICS_TOKEN'),
    ],

    'facturacion' => [
        'enabled' => filter_var(env('ENABLE_INVOICING', false), FILTER_VALIDATE_BOOLEAN),
    ],
];
