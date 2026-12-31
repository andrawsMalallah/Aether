<?php

namespace App\Actions\Admin;

use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ChangeRegistration
{
    public function handle(bool $open): void
    {
        DB::transaction(function () use ($open): void {
            Gate::authorize('administerAny', User::class);
            // The row must exist before it can be locked, so two administrators cannot both record the same change.
            Setting::query()->createOrFirst(['key' => Setting::REGISTRATION_OPEN], ['value' => true]);
            $setting = Setting::query()->whereKey(Setting::REGISTRATION_OPEN)->lockForUpdate()->firstOrFail();
            if ($setting->getAttribute('value') === $open) {
                return;
            }
            $setting->update(['value' => $open]);
            AuditLog::create(['user_id' => auth()->id(), 'event' => $open ? OAuthAuditEvent::RegistrationOpened : OAuthAuditEvent::RegistrationClosed]);
        });
    }
}
