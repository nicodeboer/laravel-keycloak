<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tests\Unit;

use NicoDeBoer\Keycloak\Token\KeycloakToken;
use PHPUnit\Framework\TestCase;

final class KeycloakTokenTest extends TestCase
{
    private function token(array $claims): KeycloakToken
    {
        return new KeycloakToken('raw', $claims);
    }

    public function test_roles_and_scopes(): void
    {
        $token = $this->token([
            'realm_access' => ['roles' => ['admin', 'user']],
            'resource_access' => ['billing' => ['roles' => ['invoice-admin']]],
            'scope' => 'openid orders.read',
        ]);

        $this->assertTrue($token->hasRole('admin'));
        $this->assertFalse($token->hasRole('invoice-admin'));
        $this->assertTrue($token->hasClientRole('billing', 'invoice-admin'));
        $this->assertFalse($token->hasClientRole('other', 'invoice-admin'));
        $this->assertTrue($token->hasScope('orders.read'));
        $this->assertFalse($token->hasScope('orders.write'));
        $this->assertSame(['billing' => ['invoice-admin']], $token->allClientRoles());
    }

    public function test_organizations_as_list_of_aliases(): void
    {
        $token = $this->token(['organization' => ['acme', 'globex']]);

        $this->assertSame(['acme' => [], 'globex' => []], $token->organizations());
        $this->assertTrue($token->belongsToOrganization('acme'));
        $this->assertFalse($token->belongsToOrganization('initech'));
    }

    public function test_organizations_as_map_with_attributes(): void
    {
        $token = $this->token(['organization' => ['acme' => ['id' => 'org-1', 'tier' => ['gold']]]]);

        $this->assertSame(['acme' => ['id' => 'org-1', 'tier' => ['gold']]], $token->organizations());
    }

    public function test_audience_normalisation_and_expiry(): void
    {
        $token = $this->token(['aud' => 'account', 'exp' => time() - 10]);

        $this->assertSame(['account'], $token->audience());
        $this->assertTrue($token->isExpired());
        $this->assertFalse($token->isExpired(60));
    }
}
