<?php

return ['connections' => ['aether' => [
    'base_url' => env('AETHER_ISSUER'),
    'client_id' => env('AETHER_CLIENT_ID'),
    'client_secret' => env('AETHER_CLIENT_SECRET'),
    'redirect' => env('AETHER_REDIRECT_URI'),
    'scopes' => ['openid'],
    'jwt_algorithm' => 'RS256',
    'verify_jwt' => true,
    'use_nonce' => true,
    'http_timeout' => 10,
    'http_connect_timeout' => 5,
]]];
