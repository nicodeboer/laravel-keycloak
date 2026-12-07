<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Console;

use Illuminate\Console\Command;

final class InstallCommand extends Command
{
    protected $signature = 'keycloak:install {--force : Overwrite existing files}';

    protected $description = 'Publish the Keycloak config and migration and show the required .env keys';

    public function handle(): int
    {
        $this->callSilently('vendor:publish', ['--tag' => 'keycloak-config', '--force' => $this->option('force')]);
        $this->components->info('Published config/keycloak.php');

        $this->callSilently('vendor:publish', ['--tag' => 'keycloak-migrations', '--force' => $this->option('force')]);
        $this->components->info('Published the users migration (keycloak_id column).');

        $this->newLine();
        $this->line('Add these to your <comment>.env</comment>:');
        $this->newLine();
        $this->line('KEYCLOAK_BASE_URL=https://auth.example.com');
        $this->line('KEYCLOAK_REALM=my-realm');
        $this->line('KEYCLOAK_CLIENT_ID=my-app');
        $this->line('KEYCLOAK_CLIENT_SECRET=');
        $this->newLine();
        $this->line('Then: <info>php artisan migrate</info> and <info>php artisan keycloak:check</info>');

        return self::SUCCESS;
    }
}
