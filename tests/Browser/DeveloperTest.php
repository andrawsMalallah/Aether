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

it('shows each app as a card, two to a line where there is room', function (int $width, int $columns): void {
    oauthClientFixture($this->owner)->update(['name' => 'Notes']);
    foreach (OAuthAppType::cases() as $type) {
        oauthClientFixture($this->owner)->forceFill(['name' => 'A calendar with quite a long name', 'app_type' => $type, 'status' => OAuthClientStatus::Suspended])->save();
    }

    openStill('/developer/apps')->resize($width, 800)->assertCount('.app-card:not(.app-card--new)', 5)->assertSee('Suspended')
        ->assertScript("new Set([...document.querySelectorAll('.app-card')].map((card) => Math.round(card.getBoundingClientRect().left))).size", $columns)
        // Name and type stand beside the logo, and the status stays inside the card.
        ->assertScript("[...document.querySelectorAll('.app-card:not(.app-card--new)')].every((card) => { const box = (part) => card.querySelector(part).getBoundingClientRect(); const edge = card.getBoundingClientRect(); const logo = box('.app-logo'); const badge = box('.badge'); const name = box('.record__title'); const type = box('.app-card__type'); return name.left >= logo.right && name.top < logo.bottom && type.left >= logo.right && type.top >= name.bottom - 1 && badge.right <= edge.right && name.right <= edge.right; })")
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
        // Only buttons react to the pointer: a card stays where it is.
        ->hover('.app-card:first-child')->assertScript("getComputedStyle(document.querySelector('.app-card')).transform", 'none')
        // The whole card opens the app: what a click on its logo would reach is the card's link.
        ->assertScript("[...document.querySelectorAll('.app-card')].every((card) => { card.scrollIntoView({ block: 'center' }); const spot = card.getBoundingClientRect(); return document.elementFromPoint(spot.left + 24, spot.top + 24) === card.querySelector('a'); })")
        ->click('.app-card:first-child .app-card__link')->assertPresent('#tab-keys');
})->with([[1280, 2], [1000, 2], [375, 1], [320, 1]]);

it('registers an app from the plus card, the only way in from the list', function (int $count): void {
    for ($made = 0; $made < $count; $made++) {
        oauthClientFixture($this->owner);
    }

    $page = openStill('/developer/apps')->assertPresent('.app-card--new')->assertCount('.page-header .button', 0);
    $count === 0 ? $page->assertSee('No apps yet') : $page->assertDontSee('No apps yet');
    $page->click('.app-card--new')->assertPathIs('/developer/apps/create')->assertNoSmoke();
})->with([0, 2]);

it('gives every page about registered apps the same heading size', function (int $width): void {
    $client = oauthClientFixture($this->owner);
    $size = "(() => { const style = (part) => getComputedStyle(document.querySelector(part)).fontSize; return [style('.page-header h1'), style('.page-header p')]; })()";

    $list = openStill('/developer/apps')->resize($width, 800)->assertVisible('.app-grid')->script($size);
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
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth');
})->with([1280, 375]);

