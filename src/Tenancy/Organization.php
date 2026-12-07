<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tenancy;

/**
 * A Keycloak Organization the current user is acting in.
 */
final readonly class Organization
{
    /**
     * @param  array<string, mixed>  $attributes  attributes from the token mapper (id, custom attributes)
     */
    public function __construct(
        public string $alias,
        public array $attributes = [],
    ) {
    }

    /** Organization id, available when the mapper includes ids. */
    public function id(): ?string
    {
        $id = $this->attributes['id'] ?? null;

        return is_string($id) ? $id : null;
    }

    public function attribute(string $key, mixed $default = null): mixed
    {
        $value = $this->attributes[$key] ?? $default;

        // Keycloak serialises custom attributes as single-element lists.
        return is_array($value) && array_is_list($value) && count($value) === 1 ? $value[0] : $value;
    }
}
