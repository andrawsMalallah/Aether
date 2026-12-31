<?php

namespace App\Actions\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

class ListAuditLogs
{
    /**
     * @param  array{event?: string|null, client_id?: string|null, actor?: string|null, from?: string|null, to?: string|null}  $filters
     * @return LengthAwarePaginator<int, AuditLog>
     */
    public function handle(array $filters = []): LengthAwarePaginator
    {
        Gate::authorize('viewAny', AuditLog::class);
        $query = AuditLog::query()->select(['id', 'user_id', 'target_user_id', 'client_id', 'event', 'ip_address', 'browser', 'details', 'created_at'])
            ->with(['actor:id,name,email', 'target:id,name,email', 'client:id,name']);
        foreach (['event', 'client_id'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        $actor = $filters['actor'] ?? '';
        if ($actor !== '') {
            if (ctype_digit($actor)) {
                $identifier = ltrim($actor, '0');
                $validIdentifier = filter_var($identifier, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
                // An impossible numeric identity is a no-match search, never an unsafe bigint binding.
                $identifiers = $validIdentifier ? [$identifier] : [];
            } else {
                $identifiers = User::query()->where('email', $actor)->pluck('id')->all();
            }
            // Someone looking into an account needs what it did and what was done to it.
            $query->where(fn (Builder $query): Builder => $query->whereIn('user_id', $identifiers)->orWhereIn('target_user_id', $identifiers));
        }
        // UTC day boundaries keep the timestamp index usable and include the entire end date.
        if (! empty($filters['from'])) {
            $query->where('created_at', '>=', CarbonImmutable::parse($filters['from'].' 00:00:00', 'UTC'));
        }
        if (! empty($filters['to'])) {
            $query->where('created_at', '<', CarbonImmutable::parse($filters['to'].' 00:00:00', 'UTC')->addDay());
        }

        return $query->orderByDesc('created_at')->orderByDesc('id')->paginate(15)
            ->appends(array_filter($filters, fn (?string $value): bool => $value !== null && $value !== ''));
    }
}
