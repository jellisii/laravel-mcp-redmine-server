<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Concerns\FetchesRedminePages;
use App\Mcp\Concerns\FormatsAttachments;
use App\Mcp\Concerns\FormatsIssueReferences;
use App\Services\RedmineService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RuntimeException;

#[Description('Get full details of a Redmine issue, including its tracker, milestone (target version), attached files and change history (journals). Use get-attachment-tool to read an attached file.')]
#[IsReadOnly]
final class GetIssueTool extends Tool
{
    use FetchesRedminePages;
    use FormatsAttachments;
    use FormatsIssueReferences;

    public function handle(Request $request, RedmineService $redmine): Response
    {
        try {
            $request->validate([
                'issue_id' => ['required', 'integer', 'min:1'],
            ]);

            $issue = $redmine->getIssue($request->integer('issue_id'), withJournals: true, withAttachments: true);

            $lines = [
                sprintf('Issue #%d: %s', $this->intOf($issue['id']), $this->strOf($issue['subject'] ?? '')),
                '',
                sprintf('Project:    %s', $this->strOf(data_get($issue, 'project.name'), '—')),
                sprintf('Tracker:    %s', $this->referenceLabel($issue, 'tracker', '—')),
                sprintf('Milestone:  %s', $this->referenceLabel($issue, 'fixed_version', 'None')),
                sprintf('Status:     %s', $this->strOf(data_get($issue, 'status.name'), '—')),
                sprintf('Priority:   %s', $this->strOf(data_get($issue, 'priority.name'), '—')),
                sprintf('Assigned:   %s', $this->strOf(data_get($issue, 'assigned_to.name'), 'Unassigned')),
                sprintf('Author:     %s', $this->strOf(data_get($issue, 'author.name'), '—')),
                sprintf('Created:    %s', mb_substr($this->strOf($issue['created_on'] ?? ''), 0, 10)),
                sprintf('Updated:    %s', mb_substr($this->strOf($issue['updated_on'] ?? ''), 0, 10)),
                sprintf('Done:       %d%%', $this->intOf($issue['done_ratio'] ?? 0)),
            ];

            if (! empty($issue['description'])) {
                $lines[] = '';
                $lines[] = 'Description:';
                $lines[] = $this->strOf($issue['description']);
            }

            /** @var list<array<string, mixed>> $attachments */
            $attachments = $issue['attachments'] ?? [];

            if ($attachments !== []) {
                $lines[] = '';
                $lines[] = 'Attachments:';

                foreach ($attachments as $attachment) {
                    $lines[] = '  '.$this->attachmentLabel($attachment);
                }
            }

            /**
             * @var list<array<string, mixed>> $journals
             */
            $journals = $issue['journals'] ?? [];

            if ($journals !== []) {
                $hasJournalDetails = collect($journals)->contains(
                    fn (array $j): bool => ! empty($j['details'])
                );

                $statuses = [];
                $priorities = [];
                $users = [];
                $trackers = [];
                $milestones = [];
                $projectId = $this->intOf(data_get($issue, 'project.id'));

                if ($hasJournalDetails) {
                    /** @var array<int, string> $statuses */
                    $statuses = array_column($redmine->getIssueStatuses(), 'name', 'id');

                    /** @var array<int, string> $priorities */
                    $priorities = array_column($redmine->getIssuePriorities(), 'name', 'id');

                    $users = $this->resolveUserNames(
                        $redmine,
                        $projectId > 0 ? $projectId : null,
                        $this->assigneeIdsIn($journals),
                    );
                }

                if ($this->journalsChange($journals, 'tracker_id')) {
                    /** @var array<int, string> $trackers */
                    $trackers = array_column($redmine->getTrackers(), 'name', 'id');
                }

                if ($projectId > 0 && $this->journalsChange($journals, 'fixed_version_id')) {
                    /** @var array<int, string> $milestones */
                    $milestones = array_column($redmine->getProjectVersions($projectId), 'name', 'id');
                }

                $lines[] = '';
                $lines[] = '── Change History ──────────────────────────────';

                foreach ($journals as $journal) {
                    $author = $this->strOf(data_get($journal, 'user.name'), 'Unknown');
                    $date = mb_substr($this->strOf($journal['created_on'] ?? ''), 0, 10);
                    $note = mb_trim($this->strOf($journal['notes'] ?? ''));

                    /** @var list<array<string, mixed>> $details */
                    $details = is_array($journal['details']) ? $journal['details'] : [];

                    if ($details === [] && $note === '') {
                        continue;
                    }

                    $lines[] = '';
                    $lines[] = sprintf('[%s] %s', $date, $author);

                    foreach ($details as $detail) {
                        $field = $this->strOf($detail['name'] ?? '');
                        $old = $this->strOf($detail['old_value'] ?? '—');
                        $new = $this->strOf($detail['new_value'] ?? '—');

                        [$label, $old, $new] = match ($field) {
                            'status_id' => ['Status', $statuses[(int) $old] ?? $old, $statuses[(int) $new] ?? $new],
                            'priority_id' => ['Priority', $priorities[(int) $old] ?? $old, $priorities[(int) $new] ?? $new],
                            'assigned_to_id' => ['Assigned to', $this->userLabel($users, $old), $this->userLabel($users, $new)],
                            'tracker_id' => ['Tracker', $trackers[(int) $old] ?? $old, $trackers[(int) $new] ?? $new],
                            'fixed_version_id' => ['Milestone', $milestones[(int) $old] ?? $old, $milestones[(int) $new] ?? $new],
                            'done_ratio' => ['Done', $old.'%', $new.'%'],
                            'subject' => ['Subject', $old, $new],
                            'description' => ['Description', mb_substr($old, 0, 30).'…', mb_substr($new, 0, 30).'…'],
                            'due_date' => ['Due date', $old, $new],
                            default => [$field, $old, $new],
                        };

                        $lines[] = sprintf('  %-14s %s  →  %s', $label.':', $old, $new);
                    }

                    if ($note !== '') {
                        $lines[] = '  Note: '.$note;
                    }
                }
            } else {
                $lines[] = '';
                $lines[] = 'No changes recorded yet.';
            }

            return Response::text(implode("\n", $lines));
        } catch (RuntimeException $runtimeException) {
            return Response::error('Failed to retrieve issue: '.$runtimeException->getMessage());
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

    /**
     * Whether any journal entry changed the given issue field, such as "tracker_id".
     *
     * @param  list<array<string, mixed>>  $journals
     */
    private function journalsChange(array $journals, string $field): bool
    {
        foreach ($journals as $journal) {
            /** @var list<array<string, mixed>> $details */
            $details = is_array($journal['details'] ?? null) ? $journal['details'] : [];

            foreach ($details as $detail) {
                if (($detail['name'] ?? null) === $field) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Collects the distinct user IDs that appear in assignee changes.
     *
     * @param  list<array<string, mixed>>  $journals
     * @return list<int>
     */
    private function assigneeIdsIn(array $journals): array
    {
        $ids = [];

        foreach ($journals as $journal) {
            /** @var list<array<string, mixed>> $details */
            $details = is_array($journal['details'] ?? null) ? $journal['details'] : [];

            foreach ($details as $detail) {
                if (($detail['name'] ?? null) !== 'assigned_to_id') {
                    continue;
                }

                foreach (['old_value', 'new_value'] as $key) {
                    $id = $this->intOf($detail[$key] ?? 0);

                    if ($id > 0) {
                        $ids[] = $id;
                    }
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<int, string>  $users
     */
    private function userLabel(array $users, string $value): string
    {
        $id = (int) $value;

        if ($id <= 0) {
            return $value;
        }

        return $users[$id] ?? 'user #'.$id;
    }
}
