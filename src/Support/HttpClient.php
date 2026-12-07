<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Support;

use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;

/**
 * Creates pre-configured HTTP requests towards Keycloak.
 *
 * The Laravel HTTP factory is resolved on every call, so Http::fake() in
 * tests works regardless of when the Keycloak services were built.
 */
final readonly class HttpClient
{
    /**
     * @param  array{timeout?: int|float, verify?: bool|string}  $options
     */
    public function __construct(private Container $container, private array $options = [])
    {
    }

    public function request(): PendingRequest
    {
        return $this->container->make(Factory::class)
            ->timeout($this->options['timeout'] ?? 10)
            ->withOptions(['verify' => $this->options['verify'] ?? true])
            ->acceptJson();
    }
}
