<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Console;

use Illuminate\Console\Command;
use NicoDeBoer\Keycloak\Admin\AdminClient;
use NicoDeBoer\Keycloak\OAuth\OidcClient;
use NicoDeBoer\Keycloak\Support\Realm;
use NicoDeBoer\Keycloak\Token\JwksProvider;
use Throwable;

/**
 * Verifies the configuration against the live Keycloak server.
 */
final class CheckCommand extends Command
{
    protected $signature = 'keycloak:check {--admin : Also verify Admin API access}';

    protected $description = 'Check connectivity and configuration against Keycloak';

    public function handle(Realm $realm, OidcClient $client, JwksProvider $jwks): int
    {
        $ok = true;

        $ok = $this->check('Discovery document reachable', function () use ($client, $realm) {
            $issuer = $client->discovery()['issuer'] ?? null;

            if ($issuer !== $realm->issuer()) {
                throw new \RuntimeException("issuer is [{$issuer}], expected [{$realm->issuer()}] – check KEYCLOAK_BASE_URL (public URL) and KEYCLOAK_INTERNAL_BASE_URL.");
            }

            return "issuer {$issuer}";
        }) && $ok;

        $ok = $this->check('Signing keys (JWKS)', function () use ($jwks) {
            $jwks->forget();
            $count = count($jwks->keys());

            if ($count === 0) {
                throw new \RuntimeException('no signing keys found');
            }

            return "{$count} key(s) cached";
        }) && $ok;

        if (config('keycloak.client_secret')) {
            $ok = $this->check('Client credentials grant', function () use ($client) {
                $client->clientCredentialsToken(fresh: true);

                return 'service account token obtained';
            }) && $ok;
        } else {
            $this->components->warn('No client secret configured: skipping client credentials check (public client?).');
        }

        if ($this->option('admin')) {
            $ok = $this->check('Admin API access', function () {
                $users = app(AdminClient::class)->users(['max' => 1]);

                return 'listed '.count($users).' user(s)';
            }) && $ok;
        }

        $this->newLine();
        $this->line('Configure in Keycloak (client <comment>'.config('keycloak.client_id').'</comment>):');
        $this->line('  Valid redirect URI:       '.route(config('keycloak.routes.name_prefix').'callback'));
        $this->line('  Post logout redirect URI: '.url(config('keycloak.web.redirect_after_logout')));
        $this->line('  Backchannel logout URL:   '.route(config('keycloak.routes.name_prefix').'backchannel-logout'));

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function check(string $label, callable $test): bool
    {
        try {
            $detail = $test();
            $this->components->twoColumnDetail($label, "<fg=green>OK</> {$detail}");

            return true;
        } catch (Throwable $e) {
            $this->components->twoColumnDetail($label, '<fg=red>FAIL</> '.$e->getMessage());

            return false;
        }
    }
}
