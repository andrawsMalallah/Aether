<?php

use App\Models\Consent;
use App\Models\User;
use App\Services\OAuth\OidcMetadata;
use App\Services\PrivateStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->owner = User::factory()->create(['name' => 'Maya Haddad']);
});

it('shows the overview without script or security policy errors', function (string $theme, int $width): void {
    $this->actingAs($this->owner);
    $page = $theme === 'dark' ? visit('/overview')->inDarkMode() : visit('/overview')->inLightMode();

    $page->resize($width, 900)->assertSee('Good to see you, Maya.')
        ->assertScript('document.documentElement.dataset.theme', $theme)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
        ->assertNoSmoke();
})->with([['light', 1280], ['dark', 375]]);

it('leaves no page data in the document', function (): void {
    $this->actingAs($this->owner);

    visit('/overview')->assertSee('Good to see you, Maya.')
        ->assertScript('document.querySelector("script[data-page]").textContent', '');
});

it('shows the loader only while there is no page to show', function (): void {
    $loader = 'getComputedStyle(document.querySelector(".boot-loader")).display';

    $page = openStill('/')->assertPresent('#app h1')->assertScript($loader, 'none');
    // Emptying the app is how the document looks while its script is still on the way.
    $page->script('document.getElementById("app").replaceChildren()');
    $page->assertScript($loader, 'flex')->assertPresent('.boot-loader [aria-label="Loading Aether"]');
});

it('switches the theme and remembers it', function (): void {
    $page = openStill('/')->inLightMode()->assertPresent('[data-theme-toggle]');
    // A web font arriving under load moves the top bar, and a click made just then lands nowhere.
    $page->script('document.fonts.ready.then(() => true)');
    $page->click('[data-theme-toggle]')
        ->assertScript('document.documentElement.dataset.theme', 'dark')
        ->assertAttribute('[data-theme-toggle]', 'aria-label', 'Switch to light mode')
        ->refresh()->assertScript('document.documentElement.dataset.theme', 'dark');
});

it('colours the bar of the phone like the page', function (): void {
    $colour = "document.querySelector('meta[name=theme-color]')?.content";

    $page = openStill('/login')->inLightMode()->assertScript($colour, '#ffffff');
    $page->script("window.aetherTheme.choose('dark')");
    $page->assertScript($colour, '#0a0f1c')->refresh()->assertScript($colour, '#0a0f1c');
});

it('makes the bar of the phone black in the installed app in light mode only', function (): void {
    $colour = "document.querySelector('meta[name=theme-color]')?.content";

    $page = openStill('/login')->inLightMode()->assertScript($colour, '#ffffff');
    // The test browser cannot install an app, so this answers as an installed one on a phone does.
    $page->script("(() => { const ask = window.matchMedia.bind(window); window.matchMedia = (query) => (query.includes('display-mode: standalone') ? { matches: true } : ask(query)); })()");
    foreach (['light' => '#000000', 'dark' => '#0a0f1c'] as $theme => $expected) {
        $page->script("window.aetherTheme.choose('{$theme}')");
        $page->assertScript('document.documentElement.dataset.theme', $theme)->assertScript($colour, $expected);
    }
});

it('chooses light, dark or the device theme on the preferences page', function (): void {
    $this->actingAs($this->owner);

    openStill('/settings/preferences')->inLightMode()->assertChecked('theme', 'system')
        ->radio('theme', 'dark')->assertScript('document.documentElement.dataset.theme', 'dark')
        ->refresh()->assertChecked('theme', 'dark')->assertScript('document.documentElement.dataset.theme', 'dark')
        // Matching the device forgets the pick, and the device is in light mode.
        ->radio('theme', 'system')->assertScript('document.documentElement.dataset.theme', 'light')
        ->assertScript('window.localStorage.getItem("aether-theme")', null)
        ->assertNoSmoke();
});

