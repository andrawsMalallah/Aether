<?php

use App\Enums\OAuthAppType;
use App\Enums\OAuthClientStatus;
use App\Models\OAuthClient;
use App\Models\User;
use App\Support\IntegrationExamples;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->owner = User::factory()->create(['is_developer' => true]);
    $this->actingAs($this->owner);
});

it('shows the status of an app beside its name, or beside its type on a phone', function (int $width, string $neighbour): void {
    oauthClientFixture($this->owner)->update(['name' => 'Notes']);
    foreach (OAuthAppType::cases() as $type) {
        oauthClientFixture($this->owner)->forceFill(['name' => 'A calendar with quite a long name', 'app_type' => $type, 'status' => OAuthClientStatus::Suspended])->save();
    }

    openStill('/developer/apps')->resize($width, 800)->assertCount('.record', 5)->assertSee('Suspended')
        ->assertScript("[...document.querySelectorAll('.record')].every((row) => { const box = (part) => row.querySelector(part).getBoundingClientRect(); const logo = box('.app-logo'); const name = box('.record__title a'); const text = document.createRange(); text.selectNodeContents(row.querySelector('{$neighbour}').firstChild); const beside = text.getBoundingClientRect(); const shown = [...row.querySelectorAll('.badge')].filter((badge) => badge.offsetWidth > 0); const badge = shown[0].getBoundingClientRect(); const middle = (badge.top + badge.bottom) / 2; return shown.length === 1 && badge.right <= box('.record__main').right + 1 && name.left >= logo.right && name.top < logo.bottom && badge.left >= beside.right - 5 && middle > beside.top && middle < beside.bottom; })")
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth');
})->with([[1280, '.record__title a'], [375, '.record__meta'], [320, '.record__meta']]);

it('gives every page about registered apps the same heading size', function (int $width): void {
    $client = oauthClientFixture($this->owner);
    $size = "(() => { const style = (part) => getComputedStyle(document.querySelector(part)).fontSize; return [style('.page-header h1'), style('.page-header p'), style('.page-header .button')]; })()";

    $list = openStill('/developer/apps')->resize($width, 800)->assertVisible('.records')->script($size);
    $app = openStill(route('developer.apps.show', $client))->resize($width, 800)->assertVisible('.page-header .badge')->script($size);

    expect($list)->toBe($app);

    // The forms have no button in their heading, so only the title and the text are compared.
    $textSize = "[...document.querySelectorAll('.page-header h1, .page-header p')].map((part) => getComputedStyle(part).fontSize)";
    foreach ([route('developer.apps.create'), route('developer.apps.machine.create'), route('developer.apps.edit', $client)] as $address) {
        $sizes = openStill($address)->resize($width, 800)->assertPresent('#name')->script($textSize);

        expect($sizes[0])->toBe($list[0])->and(array_unique(array_slice($sizes, 1)))->toBe([$list[1]]);
    }
})->with([1280, 375]);

it('shows the type and status of an app right under its name, beside the logo', function (int $width): void {
    $client = oauthClientFixture($this->owner);
    $client->forceFill(['name' => 'My calendar'])->save();

    openStill(route('developer.apps.show', $client))->resize($width, 800)->assertVisible('.page-header .badge')->assertDontSee('Open to every verified account')
        ->assertScript("(() => { const box = (part) => document.querySelector('.page-header ' + part).getBoundingClientRect(); const name = box('h1'); const line = box('.text-with-status'); return name.left >= box('.app-logo').right && line.left === name.left && line.top >= name.bottom && line.top - name.bottom < 12; })()")
        // Together they are as tall as the logo and stand level with it.
        ->assertScript("(() => { const box = (part) => document.querySelector('.page-header ' + part).getBoundingClientRect(); const logo = box('.app-logo'); const text = box('.page-header__name'); return Math.abs(text.top - logo.top) <= 1 && Math.abs(text.bottom - logo.bottom) <= 1; })()")
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
        ->click('Edit app')->assertSee('Change the settings of');
})->with([1280, 375]);

