<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Concerns\DescribesIssueRelations;
use App\Services\RedmineService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use RuntimeException;

#[Description('Create a relation between two Redmine issues, e.g. "#10 blocks #12" or "#10 precedes #12". Confirm with the user before calling.')]
final class CreateIssueRelationTool extends Tool
{
    use DescribesIssueRelations;

    /**
     * Relation types accepted by the Redmine API, read as "issue_id <type> issue_to_id".
     */
    public const array RELATION_TYPES = [
        'relates',
        'duplicates',
        'duplicated',
        'blocks',
        'blocked',
        'precedes',
        'follows',
        'copied_to',
        'copied_from',
    ];

    public function handle(Request $request, RedmineService $redmine): Response
    {
        try {
            $request->validate([
                'issue_id' => ['required', 'integer', 'min:1'],
                'issue_to_id' => ['required', 'integer', 'min:1', 'different:issue_id'],
                'relation_type' => ['required', 'string', Rule::in(self::RELATION_TYPES)],
                'delay' => ['nullable', 'integer', 'prohibited_unless:relation_type,precedes,follows'],
            ]);

            $relation = $redmine->createIssueRelation(
                $request->integer('issue_id'),
                $request->integer('issue_to_id'),
                $request->string('relation_type')->toString(),
                $request->filled('delay') ? $request->integer('delay') : null,
            );

            return Response::text("Issue relation created.\n".$this->describeRelation($relation));
        } catch (RuntimeException $runtimeException) {
            return Response::error('Failed to create issue relation: '.$runtimeException->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'issue_id' => $schema->integer()
                ->description('Issue the relation starts from (the subject of "issue_id <relation_type> issue_to_id")')
                ->required(),
            'issue_to_id' => $schema->integer()
                ->description('Issue the relation points to')
                ->required(),
            'relation_type' => $schema->string()
                ->enum(self::RELATION_TYPES)
                ->description('How issue_id relates to issue_to_id, e.g. "blocks" means issue_id blocks issue_to_id')
                ->required(),
            'delay' => $schema->integer()
                ->description('Days between the issues. Only allowed for "precedes" and "follows".'),
        ];
    }
}
