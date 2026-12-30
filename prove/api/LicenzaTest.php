<?php

beforeEach(fn () => config(['app.self_hosted' => true]));

test('nessun limite di utenti', function () {
    $this->createUser(['email' => 'primo@example.com']);
    $this->createUser(['email' => 'secondo@example.com']);
    $servizio = app(\App\Service\License\SelfHostedSeatLimitService::class);

    expect($servizio->canCreateUser('terzo@example.com'))->toBeTrue()
        ->and($servizio->canInviteEmail('quarto@example.com'))->toBeTrue();
});

test('funzioni sbloccate tranne sso', function () {
    $ws = $this->createUserWorkspace($this->createUser());

    foreach (['workspaces.multiple', 'multi_user.roles', 'custom_smtp', 'branding.advanced', 'white_label', 'invite_user'] as $funzione) {
        expect($ws->hasFeature($funzione))->toBeTrue($funzione);
    }
    expect($ws->hasFeature('sso.saml'))->toBeFalse()
        ->and($ws->hasFeature('sso.ldap'))->toBeFalse()
        ->and(app(\App\Service\Branding\InstanceBranding::class)->available())->toBeTrue();
});
