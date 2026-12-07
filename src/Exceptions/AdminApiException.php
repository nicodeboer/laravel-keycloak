<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Exceptions;

use Illuminate\Http\Client\Response;

final class AdminApiException extends KeycloakException
{
    public function __construct(string $message, public readonly int $status)
    {
        parent::__construct($message);
    }

    public static function fromResponse(string $method, string $path, Response $response): self
    {
        $detail = $response->json('errorMessage') ?? $response->json('error') ?? '';

        return new self(sprintf('Keycloak Admin API %s %s returned HTTP %d %s', $method, $path, $response->status(), $detail), $response->status());
    }
}
