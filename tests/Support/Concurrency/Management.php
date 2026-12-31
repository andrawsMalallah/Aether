<?php

// Two people changing the same app, account or setting at the same moment.
// Called only by the opt-in standalone coordinator after its isolation guards.
use App\Enums\OAuthAppType;
use App\Enums\OAuthClientStatus;
use App\Models\OAuthClient;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Tests\Support\Concurrency\Bootstrap;

// The value says whether the order matters. Two equal actions need only one order.
const MANAGEMENT_RACES = [
    'register-register' => false, 'undelete-undelete' => false, 'undelete-twice' => false,
    'remove-each-other' => false, 'approve-approve' => false, 'close-registration-twice' => false,
    'register-undelete' => true, 'register-delete_account' => true, 'undelete-delete_account' => true, 'undelete-erase' => true,
    'approve-turn_off_api' => true, 'approve-suspend_owner' => true, 'verify-rename' => true, 'first_party-suspend' => true,
];

function managementPerson(bool $administrator = false): User
{
    $person = User::create(['name' => 'Management fixture', 'email' => 'management-'.Str::uuid().'@example.test', 'password' => Str::random(48)]);
    $person->forceFill(['email_verified_at' => now(), 'is_developer' => true, 'is_admin' => $administrator,
        ...($administrator ? ['two_factor_secret' => encrypt(Str::random(32)), 'two_factor_confirmed_at' => now()] : [])])->save();

    return $person;
}

/** @param array<string, mixed> $attributes */
function managementApplication(User $owner, OAuthAppType $type = OAuthAppType::Spa, array $attributes = []): OAuthClient
{
    $client = $type === OAuthAppType::Machine
        ? app(ClientRepository::class)->createClientCredentialsGrantClient('Concurrency fixture')
        : concurrencyClient($type === OAuthAppType::Web);
    $client->forceFill(['app_type' => $type, 'owner_type' => $owner->getMorphClass(), 'owner_id' => $owner->id, ...$attributes])->save();

    return OAuthClient::findOrFail($client->id);
}

/** @return array<string, mixed> */
function managementGate(string $table, int|string $identifier): array
{
    return ['table' => $table, 'operation' => 'select', 'identifier' => $identifier];
}

