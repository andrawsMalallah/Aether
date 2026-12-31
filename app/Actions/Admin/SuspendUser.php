<?php

namespace App\Actions\Admin;

use App\Enums\AccountChange;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\OAuthClient;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use App\Services\OAuth\RevokeClientCredentials;
use App\Services\RevokeAccountAccess;
use App\Support\FriendlyDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SuspendUser
{
    public function __construct(private RevokeAccountAccess $access, private RevokeClientCredentials $credentials) {}

    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            // Token requests lock the app first and the person second. The same order here avoids a deadlock.
            $applications = OAuthClient::query()->where('owner_type', $user->getMorphClass())->where('owner_id', $user->id)
                ->orderBy('id')->lockForUpdate()->get();
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('suspend', $locked);
            $locked->forceFill(['suspended_at' => now()])->save();
            $this->access->handle($locked);
            // The apps keep their own status: OAuthClient::usable() stops them for as long as the owner is suspended.
            foreach ($applications as $application) {
                $this->credentials->handle($application);
            }
            AuditLog::create(['user_id' => auth()->id(), 'target_user_id' => $locked->id, 'event' => OAuthAuditEvent::UserSuspended]);
            $locked->notify(new AccountSecurityChanged(AccountChange::AccountSuspended, FriendlyDate::inUtc(now())));
        });
    }
}
