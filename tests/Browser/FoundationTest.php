<?php

use App\Models\Consent;
use App\Models\User;
use App\Services\OAuth\OidcMetadata;
use App\Services\PrivateStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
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
})->with(['light', 'dark'])->with([1280, 375]);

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

it('never shows a scroll bar while a message opens or closes', function (): void {
    $this->actingAs($this->owner)->withSession(['status' => 'Saved for the browser.']);

    // Test browsers hide scroll bars, so this looks for a region that could be scrolled at either end of the movement.
    $scrolls = visit('/overview')->assertSee('Saved for the browser.')->script(<<<'JS'
        (() => {
            const region = document.querySelector('.toasts');
            const message = region.querySelector('.toast');
            const scrollable = () => {
                const { overflowX, overflowY } = getComputedStyle(region);

                return (overflowX !== 'hidden' && region.scrollWidth > region.clientWidth) || (overflowY !== 'hidden' && region.scrollHeight > region.clientHeight);
            };
            const at = (name, moment) => {
                const animation = message.getAnimations().find((candidate) => candidate.animationName === name);
                animation.pause();
                animation.currentTime = moment;

                return scrollable();
            };
            const opening = at('toast-in', 0);
            message.classList.add('toast--leaving');

            return { opening, closing: at('toast-out', 299) };
        })()
        JS);

    expect($scrolls)->toBe(['opening' => false, 'closing' => false]);
});

it('opens the menu on a phone and closes it with Escape', function (): void {
    $page = visit('/')->resize(375, 800)->assertAttribute('.menu-button', 'aria-expanded', 'false');
    $page->click('.menu-button')->assertAttribute('.menu-button', 'aria-expanded', 'true')
        ->assertVisible('#site-nav')
        ->keys('.menu-button', 'Escape')->assertAttribute('.menu-button', 'aria-expanded', 'false');
});