it('shows a status message that can be closed', function (): void {
    $this->actingAs($this->owner)->withSession(['status' => 'Saved for the browser.']);

    openStill('/overview')->assertSee('Saved for the browser.')
        ->click('.toast__close')->assertDontSee('Saved for the browser.')->assertNoSmoke();
});

it('opens the menu on a phone and closes it with Escape', function (): void {
    $page = visit('/')->resize(375, 800)->assertAttribute('.menu-button', 'aria-expanded', 'false');
    $page->click('.menu-button')->assertAttribute('.menu-button', 'aria-expanded', 'true')
        ->assertVisible('#site-nav')
        ->keys('.menu-button', 'Escape')->assertAttribute('.menu-button', 'aria-expanded', 'false')
        ->assertMissing('#site-nav');
});

it('slides the sidebar over a signed-in page on a phone and closes it again', function (): void {
    $this->actingAs($this->owner);
    $page = openStill('/overview')->resize(375, 800)->assertMissing('#sidebar');

    $page->click('.sidebar-bar .menu-button')->assertVisible('#sidebar')
        ->assertScript('document.getElementById("main-content").inert')
        ->assertScript('document.getElementById("sidebar").contains(document.activeElement)')
        ->keys('#sidebar', 'Escape')->assertMissing('#sidebar')
        ->assertScript('document.activeElement === document.querySelector(".sidebar-bar .menu-button")')
        ->assertScript('document.getElementById("main-content").inert', false)
        ->click('.sidebar-bar .menu-button')->click('.sidebar__toggle[aria-controls="sidebar-settings"]')->click('Profile')->assertPathIs('/settings/profile')->assertMissing('#sidebar')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
        ->assertNoSmoke();
});

it('has a sidebar instead of a top bar, with the areas that the person can open', function (): void {
    $this->actingAs($this->owner);

    openStill('/overview')->resize(1280, 900)->assertMissing('.site-header')->assertSeeIn('.sidebar__person', 'Maya Haddad')
        ->assertSeeIn('.sidebar .avatar--initials', 'MH')->assertSeeIn('.sidebar [aria-current="page"]', 'Overview')
        // No area starts open on Overview; non-administrators have no Administration area.
        ->assertScript('[...document.querySelectorAll(".sidebar__top, .sidebar__toggle")].map((item) => item.textContent.trim()).join(", ")', 'Overview, Privacy & security, Developer, Settings')
        ->assertMissing('#sidebar-privacy')->assertMissing('#sidebar-developer')->assertMissing('#sidebar-settings')
        ->click('.sidebar__toggle[aria-controls="sidebar-developer"]')->assertVisible('#sidebar-developer')
        ->click('My apps')->assertPathIs('/developer')->assertVisible('#sidebar-developer')->assertMissing('#sidebar-settings')
        // A page inside an area opens that area.
        ->click('.sidebar__toggle[aria-controls="sidebar-settings"]')->click('Preferences')->assertPathIs('/settings/preferences')
        ->assertVisible('#sidebar-settings')->assertMissing('#sidebar-developer')
        ->assertNoSmoke();
});

it('names the sign out icon with its own label, not the browser one', function (): void {
    $this->actingAs($this->owner);

    openStill('/overview')->resize(1280, 900)->assertPresent('.sidebar__sign-out')->assertMissing('.sidebar__sign-out .tooltip')
        ->hover('.sidebar__sign-out')->assertVisible('.sidebar__sign-out .tooltip')->assertSeeIn('.sidebar__sign-out .tooltip', 'Sign out')
        ->assertScript('document.querySelector(".sidebar__sign-out").hasAttribute("title")', false)
        ->assertNoSmoke();
});

it('shows the profile photo beside the name', function (): void {
    Storage::fake(PrivateStorage::name());
    $path = 'avatars/'.Str::random(20).'.png';
    PrivateStorage::disk()->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
    $this->owner->forceFill(['avatar_path' => $path])->save();
    $this->actingAs($this->owner);

    openStill('/overview')->assertPresent('.sidebar img.avatar')
        ->assertScript('(async () => { const photo = document.querySelector(".sidebar img.avatar"); await photo.decode(); return photo.naturalWidth > 0; })()')
        ->assertNoSmoke();
});

