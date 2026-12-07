<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tenancy;

use Illuminate\Http\Request;
use NicoDeBoer\Keycloak\KeycloakManager;

/**
 * Determines the active organization for the current request.
 *
 * The candidate alias comes from the configured sources (route parameter,
 * header, session, subdomain, or the user's only organization) and is
 * accepted ONLY if the user's token lists it as a membership. The token is
 * the authority; request input is merely a selector.
 */
class TenantManager
{
    private ?Organization $current = null;

    private bool $resolved = false;

    /**
     * @param  array{claim?: string, sources?: list<string>, header?: string, route_parameter?: string, session_key?: string}  $config
     */
    public function __construct(
        private readonly KeycloakManager $keycloak,
        private readonly array $config,
        private ?Request $request = null,
    ) {
    }

    public function setRequest(Request $request): void
    {
        $this->request = $request;
        $this->reset();
    }

    public function current(): ?Organization
    {
        if (! $this->resolved) {
            $this->current = $this->resolve();
            $this->resolved = true;
        }

        return $this->current;
    }

    /** Requested alias (from request input), whether or not the user is a member. */
    public function requested(): ?string
    {
        foreach ($this->config['sources'] ?? [] as $source) {
            $alias = match ($source) {
                'route' => $this->fromRoute(),
                'header' => $this->request?->header($this->config['header'] ?? 'X-Organization'),
                'session' => $this->request?->hasSession() ? $this->request->session()->get($this->sessionKey()) : null,
                'subdomain' => $this->fromSubdomain(),
                default => null,
            };

            if (is_string($alias) && $alias !== '') {
                return $alias;
            }
        }

        return null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function memberships(): array
    {
        return $this->keycloak->token()?->organizations($this->claim()) ?? [];
    }

    public function isMember(string $alias): bool
    {
        return array_key_exists($alias, $this->memberships());
    }

    /**
     * Activate an organization for this request; with $remember the choice
     * is stored in the session (web organization switcher).
     */
    public function switchTo(string $alias, bool $remember = true): ?Organization
    {
        if (! $this->isMember($alias)) {
            return null;
        }

        if ($remember && $this->request?->hasSession()) {
            $this->request->session()->put($this->sessionKey(), $alias);
        }

        $this->current = new Organization($alias, $this->memberships()[$alias]);
        $this->resolved = true;

        return $this->current;
    }

    public function forget(): void
    {
        if ($this->request?->hasSession()) {
            $this->request->session()->forget($this->sessionKey());
        }

        $this->reset();
    }

    public function reset(): void
    {
        $this->current = null;
        $this->resolved = false;
    }

    private function resolve(): ?Organization
    {
        $memberships = $this->memberships();

        if ($memberships === []) {
            return null;
        }

        $alias = $this->requested();

        if ($alias === null && in_array('single', $this->config['sources'] ?? [], true) && count($memberships) === 1) {
            $alias = array_key_first($memberships);
        }

        if ($alias === null || ! array_key_exists($alias, $memberships)) {
            return null;
        }

        return new Organization($alias, $memberships[$alias]);
    }

    private function fromRoute(): ?string
    {
        $value = $this->request?->route($this->config['route_parameter'] ?? 'organization');

        return is_string($value) ? $value : null;
    }

    private function fromSubdomain(): ?string
    {
        $host = $this->request?->getHost();

        if ($host === null || substr_count($host, '.') < 2) {
            return null;
        }

        return explode('.', $host, 2)[0];
    }

    private function claim(): string
    {
        return $this->config['claim'] ?? 'organization';
    }

    private function sessionKey(): string
    {
        return $this->config['session_key'] ?? 'keycloak.organization';
    }
}
