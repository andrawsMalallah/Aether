<?php

use App\Actions\Admin\ListUsers;
use App\Http\Resources\AdminUserResource;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = User::factory()->create(['is_admin' => true, 'two_factor_secret' => Crypt::encryptString('user-test-only'), 'two_factor_confirmed_at' => now()]);
});

it('requires verified admin and confirmed two factor on both pages', function (): void {
    foreach (['/admin/users', '/admin/users/'.$this->admin->id] as $url) {
        auth()->forgetGuards();
        $this->get($url)->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['is_developer' => true]))->get($url)->assertForbidden();
        $this->get($url, inertiaHeaders())->assertForbidden();
        $this->admin->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($this->admin)->get($url)->assertRedirect('/email/verify');
        $this->admin->forceFill(['email_verified_at' => now(), 'two_factor_confirmed_at' => null])->save();
        $this->get($url)->assertRedirect(route('account.security'));
        $this->get($url, inertiaHeaders())->assertRedirect(route('account.security'));
        $this->admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->post($url)->assertStatus(405);
        $this->delete($url)->assertStatus(405);
    }
});

it('combines literal name or email search with overlapping roles and verification', function (): void {
    $target = User::factory()->create(['name' => 'Literal%_! account', 'email' => 'matching@example.test', 'is_admin' => true, 'is_developer' => true]);
    User::factory()->create(['name' => 'LiteralXXX account', 'is_developer' => true]);
    User::factory()->unverified()->create(['name' => 'Literal%_! unverified', 'is_developer' => true]);
    $this->actingAs($this->admin);
    foreach (['admin', 'developer'] as $role) {
        $this->get('/admin/users?'.http_build_query(['search' => '%_!', 'role' => $role, 'verification' => 'verified']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/users/Index')
            ->where('users.total', 1)->where('users.data.0.id', $target->id));
    }
    $this->get('/admin/users?search=MATCHING%40EXAMPLE')->assertInertia(fn (Assert $page) => $page->where('users.total', 1));
    $this->get('/admin/users?role=user')->assertInertia(fn (Assert $page) => $page->where('users.total', 0));
    $this->get('/admin/users?verification=unverified')->assertInertia(fn (Assert $page) => $page->where('users.total', 1));
});

it('paginates with preserved filters and selects safe list fields', function (): void {
    User::factory()->count(16)->create(['is_developer' => true]);
    $response = $this->actingAs($this->admin)->get('/admin/users?role=developer')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('users.total', 16)->has('users.data', 15));
    parse_str(parse_url(inertiaProps($response)['users']['next_page_url'], PHP_URL_QUERY), $query);
    expect($query)->toBe(['role' => 'developer', 'page' => '2']);
    $record = app(ListUsers::class)->handle()->first();
    expect($record->getAttributes())->not->toHaveKeys(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token']);
});

it('escapes identity and app text and exposes only safe detail metadata', function (): void {
    $target = User::factory()->create(['name' => '<script>identity</script>', 'two_factor_secret' => Crypt::encryptString('private-marker'), 'two_factor_confirmed_at' => now()]);
    $client = oauthClientFixture($target, true);
    $client->forceFill(['name' => '<script>owned</script>'])->save();
    $other = oauthClientFixture(User::factory()->create(), true);
    $other->forceFill(['name' => 'unrelated-app-marker'])->save();
    $response = $this->actingAs($this->admin)->get('/admin/users/'.$target->id)->assertOk()
        ->assertDontSee('<script>identity</script>', false)
        ->assertInertia(fn (Assert $page) => $page->component('admin/users/Show')
            ->where('user.name', '<script>identity</script>')->where('twoFactorEnabled', true)
            ->has('applications.data', 1)->where('applications.data.0.id', $client->id)->where('applications.data.0.name', '<script>owned</script>'));
    assertPageLacks($response, 'unrelated-app-marker', $target->password, $target->two_factor_secret, 'private-marker');
    expect(array_keys((new AdminUserResource($target))->resolve()))->toBe(['id', 'name', 'email', 'avatar_url', 'verified', 'suspended', 'roles', 'joined_at']);
    expect(Gate::forUser($this->admin)->allows('update', $target))->toBeFalse();
});

it('paginates apps and respects polymorphic ownership', function (): void {
    $target = User::factory()->create();
    foreach (range(1, 13) as $index) {
        oauthClientFixture($target, true);
    }
    $foreign = oauthClientFixture($target, true);
    $foreign->forceFill(['owner_type' => 'different-owner-type'])->save();
    $this->actingAs($this->admin)->get('/admin/users/'.$target->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('applications.total', 13)->has('applications.data', 12));
    $this->get('/admin/users/'.$target->id.'?page=2')->assertInertia(fn (Assert $page) => $page->has('applications.data', 1));
    $this->get('/admin/users/99999999')->assertNotFound();
});

it('rejects malformed query filters safely', function (array $filters): void {
    $this->actingAs($this->admin)->get('/admin/users?'.http_build_query($filters))->assertRedirect(route('admin.users.index'))->assertSessionHasErrors();
})->with([
    [['search' => ['bad']]], [['role' => ['admin']]], [['role' => 'owner']],
    [['verification' => ['verified']]], [['verification' => 'yes']], [['page' => 0]], [['page' => ['1']]],
]);

it('treats out of range user route identifiers as missing', function (string $identifier): void {
    $this->actingAs($this->admin)->get('/admin/users/'.$identifier)->assertNotFound();
})->with([
    'above bigint maximum' => '9223372036854775808',
    'very long identifier' => str_repeat('9', 100),
    'padded overflow' => '0009223372036854775808',
]);

it('resolves valid user identifiers at the integer boundary and with leading zeroes', function (): void {
    $boundary = User::factory()->create(['id' => '9223372036854775807']);
    $this->actingAs($this->admin);
    foreach ([(string) $this->admin->id, '000'.$this->admin->id, (string) $boundary->id, '000'.$boundary->id] as $identifier) {
        $this->get('/admin/users/'.$identifier)->assertOk();
    }
});

it('enforces policies when actions are called directly', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    expect(Gate::allows('administer', $this->admin))->toBeFalse();
    app(ListUsers::class)->handle();
})->throws(AuthorizationException::class);

it('shows a person’s photo to administrators only, without letting it be stored', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('avatars/someone.png', UploadedFile::fake()->image('someone.png')->getContent());
    $person = User::factory()->create();
    $person->forceFill(['avatar_path' => 'avatars/someone.png'])->save();
    $url = route('admin.users.avatar', $person);

    auth()->logout();
    $this->get($url)->assertRedirect('/login');
    $this->actingAs(User::factory()->create(['is_developer' => true]))->get($url)->assertForbidden();
    $this->actingAs($this->admin)->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->get(route('admin.users.avatar', User::factory()->create()))->assertNotFound();
});