it('keeps the button of the page heading beside the title on a phone, or on a full line', function (string $name, int $width, bool $beside): void {
    $client = oauthClientFixture($this->owner);
    $client->forceFill(['name' => 'A calendar with quite a long name'])->save();
    $address = $name === 'list' ? '/developer/apps' : route('developer.apps.show', $client);
    $layout = "(() => { const box = (part) => document.querySelector('.page-header ' + part).getBoundingClientRect(); const row = box('.page-header__row'); const title = box('h1'); const button = box('.button'); return { beside: button.left >= title.right && button.top < title.bottom, right: Math.round(row.right - button.right), full: Math.round(row.width - button.width) === 0, above: button.top < title.top - 7 }; })()";

    $found = openStill($address)->resize($width, 800)->assertVisible('.page-header .button')->script($layout);

    expect($found)->toEqual(['beside' => $beside, 'right' => 0, 'full' => ! $beside, 'above' => false]);
})->with([['list', 375, true], ['list', 320, true], ['app', 375, true], ['app', 320, false]]);

it('guides each application type with its own instructions and exact example code', function (OAuthAppType $type, array $present, array $absent): void {
    $machine = $type === OAuthAppType::Machine;
    $client = oauthClientFixture($this->owner, in_array($type, [OAuthAppType::Web, OAuthAppType::Machine], true));
    $client->forceFill([
        'app_type' => $type, 'grant_types' => $machine ? ['client_credentials'] : ['authorization_code', 'refresh_token'],
        'redirect_uris' => $machine ? [] : ['https://your-app.example/auth/callback'],
        'allowed_scopes' => $machine ? ['stats:read'] : ['openid'],
    ])->save();

    $examples = IntegrationExamples::for($type);
    $page = openStill(route('developer.apps.show', $client))->assertPresent('#integration-title');
    // The example arrives after the page itself, and stays folded.
    $page->script('new Promise((resolve) => { const giveUp = Date.now() + 5000; const check = () => '
        .'document.querySelectorAll("main pre code").length >= '.count($examples).' || Date.now() > giveUp '
        .'? resolve(true) : setTimeout(check, 50); check(); })');
    // textContent includes the closed sections and the other steps, which assertSee would skip.
    $text = $page->script('document.querySelector("main").textContent');
    $codeBlocks = $page->script('[...document.querySelectorAll("main pre code")].map((code) => code.textContent)');

    expect($text)->toContain(...$present)->toContain($client->id)
        ->not->toContain('Waraq')->not->toContain('Pocket')->not->toContain('Pulse')->not->toContain('Prism');
    foreach ($absent as $wording) {
        expect($text)->not->toContain($wording);
    }
    foreach ($examples as $source) {
        expect($codeBlocks)->toContain($source);
    }
    $page->assertNoSmoke();
})->with([
    'Web' => [OAuthAppType::Web, [
        'Three short steps to add “Sign in with Aether”.', 'Hidden for safety. Keep it on your server only.', 'Get a new secret',
        'Keep the client secret on your server.', 'never by email address alone', 'Using Laravel? Follow our example',
        '/.well-known/openid-configuration', 'From your server, with the client ID and secret', 'Check the RS256 signature, iss, aud, azp, expiry and nonce.',
        'AETHER_CLIENT_SECRET=<your private client secret>', 'composer audit', 'php artisan queue:work',
        'Encrypt any tokens you keep', 'never reuse an old refresh token',
    ], ['Using Vue? Follow our example', 'Before you start, ask the Aether operator', '/oauth/introspect']],
    'Browser' => [OAuthAppType::Spa, [
        'This kind of app has no secret, so never add one.', 'Before you start, ask the Aether operator to allow your app’s web address',
        'Keep sign-in tokens in memory only.', 'Saving a return address or going live does not do this for you.',
        'From the browser with client_id only: no secret, no cookies.', 'It must check the access token itself.', 'never reuse an old refresh token',
        'Using Vue? Follow our example', 'npm install --save-exact openid-client@6.8.8',
        'This profile example requires all three scopes.', 'this guide grants no new origin access', 'src/auth.js', 'src/App.vue',
    ], ['Using Laravel? Follow our example', 'From your server, with the client ID and secret', 'Get a new secret', 'VITE_AETHER_CLIENT_SECRET', 'Encrypt any tokens you keep']],
    'Mobile' => [OAuthAppType::Mobile, [
        'to your phone or tablet app', 'This kind of app has no secret, so never add one.', 'never in a web view inside your app',
        'secure storage', 'Aether cannot do it for you or check it.', 'Authorization code with PKCE (S256)', 'Custom schemes such as myapp:// do not work.',
        'never reuse an old refresh token',
    ], ['Get a new secret', 'Before you start, ask the Aether operator', 'From the browser with client_id only']],
    'Machine' => [OAuthAppType::Machine, [
        'Nobody signs in, so there is no button to add.', 'Approved API permissions', 'stats:read', 'Get a new secret',
        'Connect your service', 'grant_type=client_credentials', 'The API itself must also accept your service.', '/oauth/revoke',
        'Using Laravel? Follow our example', 'php artisan aether:stats', 'This guide does not grant scopes',
        'https://api.your-app.example/stats', '{"count": 12}', 'This is a sample response format, not an Aether endpoint.',
    ], ['Using Vue? Follow our example', 'Go live', 'Return address', 'What your app can see']],
]);