it('guides each application type with its own instructions and exact example code', function (OAuthAppType $type, array $present, array $absent): void {
    $machine = $type === OAuthAppType::Machine;
    $client = oauthClientFixture($this->owner, in_array($type, [OAuthAppType::Web, OAuthAppType::Machine], true));
    $client->forceFill([
        'app_type' => $type, 'grant_types' => $machine ? ['client_credentials'] : ['authorization_code', 'refresh_token'],
        'redirect_uris' => $machine ? [] : ['https://your-app.example/auth/callback'],
        'allowed_scopes' => $machine ? ['stats:read'] : ['openid'],
    ])->save();

    // Only Browser applications show a code example on the page.
    $examples = $type === OAuthAppType::Spa ? IntegrationExamples::for($type) : [];
    $page = openStill(route('developer.apps.show', $client))->assertPresent('#integration-title');
    // The example arrives after the page itself, and stays folded.
    $page->script('new Promise((resolve) => { const giveUp = Date.now() + 5000; const check = () => '
        .'document.querySelectorAll("main pre code").length >= '.count($examples).' || Date.now() > giveUp '
        .'? resolve(true) : setTimeout(check, 50); check(); })');
    // textContent includes the closed sections and the other steps, which assertSee would skip.
    $text = $page->script('document.querySelector("main").textContent');
    $codeBlocks = $page->script('[...document.querySelectorAll("main pre code")].map((code) => code.textContent)');

    // The safety rules are read without opening anything, so the code example is the only folded part.
    expect($page->script('document.querySelectorAll("#panel-setup details").length'))->toBe($type === OAuthAppType::Spa ? 1 : 0)
        ->and($text)->toContain(...$present)->toContain($client->id)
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
        'Keep the client secret on your server.', 'never by email address alone',
        '/.well-known/openid-configuration', 'From your server, with the client ID and secret', 'Check the RS256 signature, iss, aud, expiry and nonce.',
        'Encrypt any tokens you keep', 'never reuse an old refresh token', 'socialiteproviders/openidconnect', 'openid-client', 'jumbojett/openid-connect-php',
        'Authlib', 'Turn on PKCE (S256)', 'open the Set up tab', 'what your library calls the permissions',
    ], ['Show Vue code', 'Show Laravel code', '<your private client secret>', 'Aether operator', '/oauth/introspect', 'azp']],
    'Browser' => [OAuthAppType::Spa, [
        'This kind of app has no secret, so never add one.', 'Your app can connect from the web addresses of its return addresses.',
        'Keep sign-in tokens in memory only.', 'openid-client', 'Turn on PKCE (S256)',
        'From the browser with client_id only: no secret, no cookies.', 'It must check the access token itself.', 'never reuse an old refresh token',
        'Show Vue code', 'npm install --save-exact openid-client@6.8.8',
        'This example needs all three permissions', 'src/auth.js', 'src/App.vue',
    ], ['Show Laravel code', 'From your server, with the client ID and secret', 'Get a new secret', 'VITE_AETHER_CLIENT_SECRET', 'Encrypt any tokens you keep', 'Aether operator', 'azp']],
    'Mobile' => [OAuthAppType::Mobile, [
        'to your phone or tablet app', 'This kind of app has no secret, so never add one.', 'never in a web view inside your app',
        'secure storage', 'Aether cannot do it for you or check it.', 'Authorization code with PKCE (S256)', 'Custom schemes such as myapp:// do not work.',
        'never reuse an old refresh token', 'AppAuth', 'Turn on PKCE (S256)',
    ], ['Get a new secret', 'Aether operator', 'From the browser with client_id only', 'azp']],
    'Machine' => [OAuthAppType::Machine, [
        'Nobody signs in, so there is no button to add.', 'Approved API permissions', 'stats:read', 'Get a new secret',
        'Connect your service', 'grant_type=client_credentials', 'The API itself must also accept your service.', '/oauth/revoke',
        'One rule that keeps your API safe', 'The people who run that API give you its address',
    ], ['Show Vue code', 'Show Laravel code', 'Go live', 'Return address', 'Can see']],
]);

it('splits the app page into keys, set up, AI and advanced', function (int $width): void {
    $client = oauthClientFixture($this->owner, true);
    $selected = 'document.querySelector("[role=tab][aria-selected=true]").textContent.trim()';

    $page = openStill(route('developer.apps.show', $client))->resize($width, 800)
        ->assertScript('[...document.querySelectorAll("[role=tab]")].map((tab) => tab.textContent.trim()).join()', 'Keys,Set up,AI,Advanced')
        ->assertScript($selected, 'Keys')->assertSee($client->id)->assertSee($client->redirect_uris[0])
        ->assertSee('Discovery URL')->assertSee('/.well-known/openid-configuration')
        ->assertDontSee('Three short steps')->assertDontSee('Can see');

    $page->click('#tab-setup')->assertSee('Three short steps')->assertDontSee($client->id);
    // The arrow keys move along the tabs.
    $page->click('#tab-keys')->keys('#tab-keys', 'ArrowRight')->assertScript($selected, 'Set up')->assertScript('document.activeElement.id', 'tab-setup');

    $page->click('#tab-advanced')->assertSee('Can see')->assertDontSee('Discovery URL')
        // The rules for experts stay out of the way until they are asked for.
        ->assertDontSee('A good library does all of this.')->press('Show')->assertSee('A good library does all of this.')
        ->press('Hide')->assertDontSee('A good library does all of this.')
        ->assertDontSee($client->id)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')->assertNoSmoke();
})->with([1280, 375, 320]);

