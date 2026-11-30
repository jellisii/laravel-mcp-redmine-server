<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Concerns\DescribesIssueRelations;
use App\Services\RedmineService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RuntimeException;

#[Description('List the relations of a Redmine issue (blocks, precedes, duplicates, relates, …) with their relation IDs. Use the relation ID with delete-issue-relation-tool.')]
#[IsReadOnly]
final class GetIssueRelationsTool extends Tool
{
    use DescribesIssueRelations;

    public function handle(Request $request, RedmineService $redmine): Response
    {
        try {
            $request->validate([
                'issue_id' => ['required', 'integer', 'min:1'],
            ]);

            $issueId = $request->integer('issue_id');
            $relations = $redmine->getIssueRelations($issueId);

            if ($relations === []) {
                return Response::text(sprintf('Issue #%d has no relations.', $issueId));
            }

            $lines = [sprintf('Issue #%d has %d relation(s):', $issueId, count($relations))];

            foreach ($relations as $relation) {
                $lines[] = $this->describeRelation($relation);
            }

            return Response::text(implode("\n", $lines));
        } catch (RuntimeException $runtimeException) {
            return Response::error('Failed to retrieve issue relations: '.$runtimeException->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'issue_id' => $schema->integer()
                ->description('Redmine issue number')
                ->required(),
        ];
    }
}
