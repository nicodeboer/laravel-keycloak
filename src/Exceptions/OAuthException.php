<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Exceptions;

use Illuminate\Http\Client\Response;

final class OAuthException extends KeycloakException
{
    public function __construct(
        string $message,
        public readonly ?string $error = null,
        public readonly ?int $status = null,
    ) {
        parent::__construct($message);
    }

    public static function fromResponse(string $context, Response $response): self
    {
        $error = $response->json('error');
        $description = $response->json('error_description') ?? $response->json('errorMessage');

        return new self(
            sprintf('%s failed (HTTP %d)%s', $context, $response->status(), $error ? ": {$error}".($description ? " – {$description}" : '') : ''),
            is_string($error) ? $error : null,
            $response->status(),
        );
    }
}
