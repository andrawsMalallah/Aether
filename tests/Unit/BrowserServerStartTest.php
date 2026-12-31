<?php

use Symfony\Component\Process\Process;
use Tests\Support\WindowsBrowserServer;

/** A stand-in for the browser server: a short PHP script whose output we control. */
function fakeServer(string $script): Process
{
    $process = new Process([PHP_BINARY, '-r', $script]);
    $process->start();

    return $process;
}

it('sees the ready line although it arrives in two pieces', function (): void {
    $process = fakeServer('echo "Listen"; usleep(500000); echo "ing on ws://example\n"; sleep(20);');

    WindowsBrowserServer::waitForReady($process, seconds: 10);

    expect($process->isRunning())->toBeTrue();
    $process->stop(0);
});

it('reports what the server said when it stops instead of getting ready', function (): void {
    $process = fakeServer('fwrite(STDERR, "port is taken"); exit(1);');

    expect(fn () => WindowsBrowserServer::waitForReady($process, seconds: 10))
        ->toThrow(RuntimeException::class, 'port is taken');
});

it('gives up on a silent server instead of hanging', function (): void {
    $process = fakeServer('sleep(20);');

    expect(fn () => WindowsBrowserServer::waitForReady($process, seconds: 1))
        ->toThrow(RuntimeException::class, 'did not start');
    expect($process->isRunning())->toBeFalse();
});
