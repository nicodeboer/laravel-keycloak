<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tests\Unit;

use NicoDeBoer\Keycloak\OAuth\Pkce;
use PHPUnit\Framework\TestCase;

final class PkceTest extends TestCase
{
    public function test_challenge_matches_rfc7636_appendix_b(): void
    {
        $this->assertSame(
            'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
            Pkce::challengeFor('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk'),
        );
    }

    public function test_generated_verifier_is_valid_length_and_charset(): void
    {
        $pkce = Pkce::generate();

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9\-_]{43,128}$/', $pkce->verifier);
        $this->assertSame(Pkce::challengeFor($pkce->verifier), $pkce->challenge);
    }
}
