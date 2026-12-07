<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tests\Feature;

use Illuminate\Support\Facades\Http;
use NicoDeBoer\Keycloak\Tests\TestCase;

final class CommandsTest extends TestCase
{
    public function test_check_command_passes_against_healthy_keycloak(): void
    {
        $tokens = $this->fakeKeycloak();
        Http::fake([
            'https://kc.test/realms/demo/.well-known/openid-configuration' => Http::response(['issuer' => self::ISSUER]),
            'https://kc.test/realms/demo/protocol/openid-connect/certs' => Http::response($tokens->jwks()),
            'https://kc.test/realms/demo/protocol/openid-connect/token' => Http::response(['access_token' => 'svc', 'expires_in' => 60]),
        ]);

        $this->artisan('keycloak:check')
            ->expectsOutputToContain('Backchannel logout URL')
            ->assertSuccessful();
    }

    public function test_check_command_reports_issuer_mismatch(): void
    {
        $tokens = $this->fakeKeycloak();
        Http::fake([
            'https://kc.test/realms/demo/.well-known/openid-configuration' => Http::response(['issuer' => 'http://keycloak:8080/realms/demo']),
            'https://kc.test/realms/demo/protocol/openid-connect/certs' => Http::response($tokens->jwks()),
            'https://kc.test/realms/demo/protocol/openid-connect/token' => Http::response(['access_token' => 'svc', 'expires_in' => 60]),
        ]);

        $this->artisan('keycloak:check')->assertFailed();
    }
}
