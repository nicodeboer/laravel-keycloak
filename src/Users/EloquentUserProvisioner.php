<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Users;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use NicoDeBoer\Keycloak\Events\UserProvisioned;
use NicoDeBoer\Keycloak\Events\UserSynced;
use NicoDeBoer\Keycloak\Exceptions\KeycloakException;
use NicoDeBoer\Keycloak\Token\KeycloakToken;

/**
 * Just-in-time provisioning of local Eloquent users keyed on the Keycloak
 * subject ("sub"). Keycloak stays the source of truth for identity; the
 * local row exists for foreign keys and app-specific data.
 */
class EloquentUserProvisioner implements UserProvisioner
{
    /**
     * @param  array{model: class-string<Model>, identifier_column?: string, create_missing?: bool, match_existing_by_email?: bool, attributes?: array<string, string>}  $config
     */
    public function __construct(
        private readonly array $config,
        private readonly Dispatcher $events,
    ) {
    }

    public function resolve(KeycloakToken $token, bool $sync = true): ?Authenticatable
    {
        if ($token->subject() === '') {
            return null;
        }

        $model = $this->model();
        $column = $this->config['identifier_column'] ?? 'keycloak_id';

        /** @var (Model&Authenticatable)|null $user */
        $user = $model->newQuery()->where($column, $token->subject())->first();

        if ($user === null && $sync && ($this->config['match_existing_by_email'] ?? false)) {
            $user = $this->matchByEmail($model, $token, $column);
        }

        if ($user === null) {
            if (! $sync || ! ($this->config['create_missing'] ?? true)) {
                return null;
            }

            $user = $model->newInstance();
            $user->forceFill([$column => $token->subject(), ...$this->attributes($token)])->save();

            $this->events->dispatch(new UserProvisioned($user, $token));
        } elseif ($sync) {
            $user->forceFill($this->attributes($token));

            if ($user->isDirty()) {
                $user->save();
                $this->events->dispatch(new UserSynced($user, $token));
            }
        }

        if (method_exists($user, 'setKeycloakToken')) {
            $user->setKeycloakToken($token);
        }

        return $user;
    }

    /**
     * Links a pre-existing local account (e.g. from before the Keycloak
     * migration) – only when Keycloak vouches the e-mail address is verified.
     */
    private function matchByEmail(Model $model, KeycloakToken $token, string $column): ?Model
    {
        if ($token->email() === null || $token->get('email_verified') !== true) {
            return null;
        }

        $user = $model->newQuery()->where('email', $token->email())->whereNull($column)->first();
        $user?->forceFill([$column => $token->subject()])->save();

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(KeycloakToken $token): array
    {
        $attributes = [];

        foreach ($this->config['attributes'] ?? [] as $column => $claim) {
            $value = $token->get($claim);

            if ($value !== null) {
                $attributes[$column] = $value;
            }
        }

        return $attributes;
    }

    private function model(): Model
    {
        $class = $this->config['model'] ?? null;

        if (! is_string($class) || ! is_subclass_of($class, Model::class)) {
            throw new KeycloakException('keycloak.users.model must be an Eloquent model class.');
        }

        return new $class;
    }
}
