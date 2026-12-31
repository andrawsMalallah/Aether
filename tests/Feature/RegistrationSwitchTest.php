<?php

use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    $this->admin = administratorFixture();
});

function switchRegistration(object $test, string $direction, array $data = ['confirm' => true]): object
{
    return $test->actingAs($test->admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->post(route('admin.registration.'.$direction), $data);
}

/** @return array<string, string> */
function newPerson(): array
{
    return ['name' => 'New person', 'email' => 'new@example.test', 'password' => 'New-Password-42!', 'password_confirmation' => 'New-Password-42!', 'terms' => '1'];
}

it('is open until an administrator closes it', function (): void {
    $this->get('/register')->assertInertia(fn (Assert $page) => $page->component('auth/Register')->where('open', true));
    $this->post('/register', newPerson())->assertRedirect('/login');
    expect(User::where('email', 'new@example.test')->exists())->toBeTrue();
});

it('makes no new account while closed, and lets people with an account in', function (): void {
    switchRegistration($this, 'close')->assertRedirect(route('admin.users.index'))->assertSessionHas('status');
    $this->post('/logout');

    $this->get('/register')->assertInertia(fn (Assert $page) => $page->where('open', false));
    $this->post('/register', newPerson())->assertRedirect('/register');
    expect(User::where('email', 'new@example.test')->exists())->toBeFalse();
    Notification::assertNothingSent();

    $member = User::factory()->create();
    $this->post('/login', ['email' => $member->email, 'password' => 'password'])->assertRedirect();
    $this->assertAuthenticatedAs($member);
});

it('answers the same for a known address while closed', function (): void {
    switchRegistration($this, 'close');
    $this->post('/logout');
    $this->post('/register', [...newPerson(), 'email' => $this->admin->email])->assertRedirect('/register')->assertSessionHasNoErrors();
});

it('opens again', function (): void {
    switchRegistration($this, 'close');
    switchRegistration($this, 'open')->assertRedirect(route('admin.users.index'));
    $this->post('/logout');
    $this->post('/register', newPerson())->assertRedirect('/login');
    expect(User::where('email', 'new@example.test')->exists())->toBeTrue();
});

it('records who changed it, and nothing when nothing changed', function (): void {
    foreach (['close', 'close', 'open', 'open'] as $direction) {
        switchRegistration($this, $direction);
    }
    expect(AuditLog::orderBy('id')->get(['user_id', 'event'])->map(fn (AuditLog $log): array => [$log->user_id, $log->event])->all())
        ->toBe([[$this->admin->id, OAuthAuditEvent::RegistrationClosed], [$this->admin->id, OAuthAuditEvent::RegistrationOpened]]);
});

it('shows administrators whether it is open', function (): void {
    $list = fn () => $this->actingAs($this->admin)->get(route('admin.users.index'));
    $list()->assertInertia(fn (Assert $page) => $page->where('registrationOpen', true));
    switchRegistration($this, 'close');
    $list()->assertInertia(fn (Assert $page) => $page->where('registrationOpen', false));
});

it('needs an administrator, a recent password and a clear yes', function (string $direction): void {
    $this->post(route('admin.registration.'.$direction), ['confirm' => true])->assertRedirect('/login');
    $this->actingAs(User::factory()->create(['is_developer' => true]))->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->post(route('admin.registration.'.$direction), ['confirm' => true])->assertForbidden();
    switchRegistration($this, $direction, [])->assertSessionHasErrors('confirm');
    $this->withSession(['auth.password_confirmed_at' => 0])->post(route('admin.registration.'.$direction), ['confirm' => true])
        ->assertRedirect(route('password.confirm'));
    expect(AuditLog::count())->toBe(0);
})->with(['close', 'open']);
