<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RedmineRequest;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Optional database log of requests sent to Redmine. Recording never
 * breaks the request being logged: a database failure is only reported
 * to the application log.
 */
final readonly class RedmineRequestLog
{
    /**
     * Hidden context key holding the name of the MCP tool being run.
     */
    public const string MCP_TOOL_CONTEXT_KEY = 'mcp_tool';

    public static function isEnabled(): bool
    {
        return config()->boolean('redmine.request_log.enabled');
    }

    public function record(CompletedHttpRequest $request, string $redmineUrl, ?int $apiKeyOwnerId): void
    {
        try {
            RedmineRequest::query()->create([
                'instance' => $this->instanceName(),
                'redmine_url' => $redmineUrl,
                'redmine_user_id' => $apiKeyOwnerId,
                'mcp_tool' => $this->mcpToolName(),
                'method' => $request->method,
                'path' => $request->path,
                'query' => $request->query === [] ? null : $request->query,
                'status' => $request->status,
                'duration_ms' => $request->durationMs,
                'error' => $request->error,
            ]);
        } catch (Throwable $throwable) {
            Log::warning('Could not record Redmine request: '.$throwable->getMessage());
        }
    }

    private function instanceName(): string
    {
        $instance = config('redmine.request_log.instance');

        if (is_string($instance) && $instance !== '') {
            return $instance;
        }

        return 'unknown';
    }

    private function mcpToolName(): ?string
    {
        $toolName = Context::getHidden(self::MCP_TOOL_CONTEXT_KEY);

        return is_string($toolName) ? $toolName : null;
    }
}
