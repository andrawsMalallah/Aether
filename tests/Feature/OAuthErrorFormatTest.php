<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Apps often send "Accept: */*", and they read every answer as JSON.
it('answers an app in JSON when it uses the wrong method', function (string $method, string $path): void {
    $this->call($method, $path, server: ['HTTP_ACCEPT' => '*/*'])
        ->assertStatus(405)->assertHeader('Content-Type', 'application/json');
})->with([['GET', '/oauth/token'], ['GET', '/oauth/revoke'], ['GET', '/oauth/introspect'], ['PUT', '/oauth/userinfo']]);

it('answers an app in JSON when it asks too often', function (): void {
    $ask = fn () => $this->call('POST', '/oauth/token', [
        'grant_type' => 'client_credentials', 'client_id' => '00000000-0000-0000-0000-000000000000', 'client_secret' => 'wrong',
    ], server: ['HTTP_ACCEPT' => '*/*']);

    // Wrong secrets stop at 60 a minute for one app.
    $answer = collect(range(1, 61))->map($ask)->last();

    $answer->assertStatus(429)->assertHeader('Content-Type', 'application/json')->assertHeader('Retry-After');
});
