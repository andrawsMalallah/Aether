<?php

namespace App\Services;

use App\Enums\AdministratorChange;
use App\Models\User;
use App\Notifications\AdministratorsChanged;
use App\Support\FriendlyDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Every administrator, and the person one of them acts on, locked in the order of their IDs.
 * So two administrators cannot suspend each other at once, and nobody acts after they were suspended.
 */
final class AdministrationLock
{
    /** @param Collection<int, User> $people by ID */
    private function __construct(private readonly Collection $people, public readonly User $actor) {}

    /** Call inside the transaction of the action, after it has locked any apps. */
    public static function take(?User $person = null): self
    {
        $people = User::query()->where('is_admin', true)->orWhere('id', $person?->id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        // The policies must see the administrator as they are now, not as they were when the request began.
        return new self($people, $people->get(auth()->id()) ?? throw new AuthorizationException);
    }

    public function person(User $person): User
    {
        return $this->people->get($person->id) ?? throw new AuthorizationException;
    }

    /**
     * So that a stolen administrator session changes nothing unnoticed. That is also why the one who did it is told.
     * The person it happened to gets an email of their own.
     */
    public function tellAdministrators(AdministratorChange $change, User $person): void
    {
        $administrators = $this->people->except([$person->id])->filter(fn (User $administrator): bool => $administrator->is_admin && $administrator->accountAvailable());
        Notification::send($administrators, new AdministratorsChanged($change, $person->name, $this->actor->name, FriendlyDate::inUtc(now())));
    }
}
