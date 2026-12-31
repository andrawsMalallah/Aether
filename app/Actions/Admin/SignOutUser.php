<?php

namespace App\Actions\Admin;

use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\RevokeAccountAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SignOutUser
{
    public function __construct(private RevokeAccountAccess $access) {}

    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('signOut', $locked);
            $this->access->signOut($locked);
            AuditLog::create(['user_id' => auth()->id(), 'target_user_id' => $locked->id, 'event' => OAuthAuditEvent::UserSignedOut]);
        });
    }
}
