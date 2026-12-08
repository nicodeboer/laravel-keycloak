<?php

declare(strict_types=1);

namespace Workbench\App\Console;

use Illuminate\Console\Command;
use NicoDeBoer\Keycloak\Exceptions\AdminApiException;
use NicoDeBoer\Keycloak\Facades\Keycloak;

/**
 * Prepares the demo realm through the package's own Admin API client:
 * attaches the "organization" client scope and creates two organizations
 * with members. Safe to run more than once.
 */
class SetupKeycloakCommand extends Command
{
    protected $signature = 'demo:setup-keycloak';

    protected $description = 'Create the demo organizations and memberships in Keycloak';

    /** @var array<string, array{name: string, domain: string, members: list<string>}> */
    private const ORGANIZATIONS = [
        'acme' => ['name' => 'Acme Corp', 'domain' => 'acme.test', 'members' => ['alice', 'bob']],
        'globex' => ['name' => 'Globex', 'domain' => 'globex.test', 'members' => ['alice']],
    ];

    public function handle(): int
    {
        $admin = Keycloak::admin();

        $clientUuid = $admin->clientUuid((string) config('keycloak.client_id'));
        $scope = collect($admin->get('/client-scopes') ?? [])->firstWhere('name', 'organization');

        if ($scope === null) {
            $this->components->error('Client scope "organization" not found. Is this Keycloak 26+ with Organizations enabled for the realm?');

            return self::FAILURE;
        }

        $admin->put("/clients/{$clientUuid}/optional-client-scopes/{$scope['id']}");
        $this->components->info('Client scope "organization" attached to '.config('keycloak.client_id'));

        foreach (self::ORGANIZATIONS as $alias => $organization) {
            $id = $admin->organizationByAlias($alias)['id']
                ?? $admin->createOrganization($organization['name'], $alias, [$organization['domain']]);

            foreach ($organization['members'] as $username) {
                $user = $admin->userByUsername($username);

                if ($user === null) {
                    $this->components->warn("User {$username} not found, skipped.");

                    continue;
                }

                try {
                    $admin->addOrganizationMember($id, $user['id']);
                } catch (AdminApiException $e) {
                    if ($e->status !== 409) {
                        throw $e;
                    }
                }
            }

            $this->components->twoColumnDetail("{$organization['name']} ({$alias})", implode(', ', $organization['members']));
        }

        $this->newLine();
        $this->components->info('Done. Log in at http://localhost:8000 as alice/alice or bob/bob.');

        return self::SUCCESS;
    }
}
