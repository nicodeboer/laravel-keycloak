# Example 6 – Admin API: onboarding and invitations

`Keycloak::admin()` talks to the Keycloak Admin REST API with a service account. See
[installation § 3.6](../installation.md#36-service-account-for-the-admin-api) for the
required roles.

## Customer onboarding: create an organization and invite the owner

```php
use NicoDeBoer\Keycloak\Facades\Keycloak;

class OnboardCustomer
{
    public function handle(string $company, string $alias, string $ownerEmail, string $domain): string
    {
        $admin = Keycloak::admin();

        $organizationId = $admin->createOrganization(
            name: $company,
            alias: $alias,
            domains: [$domain],
            attributes: ['plan' => ['trial']],
        );

        // Keycloak sends the invitation e-mail; the link lets the user register
        // or log in and become a member.
        $admin->inviteToOrganization($organizationId, $ownerEmail);

        return $organizationId;
    }
}
```

## Create a user with a role and a set-password e-mail

```php
$admin = Keycloak::admin();

$userId = $admin->createUser([
    'username' => 'jane@example.com',
    'email' => 'jane@example.com',
    'firstName' => 'Jane',
    'lastName' => 'Doe',
    'emailVerified' => true,
    'attributes' => ['employee_number' => ['4711']],
]);

$admin->assignRealmRoles($userId, ['support']);
$admin->assignClientRoles($userId, 'billing', ['invoice-viewer']);

$admin->sendActionsEmail($userId, ['UPDATE_PASSWORD', 'CONFIGURE_TOTP'], lifespan: 86400);
```

## Offboarding

```php
$user = $admin->userByEmail('jane@example.com');

$admin->updateUser($user['id'], ['enabled' => false]);
$admin->logoutUser($user['id']);   // ends sessions → back-channel logout in all apps
```

## Groups

```php
$group = $admin->groupByPath('/departments/finance');
$admin->addUserToGroup($userId, $group['id']);
```

## Organization membership

```php
$org = $admin->organizationByAlias('acme');

$admin->addOrganizationMember($org['id'], $userId);
$members = $admin->organizationMembers($org['id'], ['max' => 100]);
$orgsOfUser = $admin->userOrganizations($userId);
```

## Anything else

```php
$clients = Keycloak::admin()->get('/clients', ['first' => 0, 'max' => 50]);
Keycloak::admin()->put('/users/'.$userId, ['requiredActions' => ['VERIFY_EMAIL']]);
```

Errors throw `NicoDeBoer\Keycloak\Exceptions\AdminApiException` with the HTTP status;
an expired service token is renewed and the call retried once automatically.

## Admin screens

The package has no UI of its own. A typical admin page is a thin controller around the
client:

```php
class TeamMemberController
{
    public function store(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $organization = Keycloak::organization();

        Keycloak::admin()->inviteToOrganization($organization->id(), $data['email']);

        return back()->with('status', "Invitation sent to {$data['email']}.");
    }
}
```

Protect such routes with `keycloak.role:…` and never let tenant admins pass arbitrary
organization ids: take the id from `Keycloak::organization()`.
