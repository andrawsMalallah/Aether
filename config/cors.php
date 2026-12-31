<?php

return [
    // Registered Browser applications are added per request by HandleBrowserAppCors.
    'paths' => ['oauth/token', 'oauth/revoke', 'oauth/userinfo', '.well-known/openid-configuration', '.well-known/jwks.json'],
    'allowed_methods' => ['GET', 'POST', 'OPTIONS'],
    'allowed_origins' => [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Authorization', 'Content-Type', 'Accept'],
    'exposed_headers' => ['WWW-Authenticate'],
    'max_age' => 600,
    'supports_credentials' => false,
];
