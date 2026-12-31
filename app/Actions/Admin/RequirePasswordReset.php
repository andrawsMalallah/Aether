<?php

namespace App\Actions\Admin;

use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\ResetAccountPassword;
use App\Services\RevokeAccountAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** For an account that someone else may be using: the password they know stops working at once. */
class RequirePasswordReset
{
    public function __construct(private RevokeAccountAccess $access) {}

    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('requirePasswordReset', $locked);
            // Nobody ever learns this password. A requested email change may not be the owner's, so it ends too.
            $locked->forceFill(['password' => Str::random(64), 'pending_email' => null, 'pending_email_requested_at' => null])->save();
            $this->access->handle($locked);
            AuditLog::create(['user_id' => auth()->id(), 'target_user_id' => $locked->id, 'event' => OAuthAuditEvent::PasswordResetRequired]);
            $locked->notify(new ResetAccountPassword(Password::broker()->createToken($locked), requiredByAdministrator: true));
        });
    }
}
