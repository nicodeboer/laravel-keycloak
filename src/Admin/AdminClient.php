<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Admin;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;
use NicoDeBoer\Keycloak\Exceptions\AdminApiException;
use NicoDeBoer\Keycloak\OAuth\OidcClient;
use NicoDeBoer\Keycloak\Support\HttpClient;
use NicoDeBoer\Keycloak\Support\Realm;

/**
 * Client for the Keycloak Admin REST API, authenticated with a service
 * account (client credentials). Covers users, roles, groups and
 * organizations; anything else is reachable through get()/post()/put()/delete().
 *
 * @see https://www.keycloak.org/docs-api/latest/rest-api/index.html
 */
class AdminClient
{
    /** @var array<string, string> clientId => internal UUID */
    private array $clientUuids = [];

    public function __construct(
        private readonly Realm $realm,
        private readonly HttpClient $http,
        private readonly OidcClient $serviceAccount,
    ) {
    }

    // ---------------------------------------------------------------- users

    /**
     * @param  array<string, mixed>  $query  search, email, username, first, max, exact, q (attributes) …
     * @return list<array<string, mixed>>
     */
    public function users(array $query = []): array
    {
        return $this->get('/users', $query) ?? [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function user(string $id): ?array
    {
        return $this->get('/users/'.self::segment($id), allowNotFound: true);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function userByEmail(string $email): ?array
    {
        return $this->users(['email' => $email, 'exact' => 'true'])[0] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function userByUsername(string $username): ?array
    {
        return $this->users(['username' => $username, 'exact' => 'true'])[0] ?? null;
    }

    /**
     * Create a user and return its id.
     *
     * @param  array<string, mixed>  $user  UserRepresentation, e.g. ['username' => ..., 'email' => ..., 'enabled' => true]
     */
    public function createUser(array $user): string
    {
        $response = $this->send('POST', '/users', $user + ['enabled' => true]);

        return $this->idFromLocation($response);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function updateUser(string $id, array $changes): void
    {
        $this->send('PUT', '/users/'.self::segment($id), $changes);
    }

    public function deleteUser(string $id): void
    {
        $this->send('DELETE', '/users/'.self::segment($id));
    }

    public function setPassword(string $id, string $password, bool $temporary = false): void
    {
        $this->send('PUT', '/users/'.self::segment($id).'/reset-password', [
            'type' => 'password',
            'value' => $password,
            'temporary' => $temporary,
        ]);
    }

    /**
     * Send the "execute actions" e-mail, e.g. to let an invited user set a password.
     *
     * @param  list<string>  $actions  UPDATE_PASSWORD, VERIFY_EMAIL, CONFIGURE_TOTP, UPDATE_PROFILE …
     */
    public function sendActionsEmail(string $id, array $actions, ?int $lifespan = null, ?string $redirectUri = null, ?string $clientId = null): void
    {
        $query = array_filter(['lifespan' => $lifespan, 'redirect_uri' => $redirectUri, 'client_id' => $clientId ?? ($redirectUri ? $this->serviceAccount->clientId() : null)]);

        $this->send('PUT', '/users/'.self::segment($id).'/execute-actions-email', $actions, $query);
    }

    /** End all sessions of a user. */
    public function logoutUser(string $id): void
    {
        $this->send('POST', '/users/'.self::segment($id).'/logout');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function userSessions(string $id): array
    {
        return $this->get('/users/'.self::segment($id).'/sessions') ?? [];
    }

    // ---------------------------------------------------------------- roles

    /**
     * @return list<string>
     */
    public function userRealmRoles(string $userId): array
    {
        return array_column($this->get('/users/'.self::segment($userId).'/role-mappings/realm') ?? [], 'name');
    }

    /**
     * @param  list<string>  $roles
     */
    public function assignRealmRoles(string $userId, array $roles): void
    {
        $this->send('POST', '/users/'.self::segment($userId).'/role-mappings/realm', $this->realmRoleRepresentations($roles));
    }

    /**
     * @param  list<string>  $roles
     */
    public function removeRealmRoles(string $userId, array $roles): void
    {
        $this->send('DELETE', '/users/'.self::segment($userId).'/role-mappings/realm', $this->realmRoleRepresentations($roles));
    }

    /**
     * @return list<string>
     */
    public function userClientRoles(string $userId, string $clientId): array
    {
        return array_column($this->get('/users/'.self::segment($userId).'/role-mappings/clients/'.self::segment($this->clientUuid($clientId))) ?? [], 'name');
    }

    /**
     * @param  list<string>  $roles
     */
    public function assignClientRoles(string $userId, string $clientId, array $roles): void
    {
        $uuid = $this->clientUuid($clientId);
        $this->send('POST', '/users/'.self::segment($userId).'/role-mappings/clients/'.self::segment($uuid), $this->clientRoleRepresentations($uuid, $roles));
    }

    /**
     * @param  list<string>  $roles
     */
    public function removeClientRoles(string $userId, string $clientId, array $roles): void
    {
        $uuid = $this->clientUuid($clientId);
        $this->send('DELETE', '/users/'.self::segment($userId).'/role-mappings/clients/'.self::segment($uuid), $this->clientRoleRepresentations($uuid, $roles));
    }

    /** Resolve a clientId (e.g. "my-app") to Keycloak's internal client UUID. */
    public function clientUuid(string $clientId): string
    {
        return $this->clientUuids[$clientId] ??= (string) (($this->get('/clients', ['clientId' => $clientId])[0]['id'] ?? null)
            ?? throw new AdminApiException("Client [{$clientId}] not found.", 404));
    }

    // --------------------------------------------------------------- groups

    /**
     * @return array<string, mixed>|null
     */
    public function groupByPath(string $path): ?array
    {
        return $this->get('/group-by-path/'.implode('/', array_map(static fn (string $part): string => self::segment($part), explode('/', trim($path, '/')))), allowNotFound: true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function userGroups(string $userId): array
    {
        return $this->get('/users/'.self::segment($userId).'/groups') ?? [];
    }

    public function addUserToGroup(string $userId, string $groupId): void
    {
        $this->send('PUT', '/users/'.self::segment($userId).'/groups/'.self::segment($groupId));
    }

    public function removeUserFromGroup(string $userId, string $groupId): void
    {
        $this->send('DELETE', '/users/'.self::segment($userId).'/groups/'.self::segment($groupId));
    }

    // -------------------------------------------------------- organizations

    /**
     * @param  array<string, mixed>  $query  search, exact, first, max, briefRepresentation
     * @return list<array<string, mixed>>
     */
    public function organizations(array $query = []): array
    {
        return $this->get('/organizations', $query) ?? [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function organization(string $id): ?array
    {
        return $this->get('/organizations/'.self::segment($id), allowNotFound: true);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function organizationByAlias(string $alias): ?array
    {
        foreach ($this->organizations(['search' => $alias, 'exact' => 'true', 'briefRepresentation' => 'false']) as $organization) {
            if (($organization['alias'] ?? null) === $alias) {
                return $organization;
            }
        }

        return null;
    }

    /**
     * Create an organization and return its id.
     *
     * @param  list<string>  $domains
     * @param  array<string, list<string>>  $attributes
     */
    public function createOrganization(string $name, ?string $alias = null, array $domains = [], array $attributes = []): string
    {
        $response = $this->send('POST', '/organizations', array_filter([
            'name' => $name,
            'alias' => $alias,
            'enabled' => true,
            'domains' => array_map(static fn (string $d) => ['name' => $d, 'verified' => false], $domains),
            'attributes' => $attributes ?: null,
        ], static fn ($v) => $v !== null));

        return $this->idFromLocation($response);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function updateOrganization(string $id, array $changes): void
    {
        $current = $this->organization($id) ?? throw new AdminApiException("Organization [{$id}] not found.", 404);

        $this->send('PUT', '/organizations/'.self::segment($id), [...$current, ...$changes]);
    }

    public function deleteOrganization(string $id): void
    {
        $this->send('DELETE', '/organizations/'.self::segment($id));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function organizationMembers(string $organizationId, array $query = []): array
    {
        return $this->get('/organizations/'.self::segment($organizationId).'/members', $query) ?? [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function userOrganizations(string $userId): array
    {
        return $this->get('/organizations/members/'.self::segment($userId).'/organizations') ?? [];
    }

    public function addOrganizationMember(string $organizationId, string $userId): void
    {
        // The endpoint expects the bare user id as JSON string body.
        $this->send('POST', '/organizations/'.self::segment($organizationId).'/members', $userId);
    }

    public function removeOrganizationMember(string $organizationId, string $userId): void
    {
        $this->send('DELETE', '/organizations/'.self::segment($organizationId).'/members/'.self::segment($userId));
    }

    /** Invite someone (new or existing account) by e-mail; Keycloak sends the invitation. */
    public function inviteToOrganization(string $organizationId, string $email, ?string $firstName = null, ?string $lastName = null): void
    {
        $this->sendForm('/organizations/'.self::segment($organizationId).'/members/invite-user', array_filter([
            'email' => $email,
            'firstName' => $firstName,
            'lastName' => $lastName,
        ]));
    }

    public function inviteExistingUserToOrganization(string $organizationId, string $userId): void
    {
        $this->sendForm('/organizations/'.self::segment($organizationId).'/members/invite-existing-user', ['id' => $userId]);
    }

    // --------------------------------------------------------- raw access

    /**
     * @param  array<string, mixed>  $query
     */
    public function get(string $path, array $query = [], bool $allowNotFound = false): mixed
    {
        $response = $this->send('GET', $path, query: $query, allowNotFound: $allowNotFound);

        return $response->status() === 404 ? null : $response->json();
    }

    public function post(string $path, mixed $body = null): Response
    {
        return $this->send('POST', $path, $body);
    }

    public function put(string $path, mixed $body = null): Response
    {
        return $this->send('PUT', $path, $body);
    }

    public function delete(string $path, mixed $body = null): Response
    {
        return $this->send('DELETE', $path, $body);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function send(string $method, string $path, mixed $body = null, array $query = [], bool $allowNotFound = false): Response
    {
        $url = $this->realm->adminBase().$path.($query ? '?'.http_build_query($query) : '');

        $response = $this->dispatch($method, $url, $body, fresh: false);

        if ($response->status() === 401) {
            // Cached service token may have been revoked; retry once with a new one.
            $response = $this->dispatch($method, $url, $body, fresh: true);
        }

        if ($response->successful() || ($allowNotFound && $response->status() === 404)) {
            return $response;
        }

        throw AdminApiException::fromResponse($method, $path, $response);
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function sendForm(string $path, array $fields): Response
    {
        $request = fn (bool $fresh) => $this->authorized($fresh)->asForm()->post($this->realm->adminBase().$path, $fields);

        $response = $request(false);

        if ($response->status() === 401) {
            $response = $request(true);
        }

        return $response->successful() ? $response : throw AdminApiException::fromResponse('POST', $path, $response);
    }

    private function dispatch(string $method, string $url, mixed $body, bool $fresh): Response
    {
        $request = $this->authorized($fresh);

        if ($body === null) {
            return $request->send($method, $url);
        }

        return $request->withBody(json_encode($body, JSON_THROW_ON_ERROR), 'application/json')->send($method, $url);
    }

    /**
     * Encode a value from a Keycloak response as one path segment. The host and
     * realm prefix are fixed by config, so an encoded segment cannot redirect
     * the request (see tests/Security/AdminClientPathInjectionTest.php).
     *
     * Empty, "." and ".." segments are rejected: self::segment() leaves them
     * as they are and Keycloak resolves dot segments, so an id such as ".."
     * would turn DELETE /users/{id} into DELETE on the realm itself (see
     * tests/Security/AdminClientDotSegmentTest.php).
     *
     * @psalm-taint-escape ssrf
     */
    private static function segment(string $value): string
    {
        if ($value === '' || $value === '.' || $value === '..') {
            throw new InvalidArgumentException(sprintf('Invalid Admin API path segment [%s].', $value));
        }

        return rawurlencode($value);
    }

    private function authorized(bool $fresh): PendingRequest
    {
        return $this->http->request()->withToken($this->serviceAccount->clientCredentialsToken(fresh: $fresh));
    }

    private function idFromLocation(Response $response): string
    {
        $location = $response->header('Location');

        return $location !== '' ? basename(parse_url($location, PHP_URL_PATH) ?: $location) : '';
    }

    /**
     * @param  list<string>  $roles
     * @return list<array<string, mixed>>
     */
    private function realmRoleRepresentations(array $roles): array
    {
        return array_map(fn (string $role) => $this->get('/roles/'.self::segment($role)), $roles);
    }

    /**
     * @param  list<string>  $roles
     * @return list<array<string, mixed>>
     */
    private function clientRoleRepresentations(string $clientUuid, array $roles): array
    {
        return array_map(fn (string $role) => $this->get('/clients/'.self::segment($clientUuid).'/roles/'.self::segment($role)), $roles);
    }
}
