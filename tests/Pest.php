<?php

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
