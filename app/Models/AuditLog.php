<?php

namespace App\Models;

use App\Enums\OAuthAuditEvent;
use App\Services\BrowserDescription;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int|null $target_user_id
 * @property string|null $ip_address
 * @property string|null $browser
 * @property array<string, string|list<string>>|null $details
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['user_id', 'target_user_id', 'client_id', 'event', 'details'];

    protected static function booted(): void
    {
        // Every entry gets these by itself, so no place that records something can forget them.
        static::creating(function (AuditLog $log): void {
            $request = request();
            // Commands and queued jobs have a request object too, but nobody sent it.
            if ($request->route() !== null) {
                $log->ip_address = $request->ip();
                $log->browser = app(BrowserDescription::class)->describe($request->userAgent() ?? '');
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['event' => OAuthAuditEvent::class, 'details' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    /** @return BelongsTo<OAuthClient, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(OAuthClient::class, 'client_id');
    }
}