/** @return array<string, mixed> */
function managementRace(string $race): array
{
    $owner = managementPerson();
    $administrator = managementPerson(true);
    $people = [$owner->id, $administrator->id];
    $deleted = ['revoked' => true, 'deleted_at' => now(), 'deleted_by' => $owner->id];
    $ownerGate = managementGate('users', $owner->id);
    $liveApplications = fn (): int => OAuthClient::where('owner_id', $owner->id)->where('revoked', false)->count();
    $register = ['lifecycle' => 'register', 'actor_id' => $owner->id, 'gate' => $ownerGate,
        'data' => ['app_type' => 'spa', 'name' => 'Race registration', 'redirect_uris' => ['https://client.example/callback'], 'scopes' => ['openid']]];
    $undelete = fn (OAuthClient $client): array => ['lifecycle' => 'undelete', 'actor_id' => $owner->id, 'client_id' => $client->id, 'gate' => $ownerGate];
    $deleteAccount = ['lifecycle' => 'delete', 'actor_id' => $owner->id, 'gate' => $ownerGate];
    $limit = (int) config('oauth.apps_per_person');
    // Every race for the last place starts with exactly one place left.
    if (in_array($race, ['register-register', 'undelete-undelete', 'register-undelete'], true)) {
        for ($count = 1; $count < $limit; $count++) {
            managementApplication($owner);
        }
    }

    switch ($race) {
        case 'register-register':
            return ['first' => $register, 'second' => $register, 'people' => $people, 'apps' => [], 'waits_on' => 'users',
                'forward' => [[200, 422], ['client.created' => 1]], 'state' => fn (): bool => $liveApplications() === $limit];
        case 'undelete-undelete':
            $clients = [managementApplication($owner, attributes: $deleted), managementApplication($owner, attributes: $deleted)];

            return ['first' => $undelete($clients[0]), 'second' => $undelete($clients[1]), 'people' => $people, 'apps' => [], 'waits_on' => 'users',
                'forward' => [[200, 422], ['client.undeleted' => 1]], 'state' => fn (): bool => $liveApplications() === $limit];
        case 'register-undelete':
            return ['first' => $register, 'second' => $undelete(managementApplication($owner, attributes: $deleted)), 'people' => $people, 'apps' => [], 'waits_on' => 'users',
                'forward' => [[200, 422], ['client.created' => 1]], 'reverse' => [[200, 422], ['client.undeleted' => 1]],
                'state' => fn (): bool => $liveApplications() === $limit];
        case 'undelete-twice':
            $input = $undelete(managementApplication($owner, attributes: $deleted));

            return ['first' => $input, 'second' => $input, 'people' => $people, 'apps' => [], 'waits_on' => 'oauth_clients',
                'forward' => [[200, 403], ['client.undeleted' => 1]], 'state' => fn (): bool => $liveApplications() === 1];
        case 'register-delete_account':
        case 'undelete-delete_account':
            $registers = $race === 'register-delete_account';

            return ['first' => $registers ? $register : $undelete(managementApplication($owner, attributes: $deleted)), 'second' => $deleteAccount,
                'people' => $people, 'apps' => [], 'waits_on' => 'users',
                'forward' => [[200, 422], [$registers ? 'client.created' : 'client.undeleted' => 1]],
                'reverse' => [[200, 403], ['account.deletion_requested' => 1]],
                // An account with an app cannot be erased, so never both.
                'state' => fn (bool $reverse): bool => ($owner->fresh()->deletion_requested_at !== null) === $reverse
                    && $liveApplications() === ($reverse ? 0 : 1)];
        case 'undelete-erase':
            $client = managementApplication($owner, attributes: $deleted);
            $gate = managementGate('oauth_clients', $client->id);

            // The cleanup works with a later clock, on which the 30 days are over.
            return ['first' => [...$undelete($client), 'gate' => $gate],
                'second' => ['lifecycle' => 'erase', 'actor_id' => $administrator->id, 'days_ahead' => OAuthClient::DAYS_TO_RESTORE + 1, 'gate' => $gate],
                'people' => $people, 'apps' => [$client->id], 'waits_on' => 'oauth_clients',
                'forward' => [[200, 200], ['client.undeleted' => 1]], 'reverse' => [[200, 404], ['client.erased' => 1]],
                'state' => fn (bool $reverse): bool => $liveApplications() === ($reverse ? 0 : 1)
                    && OAuthClient::whereKey($client->id)->exists() !== $reverse];
        case 'remove-each-other':
            $colleague = managementPerson(true);
            $remove = fn (User $actor, User $person): array => ['lifecycle' => 'remove_administrator', 'actor_id' => $actor->id,
                'subject_id' => $person->id, 'gate' => managementGate('users', $person->id)];

            return ['first' => $remove($administrator, $colleague), 'second' => $remove($colleague, $administrator),
                'people' => [...$people, $colleague->id], 'apps' => [], 'waits_on' => 'users',
                'forward' => [[200, 403], ['user.administrator_removed' => 1]],
                'state' => fn (): bool => $administrator->fresh()->is_admin && ! $colleague->fresh()->is_admin];
        case 'close-registration-twice':
            Setting::query()->updateOrCreate(['key' => Setting::REGISTRATION_OPEN], ['value' => true]);
            $colleague = managementPerson(true);
            $close = fn (User $actor): array => ['lifecycle' => 'close_registration', 'actor_id' => $actor->id,
                'gate' => managementGate('settings', Setting::REGISTRATION_OPEN)];

            return ['first' => $close($administrator), 'second' => $close($colleague), 'people' => [...$people, $colleague->id], 'apps' => [], 'waits_on' => 'settings',
                'forward' => [[200, 200], ['registration.closed' => 1]], 'state' => fn (): bool => ! Setting::registrationOpen()];
        case 'verify-rename':
        case 'first_party-suspend':
            $client = managementApplication($owner);
            $gate = managementGate('oauth_clients', $client->id);
            $shared = ['client_id' => $client->id, 'gate' => $gate];
            if ($race === 'first_party-suspend') {
                return ['first' => [...$shared, 'lifecycle' => 'add_first_party', 'actor_id' => $administrator->id],
                    'second' => [...$shared, 'lifecycle' => 'suspend', 'actor_id' => $administrator->id],
                    'people' => $people, 'apps' => [$client->id], 'waits_on' => 'oauth_clients',
                    'forward' => [[200, 200], ['client.first_party_added' => 1, 'client.suspended' => 1]], 'reverse' => [[200, 403], ['client.suspended' => 1]],
                    'state' => fn (): bool => ! $client->fresh()->first_party && $client->fresh()->status === OAuthClientStatus::Suspended];
            }

            return ['first' => [...$shared, 'lifecycle' => 'verify', 'actor_id' => $administrator->id, 'seen' => $client->publicDetailsHash()],
                'second' => [...$shared, 'lifecycle' => 'update', 'actor_id' => $owner->id,
                    'data' => ['name' => 'Renamed at the same moment', 'redirect_uris' => $client->redirect_uris, 'scopes' => $client->allowed_scopes]],
                'people' => $people, 'apps' => [$client->id], 'waits_on' => 'oauth_clients',
                'forward' => [[200, 200], ['client.verified' => 1, 'client.updated' => 1]], 'reverse' => [[200, 422], ['client.updated' => 1]],
                // Nobody may see a verified mark beside a name that no administrator looked at.
                'state' => fn (): bool => $client->fresh()->name === 'Renamed at the same moment' && ! $client->fresh()->verified()];
        case 'approve-approve':
        case 'approve-turn_off_api':
        case 'approve-suspend_owner':
            // Made before the machine app, so it comes first wherever apps are locked in the order of their IDs.
            $api = managementApplication($owner, OAuthAppType::Web, ['introspection_client_ids' => []]);
            $machine = managementApplication($owner, OAuthAppType::Machine, ['status' => OAuthClientStatus::Testing, 'allowed_scopes' => []]);
            $apiGate = managementGate('oauth_clients', $api->id);
            $approve = fn (OAuthClient $client): array => ['lifecycle' => 'approve', 'actor_id' => $administrator->id, 'client_id' => $client->id,
                'data' => ['scopes' => ['stats:read'], 'resources' => [$api->id]], 'gate' => $apiGate];
            $approvedOnce = ['client.machine_approved' => 1, 'client.updated' => 1];
            $shared = ['first' => $approve($machine), 'people' => $people, 'apps' => [$api->id, $machine->id], 'waits_on' => 'oauth_clients'];
            $allowed = fn (): ?array => $api->fresh()->introspection_client_ids;
            if ($race === 'approve-approve') {
                $otherMachine = managementApplication($owner, OAuthAppType::Machine, ['status' => OAuthClientStatus::Testing, 'allowed_scopes' => []]);

                // The second approval must add to the list and not replace it.
                return [...$shared, 'second' => $approve($otherMachine), 'apps' => [$api->id, $machine->id, $otherMachine->id],
                    'forward' => [[200, 200], ['client.machine_approved' => 2, 'client.updated' => 2]],
                    'state' => fn (): bool => $allowed() === [$machine->id, $otherMachine->id]];
            }
            if ($race === 'approve-turn_off_api') {
                return [...$shared, 'second' => ['lifecycle' => 'turn_off_api', 'actor_id' => $administrator->id, 'client_id' => $api->id, 'gate' => $apiGate],
                    'forward' => [[200, 200], [...$approvedOnce, 'client.api_turned_off' => 1]], 'reverse' => [[200, 403], ['client.api_turned_off' => 1]],
                    'state' => fn (bool $reverse): bool => $allowed() === null
                        && $machine->fresh()->status === ($reverse ? OAuthClientStatus::Testing : OAuthClientStatus::Live)];
            }

            // The approval pauses while it holds only the machine app, so locks taken in opposite orders would show as a deadlock.
            return [...$shared, 'first' => [...$approve($machine), 'gate' => managementGate('oauth_clients', $machine->id)],
                'second' => ['lifecycle' => 'suspend_person', 'actor_id' => $administrator->id, 'subject_id' => $owner->id, 'gate' => managementGate('oauth_clients', $owner->id)],
                'forward' => [[200, 200], [...$approvedOnce, 'user.suspended' => 1]], 'reverse' => [[200, 403], ['user.suspended' => 1]],
                'state' => fn (): bool => $owner->fresh()->suspended_at !== null && ! $machine->fresh()->usable()];
        default:
            throw new RuntimeException('Unknown management race.');
    }
}

