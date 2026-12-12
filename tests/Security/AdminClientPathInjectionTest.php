<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tests\Security;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use NicoDeBoer\Keycloak\Admin\AdminClient;
use NicoDeBoer\Keycloak\Tests\TestCase;

/**
 * PoC for Psalm TaintedSSRF in AdminClient (CWE-918).
 *
 * The client UUID comes from a Keycloak response and was concatenated into
 * Admin API paths without encoding. A response with "../" segments could then
 * steer an authenticated admin request to another Admin API endpoint.
 * Fixed by rawurlencode()-ing the UUID like every other path segment.
 */
final class AdminClientPathInjectionTest extends TestCase
{
    private const ADMIN = 'https://kc.test/admin/realms/demo';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_client_uuid_from_response_cannot_add_path_segments(): void
    {
        Http::fake([
            'https://kc.test/realms/demo/protocol/openid-connect/token' => Http::response(['access_token' => 'admin-token', 'expires_in' => 300]),
            self::ADMIN.'/clients?*' => Http::response([['id' => '../../../users/victim/reset-password']]),
            self::ADMIN.'/*' => Http::response([]),
        ]);

        $this->app->make(AdminClient::class)->userClientRoles('kc-42', 'app');

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/../'));
        Http::assertSent(fn (Request $r) => $r->url() === self::ADMIN.'/users/kc-42/role-mappings/clients/..%2F..%2F..%2Fusers%2Fvictim%2Freset-password');
    }
}
