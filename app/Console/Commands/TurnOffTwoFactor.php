<?php

namespace App\Console\Commands;

use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\RevokeAccountAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

/** The last way in for someone who lost their phone and their recovery codes. Not offered on the website. */
class TurnOffTwoFactor extends Command
{
    protected $signature = 'account:turn-off-two-factor {email : The email address of the account}';

    protected $description = 'Turn off two-factor authentication for one account, after a lost phone';

    public function handle(DisableTwoFactorAuthentication $disable, RevokeAccountAccess $access): int
    {
        $email = strtolower(trim($this->argument('email')));
        if (User::query()->where('email', $email)->first()?->hasEnabledTwoFactorAuthentication() !== true) {
            $this->error('No account with this address uses two-factor authentication.');

            return self::FAILURE;
        }
        $this->line('Check first that the request really comes from the owner of the account.');
        if (! $this->confirm("Turn off two-factor authentication for {$email}?")) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($email, $disable, $access): void {
            $user = User::query()->where('email', $email)->lockForUpdate()->firstOrFail();
            $access->signOut($user);
            // Its event also sends the owner an email.
            $disable($user);
            $user->forceFill(['two_factor_replacement_secret' => null])->save();
            AuditLog::create(['target_user_id' => $user->id, 'event' => OAuthAuditEvent::TwoFactorDisabled, 'details' => ['by' => 'server command']]);
        });
        $this->info('Two-factor authentication is off. The person can sign in with the password alone and should set it up again.');

        return self::SUCCESS;
    }
}
