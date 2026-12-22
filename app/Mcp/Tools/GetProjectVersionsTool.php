<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Concerns\CastsApiData;
use App\Services\RedmineService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RuntimeException;

#[Description(
    'List the milestones (Redmine "versions", shown on issues as Target version) available to a project, '.
    'including ones shared from other projects. '.
    'Use this to find the fixed_version_id for create-issue-tool or update-issue-tool. '.
    'Only open milestones can be assigned to issues.'
)]
#[IsReadOnly]
final class GetProjectVersionsTool extends Tool
{
    use CastsApiData;

    public function handle(Request $request, RedmineService $redmine): Response
    {
        try {
            $request->validate([
                'project_id' => ['required', 'integer', 'min:1'],
                'status' => ['nullable', 'in:open,locked,closed,all'],
            ]);

            $projectId = $request->integer('project_id');
            $status = $request->filled('status') ? $request->string('status')->toString() : 'open';

            $versions = $redmine->getProjectVersions($projectId);

            if ($status !== 'all') {
                $versions = array_values(array_filter(
                    $versions,
                    fn (array $version): bool => ($version['status'] ?? null) === $status,
                ));
            }

            $kind = $status === 'all' ? 'milestone(s)' : $status.' milestone(s)';

            if ($versions === []) {
                return Response::text(sprintf('No %s found for project #%d.', $kind, $projectId));
            }

            $lines = [sprintf("%d %s for project #%d:\n", count($versions), $kind, $projectId)];

            foreach ($versions as $version) {
                $lines[] = $this->formatVersion($version, $projectId);
            }

            return Response::text(implode("\n", $lines));
        } catch (RuntimeException $runtimeException) {
            return Response::error('Failed to retrieve milestones: '.$runtimeException->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project_id' => $schema->integer()
                ->description('Redmine project ID')
                ->required(),
            'status' => $schema->string()
                ->enum(['open', 'locked', 'closed', 'all'])
                ->description('Filter by milestone status. Defaults to "open", the only status issues can be assigned to.')
                ->default('open'),
        ];
    }

    /**
     * Formats one version as "• #<id>  <name>  — <status>, due <date>",
     * noting the owning project when the version is shared from another one.
     *
     * @param  array<string, mixed>  $version
     */
    private function formatVersion(array $version, int $projectId): string
    {
        $details = [$this->strOf($version['status'] ?? '', 'unknown status')];

        $dueDate = $this->strOf($version['due_date'] ?? '');

        if ($dueDate !== '') {
            $details[] = 'due '.$dueDate;
        }

        $owningProjectId = $this->intOf(data_get($version, 'project.id'));

        if ($owningProjectId > 0 && $owningProjectId !== $projectId) {
            $details[] = 'shared from '.$this->strOf(data_get($version, 'project.name'), 'project #'.$owningProjectId);
        }

        return sprintf(
            '• #%d  %s  — %s',
            $this->intOf($version['id'] ?? 0),
            $this->strOf($version['name'] ?? ''),
            implode(', ', $details),
        );
    }
}
