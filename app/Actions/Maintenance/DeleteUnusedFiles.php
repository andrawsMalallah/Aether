<?php

namespace App\Actions\Maintenance;

use App\Models\AccountExport;
use App\Models\OAuthClient;
use App\Models\User;
use App\Services\PrivateStorage;
use Generator;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Removes stored files that no record names: replaced logos and photos, and leftovers of interrupted work.
 * Two environments must therefore never share a bucket and prefix: each would remove the other's files.
 */
class DeleteUnusedFiles
{
    public function handle(): int
    {
        return $this->sweep('avatars', fn (Collection $paths): Collection => User::whereIn('avatar_path', $paths)->pluck('avatar_path'))
            // A deleted app keeps its record, and with it its logo, for as long as it can be restored.
            + $this->sweep('oauth-client-logos', fn (Collection $paths): Collection => OAuthClient::query()->whereIn('logo_path', $paths)->pluck('logo_path'))
            + $this->sweep('account-exports', $this->exportFilesInUse(...));
    }

    /** @param callable(Collection<int, string>): Collection<int, string> $inUse */
    private function sweep(string $folder, callable $inUse): int
    {
        // An upload saves its file before the record that names it, so new files are left alone for a day.
        $limit = now()->subDay()->timestamp;
        $removed = 0;
        $files = LazyCollection::make(function () use ($folder, $limit): Generator {
            foreach (PrivateStorage::disk()->getDriver()->listContents($folder, false) as $file) {
                if ($file->isFile() && $file->lastModified() !== null && $file->lastModified() < $limit) {
                    yield $file->path();
                }
            }
        });

        foreach ($files->chunk(500) as $chunk) {
            $paths = $chunk->values()->collect();
            $unused = $paths->diff($inUse($paths))->values();
            if ($unused->isEmpty()) {
                continue;
            }
            if (! PrivateStorage::disk()->delete($unused->all())) {
                throw new RuntimeException('Some unused files could not be removed.');
            }
            $removed += $unused->count();
        }

        return $removed;
    }

    /**
     * @param  Collection<int, string>  $paths
     * @return Collection<int, string>
     */
    private function exportFilesInUse(Collection $paths): Collection
    {
        // Export files are named after their record's ID. A file with any other name is not ours to judge.
        $exportId = fn (string $path): string => Str::before(basename($path), '.');
        $named = $paths->filter(fn (string $path): bool => Str::isUuid($exportId($path)));
        $kept = AccountExport::whereIn('id', $named->map($exportId)->unique()->values())->pluck('id');

        return $paths->filter(fn (string $path): bool => ! $named->contains($path) || $kept->contains($exportId($path)));
    }
}
