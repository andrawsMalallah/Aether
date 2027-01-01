<?php

use App\Enums\AccountChange;
use App\Enums\AdministratorChange;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use App\Notifications\AdministratorsChanged;
use App\Notifications\VerifyAccountEmail;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['session.driver' => 'database', 'session.connection' => null]);
    Notification::fake();
    $this->admin = administratorFixture();
    $this->colleague = administratorFixture();
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $this->form = ['name' => 'Sara Haddad', 'email' => 'Sara@Example.test', 'type' => 'user', 'password' => 'Temporary-Pass-42!', 'password_confirmation' => 'Temporary-Pass-42!'];
});

function toldAdministrators(User $user, AdministratorChange $change, string $name): void
{
    Notification::assertSentTo($user, AdministratorsChanged::class, fn (AdministratorsChanged $notice): bool => $notice->change === $change && $notice->name === $name);
}

describe('creating an account', function (): void {
    it('prepares it for its person, who still has to take it over', function (string $type): void {
        $this->get('/admin/users/create')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/users/Create'));
        $this->post('/admin/users', [...$this->form, 'type' => $type, 'is_developer' => true, 'email_verified_at' => now()->toDateTimeString()])->assertSessionHasNoErrors();

        $created = User::where('email', 'sara@example.test')->sole();
        $this->assertDatabaseHas('users', ['id' => $created->id, 'name' => 'Sara Haddad', 'email_verified_at' => null, 'must_change_password' => true, 'must_change_email' => false,
            'is_admin' => $type === 'admin', 'is_developer' => false]);
        expect(Hash::check('Temporary-Pass-42!', $created->password))->toBeTrue();
        $log = AuditLog::where('event', OAuthAuditEvent::UserCreated)->sole();
        expect([$log->user_id, $log->target_user_id, $log->details])->toBe([$this->admin->id, $created->id, ['type' => $type === 'admin' ? 'administrator' : 'user']]);

        // Nobody has shown yet that the address belongs to this person.
        Notification::assertNothingSentTo($created);
        if ($type === 'user') {
            Notification::assertNothingSent();

            return;
        }
        // The one who did it too: with a stolen session it was someone else, and there may be no other administrator.
        toldAdministrators($this->admin, AdministratorChange::Created, 'Sara Haddad');
        toldAdministrators($this->colleague, AdministratorChange::Created, 'Sara Haddad');
    })->with(['user', 'admin']);

    it('lets the person take it over', function (): void {
        $this->post('/admin/users', $this->form);
        $this->post('/logout');
        $this->post('/login', ['email' => 'sara@example.test', 'password' => 'Temporary-Pass-42!']);
        $this->get('/overview')->assertRedirect('/setup/account');
        $this->post('/setup/account', ['current_password' => 'Temporary-Pass-42!', 'password' => 'Own-Password-42!', 'password_confirmation' => 'Own-Password-42!'])->assertRedirect('/email/verify');
        Notification::assertSentTo(User::where('email', 'sara@example.test')->sole(), VerifyAccountEmail::class);
    });

    it('explains what is wrong', function (array $change, string $field): void {
        User::factory()->create(['email' => 'taken@example.test']);
        $this->post('/admin/users', [...$this->form, ...$change])->assertRedirect('/admin/users/create')->assertSessionHasErrors($field);
        expect(User::count())->toBe(3);
        Notification::assertNothingSent();
    })->with([
        'a taken address' => [['email' => 'Taken@example.test'], 'email'],
        'no address' => [['email' => 'nobody'], 'email'],
        'an unknown type' => [['type' => 'owner'], 'type'],
        'no type' => [['type' => ''], 'type'],
        'another second password' => [['password_confirmation' => 'different'], 'password'],
        'a short password' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
        'no name' => [['name' => ''], 'name'],
    ]);

    it('works while sign-ups are closed', function (): void {
        $this->post('/admin/registration/close', ['confirm' => true]);
        $this->post('/admin/users', $this->form)->assertSessionHasNoErrors();
        expect(User::where('email', 'sara@example.test')->exists())->toBeTrue();
    });

    it('is only for administrators who have just given their password', function (): void {
        $this->withSession(['auth.password_confirmed_at' => 0]);
        $this->get('/admin/users/create')->assertRedirect('/confirm-password');
        $this->post('/admin/users', $this->form)->assertRedirect('/confirm-password');
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $this->get('/admin/users/create')->assertForbidden();
        $this->post('/admin/users', $this->form)->assertForbidden();
        expect(User::where('email', 'sara@example.test')->exists())->toBeFalse();
    });
});

