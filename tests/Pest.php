<?php

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Pest\Browser\Api\PendingAwaitablePage;
use Tests\TestCase;

require_once __DIR__.'/Support/OAuthFixtures.php';
require_once __DIR__.'/Support/InertiaPage.php';

pest()->extend(TestCase::class)->in('Feature', 'Browser');

/**
 * Opens a page without animations. A click waits until its button stands still, and half a second of
 * hover animation can exceed the one second the browser tests allow for a click.
 */
function openStill(string $url): PendingAwaitablePage
{
    return visit($url, ['reducedMotion' => 'reduce']);
}

/** An administrator who passes every check: verified, with two-factor confirmed. */
function administratorFixture(): User
{
    return User::factory()->create([
        'is_admin' => true, 'two_factor_secret' => Crypt::encryptString('test-only-totp-secret'),
        'two_factor_confirmed_at' => now(),
    ]);
}
