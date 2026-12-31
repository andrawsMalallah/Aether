<?php

namespace App\Actions\Admin;

use App\Enums\OAuthAppType;
use App\Models\OAuthClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ListApplications
{
    /**
     * @param  array{search?: string|null, status?: string|null, type?: string|null, verification?: string|null}  $filters
     * @return LengthAwarePaginator<int, OAuthClient>
     */
    public function handle(array $filters = []): LengthAwarePaginator
    {
        Gate::authorize('administerAny', OAuthClient::class);

        // The last four decide the owner's name and what can be done; none of them reaches the page.
        $query = OAuthClient::query()->select(['id', 'name', 'logo_path', 'app_type', 'status', 'revoked', 'owner_type', 'owner_id', 'grant_types', 'secret']);
        $search = $filters['search'] ?? '';
        if ($search !== '') {
            // Treat SQL wildcard characters literally; client IDs match exactly.
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(function (Builder $query) use ($search, $pattern): void {
                $query->whereRaw("name ILIKE ? ESCAPE '!'", [$pattern]);
                // PostgreSQL rejects arbitrary search text when comparing UUID columns.
                if (Str::isUuid($search)) {
                    $query->orWhere('id', $search);
                }
            });
        }
        $status = $filters['status'] ?? null;
        if ($status === 'revoked') {
            $query->where('revoked', true);
        } elseif ($status !== null && $status !== '') {
            $query->where('revoked', false)->where('status', $status);
        }
        if (! empty($filters['type'])) {
            $query->where('app_type', $filters['type']);
        }

        if (! empty($filters['verification'])) {
            // Only apps that can be verified: deleted and machine apps are never waiting for a check.
            $query->where('revoked', false)->where('app_type', '!=', OAuthAppType::Machine);
            $filters['verification'] === 'verified' ? $query->whereNotNull('verified_at') : $query->whereNull('verified_at');
        }

        return $query->with('owner:id,name')->orderBy('id')->paginate(15)->appends(array_filter($filters, fn (?string $value): bool => $value !== null && $value !== ''));
    }
}
