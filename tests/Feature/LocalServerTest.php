<?php

use Illuminate\Foundation\Console\ServeCommand;

// Without these, PHP on Windows has no folder for uploaded files when `php artisan serve` starts it,
// and every photo and logo is refused with "failed to upload".
it('gives the local server the temporary folder settings that uploads need', function (): void {
    expect(ServeCommand::$passthroughVariables)->toContain('TEMP', 'TMP');
});
