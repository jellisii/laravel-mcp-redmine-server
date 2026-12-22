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
use RuntimeException;

#[Description(
    'Add a note (comment) to a Redmine issue and/or change its assignee, tracker or milestone (target version). '.
    'Provide at least one of notes, assigned_to_id, tracker_id or fixed_version_id. '.
    'Confirm the note text and each new value with the user before applying.'
)]
final class UpdateIssueTool extends Tool
{
    use FormatsIssueReferences;

    /**
     * The issue fields this tool can set, keyed by request parameter, in the
     * order they are reported.
     *
     * - issue_key:   where the issue JSON holds the field, e.g. {"tracker": {"id", "name"}}
     * - label:       name shown in the change summary
     * - unset_label: shown when the issue has no value for the field
     * - not_applied: message when Redmine silently ignored the change
     * - already_set: message when the field already held the requested value
     *
     * @var array<string, array{issue_key: string, label: string, unset_label: string, not_applied: string, already_set: string}>
     */
    private const array EDITABLE_FIELDS = [
        'assigned_to_id' => [
            'issue_key' => 'assigned_to',
            'label' => 'assigned_to',
            'unset_label' => 'Unassigned',
            'not_applied' => 'Assignment was NOT applied: the assignee is still %s.',
            'already_set' => 'Already assigned to %s.',
        ],
        'tracker_id' => [
            'issue_key' => 'tracker',
            'label' => 'tracker',
            'unset_label' => '—',
            'not_applied' => 'Tracker change was NOT applied: the tracker is still %s.',
            'already_set' => 'Tracker is already %s.',
        ],
        'fixed_version_id' => [
            'issue_key' => 'fixed_version',
            'label' => 'milestone',
            'unset_label' => 'None',
            'not_applied' => 'Milestone change was NOT applied: the milestone is still %s.',
            'already_set' => 'Milestone is already %s.',
        ],
    ];

    public function handle(Request $request, RedmineService $redmine): Response
    {
        try {
            $request->validate([
                'issue_id' => ['required', 'integer', 'min:1'],
                'notes' => ['nullable', 'string', 'required_without_all:assigned_to_id,tracker_id,fixed_version_id'],
                'assigned_to_id' => ['nullable', 'integer', 'min:1'],
                'tracker_id' => ['nullable', 'integer', 'min:1'],
                'fixed_version_id' => ['nullable', 'integer', 'min:1'],
            ]);

            $issueId = $request->integer('issue_id');
            $notes = $request->filled('notes') ? $request->string('notes')->toString() : null;
            $requestedIds = $this->requestedFieldIds($request);

            $before = $redmine->getIssue($issueId);
            $redmine->updateIssue(
                $issueId,
                $notes,
                $requestedIds['assigned_to_id'] ?? null,
                $requestedIds['tracker_id'] ?? null,
                $requestedIds['fixed_version_id'] ?? null,
            );
            $after = $redmine->getIssue($issueId);

            $lines = [sprintf('Issue #%d: %s', $issueId, $this->strOf($before['subject'] ?? '')), ''];
            $alreadySetLines = [];
            $notAppliedLines = [];

            foreach ($requestedIds as $field => $requestedId) {
                $spec = self::EDITABLE_FIELDS[$field];
                $oldLabel = $this->referenceLabel($before, $spec['issue_key'], $spec['unset_label']);
                $newLabel = $this->referenceLabel($after, $spec['issue_key'], $spec['unset_label']);

                if ($this->savedId($after, $spec['issue_key']) !== $requestedId) {
                    $notAppliedLines[] = sprintf($spec['not_applied'], $newLabel);

                    continue;
                }

                if ($this->savedId($before, $spec['issue_key']) === $requestedId) {
                    $alreadySetLines[] = '  '.sprintf($spec['already_set'], $newLabel);

                    continue;
                }

                $lines[] = sprintf('  %-12s  %s  →  %s', $spec['label'].':', $oldLabel, $newLabel);
            }

            if ($notes !== null) {
                $lines[] = '  Note added:';
                $lines[] = '    '.$notes;
            }

            $lines = [...$lines, ...$alreadySetLines];

            if ($notAppliedLines !== []) {
                $lines[] = '';
                $lines = [...$lines, ...$notAppliedLines];
                $lines[] = 'Redmine silently ignores fields the API user may not edit, so the API user likely lacks '.
                    'the "Edit issues" permission (or the workflow makes the field read-only) in this project.';

                return Response::error(implode("\n", $lines));
            }

            return Response::text(implode("\n", $lines));
        } catch (RuntimeException $runtimeException) {
            return Response::error('Failed to update issue: '.$runtimeException->getMessage());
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
            'notes' => $schema->string()
                ->description('Comment to add to the issue history. Required if no other field is provided.'),
            'assigned_to_id' => $schema->integer()
                ->description('Redmine user ID to assign the issue to. Use get-project-members-tool or get-issue-tool to find user IDs.'),
            'tracker_id' => $schema->integer()
                ->description('Tracker ID to move the issue to (e.g. Bug, Feature). Use get-trackers-tool to see available trackers.'),
            'fixed_version_id' => $schema->integer()
                ->description("Milestone (Redmine target version) ID to set. Use get-project-versions-tool to see the open milestones for the issue's project."),
        ];
    }

    /**
     * The editable fields present on the request, keyed by parameter name.
     *
     * @return array<string, int>
     */
    private function requestedFieldIds(Request $request): array
    {
        $requestedIds = [];

        foreach (array_keys(self::EDITABLE_FIELDS) as $field) {
            if ($request->filled($field)) {
                $requestedIds[$field] = $request->integer($field);
            }
        }

        return $requestedIds;
    }

    /**
     * The ID the issue holds for a field, e.g. its tracker ID, or null when unset.
     *
     * @param  array<string, mixed>  $issue
     */
    private function savedId(array $issue, string $issueKey): ?int
    {
        $id = data_get($issue, $issueKey.'.id');

        if ($id === null) {
            return null;
        }

        return $this->intOf($id);
    }
}
