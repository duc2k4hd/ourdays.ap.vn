<?php

declare(strict_types=1);

return [
    'google' => [
        'client_id' => (string) ($_ENV['GOOGLE_CLIENT_ID'] ?? ''),
        'client_secret' => (string) ($_ENV['GOOGLE_CLIENT_SECRET'] ?? ''),
        'redirect_uri' => (string) (($_ENV['GOOGLE_REDIRECT_URI'] ?? '') !== ''
            ? $_ENV['GOOGLE_REDIRECT_URI']
            : rtrim((string) ($_ENV['APP_URL'] ?? 'http://localhost:8000'), '/') . '/auth/google/callback'),
        'auth_endpoint' => 'https://accounts.google.com/o/oauth2/v2/auth',
        'token_endpoint' => 'https://oauth2.googleapis.com/token',
        'jwks_uri' => 'https://www.googleapis.com/oauth2/v3/certs',
        'scopes' => ['openid', 'email', 'profile'],
    ],
    'session' => [
        'cookie_name' => (string) ($_ENV['SESSION_COOKIE_NAME'] ?? 'ourdays_session'),
        'idle_ttl' => (int) ($_ENV['SESSION_IDLE_TTL'] ?? 2592000),
        'absolute_ttl' => (int) ($_ENV['SESSION_ABSOLUTE_TTL'] ?? 2592000),
        'cookie_secure' => filter_var($_ENV['SESSION_COOKIE_SECURE'] ?? true, FILTER_VALIDATE_BOOLEAN),
        'cookie_samesite' => (string) ($_ENV['SESSION_COOKIE_SAMESITE'] ?? 'Lax'),
    ],
];
