<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Concerns\FormatsIssueReferences;
use App\Services\RedmineService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RuntimeException;

#[Description('Search Redmine issues by subject (title) across every project the API key can see, or within one project. Searches open and closed issues by default. Does not search descriptions or notes.')]
#[IsReadOnly]
final class SearchIssuesTool extends Tool
{
    use FormatsIssueReferences;

    public function handle(Request $request, RedmineService $redmine): Response
    {
        try {
            $request->validate([
                // Redmine treats "|" as a value separator and would silently drop the text after it.
                'subject' => ['required', 'string', 'max:255', 'not_regex:/\|/'],
                'project_id' => ['nullable', 'integer', 'min:1'],
                'status' => ['nullable', 'in:open,closed,all'],
                'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
                'offset' => ['nullable', 'integer', 'min:0'],
            ], [
                'subject.not_regex' => 'The subject cannot contain "|". Search for the text on one side of it instead.',
            ]);

            $subject = $request->string('subject')->trim()->toString();
            $offset = $request->filled('offset') ? $request->integer('offset') : 0;

            $result = $redmine->searchIssues($subject, [
                'project_id' => $request->filled('project_id') ? $request->integer('project_id') : null,
                'status' => $request->filled('status') ? $request->string('status')->toString() : 'all',
                'limit' => $request->filled('limit') ? $request->integer('limit') : 25,
                'offset' => $offset,
            ]);

            $issues = $result['items'];
            $total = $result['total'];

            if ($issues === []) {
                return Response::text(sprintf('No issues found with a subject matching "%s".', $subject));
            }

            $nextOffset = $offset + count($issues);
            $header = $nextOffset < $total
                ? sprintf('%d total issue(s) matching "%s", showing %d–%d. Use offset=%d for the next page.', $total, $subject, $offset + 1, $nextOffset, $nextOffset)
                : sprintf('%d issue(s) matching "%s":', count($issues), $subject);

            $lines = [$header."\n"];

            foreach ($issues as $issue) {
                $id = $this->intOf($issue['id']);
                $issueSubject = $this->strOf($issue['subject'] ?? '');
                $project = $this->referenceLabel($issue, 'project', '—');
                $status = $this->strOf(data_get($issue, 'status.name'));
                $priority = $this->strOf(data_get($issue, 'priority.name'));
                $tracker = $this->referenceLabel($issue, 'tracker', '—');
                $milestone = $this->referenceLabel($issue, 'fixed_version', 'None');
                $assigned = $this->strOf(data_get($issue, 'assigned_to.name'), 'Unassigned');
                $lines[] = "• #{$id} [{$priority}] {$issueSubject}\n  Project: {$project} | Status: {$status} | Tracker: {$tracker} | Milestone: {$milestone} | Assigned: {$assigned}";
            }

            return Response::text(implode("\n", $lines));
        } catch (RuntimeException $runtimeException) {
            return Response::error('Failed to search issues: '.$runtimeException->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'subject' => $schema->string()
                ->description('Text to look for in the issue subject. Matches part of a subject and ignores case. Cannot contain "|".')
                ->required(),
            'project_id' => $schema->integer()
                ->description('Search only this Redmine project ID. Omit to search every visible project.'),
            'status' => $schema->string()
                ->enum(['open', 'closed', 'all'])
                ->description('Filter by issue status. Defaults to "all".')
                ->default('all'),
            'limit' => $schema->integer()
                ->description('Maximum number of issues to return (1–100). Defaults to 25.')
                ->default(25),
            'offset' => $schema->integer()
                ->description('Number of issues to skip for pagination. Defaults to 0.')
                ->default(0),
        ];
    }
}