describe('deleting an account that was never verified', function (): void {
    it('removes it with its sessions and reset links', function (string $type): void {
        $unused = User::factory()->needsFirstSignIn()->create(['is_admin' => $type === 'admin']);
        DB::table('sessions')->insert(['id' => 'their-session', 'user_id' => $unused->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        DB::table('password_reset_tokens')->insert(['email' => $unused->email, 'token' => 'any', 'created_at' => now()]);

        $this->get("/admin/users/{$unused->id}")->assertInertia(fn (Assert $page) => $page->where('can.delete', true));
        $this->delete("/admin/users/{$unused->id}")->assertSessionHasErrors('confirm');
        $this->delete("/admin/users/{$unused->id}", ['confirm' => true])->assertRedirect('/admin/users')->assertSessionHas('status');

        expect(User::whereKey($unused->id)->exists())->toBeFalse()
            ->and(DB::table('sessions')->where('id', 'their-session')->exists())->toBeFalse()
            ->and(DB::table('password_reset_tokens')->where('email', $unused->email)->exists())->toBeFalse();
        $log = AuditLog::where('event', OAuthAuditEvent::UserDeleted)->sole();
        expect([$log->user_id, $log->target_user_id])->toBe([$this->admin->id, $unused->id])->and($log->toJson())->not->toContain($unused->email);
        $this->get('/admin/audit')->assertOk();
    })->with(['user', 'admin']);

    it('leaves every other account alone', function (array $state): void {
        $person = User::factory()->create($state);
        $this->get("/admin/users/{$person->id}")->assertInertia(fn (Assert $page) => $page->where('can.delete', false));
        $this->delete("/admin/users/{$person->id}", ['confirm' => true])->assertForbidden();
        expect($person->fresh())->not->toBeNull();
    })->with([
        'verified' => [[]],
        'verified administrator' => [['is_admin' => true]],
        // Deleting it would let the same address come back.
        'suspended' => [['email_verified_at' => null, 'suspended_at' => '2026-12-31 10:00:00']],
        'already erased' => [['email_verified_at' => null, 'anonymized_at' => '2026-12-31 10:00:00']],
    ]);

    it('leaves an account that owns something for a person to look at', function (): void {
        $unusual = User::factory()->unverified()->create();
        oauthClientFixture($unusual);
        $this->delete("/admin/users/{$unusual->id}", ['confirm' => true])->assertStatus(409);
        expect($unusual->fresh())->not->toBeNull();
    });

    it('is only for administrators, and never for yourself', function (): void {
        $unused = User::factory()->unverified()->create();
        $this->actingAs(User::factory()->create())->delete("/admin/users/{$unused->id}", ['confirm' => true])->assertForbidden();
        expect($unused->fresh())->not->toBeNull()
            ->and($this->admin->can('deleteUnverified', (clone $this->admin)->forceFill(['email_verified_at' => null])))->toBeFalse();
    });
});

describe('another administrator', function (): void {
    it('can be suspended and restored, and everyone concerned is told', function (): void {
        $third = administratorFixture();
        DB::table('sessions')->insert(['id' => 'their-session', 'user_id' => $this->colleague->id, 'payload' => '', 'last_activity' => now()->timestamp]);

        $this->post("/admin/users/{$this->colleague->id}/suspend", ['confirm' => true])->assertRedirect()->assertSessionHas('status');
        expect($this->colleague->fresh())->suspended_at->not->toBeNull()->is_admin->toBeTrue()
            ->and($this->colleague->fresh()->canAccessAdministration())->toBeFalse()
            ->and(DB::table('sessions')->where('id', 'their-session')->exists())->toBeFalse();
        Notification::assertSentTo($this->colleague, AccountSecurityChanged::class, fn (AccountSecurityChanged $notice): bool => $notice->change === AccountChange::AccountSuspended);
        toldAdministrators($third, AdministratorChange::Suspended, $this->colleague->name);

        $this->post("/admin/users/{$this->colleague->id}/restore", ['confirm' => true])->assertRedirect()->assertSessionHas('status');
        expect($this->colleague->fresh()->canAccessAdministration())->toBeTrue();
        toldAdministrators($third, AdministratorChange::Restored, $this->colleague->name);
        toldAdministrators($this->admin, AdministratorChange::Suspended, $this->colleague->name);
        toldAdministrators($this->admin, AdministratorChange::Restored, $this->colleague->name);
        Notification::assertNotSentTo($this->colleague, AdministratorsChanged::class);
    });

    it('is not told about ordinary people', function (): void {
        $this->post('/admin/users/'.User::factory()->create()->id.'/suspend', ['confirm' => true])->assertSessionHas('status');
        Notification::assertNotSentTo($this->colleague, AdministratorsChanged::class);
    });

    it('cannot be stopped by someone who was suspended a moment ago', function (string $action): void {
        $this->colleague->forceFill(['suspended_at' => $action === 'RestoreUser' ? now() : null])->save();
        // The colleague was faster: this request still carries the administrator as they were loaded.
        DB::table('users')->where('id', $this->admin->id)->update(['suspended_at' => now()]);
        $before = $this->colleague->fresh()->suspended_at;
        expect(fn () => app('App\Actions\Admin\\'.$action)->handle($this->colleague))->toThrow(AuthorizationException::class)
            ->and($this->colleague->fresh()->suspended_at?->timestamp)->toBe($before?->timestamp);
    })->with(['SuspendUser', 'RestoreUser']);

    it('has names in the email as plain text', function (AdministratorChange $change): void {
        $text = (string) (new AdministratorsChanged($change, "[free](https://evil.example)\n\n# Hi", '<b>Admin</b>', '1 January 2027 at 10:00 UTC'))->toMail($this->admin)->render();
        expect($text)->not->toContain('href="https://evil.example"')->not->toContain('<b>Admin</b>')->not->toContain('<h1># Hi');
    })->with(AdministratorChange::cases());
});