it('shows one step at a time and offers to go live on the last one', function (): void {
    // Going live asks for a recent password first.
    $this->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $client = oauthClientFixture($this->owner, true);
    $client->forceFill(['status' => OAuthClientStatus::Testing])->save();

    $page = openStill(route('developer.apps.show', $client))->assertSee('Your app needs these details to talk to Aether.')
        ->assertSee($client->redirect_uris[0])->assertDontSee('Two rules that keep people safe')->assertDontSee('Go live')
        ->assertVisible('.panel--danger button');
    $page->press('Next')->assertSee('Two rules that keep people safe')->assertDontSee('Your app needs these details to talk to Aether.');
    // Keyboard and screen reader users continue at the new step, not below it.
    expect($page->script('document.activeElement.getAttribute("aria-label")'))->toBe('Add the button')
        ->and($page->script('document.querySelector(".guide-steps [aria-current=step]").textContent.trim()'))->toBe('2Add the button');

    $page->press('Back')->assertSee('Your app needs these details to talk to Aether.')
        ->click('Try it')->assertSee('Check these three things in your app:')->assertDontSee('Next')
        ->press('Go live')->assertSee('You cannot switch back to Testing yourself.')
        ->type('confirm', 'Test application')->click('.dialog [type=submit]')
        ->assertSee('Your app is live. Everyone with a verified Aether account can now sign in.')->assertNoSmoke();
    expect($client->fresh()->status)->toBe(OAuthClientStatus::Live);
});

it('marks the guide of a suspended application as reference only', function (): void {
    $client = oauthClientFixture($this->owner, true);
    $client->forceFill(['status' => OAuthClientStatus::Suspended])->save();

    openStill(route('developer.apps.show', $client))->assertSee('This app is suspended, so nobody can sign in through it.')
        ->assertDontSee('Edit app')->assertNoSmoke();
});

it('registers an application and shows its secret once', function (): void {
    $page = openStill(route('developer.apps.create'))->assertPresent('#name');
    $page->script('window.sameDocument = true');
    $page->fill('name', 'Notes')
        ->fill('redirect_urls', 'http://notes.example/callback')->press('Register app')
        ->assertPresent('#redirect_urls[aria-invalid="true"]');
    expect(OAuthClient::count())->toBe(0);

    $page->fill('redirect_urls', 'https://notes.example/callback')->press('Register app')
        ->assertSee('Save your client secret now.')->assertSee('Your app has been registered.')->assertScript('window.sameDocument', true);
    $secret = $page->script('document.querySelector("#client-secret").value');
    expect($secret)->toBeString()->not->toBeEmpty();

    // Leaving and coming back must not bring the secret back from the browser's memory.
    $page->click('Edit app')->assertSee('Save settings')->back()
        ->assertSee('Hidden for safety.')->assertMissing('#client-secret');
    expect($page->script('document.documentElement.outerHTML'))->not->toContain($secret)
        ->and(savedPage($page))->toContain('"component":"developer/Show"')->not->toContain($secret);
    $page->assertNoSmoke();
});