it('slides the phone menu open and closed, and hides it when closed', function (): void {
    $page = visit('/')->resize(375, 800)->assertMissing('#site-nav');

    // Moves the running transition to its middle, so the result does not depend on the speed of the computer.
    $heights = $page->script(<<<'JS'
        (async () => {
            const header = document.querySelector('.site-header');
            const button = document.querySelector('.menu-button');
            const press = async () => {
                button.click();
                await new Promise((resolve) => setTimeout(resolve));
                const transitions = document.querySelector('#site-nav').getAnimations({ subtree: true });
                transitions.forEach((transition) => {
                    transition.pause();
                    transition.currentTime = 100;
                });
                const middle = header.offsetHeight;
                transitions.forEach((transition) => transition.finish());

                return [middle, header.offsetHeight];
            };
            const closed = header.offsetHeight;

            return [closed, ...(await press()), ...(await press())];
        })()
        JS);
    [$closed, $opening, $open, $closing, $closedAgain] = $heights;

    expect($opening)->toBeGreaterThan($closed)->toBeLessThan($open)
        ->and($closing)->toBeGreaterThan($closed)->toBeLessThan($open)
        ->and($closedAgain)->toBe($closed);
    $page->assertMissing('#site-nav');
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
        ->assertSeeIn('.sidebar__face--initials', 'MH')->assertSeeIn('.sidebar [aria-current="page"]', 'Overview')
        // Overview stands alone, so no area starts open; someone who is not an administrator has no Administration area.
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

    openStill('/overview')->assertPresent('.sidebar img.sidebar__face')
        ->assertScript('(async () => { const photo = document.querySelector(".sidebar img.sidebar__face"); await photo.decode(); return photo.naturalWidth > 0; })()')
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

it('shows every public page without script or security policy errors', function (string $path, string $text, string $theme, int $width): void {
    $page = $theme === 'dark' ? visit($path)->inDarkMode() : visit($path)->inLightMode();

    $page->resize($width, 900)->assertSee($text)->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')->assertNoSmoke();
})->with([['/', 'Sign in once.'], ['/terms', 'Draft placeholder'], ['/privacy', 'Draft placeholder']])->with(['light', 'dark'])->with([1280, 375]);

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

it('puts the kinds of application in a row above the connection details', function (int $width): void {
    openStill('/')->resize($width, 900)->assertPresent('.integrate')
        ->assertScript('(() => { const tabs = [...document.querySelectorAll(".integrate__kinds button")].map((tab) => tab.getBoundingClientRect()); const panel = document.querySelector(".integrate__panel").getBoundingClientRect(); return tabs.every((tab, index) => tab.top === tabs[0].top && (index === 0 || tab.left >= tabs[index - 1].right) && tab.bottom <= panel.top); })()')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth');
})->with([1280, 800]);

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

it('lines the page content up with the top bar', function (string $path, string $content, int $width): void {
    $page = openStill($path)->resize($width, 900)->assertPresent($content);
    $edges = $page->script("['.site-header', '{$content}'].map((part) => { const box = document.querySelector(part).getBoundingClientRect(); return [Math.round(box.left), Math.round(box.right)]; })");

    expect($edges[0])->toEqual($edges[1]);
})->with([['/', '.landing-section'], ['/terms', '.page']])->with([1280, 900, 375]);

it('lets the page description use the full width of the cards', function (int $width): void {
    $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    config(['session.driver' => 'database', 'session.connection' => null, 'session.table' => 'sessions']);

    $page = openStill('/security/sessions')->resize($width, 900)->assertPresent('.page-header__description')->assertPresent('.panel');
    $edges = $page->script("['.page-header__description', '.panel'].map((part) => { const box = document.querySelector(part).getBoundingClientRect(); return [Math.round(box.left), Math.round(box.right)]; })");

    expect($edges[0])->toEqual($edges[1]);
})->with([1280, 375]);

it('gives every signed-in page the same text, button and badge sizes', function (int $width): void {
    $person = User::factory()->create(['is_developer' => true]);
    $client = oauthClientFixture($person, true);
    $administrator = User::factory()->create(['is_admin' => true, 'two_factor_secret' => Crypt::encryptString('browser-only'), 'two_factor_confirmed_at' => now()]);
    $sizes = <<<'JS'
        (() => {
            const values = (selector, value) => [...new Set([...document.querySelectorAll('main ' + selector)].filter((part) => part.offsetWidth > 0).map(value))];
            const fontSize = (part) => getComputedStyle(part).fontSize;
            const height = (part) => part.getBoundingClientRect().height.toFixed(1);
            return { title: values('h1', fontSize), cards: values('.panel__header h2', fontSize), rows: values('.record__title', fontSize), notes: values('.muted', fontSize), buttons: values('.button', height), badges: values('.badge', height), back: values('.back-link', fontSize) };
        })()
        JS;
    $expected = ['title' => ['24px'], 'cards' => ['20px'], 'rows' => ['17.6px'], 'notes' => ['14.4px'], 'buttons' => ['38.4'], 'badges' => ['20.0'], 'back' => []];

    $visits = [
        [$person, ['/overview', '/settings/preferences', '/settings/profile', '/security/2fa', '/security/connected-apps', '/security/data', '/security/delete-account', '/developer/apps', '/developer/apps/create', route('developer.apps.show', $client), route('developer.apps.edit', $client)]],
        [$administrator, ['/admin/apps', route('admin.apps.show', $client), '/admin/users', route('admin.users.show', $person), '/admin/audit']],
    ];
    foreach ($visits as [$visitor, $addresses]) {
        $this->actingAs($visitor)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        foreach ($addresses as $address) {
            $measured = openStill($address)->resize($width, 900)->assertPresent('.page-header h1')->script($sizes);

            foreach ($measured as $part => $found) {
                // A page does not have every part, but what it has must match.
                expect($found === [] ? $expected[$part] : $found)->toBe($expected[$part], "{$part} on {$address}");
            }
        }
    }

    // The public legal pages keep their own large heading.
    expect(openStill('/terms')->resize($width, 900)->script('parseFloat(getComputedStyle(document.querySelector("h1")).fontSize)'))->toBeGreaterThan(30);
})->with([1280, 375]);

it('keeps the top bar at one width on short and long pages', function (): void {
    // Test browsers hide scroll bars, so this checks that their space is reserved wherever the bar is shown.
    visit('/terms')->assertScript('getComputedStyle(document.documentElement).scrollbarGutter', 'stable');
    visit('/login')->assertScript('getComputedStyle(document.documentElement).scrollbarGutter', 'auto');
});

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

it('leaves as much room under the account row as above the logo', function (int $width): void {
    $this->actingAs(User::factory()->create());
    $even = "(() => { const box = (part) => document.querySelector(part).getBoundingClientRect(); const side = box('.sidebar'); return Math.abs((box('.sidebar > .brand .mark').top - side.top) - (side.bottom - box('.sidebar__face').bottom)) <= 2; })()";

    openStill('/overview')->resize($width, 800)->assertVisible('.sidebar__face')->assertScript($even);
})->with([1280, 900]);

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

    openStill(route('developer.apps.edit', $client))->press('Add another address')->hover('[aria-label="Remove return address 2"]')
        ->assertScript($shown('[aria-label="Remove return address 2"]'))->assertScript($untitled, 0);

    openStill('/security/connected-apps')->resize(1280, 900)->hover('[data-tooltip]')
        ->assertScript("getComputedStyle(document.querySelector('time'), '::after').content.includes('".now()->year."')")->assertScript($untitled, 0)->assertNoSmoke();
});
