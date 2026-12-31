<?php

namespace Tests\Support;

use Pest\Browser\Contracts\PlaywrightServer;
use Pest\Browser\Playwright\Servers\AlreadyStartedPlaywrightServer;
use Pest\Browser\ServerManager;
use Pest\Browser\Support\PackageJsonDirectory;
use Pest\Browser\Support\Port;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Starts the browser tests' Playwright server on Windows, where the Pest plugin can hang forever.
 *
 * The plugin waits for the server's "Listening on" line with Process::waitUntil(). On Windows,
 * the isRunning() call inside that loop reads the server's output itself and never hands it to the
 * waiting check, so a line that arrives at that moment is lost and the run stops without a word.
 * Searching everything collected so far cannot lose it. Remove this class once the plugin or
 * symfony/process waits reliably.
 */
final class WindowsBrowserServer implements PlaywrightServer
{
    private const int START_SECONDS = 30;

    private ?Process $process = null;

    private function __construct(private readonly string $host, private readonly int $port) {}

    /** Takes the place of the plugin's own server. Nothing starts until a browser test is loaded. */
    public static function install(): void
    {
        // The plugin has no setting for this, so its private slot is filled before it fills it.
        (new ReflectionProperty(ServerManager::class, 'playwright'))->setValue(
            ServerManager::instance(),
            new self(ServerManager::DEFAULT_HOST, Port::find()),
        );
    }

    /** Waits until the server says it is ready, and fails loudly if it stops or stays silent. */
    public static function waitForReady(Process $process, int $seconds = self::START_SECONDS): void
    {
        $giveUpAt = microtime(true) + $seconds;

        while (! str_contains($process->getOutput(), 'Listening on')) {
            if (! $process->isRunning() || microtime(true) > $giveUpAt) {
                $process->stop(0);

                throw new RuntimeException('The browser test server did not start. It said: '.trim($process->getErrorOutput()));
            }

            usleep(10_000);
        }
    }

    public function start(): void
    {
        if ($this->process?->isRunning()) {
            return;
        }

        // The same command the plugin runs.
        $this->process = Process::fromShellCommandline(
            sprintf('.\node_modules\.bin\playwright run-server --host %s --port %d --mode launchServer', $this->host, $this->port),
            PackageJsonDirectory::find(),
            ['APP_URL' => sprintf('http://%s:%d', $this->host, $this->port)],
        );
        $this->process->setTimeout(0);
        $this->process->start();

        self::waitForReady($this->process);

        // Parallel workers read the address from this file.
        AlreadyStartedPlaywrightServer::persist($this->host, $this->port);
    }

    public function stop(): void
    {
        $this->process?->stop(0.1);
        $this->process = null;

        AlreadyStartedPlaywrightServer::markAsStopped();
    }

    public function flush(): void {}

    public function url(): string
    {
        if (! $this->process?->isRunning()) {
            throw new RuntimeException('The browser test server is not running.');
        }

        return sprintf('%s:%d', $this->host, $this->port);
    }
}