it('gives a prompt to hand to an AI agent', function (OAuthAppType $type, array $present): void {
    $machine = $type === OAuthAppType::Machine;
    $client = oauthClientFixture($this->owner, in_array($type, [OAuthAppType::Web, OAuthAppType::Machine], true));
    $client->forceFill([
        'app_type' => $type, 'grant_types' => $machine ? ['client_credentials'] : ['authorization_code', 'refresh_token'],
        'redirect_uris' => $machine ? [] : ['https://your-app.example/auth/callback'],
        'allowed_scopes' => $machine ? ['stats:read'] : ['openid'],
    ])->save();

    $page = openStill(route('developer.apps.show', $client))->click('#tab-ai')->assertPresent('[aria-label="Copy prompt"]')
        // The whole prompt shows on the card itself, with nothing to scroll inside it.
        ->assertScript("(() => { const text = document.querySelector('.ai-prompt__text'); return text.scrollHeight <= text.clientHeight + 1 && getComputedStyle(text).backgroundColor === 'rgba(0, 0, 0, 0)'; })()")
        ->assertNoSmoke();

    // Aether's ID token has no "azp", so an agent told to check it would refuse every sign-in.
    expect($page->script('document.querySelector(".ai-prompt__text").textContent'))->toContain($client->id, ...$present)->not->toContain('azp');
})->with([
    'Web' => [OAuthAppType::Web, ['https://your-app.example/auth/callback', '/.well-known/openid-configuration', 'AETHER_CLIENT_SECRET', 'Never ask me for it', 'PKCE (S256)']],
    'Browser' => [OAuthAppType::Spa, ['has no client secret', 'PKCE (S256)', 'never in the browser’s storage', 'Add a return address for every web address this app runs on.']],
    'Mobile' => [OAuthAppType::Mobile, ['has no client secret', 'never in a web view', 'secure storage']],
    'Machine' => [OAuthAppType::Machine, ['grant_type=client_credentials', '/oauth/token', '/oauth/revoke', 'stats:read', 'AETHER_CLIENT_SECRET']],
]);

it('edits and deletes an app from its card, not from its own page', function (): void {
    $client = oauthClientFixture($this->owner, true);
    oauthClientFixture($this->owner, true)->forceFill(['name' => 'Paused', 'status' => OAuthClientStatus::Suspended])->save();

    openStill(route('developer.apps.show', $client))->assertPresent('#tab-keys')->assertDontSee('Edit app')->assertDontSee('Delete')->assertMissing('.panel--danger');

    openStill('/developer/apps')->assertPresent('[aria-label="Delete Test application"]')
        // A suspended app cannot be changed, but its owner can still delete it.
        ->assertMissing('[aria-label="Edit Paused"]')->assertPresent('[aria-label="Delete Paused"]')
        ->click('[aria-label="Edit Test application"]')->assertSee('Change the settings of')->assertNoSmoke();
});

it('shows one step at a time and offers to go live on the last one', function (): void {
    // Going live asks for a recent password first.
    $this->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $client = oauthClientFixture($this->owner, true);
    $client->forceFill(['status' => OAuthClientStatus::Testing])->save();

    $page = openStill(route('developer.apps.show', $client))->click('#tab-setup')->assertSee('Your app needs these details to talk to Aether.')
        ->assertDontSee('Two rules that keep people safe')->assertDontSee('Go live')
        ->assertDontSee('Next')->assertDontSee('Show my keys');
    $page->click('Add the button')->assertSee('Two rules that keep people safe')->assertDontSee('Your app needs these details to talk to Aether.');
    expect($page->script('document.querySelector(".timeline [aria-current=step]").textContent.trim()'))->toBe('2Add the button');

    // A step can be opened again by its name.
    $page->click('Copy your keys')->assertSee('Your app needs these details to talk to Aether.')->assertDontSee('Two rules that keep people safe')
        ->click('Try it')->assertSee('Check these three things in your app:')
        ->press('Go live')->assertSee('You cannot switch back to Testing yourself.')
        ->type('confirm', 'Test application')->click('.dialog [type=submit]')
        ->assertSee('Your app is live. Everyone with a verified Aether account can now sign in.')->assertNoSmoke();
    expect($client->fresh()->status)->toBe(OAuthClientStatus::Live);
});

