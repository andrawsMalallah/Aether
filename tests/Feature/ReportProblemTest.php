<?php

use Inertia\Testing\AssertableInertia as Assert;

it('has a public page that says how to report a problem', function (): void {
    config(['app.contact_email' => 'help@aether.example']);
    $this->get('/report')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('legal/Report')->where('operatorEmail', 'help@aether.example'));
});

it('tells security researchers where to write', function (): void {
    config(['app.contact_email' => 'help@aether.example', 'oidc.issuer' => 'https://aether.example']);
    $this->travelTo('2027-01-15 12:00:00');

    $response = $this->get('/.well-known/security.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertHeader('X-Content-Type-Options', 'nosniff')->assertCookieMissing(config('session.cookie'));
    expect($response->content())->toBe("Contact: mailto:help@aether.example\nExpires: 2027-07-15T00:00:00Z\nPreferred-Languages: en\n"
        ."Canonical: https://aether.example/.well-known/security.txt\nPolicy: https://aether.example/report\n");
});

it('has no security.txt without a contact address', function (): void {
    config(['app.contact_email' => null]);
    $this->get('/.well-known/security.txt')->assertNotFound();
});
