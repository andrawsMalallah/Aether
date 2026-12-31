<?php

namespace App\Console\Commands;

use App\Actions\Maintenance\DeleteExpiredExports;
use App\Actions\Maintenance\DeleteOldRecords;
use App\Actions\Maintenance\DeleteUnusedFiles;
use App\Actions\Maintenance\DeleteUnverifiedAccounts;
use App\Actions\Maintenance\EraseDeletedAccounts;
use App\Actions\Maintenance\EraseDeletedApplications;
use Illuminate\Console\Command;
use Throwable;

/** Safe to run by hand at any time, also twice or while the scheduled run is busy. */
class CleanUp extends Command
{
    protected $signature = 'cleanup:run';

    protected $description = 'Remove old records, abandoned and deleted accounts, and unused files';

    public function handle(EraseDeletedAccounts $deletedAccounts, EraseDeletedApplications $deletedApplications, DeleteUnverifiedAccounts $unverifiedAccounts,
        DeleteExpiredExports $exports, DeleteOldRecords $records, DeleteUnusedFiles $files): int
    {
        $steps = [
            'Deleted accounts erased' => $deletedAccounts->handle(...),
            'Deleted apps' => $deletedApplications->handle(...),
            'Accounts never verified' => $unverifiedAccounts->handle(...),
            'Expired data exports' => $exports->handle(...),
            'Expired sessions' => $records->sessions(...),
            'Expired password resets' => $records->passwordResets(...),
            'Old sign-in codes' => $records->signInCodes(...),
            'Old tokens' => $records->tokens(...),
            'Audit log entries' => $records->auditLogs(...),
            'Failed jobs' => $records->failedJobs(...),
            'Expired cache entries' => $records->cacheEntries(...),
            // Last, because the steps above can leave files without a record.
            'Unused files' => $files->handle(...),
        ];
        $result = self::SUCCESS;
        foreach ($steps as $label => $step) {
            try {
                $this->line($label.': '.$step());
            } catch (Throwable $exception) {
                report($exception);
                $this->error($label.': not finished. The log has the details.');
                $result = self::FAILURE;
            }
        }

        return $result;
    }
}
