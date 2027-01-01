<?php

use App\Enums\AccountChange;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

uses(RefreshDatabase::class);

beforeEach(fn () => config(['mail.default' => 'brevo', 'mail.mailers.brevo.key' => 'brevo-test-key',
    'mail.from' => ['address' => 'hello@aether.example', 'name' => 'Aether']]));

it('sends an email through the API of Brevo', function (): void {
    $response = new MockResponse('{"messageId":"<1@example.test>"}', ['http_code' => 201]);
    $this->app->instance(HttpClientInterface::class, new MockHttpClient($response));
    $user = User::factory()->create();

    $user->notifyNow(new AccountSecurityChanged(AccountChange::AccountSuspended, '1 January 2027 at 10:00 UTC'));

    $sent = json_decode($response->getRequestOptions()['body'], true);
    expect($response->getRequestMethod())->toBe('POST')->and($response->getRequestUrl())->toBe('https://api.brevo.com/v3/smtp/email')
        ->and($response->getRequestOptions()['headers'])->toContain('api-key: brevo-test-key')
        ->and($sent['sender'])->toBe(['email' => 'hello@aether.example', 'name' => 'Aether'])
        ->and($sent['to'][0]['email'])->toBe($user->email)
        ->and($sent['htmlContent'])->toContain('Contact Aether Support')->and($sent['textContent'])->toContain('Contact Aether Support');
});

it('fails when Brevo refuses an email, so the queue tries again', function (): void {
    $this->app->instance(HttpClientInterface::class, new MockHttpClient(new MockResponse('{"message":"Key not found"}', ['http_code' => 401])));

    User::factory()->create()->notifyNow(new AccountSecurityChanged(AccountChange::AccountSuspended, '1 January 2027 at 10:00 UTC'));
})->throws(TransportException::class, 'Key not found');

it('asks at deployment for the settings of the chosen way to send email only', function (array $settings, ?string $missing): void {
    // The sender and contact addresses are asked for either way.
    config(['mail.from.address' => 'sender@aether.example', 'app.contact_email' => 'help@aether.example', ...$settings]);
    Artisan::call('deployment:check');
    $mailProblems = array_values(array_filter(preg_split('/\R/', Artisan::output()), fn (string $line): bool => preg_match('/MAIL|BREVO/', $line) === 1));

    expect($mailProblems)->toBe($missing === null ? [] : ['- '.$missing]);
})->with([
    'Brevo' => [['mail.mailers.smtp.host' => null], null],
    'Brevo without a key' => [['mail.mailers.brevo.key' => null], 'BREVO_API_KEY is missing'],
    'SMTP' => [['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.example.test', 'mail.mailers.brevo.key' => null], null],
    'SMTP without a host' => [['mail.default' => 'smtp', 'mail.mailers.smtp.host' => null], 'MAIL_HOST is missing'],
    'another way' => [['mail.default' => 'log'], 'MAIL_MAILER must be smtp or brevo'],
]);