it('marks the guide of a suspended application as reference only', function (): void {
    $client = oauthClientFixture($this->owner, true);
    $client->forceFill(['status' => OAuthClientStatus::Suspended])->save();

    openStill(route('developer.apps.show', $client))->assertSee('This app is suspended, so nobody can sign in through it.')
        ->assertNoSmoke();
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
    $page->assertPresent('.copy-field [aria-label="Copy client secret"] .tooltip');

    // Leaving and coming back must not bring the secret back from the browser's memory.
    $page->click('My apps')->assertPresent('.app-grid')->back()
        ->assertSee('Hidden for safety.')->assertMissing('#client-secret');
    expect($page->script('document.documentElement.outerHTML'))->not->toContain($secret)
        ->and(savedPage($page))->toContain('"component":"developer/Show"')->not->toContain($secret);
    // The prompt is meant to be pasted into another service, so the secret must never be in it.
    $page->click('#tab-ai')->assertPresent('[aria-label="Copy prompt"]');
    expect($page->script('document.querySelector(".ai-prompt__text").textContent'))->not->toContain($secret);
    $page->assertNoSmoke();
});

it('takes return addresses one field at a time', function (): void {
    $page = openStill(route('developer.apps.create'))->assertPresent('#redirect_urls')->assertMissing('#redirect_urls_2')
        ->assertMissing('[aria-label="Remove return address 1"]')
        // Its title reads as a field label like the others, not as the heading of a section.
        ->assertScript("(() => { const size = (part) => getComputedStyle(document.querySelector(part)).fontSize; return size('.address-list legend') === size('label[for=name]'); })()")
        ->fill('name', 'Notes')->fill('redirect_urls', 'https://notes.example/callback')
        ->press('Add another address')->assertScript('document.activeElement.id', 'redirect_urls_2')
        ->fill('redirect_urls_2', 'http://notes.example/other')->press('Register app')
        // The message sits under the address that is wrong.
        ->assertPresent('#redirect_urls_2[aria-invalid="true"]')->assertPresent('#redirect_urls[aria-invalid="false"]');
    expect(OAuthClient::count())->toBe(0);

    $page->click('[aria-label="Remove return address 2"]')->assertMissing('#redirect_urls_2')
        ->press('Add another address')->fill('redirect_urls_2', 'https://notes.example/second')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
        ->press('Register app')->assertSee('Your app has been registered.')->assertNoSmoke();
    expect(OAuthClient::sole()->redirect_uris)->toBe(['https://notes.example/callback', 'https://notes.example/second']);
});

it('stands the logo level with the label and the input of its field, or above them', function (int $width, bool $beside): void {
    $client = oauthClientFixture($this->owner);
    $level = "(() => { const box = (part) => document.querySelector('.image-upload ' + part).getBoundingClientRect(); const logo = box('.app-logo:not([hidden])'); return Math.abs(logo.top - box('label').top) <= 3 && Math.abs(logo.bottom - box('input').bottom) <= 3; })()";
    // On the narrowest phones the label has no room beside the picture.
    $above = "(() => { const box = (part) => document.querySelector('.image-upload ' + part).getBoundingClientRect(); return box('.app-logo:not([hidden])').bottom <= box('label').top; })()";

    openStill(route('developer.apps.edit', $client))->resize($width, 800)->assertVisible('.image-upload .app-logo--fallback')->assertScript($beside ? $level : $above);
})->with([[1280, true], [375, true], [320, false]]);

it('starts a new form when switching to a machine application', function (): void {
    openStill(route('developer.apps.create'))->fill('name', 'Typed before switching')
        ->click('Register a service instead')->assertMissing('#redirect_urls')->assertValue('name', '')
        ->fill('name', 'Reports')->press('Register service')->assertSee('Save your client secret now.')
        ->click('#tab-setup')->click('Get approval')->assertSee('No permissions approved yet.')->assertNoSmoke();

    expect(OAuthClient::sole()->app_type)->toBe(OAuthAppType::Machine);
});

