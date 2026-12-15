<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tests\Security;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use NicoDeBoer\Keycloak\Admin\AdminClient;
use NicoDeBoer\Keycloak\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Throwable;

/**
 * PoC for path traversal in Admin API paths (CWE-22 / CWE-918).
 *
 * rawurlencode() leaves "." and ".." untouched, so an id such as ".." taken
 * from request input becomes a dot segment. Keycloak normalises the path, so
 * deleteUser('..') turns into DELETE /admin/realms/{realm} (delete the realm),
 * updateUser('..', ...) into PUT /admin/realms/{realm} (change realm settings)
 * and removeOrganizationMember($org, '..') into DELETE /organizations/{org}.
 */
final class AdminClientDotSegmentTest extends TestCase
{
    private const ADMIN = 'https://kc.test/admin/realms/demo';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake([
            'https://kc.test/realms/demo/protocol/openid-connect/token' => Http::response(['access_token' => 'admin-token', 'expires_in' => 300]),
            self::ADMIN.'*' => Http::response(['id' => 'x']),
        ]);
    }

    /**
     * @return iterable<string, array{callable(AdminClient): mixed}>
     */
    public static function calls(): iterable
    {
        yield 'deleteUser(..) deletes the realm' => [fn (AdminClient $a) => $a->deleteUser('..')];
        yield 'updateUser(..) updates the realm' => [fn (AdminClient $a) => $a->updateUser('..', ['registrationAllowed' => true])];
        yield 'removeOrganizationMember(org, ..) deletes the organization' => [fn (AdminClient $a) => $a->removeOrganizationMember('org-1', '..')];
        yield 'user(.) lists all users' => [fn (AdminClient $a) => $a->user('.')];
        yield 'addUserToGroup(u, ..) targets another endpoint' => [fn (AdminClient $a) => $a->addUserToGroup('kc-42', '..')];
        yield 'groupByPath(../..) escapes group-by-path' => [fn (AdminClient $a) => $a->groupByPath('../../users')];
    }

    #[DataProvider('calls')]
    public function test_dot_segments_never_reach_keycloak(callable $call): void
    {
        try {
            $call($this->app->make(AdminClient::class));
        } catch (Throwable) {
            // Rejecting the id is the safe outcome.
        }

        Http::assertNotSent(function (Request $r): bool {
            $path = (string) parse_url($r->url(), PHP_URL_PATH);

            return in_array('.', explode('/', $path), true) || in_array('..', explode('/', $path), true);
        });
    }
}
