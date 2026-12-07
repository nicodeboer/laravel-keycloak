<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tests\Unit;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use NicoDeBoer\Keycloak\Exceptions\OAuthException;
use NicoDeBoer\Keycloak\OAuth\OidcClient;
use NicoDeBoer\Keycloak\Tests\TestCase;

final class OidcClientTest extends TestCase
{
    private const TOKEN_URL = 'https://kc.test/realms/demo/protocol/openid-connect/token';

    private function client(): OidcClient
    {
        return $this->app->make(OidcClient::class);
    }

    public function test_authorization_url_contains_pkce_and_hints(): void
    {
        $url = $this->client()->authorizationUrl('https://app.test/cb', 'st', 'no', 'chal', ['openid', 'email'], ['kc_idp_hint' => 'entra', 'prompt' => null]);

        $this->assertStringStartsWith('https://kc.test/realms/demo/protocol/openid-connect/auth?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

        $this->assertSame('app', $q['client_id']);
        $this->assertSame('code', $q['response_type']);
        $this->assertSame('openid email', $q['scope']);
        $this->assertSame('chal', $q['code_challenge']);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertSame('entra', $q['kc_idp_hint']);
        $this->assertArrayNotHasKey('prompt', $q);
    }

    public function test_code_exchange_sends_verifier_and_client_secret(): void
    {
        Http::fake([self::TOKEN_URL => Http::response(['access_token' => 'at', 'refresh_token' => 'rt', 'id_token' => 'it', 'expires_in' => 300, 'refresh_expires_in' => 1800])]);

        $tokens = $this->client()->exchangeCode('the-code', 'https://app.test/cb', 'the-verifier');

        $this->assertSame('at', $tokens->accessToken);
        $this->assertSame('rt', $tokens->refreshToken);
        $this->assertEqualsWithDelta(time() + 300, $tokens->expiresAt, 2);

        Http::assertSent(fn (Request $r) => $r['grant_type'] === 'authorization_code'
            && $r['code'] === 'the-code'
            && $r['code_verifier'] === 'the-verifier'
            && $r['client_id'] === 'app'
            && $r['client_secret'] === 'secret');
    }

    public function test_error_response_becomes_oauth_exception(): void
    {
        Http::fake([self::TOKEN_URL => Http::response(['error' => 'invalid_grant', 'error_description' => 'Code not valid'], 400)]);

        try {
            $this->client()->exchangeCode('bad', 'https://app.test/cb', 'v');
            $this->fail('No exception');
        } catch (OAuthException $e) {
            $this->assertSame('invalid_grant', $e->error);
            $this->assertSame(400, $e->status);
        }
    }

    public function test_client_credentials_token_is_cached(): void
    {
        Http::fake([self::TOKEN_URL => Http::response(['access_token' => 'svc', 'expires_in' => 300])]);

        $this->assertSame('svc', $this->client()->clientCredentialsToken());
        $this->assertSame('svc', $this->client()->clientCredentialsToken());

        Http::assertSentCount(1);
    }

    public function test_token_exchange_parameters(): void
    {
        Http::fake([self::TOKEN_URL => Http::response(['access_token' => 'downstream', 'expires_in' => 60])]);

        $this->client()->exchangeToken('user-token', 'orders-api', ['orders.read']);

        Http::assertSent(fn (Request $r) => $r['grant_type'] === OidcClient::GRANT_TOKEN_EXCHANGE
            && $r['subject_token'] === 'user-token'
            && $r['subject_token_type'] === OidcClient::TOKEN_TYPE_ACCESS
            && $r['audience'] === 'orders-api'
            && $r['scope'] === 'orders.read');
    }

    public function test_logout_url(): void
    {
        $url = $this->client()->logoutUrl('id-token', 'https://app.test/');

        $this->assertSame('https://kc.test/realms/demo/protocol/openid-connect/logout?client_id=app&id_token_hint=id-token&post_logout_redirect_uri=https%3A%2F%2Fapp.test%2F', $url);
    }

    public function test_internal_base_url_used_for_back_channel_only(): void
    {
        config(['keycloak.internal_base_url' => 'http://keycloak:8080']);
        $this->app->forgetInstance(\NicoDeBoer\Keycloak\Support\Realm::class);
        $this->app->forgetInstance(OidcClient::class);

        Http::fake(['http://keycloak:8080/*' => Http::response(['access_token' => 'x', 'expires_in' => 60])]);

        $this->client()->refresh('rt');

        Http::assertSent(fn (Request $r) => $r->url() === 'http://keycloak:8080/realms/demo/protocol/openid-connect/token');
        $this->assertStringStartsWith('https://kc.test/', $this->client()->logoutUrl(null));
    }
}