it('opens the public pages without loading a new document', function (): void {
    $this->actingAs($this->owner);
    $page = openStill('/overview')->assertSee('Good to see you, Maya.');
    $page->script('window.sameDocument = true');

    // Signed in, the home page is the visitors' one with a way back to the account.
    $page->click('.sidebar .brand')->assertPathIs('/')->assertSee('Sign in once.')->assertSee('My account')->assertDontSee('Sign out')
        ->click('.hero > .actions .button')->assertPathIs('/overview')
        ->click('.sidebar__sign-out')->assertPathIs('/')->assertSee('Sign in once.')->assertDontSee('My account')
        ->click('Privacy policy')->assertPathIs('/privacy')->assertSee('Privacy policy')
        ->click('How it works')->assertPathIs('/')->assertFragmentIs('how')->assertVisible('#how-title')
        ->assertScript('window.sameDocument', true)->assertNoSmoke();
});

it('names who runs Aether in the terms and the privacy policy, with the address once it is set', function (string $path): void {
    openStill($path)->assertDontSee('Draft')->assertSee('run')->assertSee('Aether Support')->assertDontSee('Aether Support (');
    config(['app.contact_email' => 'help@example.test']);
    openStill($path)->assertSee('Aether Support (help@example.test)')->assertPresent('a[href="mailto:help@example.test"]')->assertNoSmoke();
})->with(['/terms', '/privacy']);

it('shows every public page without script or security policy errors', function (string $path, string $text, string $theme, int $width): void {
    $page = $theme === 'dark' ? visit($path)->inDarkMode() : visit($path)->inLightMode();

    $page->resize($width, 900)->assertSee($text)->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')->assertNoSmoke();
})->with([['/', 'Sign in once.'], ['/terms', 'Last changed on'], ['/privacy', 'Last changed on']])->with([['light', 1280], ['dark', 375]]);

it('plays the home page demonstrations', function (): void {
    $page = openStill('/')->assertSee('Can read your name and email address.')
        ->press('Disconnect')->assertSee('Its access has been withdrawn.')->assertPresent('.planet--off')->press('Connect again')->assertMissing('.planet--off')
        ->click('[aria-label="Sample Reader"]')->assertSee('Can read only that you are you.')
        ->press('Sign in with Aether')->press('Allow')->assertSee('Hello, Sara')->assertPresent('.story__step:nth-child(3)[aria-selected="true"]')
        ->assertCount('.guard .records li', 2)->press('Revoke')->assertCount('.guard .records li', 1)
        ->assertSee(app(OidcMetadata::class)->issuer().'/oauth/authorize')
        ->click('.integrate__kinds button:nth-child(4)')->assertSee('client_credentials');

    $page->assertScript('document.querySelectorAll(".digit").length', 6)->assertNoSmoke();
});

it('offers sign-in links in the phone menu of guests and closes it after a choice', function (): void {
    openStill('/')->resize(375, 800)->click('.menu-button')->assertVisible('#site-nav')->click('#site-nav a[href$="#how"]')
        ->assertAttribute('.menu-button', 'aria-expanded', 'false')->assertFragmentIs('how')->assertPathIs('/')
        ->click('.menu-button')->click('#site-nav .button')->assertPathIs('/login')->assertNoSmoke();
});

it('keeps the home page short on a phone and complete on a large screen', function (): void {
    $wideOnly = ['.orbit', '.inspector', '.story__steps', '#developers'];
    $page = openStill('/')->resize(375, 800)->assertPresent('.orbit');
    foreach ($wideOnly as $part) {
        $page->assertMissing($part);
    }

    $page->press('Sign in with Aether')->press('Allow')->assertSee('Hello, Sara')->press('Start again')->assertVisible('.story__window--on')
        ->click('.menu-button')->assertVisible('#site-nav a[href$="#how"]')->assertMissing('#site-nav a[href$="#developers"]');

    $page->resize(1280, 900);
    foreach ([...$wideOnly, '#site-nav a[href$="#developers"]'] as $part) {
        $page->assertVisible($part);
    }
    $page->assertNoSmoke();
});

