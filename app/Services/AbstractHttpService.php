<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

abstract readonly class AbstractHttpService
{
    abstract protected function apiBaseUrl(): string;

    /**
     * @return array<string, string>
     */
    abstract protected function apiHeaders(): array;

    abstract protected function apiLogChannel(): string;

    /**
     * Called once for every request sent, whether or not it got a response.
     */
    abstract protected function requestCompleted(CompletedHttpRequest $request): void;

    /**
     * @param  array<string, mixed>  $params
     *
     * @throws ConnectionException
     */
    protected function get(string $path, array $params = []): Response
    {
        return $this->send('GET', $path, $params, ['query' => $params]);
    }

    /**
     * @param  array<string, mixed>  $body
     *
     * @throws ConnectionException
     */
    protected function post(string $path, array $body = []): Response
    {
        return $this->send('POST', $path, [], ['json' => $body]);
    }

    /**
     * @param  array<string, mixed>  $body
     *
     * @throws ConnectionException
     */
    protected function put(string $path, array $body = []): Response
    {
        return $this->send('PUT', $path, [], ['json' => $body]);
    }

    /**
     * @throws ConnectionException
     */
    protected function delete(string $path): Response
    {
        return $this->send('DELETE', $path, [], []);
    }

    /**
     * @throws RuntimeException
     */
    protected function assertSuccessful(string $context, Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $errors = $response->json('errors');

        $message = match (true) {
            is_array($errors) => implode(', ', array_map(fn (mixed $e): string => is_scalar($e) ? (string) $e : '', $errors)),
            is_string($errors) => $errors,
            default => $response->body(),
        };

        throw new RuntimeException(sprintf('%s: HTTP %d — %s', $context, $response->status(), $message));
    }

    /**
     * @return array<string, mixed>
     */
    protected function jsonObject(Response $response, string $key): array
    {
        $data = $response->json($key);

        if (! is_array($data)) {
            return [];
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function jsonList(Response $response, string $key): array
    {
        $data = $response->json($key);

        if (! is_array($data)) {
            return [];
        }

        /** @var list<array<string, mixed>> $data */
        return $data;
    }

    /**
     * Sends the request, timing it and reporting it to {@see requestCompleted()}.
     *
     * @param  array<string, mixed>  $query  GET query parameters, safe to log. Empty for other methods,
     *                                       because POST/PUT bodies may hold descriptions, comments
     *                                       and user information and must never be logged.
     * @param  array<string, mixed>  $options  Options for the HTTP client (query string or JSON body).
     *
     * @throws ConnectionException
     */
    private function send(string $method, string $path, array $query, array $options): Response
    {
        Log::channel($this->apiLogChannel())->debug(sprintf('%s %s', $method, $path), $query);

        $startedAt = hrtime(true);

        try {
            $response = Http::timeout(10)->withHeaders($this->apiHeaders())->acceptJson()
                ->send($method, $this->apiBaseUrl().$path, $options);
        } catch (ConnectionException $connectionException) {
            $this->requestCompleted(new CompletedHttpRequest(
                method: $method,
                path: $path,
                query: $query,
                status: null,
                durationMs: $this->millisecondsSince($startedAt),
                error: $connectionException->getMessage(),
            ));

            throw $connectionException;
        }

        $this->requestCompleted(new CompletedHttpRequest(
            method: $method,
            path: $path,
            query: $query,
            status: $response->status(),
            durationMs: $this->millisecondsSince($startedAt),
        ));

        return $response;
    }

    private function millisecondsSince(int $startedAtNanoseconds): int
    {
        return intdiv(hrtime(true) - $startedAtNanoseconds, 1_000_000);
    }
}