/**
 * @param  array<string, mixed>  $configuration
 * @return array<string, mixed>
 */
function managementScenario(array $configuration, string $name, string $race, bool $reverse): array
{
    Bootstrap::guard(DB::connection()->getPdo(), $configuration['run_id']);
    $fixture = managementRace($race);
    $before = lifecycleAudits($fixture['people'], $fixture['apps']);
    [$firstInput, $secondInput] = $reverse ? [$fixture['second'], $fixture['first']] : [$fixture['first'], $fixture['second']];
    ['results' => $results, 'connections' => $connections, 'wait' => $wait] = concurrencyRace($configuration, $firstInput, $secondInput);
    [$expectedStatuses, $expectedAudits] = $fixture[$reverse ? 'reverse' : 'forward'];
    $audits = lifecycleAudits($fixture['people'], $fixture['apps']);
    foreach ($before as $event => $count) {
        $audits[$event] -= $count;
    }
    $audits = array_filter($audits);
    $statuses = array_column($results, 'status');
    // Loose on purpose: the same entries in another order are the same entries.
    $auditValid = $audits == $expectedAudits;
    $stateValid = $fixture['state']($reverse);
    $errors = collect($results)->flatMap(fn (array $result): array => $result['database_errors']);
    $deadlock = $errors->contains(fn (array $error): bool => $error['sqlstate'] === '40P01');
    $passed = $statuses === $expectedStatuses && $auditValid && $stateValid && $errors->isEmpty()
        && $wait['observed'] && $wait['requested_table'] === $fixture['waits_on'];

    return ['scenario' => $name, 'classification' => $deadlock ? 'confirmed_deadlock' : ($passed ? 'passed' : 'needs_review'),
        'connection_ids' => $connections, 'lock_wait' => $wait, 'results' => $results, 'expected_statuses' => $expectedStatuses,
        'audits' => $audits, 'audit_valid' => $auditValid, 'state_valid' => $stateValid];
}
