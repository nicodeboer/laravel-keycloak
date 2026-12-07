<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tests\Unit;

use Firebase\JWT\JWT;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use NicoDeBoer\Keycloak\Exceptions\InvalidTokenException;
use NicoDeBoer\Keycloak\Testing\TokenFactory;
use NicoDeBoer\Keycloak\Tests\TestCase;
use NicoDeBoer\Keycloak\Token\TokenValidator;

final class TokenValidatorTest extends TestCase
{
    private TokenFactory $tokens;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tokens = $this->fakeKeycloak();
    }

    private function validator(): TokenValidator
    {
        return $this->app->make(TokenValidator::class);
    }

    public function test_accepts_valid_access_token(): void
    {
        $token = $this->validator()->validateAccessToken($this->tokens->accessToken(['realm_access' => ['roles' => ['admin']]]));

        $this->assertSame(self::ISSUER, $token->issuer());
        $this->assertTrue($token->hasRole('admin'));
    }

    public function test_rejects_wrong_issuer(): void
    {
        $this->expectException(InvalidTokenException::class);
        $this->validator()->validateAccessToken($this->tokens->accessToken(['iss' => 'https://evil.test/realms/demo']));
    }

    public function test_rejects_expired_token_beyond_leeway(): void
    {
        $this->expectException(InvalidTokenException::class);
        $this->validator()->validateAccessToken($this->tokens->accessToken(['exp' => time() - 120]));
    }

    public function test_accepts_token_within_leeway(): void
    {
        $this->assertNotNull($this->validator()->validateAccessToken($this->tokens->accessToken(['exp' => time() - 5])));
    }

    public function test_rejects_token_for_another_client(): void
    {
        $this->expectException(InvalidTokenException::class);
        $this->validator()->validateAccessToken($this->tokens->accessToken(['azp' => 'other', 'aud' => 'account']));
    }

    public function test_accepts_token_with_client_in_audience(): void
    {
        $this->assertNotNull($this->validator()->validateAccessToken($this->tokens->accessToken(['azp' => 'frontend', 'aud' => ['app', 'account']])));
    }

    public function test_configured_audience_is_enforced(): void
    {
        config(['keycloak.token.audience' => ['orders-api']]);
        $this->app->forgetInstance(TokenValidator::class);

        $this->assertNotNull($this->validator()->validateAccessToken($this->tokens->accessToken(['azp' => 'frontend', 'aud' => ['orders-api']])));

        $this->expectException(InvalidTokenException::class);
        $this->validator()->validateAccessToken($this->tokens->accessToken(['azp' => 'app', 'aud' => 'account']));
    }

    public function test_rejects_id_token_as_access_token(): void
    {
        $this->expectException(InvalidTokenException::class);
        $this->validator()->validateAccessToken($this->tokens->idToken());
    }

    public function test_rejects_hmac_algorithm_confusion(): void
    {
        $forged = JWT::encode(['iss' => self::ISSUER, 'azp' => 'app', 'exp' => time() + 60, 'typ' => 'Bearer'], str_repeat('k', 64), 'HS256', 'test-key');

        $this->expectException(InvalidTokenException::class);
        $this->validator()->validateAccessToken($forged);
    }

    public function test_rejects_alg_none(): void
    {
        $header = rtrim(strtr(base64_encode('{"alg":"none","typ":"JWT"}'), '+/', '-_'), '=');
        $payload = rtrim(strtr(base64_encode(json_encode(['iss' => self::ISSUER, 'azp' => 'app', 'exp' => time() + 60])), '+/', '-_'), '=');

        $this->expectException(InvalidTokenException::class);
        $this->validator()->validateAccessToken("{$header}.{$payload}.");
    }

    public function test_rejects_tampered_payload(): void
    {
        [$h, , $s] = explode('.', $this->tokens->accessToken());
        $payload = rtrim(strtr(base64_encode(json_encode(['iss' => self::ISSUER, 'azp' => 'app', 'exp' => time() + 60, 'realm_access' => ['roles' => ['admin']]])), '+/', '-_'), '=');

        $this->expectException(InvalidTokenException::class);
        $this->validator()->validateAccessToken("{$h}.{$payload}.{$s}");
    }

    public function test_keys_are_cached_between_validations(): void
    {
        $this->validator()->validateAccessToken($this->tokens->accessToken());
        $this->validator()->validateAccessToken($this->tokens->accessToken());

        Http::assertSentCount(1);
    }

    public function test_unknown_kid_triggers_single_refetch_with_cooldown(): void
    {
        $this->validator()->validateAccessToken($this->tokens->accessToken());

        foreach (range(1, 3) as $_) {
            try {
                $this->validator()->validateAccessToken($this->tokens->sign(['typ' => 'Bearer', 'azp' => 'app'], kid: 'rotated-key'));
                $this->fail('Token with unknown kid accepted');
            } catch (InvalidTokenException) {
            }
        }

        // 1 initial fetch + 1 refetch for the unknown kid; the cooldown blocks the rest.
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/protocol/openid-connect/certs'));
    }

    public function test_id_token_nonce_is_checked(): void
    {
        $id = $this->tokens->idToken(['nonce' => 'abc']);

        $this->assertNotNull($this->validator()->validateIdToken($id, 'abc'));

        $this->expectException(InvalidTokenException::class);
        $this->validator()->validateIdToken($id, 'xyz');
    }

    public function test_logout_token_validation(): void
    {
        $token = $this->validator()->validateLogoutToken($this->tokens->logoutToken(['sid' => 'sess-1']));
        $this->assertSame('sess-1', $token->sessionId());
    }

    public function test_logout_token_without_event_is_rejected(): void
    {
        $this->expectException(InvalidTokenException::class);
        $this->validator()->validateLogoutToken($this->tokens->sign(['typ' => 'Logout', 'aud' => 'app']));
    }

    public function test_logout_token_with_nonce_is_rejected(): void
    {
        $this->expectException(InvalidTokenException::class);
        $this->validator()->validateLogoutToken($this->tokens->logoutToken(['nonce' => 'n']));
    }
}
