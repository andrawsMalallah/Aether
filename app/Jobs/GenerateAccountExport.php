<?php

namespace App\Jobs;

use App\Enums\AccountExportStatus;
use App\Enums\OAuthAuditEvent;
use App\Models\AccountExport;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountExportReady;
use App\Services\AccountExportWriter;
use App\Services\PrivateStorage;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Throwable;

class GenerateAccountExport implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public int $backoff = 30;

    public bool $failOnTimeout = true;

    public function __construct(public readonly string $exportId) {}

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        // Keep retries from racing artifact cleanup or notification dispatch after
        // the database transaction ends. The lock outlives this job's timeout.
        return [(new WithoutOverlapping('account-export:'.$this->exportId))->releaseAfter(30)->expireAfter(90)];
    }

    public function handle(AccountExportWriter $writer): void
    {
        $export = AccountExport::find($this->exportId);
        if ($export === null) {
            return;
        }
        $stream = tmpfile();
        if ($stream === false) {
            throw new RuntimeException('Account export storage is unavailable.');
        }
        try {
            $owner = $this->collect($export, $writer, $stream);
            if ($owner !== null && $export->status === AccountExportStatus::Pending) {
                $owner = $this->publish($export, $stream);
            }
        } finally {
            fclose($stream);
        }
        // A notification transport failure must never delete an already committed export.
        if ($owner !== null) {
            $owner->notify(new AccountExportReady($export->id));
            // A dispatch outage leaves a retryable ready-to-notify state. Never rebuild
            // or extend the expiry of an already completed file when retrying mail.
            AccountExport::whereKey($export->id)->where('status', AccountExportStatus::ReadyToNotify)->update(['status' => AccountExportStatus::Ready]);
        }
    }

    /**
     * Writes the owner's data to a local file. Returns the owner, or null when there is nothing left to do.
     *
     * @param  resource  $stream
     */
    private function collect(AccountExport $export, AccountExportWriter $writer, mixed $stream): ?User
    {
        return DB::transaction(function () use ($export, $writer, $stream): ?User {
            $owner = $this->lockOwner($export);
            // One row lock serializes duplicate delivery, retries and expiry cleanup.
            $locked = AccountExport::whereKey($export->id)->lockForUpdate()->firstOrFail();
            $export->status = $locked->status;
            if (! in_array($locked->status, [AccountExportStatus::Pending, AccountExportStatus::ReadyToNotify], true)) {
                return null;
            }
            if (! $locked->expires_at->isFuture()) {
                if (! $this->removeFiles($locked)) {
                    throw new RuntimeException('Expired account export could not be removed.');
                }
                $locked->update(['status' => AccountExportStatus::Expired]);

                return null;
            }
            // Never regenerate erased data.
            if ($owner === null || Gate::forUser($owner)->denies('create', AccountExport::class)) {
                $locked->update(['status' => AccountExportStatus::Failed]);

                return null;
            }
            if ($locked->status === AccountExportStatus::Pending) {
                $writer->write($owner, $stream);
                if (! rewind($stream)) {
                    throw new RuntimeException('Account export could not be completed.');
                }
            }

            return $owner;
        });
    }

    /**
     * Uploads the file, then marks the export ready. The upload holds no database lock: slow storage would
     * otherwise stop the owner from signing in. So whether the export is still wanted is checked again after it.
     *
     * @param  resource  $stream
     */
    private function publish(AccountExport $export, mixed $stream): ?User
    {
        try {
            if (! PrivateStorage::disk()->put($export->relativePath(), $stream, ['visibility' => 'private'])) {
                throw new RuntimeException('Account export could not be completed.');
            }
            $owner = DB::transaction(function () use ($export): ?User {
                $owner = $this->lockOwner($export);
                $locked = AccountExport::whereKey($export->id)->lockForUpdate()->first();
                if ($locked?->status !== AccountExportStatus::Pending) {
                    return null;
                }
                if ($owner === null || Gate::forUser($owner)->denies('create', AccountExport::class)) {
                    $locked->update(['status' => AccountExportStatus::Failed]);

                    return null;
                }
                $locked->update(['status' => AccountExportStatus::ReadyToNotify, 'completed_at' => now(), 'expires_at' => now()->addDay()]);
                AuditLog::create(['user_id' => $owner->id, 'event' => OAuthAuditEvent::AccountExported]);

                return $owner;
            });
        } catch (Throwable $exception) {
            // A failed cleanup is reported on its own, so it cannot hide what went wrong first.
            rescue(fn () => $this->discardUpload($export));
            throw $exception;
        }
        if ($owner === null) {
            $this->discardUpload($export);
        }

        return $owner;
    }

    /** Matches deletion's user-before-export lock order. Never selects credential hashes or second-factor secrets. */
    private function lockOwner(AccountExport $export): ?User
    {
        return User::select(['id', 'name', 'email', 'email_verified_at', 'pending_email', 'pending_email_requested_at',
            'two_factor_confirmed_at', 'is_developer', 'is_admin', 'avatar_path', 'created_at', 'updated_at',
            'deletion_requested_at', 'deletion_due_at', 'anonymized_at', 'suspended_at'])->whereKey($export->user_id)->lockForUpdate()->first();
    }

    private function discardUpload(AccountExport $export): void
    {
        // Another run of this job may have finished the same file while this one was uploading.
        $status = AccountExport::find($export->id)?->status;
        if (in_array($status, [AccountExportStatus::Ready, AccountExportStatus::ReadyToNotify], true)) {
            return;
        }
        if (! $this->removeFiles($export)) {
            throw new RuntimeException('Account export cleanup failed.');
        }
    }

    /** Only files derived from this export's ID are ever removed. */
    private function removeFiles(AccountExport $export): bool
    {
        return PrivateStorage::disk()->delete([$export->relativePath(), $export->relativePath().'.partial']);
    }

    public function failed(?Throwable $exception): void
    {
        DB::transaction(function (): void {
            $export = AccountExport::whereKey($this->exportId)->lockForUpdate()->first();
            if ($export !== null && $export->status === AccountExportStatus::Pending) {
                if (! $this->removeFiles($export)) {
                    throw new RuntimeException('Account export cleanup failed.');
                }
                $export->update(['status' => AccountExportStatus::Failed]);
            }
        });
    }
}
