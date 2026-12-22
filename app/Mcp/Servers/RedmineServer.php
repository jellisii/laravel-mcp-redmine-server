<?php

declare(strict_types=1);

namespace App\Mcp\Servers;

use App\Mcp\Tools\CheckUnloggedUsersTool;
use App\Mcp\Tools\CreateIssueRelationTool;
use App\Mcp\Tools\CreateIssueTool;
use App\Mcp\Tools\DeleteIssueRelationTool;
use App\Mcp\Tools\DeleteIssueTool;
use App\Mcp\Tools\DeleteTimeEntryTool;
use App\Mcp\Tools\GetAssignedIssuesTool;
use App\Mcp\Tools\GetAttachmentTool;
use App\Mcp\Tools\GetIssuePrioritiesTool;
use App\Mcp\Tools\GetIssueRelationsTool;
use App\Mcp\Tools\GetIssueStatusesTool;
use App\Mcp\Tools\GetIssueTool;
use App\Mcp\Tools\GetMyTimesTool;
use App\Mcp\Tools\GetProjectIssuesTool;
use App\Mcp\Tools\GetProjectMembersTool;
use App\Mcp\Tools\GetProjectsTool;
use App\Mcp\Tools\GetProjectVersionsTool;
use App\Mcp\Tools\GetTimeEntryActivitiesTool;
use App\Mcp\Tools\GetTrackersTool;
use App\Mcp\Tools\GetUsersTool;
use App\Mcp\Tools\LogTimeTool;
use App\Mcp\Tools\SearchIssuesTool;
use App\Mcp\Tools\UpdateIssueStatusTool;
use App\Mcp\Tools\UpdateIssueTool;
use App\Services\RedmineRequestLog;
use Illuminate\Support\Facades\Context;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;

#[Name('Redmine PM Server')]
#[Version('1.0.0')]
#[Instructions(
    'MCP Server for Redmine project management. '.
    'Use this server to log time, manage issues, and track work. '.
    'Always confirm actions with the user before making changes in Redmine. '.
    'When logging time, ask for clarification if hours or task description are ambiguous.'
)]
final class RedmineServer extends Server
{
    public int $defaultPaginationLength = 50;

    protected array $tools = [
        GetProjectsTool::class,
        GetTrackersTool::class,
        GetIssueStatusesTool::class,
        GetIssuePrioritiesTool::class,
        GetTimeEntryActivitiesTool::class,
        GetUsersTool::class,
        GetProjectMembersTool::class,
        GetProjectVersionsTool::class,
        GetIssueTool::class,
        GetAttachmentTool::class,
        GetIssueRelationsTool::class,
        LogTimeTool::class,
        GetMyTimesTool::class,
        GetAssignedIssuesTool::class,
        CreateIssueTool::class,
        UpdateIssueStatusTool::class,
        UpdateIssueTool::class,
        DeleteIssueTool::class,
        DeleteTimeEntryTool::class,
        CreateIssueRelationTool::class,
        DeleteIssueRelationTool::class,
        GetProjectIssuesTool::class,
        SearchIssuesTool::class,
        CheckUnloggedUsersTool::class,
    ];

    /**
     * Append deployment-specific guidance from config to the built-in instructions.
     */
    public function createContext(): ServerContext
    {
        $context = parent::createContext();

        $extraInstructions = config('redmine.extra_instructions');

        if (! is_string($extraInstructions) || mb_trim($extraInstructions) === '') {
            return $context;
        }

        $context->instructions = mb_rtrim($context->instructions)."\n\n".mb_trim($extraInstructions);

        return $context;
    }

    /**
     * Run tool calls with the tool's name in hidden context, so the Redmine
     * requests a tool makes can be attributed to it in the request log.
     *
     * @return iterable<JsonRpcResponse>|JsonRpcResponse
     */
    protected function runMethodHandle(JsonRpcRequest $request, ServerContext $context): iterable|JsonRpcResponse
    {
        if ($request->method !== 'tools/call') {
            return parent::runMethodHandle($request, $context);
        }

        Context::addHidden(RedmineRequestLog::MCP_TOOL_CONTEXT_KEY, $request->get('name'));

        try {
            return parent::runMethodHandle($request, $context);
        } finally {
            Context::forgetHidden(RedmineRequestLog::MCP_TOOL_CONTEXT_KEY);
        }
    }
}
