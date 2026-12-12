<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tests\Security;

use NicoDeBoer\Keycloak\Http\Controllers\LoginController;
use NicoDeBoer\Keycloak\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Verification for Psalm TaintedRedirect in SwitchOrganizationController (CWE-601).
 *
 * Verdict: false positive. LoginController::safeRedirect() only lets relative
 * paths through and Laravel's redirect() turns them into absolute URLs on the
 * application's own host. This test keeps it that way; safeRedirect() carries
 * a @psalm-taint-escape annotation that relies on it.
 */
final class OpenRedirectTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function payloads(): iterable
    {
        foreach ([
            'absolute' => 'https://evil.test',
            'protocol-relative' => '//evil.test',
            'backslash' => '/\\evil.test',
            'tab' => "/\t/evil.test",
            'newline' => "/\n/evil.test",
            'space' => '/ /evil.test',
            'encoded slash' => '/%2F/evil.test',
            'encoded backslash' => '/%5Cevil.test',
            'userinfo' => '/@evil.test',
            'javascript' => 'javascript:alert(1)',
        ] as $name => $payload) {
            yield $name => [$payload];
        }
    }

    #[DataProvider('payloads')]
    public function test_redirect_target_stays_on_own_host(string $payload): void
    {
        $safe = LoginController::safeRedirect($payload);

        if ($safe === null) {
            $this->addToAssertionCount(1);

            return;
        }

        $location = (string) redirect($safe)->headers->get('Location');

        $this->assertSame('localhost', parse_url($location, PHP_URL_HOST), $location);
        $this->assertStringStartsWith('http://localhost/', $location);
    }
}
