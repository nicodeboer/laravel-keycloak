<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tests\Unit;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use NicoDeBoer\Keycloak\Admin\AdminClient;
use NicoDeBoer\Keycloak\Exceptions\AdminApiException;
use NicoDeBoer\Keycloak\Tests\TestCase;

final class AdminClientTest extends TestCase
{
    private const ADMIN = 'https://kc.test/admin/realms/demo';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function admin(): AdminClient
    {
        return $this->app->make(AdminClient::class);
    }

    private function fakeToken(): array
    {
        return ['https://kc.test/realms/demo/protocol/openid-connect/token' => Http::response(['access_token' => 'admin-token', 'expires_in' => 300])];
    }

    public function test_create_user_returns_id_from_location_header(): void
    {
        Http::fake([
            ...$this->fakeToken(),
            self::ADMIN.'/users' => Http::response('', 201, ['Location' => self::ADMIN.'/users/1234-abcd']),
        ]);

        $id = $this->admin()->createUser(['username' => 'jane', 'email' => 'jane@example.com']);

        $this->assertSame('1234-abcd', $id);
        Http::assertSent(fn (Request $r) => $r->url() === self::ADMIN.'/users'
            && $r->hasHeader('Authorization', 'Bearer admin-token')
            && $r['enabled'] === true);
    }

    public function test_retries_once_with_fresh_token_on_401(): void
    {
        Http::fake([
            'https://kc.test/realms/demo/protocol/openid-connect/token' => Http::sequence()
                ->push(['access_token' => 'stale', 'expires_in' => 300])
                ->push(['access_token' => 'fresh', 'expires_in' => 300]),
            self::ADMIN.'/users*' => Http::sequence()->push('', 401)->push([['id' => 'u1']]),
        ]);

        $this->assertSame([['id' => 'u1']], $this->admin()->users(['search' => 'jane']));
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), self::ADMIN) && $r->hasHeader('Authorization', 'Bearer fresh'));
    }

    public function test_assign_realm_roles_sends_role_representations(): void
    {
        Http::fake([
            ...$this->fakeToken(),
            self::ADMIN.'/roles/admin' => Http::response(['id' => 'r1', 'name' => 'admin']),
            self::ADMIN.'/users/u1/role-mappings/realm' => Http::response('', 204),
        ]);

        $this->admin()->assignRealmRoles('u1', ['admin']);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->url() === self::ADMIN.'/users/u1/role-mappings/realm'
            && $r->data() === [['id' => 'r1', 'name' => 'admin']]);
    }

    public function test_add_organization_member_sends_bare_user_id(): void
    {
        Http::fake([...$this->fakeToken(), self::ADMIN.'/organizations/o1/members' => Http::response('', 201)]);

        $this->admin()->addOrganizationMember('o1', 'u1');

        Http::assertSent(fn (Request $r) => $r->url() === self::ADMIN.'/organizations/o1/members' && $r->body() === '"u1"');
    }

    public function test_invite_uses_form_encoding(): void
    {
        Http::fake([...$this->fakeToken(), self::ADMIN.'/organizations/o1/members/invite-user' => Http::response('', 204)]);

        $this->admin()->inviteToOrganization('o1', 'new@example.com', 'New');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/invite-user')
            && $r->isForm() && $r['email'] === 'new@example.com' && $r['firstName'] === 'New');
    }

    public function test_not_found_returns_null_and_errors_throw(): void
    {
        Http::fake([
            ...$this->fakeToken(),
            self::ADMIN.'/users/missing' => Http::response(['error' => 'User not found'], 404),
            self::ADMIN.'/users/broken' => Http::response(['errorMessage' => 'boom'], 500),
        ]);

        $this->assertNull($this->admin()->user('missing'));

        $this->expectException(AdminApiException::class);
        $this->admin()->deleteUser('broken');
    }
}
