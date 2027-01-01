<?php

namespace App\Console\Commands;

use App\Actions\Maintenance\EraseDeletedAccounts;
use App\Enums\AccountChange;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\OAuthClient;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use App\Support\FriendlyDate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** For a justified request to delete someone else's account. Server only, no waiting time. */
class DeleteAccount extends Command
{
    protected $signature = 'account:delete {email : The email address of the account}';

    protected $description = 'Erase one account at once, when its owner cannot do it';

    public function handle(EraseDeletedAccounts $eraser): int
    {
        $email = strtolower(trim($this->argument('email')));
        $user = User::query()->where('email', $email)->whereNull('anonymized_at')->first();
        $refusal = match (true) {
            $user === null => 'No account uses this address.',
            // So one person with access to the server cannot remove an administrator on their own.
            $user->is_admin && $user->suspended_at === null => 'This account is an administrator. Another administrator has to suspend it first in Administration → Users.',
            OAuthClient::where('owner_type', $user->getMorphClass())->where('owner_id', $user->id)->where('revoked', false)->exists() => 'This person still has apps. Delete them first in Administration → Applications.',
            default => null,
        };
        if ($refusal !== null) {
            $this->error($refusal);

            return self::FAILURE;
        }

        $this->line("{$user->name} <{$email}>, joined {$user->created_at->format('j F Y')}.");
        // A suspension is what keeps the address taken, and erasing frees it.
        if ($user->suspended_at !== null) {
            $this->warn('This account is suspended. After deleting it, the same address can register again.');
        }
        $this->line('Check first that the request is genuine.');
        if (! $this->confirm("Delete the account of {$email} now? This cannot be undone.")) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($email, $eraser): void {
            $locked = User::query()->where('email', $email)->lockForUpdate()->firstOrFail();
            $locked->forceFill(['deletion_requested_at' => now(), 'deletion_due_at' => now()])->save();
            // It checks for an app and the role once more, and everything above rolls back if one appeared.
            $eraser->erase($locked->id);
            AuditLog::create(['target_user_id' => $locked->id, 'event' => OAuthAuditEvent::AccountDeletionRequested, 'details' => ['by' => 'server command']]);
            // Sent to the address itself: the account no longer has it when the queue sends the email.
            if ($locked->hasVerifiedEmail()) {
                Notification::route('mail', $email)->notify(new AccountSecurityChanged(AccountChange::AccountDeleted, FriendlyDate::inUtc(now())));
            }
        });
        $this->info('The account is erased.'.($user->hasVerifiedEmail() ? ' An email tells its former address.' : ''));

        return self::SUCCESS;
    }
}
