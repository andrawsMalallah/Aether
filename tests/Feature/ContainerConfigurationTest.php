<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;

/** What nginx would write to its access log for an address, worked out from the map in docker/nginx.conf. */
function loggedPath(string $address): string
{
    preg_match('/map \$request_uri \$logged_path \{(.*?)\n    \}/s', file_get_contents(base_path('docker/nginx.conf')), $map);
    preg_match_all('/"~(\*?)(.+)" (\S+);/', $map[1], $rules, PREG_SET_ORDER);
    foreach ($rules as [, $ignoreCase, $pattern, $value]) {
        if (preg_match('#'.$pattern.'#'.($ignoreCase === '*' ? 'i' : ''), $address, $matches)) {
            return $value === '$path_only' ? $matches['path_only'] : trim($value, '"');
        }
    }

    return '';
}

it('keeps secrets in addresses out of the access log', function (): void {
    $secretRoutes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => array_intersect($route->parameterNames(), ['token', 'hash']) !== []);
    expect($secretRoutes)->not->toBeEmpty();

    foreach ($secretRoutes as $route) {
        $address = '/'.preg_replace('/\{\w+\??\}/', 'SECRET', $route->uri()).'?signature=SECRET';
        expect(loggedPath($address))->toContain('[hidden]')->not->toContain('SECRET');
    }
});

it('logs other addresses without their query string', function (): void {
    expect(loggedPath('/oauth/authorize?state=SECRET&code_challenge=SECRET'))->toBe('/oauth/authorize')
        ->and(loggedPath('/email/verify'))->toBe('/email/verify')
        ->and(loggedPath('/admin/users/5'))->toBe('/admin/users/5');
});

it('runs the weekly cleanup inside the scheduler and reports a failure', function (int $exitCode, bool $result): void {
    $cleanup = collect(Schedule::events())->sole(fn ($event): bool => $event->description === 'cleanup:run');

    Artisan::shouldReceive('call')->once()->with('cleanup:run')->andReturn($exitCode);
    // Laravel treats false as a failed task and reports it.
    expect($cleanup->run($this->app))->toBe($result);
})->with([[0, true], [1, false]]);