it('says what happens before a secret is replaced or an app is deleted', function (OAuthAppType $type, string $secretEffect, string $deleteEffect): void {
    $this->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $client = oauthClientFixture($this->owner, true);
    $client->forceFill(['app_type' => $type, 'grant_types' => $type === OAuthAppType::Machine ? ['client_credentials'] : ['authorization_code', 'refresh_token']])->save();

    openStill(route('developer.apps.show', $client))->press('Get a new secret')->assertSee($secretEffect)
        ->type('confirm', 'Test application')->click('.dialog [type=submit]')->assertSee('Your new secret is ready.')->assertPresent('#client-secret')->assertNoSmoke();
    openStill('/developer/apps')->click('[aria-label="Delete Test application"]')->assertSee($deleteEffect)->assertSee('Aether keeps its record and history for administrators.')
        ->type('confirm', 'Test application')->click('.dialog [type=submit]')->assertSee('No apps yet')->assertNoSmoke();
    expect($client->fresh()->revoked)->toBeTrue();
})->with([
    'app' => [OAuthAppType::Web, 'nobody can sign in to your app until you give it the new one', 'Nobody can sign in through this app again.'],
    'service' => [OAuthAppType::Machine, 'Your service cannot get a new token until you give it the new secret.', 'Your service can never get a token again'],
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
            // The preview speaks for itself: the file field has no text under it.
            ->assertDontSee('This is a preview.')->assertDontSee('Choose a JPG, PNG or WebP picture.');
        expect($page->script('[...document.querySelector(".image-upload canvas").getContext("2d").getImageData(5, 120, 1, 1).data]'))->toBe([0, 128, 0, 255])
            ->and($client->fresh()->logo_path)->toBeNull();

        // A file that cannot be shown brings the current logo back. No smoke also means: no blocked image address.
        $page->attach('logo', $notAPicture)->assertVisible('.image-upload .app-logo--fallback')->assertMissing('.image-upload canvas')->assertNoSmoke();
    } finally {
        unlink($picture);
        unlink($notAPicture);
    }
});

it('says under the permission list what is wrong with it, also when another field is wrong too', function (): void {
    openStill('/developer/apps/create')->select('app_type', 'web')->fill('name', 'Notes')
        ->fill('redirect_urls', 'http://example.com/callback')->uncheck('scopes[]', 'openid')->press('Register app')
        ->assertPresent('#redirect_urls-error')->assertPresent('#scopes-error')->assertNoSmoke();
});

it('says while registering that a browser app connects only from its return addresses', function (): void {
    openStill('/developer/apps/create')->assertDontSee('connect from these web addresses')
        ->select('app_type', 'spa')->assertSee('Aether lets your app connect from these web addresses only.')->assertNoSmoke();
});

it('gives the operator\'s address wherever the developer is told to contact them', function (): void {
    config(['app.contact_email' => 'operator@example.test']);
    $client = oauthClientFixture($this->owner, true);
    $client->forceFill(['app_type' => OAuthAppType::Machine, 'grant_types' => ['client_credentials'], 'redirect_uris' => []])->save();
    $link = 'a[href="mailto:operator@example.test"]';

    openStill(route('developer.apps.show', $client))->assertPresent('#panel-setup '.$link);
    openStill(route('developer.apps.machine.create'))->assertPresent($link)->assertNoSmoke();
});

it('opens the outside pages a guide links to in a new tab, so the guide stays open', function (OAuthAppType $type): void {
    $client = oauthClientFixture($this->owner, $type === OAuthAppType::Web);
    $client->forceFill(['app_type' => $type])->save();

    openStill(route('developer.apps.show', $client))->assertPresent('#expert-rules a[href^="https://"]')
        ->assertScript('[...document.querySelectorAll("#panel-setup a[href^=\'https://\'], #panel-advanced a[href^=\'https://\']")].filter((link) => link.target !== "_blank" || !link.relList.contains("noopener")).length', 0)
        ->assertNoSmoke();
})->with([OAuthAppType::Web, OAuthAppType::Spa, OAuthAppType::Mobile]);
