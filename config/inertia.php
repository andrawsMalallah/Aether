<?php

return [
    // Pages are rendered in the browser; there is no Node service in production.
    'ssr' => [
        'enabled' => false,
    ],

    // Browser history can hold account details, so it is encrypted and unreadable after sign-out.
    'history' => [
        'encrypt' => true,
    ],

    // The recorder writes page data to disk, which would include one-time secrets.
    'devtools' => [
        'enabled' => false,
    ],

    'pages' => [
        'ensure_pages_exist' => false,
        'paths' => [resource_path('js/pages')],
        'extensions' => ['vue'],
    ],

    'testing' => [
        'ensure_pages_exist' => true,
    ],
];
