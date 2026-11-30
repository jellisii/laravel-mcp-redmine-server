<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\RedmineService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use RuntimeException;

#[Description('Delete a relation between two Redmine issues. The issues themselves are not changed. Use get-issue-relations-tool to find the relation ID, and confirm with the user before calling.')]
final class DeleteIssueRelationTool extends Tool
{
    public function handle(Request $request, RedmineService $redmine): Response
    {
        try {
            $request->validate([
                'relation_id' => ['required', 'integer', 'min:1'],
            ]);

            $relationId = $request->integer('relation_id');
            $redmine->deleteIssueRelation($relationId);

            return Response::text(sprintf('Relation #%d has been deleted.', $relationId));
        } catch (RuntimeException $runtimeException) {
            return Response::error('Failed to delete issue relation: '.$runtimeException->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'relation_id' => $schema->integer()
                ->description('ID of the relation to delete (from get-issue-relations-tool), not an issue number')
                ->required(),
        ];
    }
}