it('starts a new form when switching to a machine application', function (): void {
    openStill(route('developer.apps.create'))->fill('name', 'Typed before switching')
        ->click('Register a service instead')->assertMissing('#redirect_urls')->assertValue('name', '')
        ->fill('name', 'Reports')->press('Register service')->assertSee('Save your client secret now.')
        ->press('Next')->assertSee('No permissions approved yet.')->assertNoSmoke();

    expect(OAuthClient::sole()->app_type)->toBe(OAuthAppType::Machine);
});

it('says what happens before a secret is replaced or an app is deleted', function (OAuthAppType $type, string $secretEffect, string $deleteEffect, string $deleteTitle): void {
    $this->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $client = oauthClientFixture($this->owner, true);
    $client->forceFill(['app_type' => $type, 'grant_types' => $type === OAuthAppType::Machine ? ['client_credentials'] : ['authorization_code', 'refresh_token']])->save();

    $page = openStill(route('developer.apps.show', $client))->press('Get a new secret')->assertSee($secretEffect)
        ->type('confirm', 'Test application')->click('.dialog [type=submit]')->assertSee('Your new secret is ready.')->assertPresent('#client-secret')->assertNoSmoke();
    $page->assertSee($deleteTitle)->click('.panel--danger .button')->assertSee($deleteEffect)->assertSee('Aether keeps its record and history for administrators.')
        ->type('confirm', 'Test application')->click('.dialog [type=submit]')->assertPathIs('/developer/apps')->assertSee('No apps yet')->assertNoSmoke();
    expect($client->fresh()->revoked)->toBeTrue();
})->with([
    'app' => [OAuthAppType::Web, 'nobody can sign in to your app until you give it the new one', 'Nobody can sign in through this app again.', 'Delete app'],
    'service' => [OAuthAppType::Machine, 'Your service cannot get a new token until you give it the new secret.', 'Your service can never get a token again', 'Delete service'],
]);

it('saves changed settings', function (): void {
    $client = oauthClientFixture($this->owner, true);

    openStill(route('developer.apps.edit', $client))->fill('name', 'Renamed app')->uncheck('scopes[]', 'email')
        ->press('Save settings')->assertPathIs('/developer/apps/'.$client->id)->assertSee('Renamed app')->assertNoSmoke();

    expect($client->fresh()->allowed_scopes)->toBe(['openid', 'profile']);
});

it('shows a chosen logo before it is saved', function (): void {
    $client = oauthClientFixture($this->owner, true);
    $picture = realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'aether-preview-'.Str::random(8).'.png';
    $notAPicture = realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'aether-preview-'.Str::random(8).'.png';
    // Red with a green middle: the preview shows the middle square of a wide picture.
    $image = imagecreatetruecolor(300, 100);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, 100, 0, 199, 99, imagecolorallocate($image, 0, 128, 0));
    imagepng($image, $picture);
    file_put_contents($notAPicture, 'not a picture');

    try {
        $page = openStill(route('developer.apps.edit', $client))->assertVisible('.image-upload .app-logo--fallback')->assertMissing('.image-upload canvas');
        $page->attach('logo', $picture)->assertVisible('.image-upload canvas')->assertMissing('.image-upload .app-logo--fallback')
            ->assertSee('This is a preview. Save the settings to use it.');
        expect($page->script('[...document.querySelector(".image-upload canvas").getContext("2d").getImageData(5, 120, 1, 1).data]'))->toBe([0, 128, 0, 255])
            ->and($client->fresh()->logo_path)->toBeNull();

        // A file that cannot be shown brings the current logo back. No smoke also means: no blocked image address.
        $page->attach('logo', $notAPicture)->assertVisible('.image-upload .app-logo--fallback')->assertMissing('.image-upload canvas')->assertNoSmoke();
    } finally {
        unlink($picture);
        unlink($notAPicture);
    }
});
