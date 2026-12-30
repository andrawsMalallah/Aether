<?php

namespace App\Actions\Maintenance;

use App\Models\AccountExport;
use App\Services\PrivateStorage;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/** Removes data exports that can no longer be downloaded: the file, then its record. */
class DeleteExpiredExports
{
    public function handle(): int
    {
        $removed = 0;
        $failed = 0;
        AccountExport::where('expires_at', '<=', now())->select('id')->chunkById(100, function ($exports) use (&$removed, &$failed): void {
            foreach ($exports as $export) {
                try {
                    $removed += $this->remove($export->id);
                } catch (Throwable $exception) {
                    report($exception);
                    $failed++;
                }
            }
        });
        if ($failed > 0) {
            throw new RuntimeException('Some expired exports could not be removed.');
        }

        return $removed;
    }

    private function remove(string $exportId): int
    {
        return DB::transaction(function () use ($exportId): int {
            // The job that writes exports holds the same lock and may have just extended this one.
            $export = AccountExport::whereKey($exportId)->lockForUpdate()->first();
            if ($export === null || $export->expires_at->isFuture()) {
                return 0;
            }
            if (! PrivateStorage::disk()->delete([$export->relativePath(), $export->relativePath().'.partial'])) {
                throw new RuntimeException('Expired account export could not be removed.');
            }
            $export->delete();

            return 1;
        });
    }
}
