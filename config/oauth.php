<?php

return [
    // Administrator-grantable machine permissions; identity scopes never belong to services.
    'machine_scopes' => ['stats:read'],
    // Deleted apps do not count, and administrators have no limit.
    'apps_per_person' => 10,
    // How often one app may call the token, revoke and introspect addresses from one sender. All apps of a sender
    // together get twice as much. Wrong secrets have their own, lower limits in OAuthServiceProvider.
    'requests_per_minute' => 600,
    'scopes' => [
        'openid' => 'Sign you in',
        'profile' => 'See your name',
        'email' => 'See your email address',
        'stats:read' => 'Read application totals',
    ],
];
