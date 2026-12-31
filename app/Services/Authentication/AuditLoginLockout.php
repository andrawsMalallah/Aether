<?php

namespace App\Services\Authentication;

use App\Enums\LoginLockoutStage;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

class AuditLoginLockout
{
    /** @param array<string, int|string> $headers */
    public function respond(Request $request, array $headers, ?LoginLockoutStage $stage = null): never
    {
        // Login throttling cannot establish an actor from the submitted email.
        // A challenged account ID, unlike request input, is held server-side.
        $userId = $request->routeIs('two-factor.login.store') ? $request->session()->get('login.id') : null;
        // Refused tries are not limited in number, so they must not each leave a record. The first one of the
        // minute tells the same story.
        if ($this->firstThisMinute($request->ip().'|'.(is_scalar($userId) ? $userId : ''))) {
            AuditLog::create(['user_id' => is_int($userId) || is_string($userId) ? $userId : null, 'event' => OAuthAuditEvent::LoginLockedOut]);
        }

        if ($stage !== null) {
            app(QueueLoginLockoutAlert::class)->handle($request, $stage);
        }

        // Preserve Laravel's standard 429 handling and all original throttle headers.
        throw new ThrottleRequestsException('Too Many Attempts.', null, $headers);
    }

    private function firstThisMinute(string $source): bool
    {
        try {
            return Cache::add('login-lockout:record:'.hash('sha256', $source), true, 60);
        } catch (Throwable $exception) {
            // A cache problem must not change the answer, and a record too many is better than none.
            report($exception);

            return true;
        }
    }
}