it('moves between the sign-in steps with the arrow keys', function (): void {
    $focused = 'document.activeElement.id';
    $page = openStill('/')->resize(1280, 900)
        ->assertScript('[...document.querySelectorAll(".story [role=tab]")].every((tab) => document.getElementById(tab.getAttribute("aria-controls"))?.getAttribute("aria-labelledby") === tab.id)')
        ->assertCount('.story [role=tab][tabindex="0"]', 1)
        ->keys('#story-tab-0', 'ArrowDown')->assertScript($focused, 'story-tab-1')->assertPresent('#story-panel-1.story__window--on:not([inert])')
        ->keys('#story-tab-1', 'End')->assertScript($focused, 'story-tab-2')
        ->keys('#story-tab-2', 'ArrowDown')->assertScript($focused, 'story-tab-0')
        ->keys('#story-tab-0', 'ArrowUp')->assertScript($focused, 'story-tab-2')->keys('#story-tab-2', 'Home')->assertScript($focused, 'story-tab-0');
    $page->assertNoAccessibilityIssues()->assertNoSmoke();
});

it('stops playing the sign-in steps for someone who reaches them with the keyboard', function (): void {
    // With movement, unlike the other tests: only then do the steps play by themselves.
    $page = visit('/')->resize(1280, 900)->assertMissing('.story--paused');
    $page->script('document.getElementById("story-tab-0").focus()');
    $page->assertPresent('.story--paused')->assertPresent('#story-tab-0[aria-selected="true"]');
});

it('moves between kinds of application with the arrow keys', function (): void {
    openStill('/')->resize(1280, 900)
        ->keys('.integrate__kinds button:nth-child(1)', 'ArrowRight')
        ->assertScript('document.activeElement === document.querySelector(".integrate__kinds button:nth-child(2)")')
        // Moving left from the first kind goes round to the last one.
        ->keys('.integrate__kinds button:nth-child(2)', 'ArrowLeft')->keys('.integrate__kinds button:nth-child(1)', 'ArrowLeft')
        ->assertSee('client_credentials')
        ->assertNoSmoke();
});

it('copies the connection details of the chosen kind as aligned lines', function (): void {
    $page = openStill('/')->resize(1280, 900)->assertPresent('.integrate');
    // The test browser may not allow clipboard writes, so this keeps what would have been written.
    $page->script('navigator.clipboard.writeText = async (text) => { window.copiedText = text; }');

    // The same tooltip as the other copy buttons, whole inside the card, instead of the browser's own.
    $page->assertScript("document.querySelector('.integrate__copy').title", '')->hover('.integrate__copy')
        ->assertScript("(() => { const card = document.querySelector('.integrate').getBoundingClientRect(); const tip = document.querySelector('.integrate__copy .tooltip'); const box = tip.getBoundingClientRect(); return getComputedStyle(tip).visibility === 'visible' && box.top >= card.top && box.right <= card.right && box.bottom <= card.bottom; })()");

    $page->click('.integrate__kinds button:nth-child(4)')->click('.integrate__copy')->assertSee('Copied to your clipboard.')
        ->assertScript('window.copiedText', 'Token       '.app(OidcMetadata::class)->issuer()."/oauth/token\nGrant       client_credentials\nClient ID   your-client-id\nSecret      kept on your server");
});

it('wraps very long names and addresses instead of scrolling sideways', function (int $width): void {
    $user = User::factory()->create(['is_developer' => true, 'name' => str_repeat('Wolfeschlegelsteinhausen', 8), 'email' => str_repeat('a', 60).'@'.str_repeat('b', 60).'.example']);
    $client = oauthClientFixture($user);
    $client->update(['name' => str_repeat('Applicationname', 12)]);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);

    foreach (['/settings/profile', '/developer/apps', route('developer.apps.show', $client), route('developer.apps.edit', $client)] as $address) {
        visit($address)->resize($width, 800)->assertPresent('.page')
            ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth');
    }
})->with([1280, 320]);

