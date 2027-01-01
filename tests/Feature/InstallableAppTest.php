<?php

/** @return array<string, mixed> */
function appManifest(): array
{
    return json_decode((string) file_get_contents(public_path('manifest.json')), true, flags: JSON_THROW_ON_ERROR);
}

it('names the app details and the iPhone icon on every page', function (): void {
    $this->get('/login')->assertOk()
        ->assertSee('<link rel="manifest" href="/manifest.json">', false)
        ->assertSee('<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">', false);
});

it('opens full screen, at a page that exists', function (): void {
    expect(appManifest())->toMatchArray(['name' => 'Aether', 'short_name' => 'Aether', 'id' => '/', 'scope' => '/', 'display' => 'standalone'])
        ->and(appManifest()['start_url'])->toBe(route('account.overview', absolute: false));
});

it('asks the phone for a black bar at the top, where the white icons can be read', function (): void {
    expect(appManifest()['theme_color'])->toBe('#000000');
    $this->get('/login')->assertSee('<meta name="apple-mobile-web-app-status-bar-style" content="black">', false);
});

it('has icons of the sizes that phones ask for', function (): void {
    $icons = collect(appManifest()['icons']);

    expect($icons->pluck('sizes', 'src')->all())->toBe([
        '/icons/icon-192.png' => '192x192', '/icons/icon-512.png' => '512x512', '/icons/icon-maskable-512.png' => '512x512',
    ])->and($icons->pluck('purpose')->all())->toBe(['any', 'any', 'maskable']);

    foreach ([...$icons->pluck('sizes', 'src'), '/icons/apple-touch-icon.png' => '180x180'] as $address => $size) {
        [$width, $height, $type] = getimagesize(public_path($address));
        expect("{$width}x{$height}")->toBe($size)->and($type)->toBe(IMAGETYPE_PNG);
    }
});

it('puts the app details and icons in the production image', function (): void {
    expect(file(base_path('.dockerignore'), FILE_IGNORE_NEW_LINES))->toContain('!public/manifest.json', '!public/icons/', '!public/icons/*.png');
});
