<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Log;

// Put in front of public/index.php by scripts/test-container.ps1; never part of the image.
switch (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH)) {
    case '/container-drain':
        file_put_contents('/tmp/container-drain-started', '1');
        sleep(8);
        header('Content-Type: text/plain');
        echo 'Drained';
        exit;
    case '/container-log':
        require '/var/www/html/vendor/autoload.php';
        (require '/var/www/html/bootstrap/app.php')->make(Kernel::class)->bootstrap();
        Log::error('CONTAINER_SENSITIVE_CANARY', ['token' => 'CONTAINER_SENSITIVE_CANARY',
            'exception' => new RuntimeException('CONTAINER_SENSITIVE_CANARY')]);
        exit;
    case '/container-fatal':
        container_missing_function();
}
