<?php

declare(strict_types=1);

namespace App\Services;

/**
 * What an API request did: sent, answered (or failed to connect), and timed.
 */
final readonly class CompletedHttpRequest
{
    /**
     * @param  array<string, mixed>  $query  GET query parameters only; request bodies are never kept.
     * @param  int|null  $status  HTTP status, or null when no response arrived.
     * @param  string|null  $error  Connection error message, when no response arrived.
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $query,
        public ?int $status,
        public int $durationMs,
        public ?string $error = null,
    ) {}
}