it('shows an error page for a wrong address that leads home', function (): void {
    openStill('/no-such-page')->assertSee('Page not found')->assertMissing('.site-header')->click('Go to Aether home')->assertPathIs('/')->assertSee('Sign in once.');
});

it('makes a large picture smaller before it is sent, and explains a file that is not a picture', function (string $field, string $button): void {
    $user = User::factory()->create(['is_developer' => true]);
    $client = oauthClientFixture($user, true);
    $this->actingAs($user);
    $large = realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'aether-large-'.Str::random(8).'.png';
    $notAPicture = realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'aether-text-'.Str::random(8).'.png';
    // Random colours cannot be compressed, so the file is larger than the 2 MB the server accepts.
    $image = imagecreatetruecolor(1200, 900);
    for ($x = 0; $x < 1200; $x++) {
        for ($y = 0; $y < 900; $y++) {
            imagesetpixel($image, $x, $y, mt_rand(0, 0xFFFFFF));
        }
    }
    imagepng($image, $large);
    file_put_contents($notAPicture, 'not a picture');
    expect(filesize($large))->toBeGreaterThan(2048 * 1024);

    try {
        $page = openStill($field === 'avatar' ? '/settings/profile' : route('developer.apps.edit', $client));
        $page->attach($field, $notAPicture)->press($button)->assertSee('This file is not a picture Aether can read.');

        // The test server cannot read uploaded files, so the file is caught as it leaves the page.
        $page->script('window.sentFile = new Promise((resolve) => { XMLHttpRequest.prototype.send = (body) => resolve(body.get("'.$field.'")); }); null');
        $page->attach($field, $large)->press($button);
        $sent = $page->script('window.sentFile.then(async (file) => { const picture = await createImageBitmap(file); return { width: picture.width, height: picture.height, type: file.type, accepted: file.size <= 2048 * 1024 }; })');
        expect($sent)->toEqual(['width' => 512, 'height' => 384, 'type' => 'image/png', 'accepted' => true]);
    } finally {
        unlink($large);
        unlink($notAPicture);
    }
})->with([['avatar', 'Save profile'], ['logo', 'Save settings']]);

it('shows its own hover message in place of the browser’s', function (): void {
    $user = User::factory()->create(['is_developer' => true]);
    $client = oauthClientFixture($user, true);
    Consent::create(['user_id' => $user->id, 'client_id' => $client->id, 'scopes' => ['openid'], 'granted_at' => now()]);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);

    $shown = fn (string $button) => "(() => { const tip = document.querySelector('{$button} .tooltip'); const box = tip.getBoundingClientRect(); return getComputedStyle(tip).visibility === 'visible' && box.top >= 0 && box.left >= 0 && box.right <= document.documentElement.clientWidth; })()";
    $untitled = "document.querySelectorAll('[title]').length";

    openStill('/')->resize(1280, 900)->hover('[data-theme-toggle]')->assertScript($shown('[data-theme-toggle]'))->assertScript($untitled, 0)
        ->click('[data-theme-toggle]')
        ->assertScript("(() => { const toggle = document.querySelector('[data-theme-toggle]'); return toggle.querySelector('.tooltip').textContent === toggle.getAttribute('aria-label'); })()");

    openStill(route('developer.apps.edit', $client))->press('Add another return address')->hover('[aria-label="Remove return address 2"]')
        ->assertScript($shown('[aria-label="Remove return address 2"]'))->assertScript($untitled, 0);

    openStill('/security/connected-apps')->resize(1280, 900)->hover('[data-tooltip]')
        ->assertScript("getComputedStyle(document.querySelector('time'), '::after').content.includes('".now()->year."')")->assertScript($untitled, 0)->assertNoSmoke();
});
