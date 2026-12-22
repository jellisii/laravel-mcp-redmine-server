<?php

declare(strict_types=1);

use App\Mcp\Tools\GetIssueTool;
use App\Services\RedmineService;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Request;

beforeEach(function (): void {
    config(['redmine.base_url' => 'https://redmine.test', 'redmine.api_key' => 'key']);
});

it('returns issue details without journals', function (): void {
    Http::fake([
        'redmine.test/issues/10.json*' => Http::response([
            'issue' => [
                'id' => 10,
                'subject' => 'Fix login bug',
                'project' => ['name' => 'App'],
                'status' => ['name' => 'In Progress'],
                'priority' => ['name' => 'High'],
                'assigned_to' => ['name' => 'Alice'],
                'author' => ['name' => 'Bob'],
                'created_on' => '2026-05-01T00:00:00Z',
                'updated_on' => '2026-05-10T00:00:00Z',
                'done_ratio' => 50,
                'description' => 'Login fails on mobile',
                'journals' => [],
            ],
        ], 200),
    ]);

    $response = (new GetIssueTool)->handle(
        new Request(['issue_id' => 10]),
        new RedmineService,
    );

    expect($response->isError())->toBeFalse()
        ->and($response->content()->toArray()['text'])
        ->toContain('Issue #10')
        ->toContain('Fix login bug')
        ->toContain('In Progress')
        ->toContain('Alice')
        ->toContain('Login fails on mobile')
        ->toContain('No changes recorded yet.');
});

it('shows the tracker and milestone with their ids', function (): void {
    Http::fake([
        'redmine.test/issues/11.json*' => Http::response([
            'issue' => [
                'id' => 11,
                'subject' => 'Ship dark mode',
                'project' => ['id' => 4, 'name' => 'App'],
                'tracker' => ['id' => 2, 'name' => 'Feature'],
                'fixed_version' => ['id' => 12, 'name' => '2.4 Release'],
                'journals' => [],
            ],
        ], 200),
    ]);

    $response = (new GetIssueTool)->handle(new Request(['issue_id' => 11]), new RedmineService);

    expect($response->content()->toArray()['text'])
        ->toContain('Tracker:    Feature (#2)')
        ->toContain('Milestone:  2.4 Release (#12)');
});

it('shows None when the issue has no milestone', function (): void {
    Http::fake([
        'redmine.test/issues/12.json*' => Http::response([
            'issue' => [
                'id' => 12,
                'subject' => 'Unscheduled',
                'tracker' => ['id' => 1, 'name' => 'Bug'],
                'journals' => [],
            ],
        ], 200),
    ]);

    $response = (new GetIssueTool)->handle(new Request(['issue_id' => 12]), new RedmineService);

    expect($response->content()->toArray()['text'])->toContain('Milestone:  None');
});

it('renders tracker and milestone changes by name', function (): void {
    Http::fake([
        'redmine.test/issues/13.json*' => Http::response([
            'issue' => [
                'id' => 13,
                'subject' => 'Retargeted',
                'project' => ['id' => 4, 'name' => 'App'],
                'journals' => [
                    [
                        'user' => ['name' => 'Alice'],
                        'created_on' => '2026-05-05T00:00:00Z',
                        'notes' => '',
                        'details' => [
                            ['name' => 'tracker_id', 'old_value' => '1', 'new_value' => '2'],
                            ['name' => 'fixed_version_id', 'old_value' => null, 'new_value' => '12'],
                            ['name' => 'fixed_version_id', 'old_value' => '12', 'new_value' => '99'],
                        ],
                    ],
                ],
            ],
        ], 200),
        'redmine.test/issue_statuses.json' => Http::response(['issue_statuses' => []], 200),
        'redmine.test/enumerations/issue_priorities.json' => Http::response(['issue_priorities' => []], 200),
        'redmine.test/trackers.json' => Http::response(['trackers' => [
            ['id' => 1, 'name' => 'Bug'],
            ['id' => 2, 'name' => 'Feature'],
        ]], 200),
        'redmine.test/projects/4/versions.json' => Http::response(['versions' => [
            ['id' => 12, 'name' => '2.4 Release'],
        ]], 200),
    ]);

    $response = (new GetIssueTool)->handle(new Request(['issue_id' => 13]), new RedmineService);

    expect($response->isError())->toBeFalse()
        ->and($response->content()->toArray()['text'])
        ->toContain('Tracker:       Bug  →  Feature')
        ->toContain('Milestone:     —  →  2.4 Release')
        ->toContain('Milestone:     2.4 Release  →  99');
});

it('lists attachments with their ids, types and sizes', function (): void {
    Http::fake([
        'redmine.test/issues/11.json*' => Http::response([
            'issue' => [
                'id' => 11,
                'subject' => 'Import fails',
                'attachments' => [
                    ['id' => 71, 'filename' => 'rows.csv', 'filesize' => 2048, 'content_type' => 'text/csv', 'description' => 'Failing rows'],
                    ['id' => 72, 'filename' => 'import.log', 'filesize' => 10, 'content_type' => null, 'description' => ''],
                ],
            ],
        ], 200),
    ]);

    $response = (new GetIssueTool)->handle(new Request(['issue_id' => 11]), new RedmineService);

    $expectedAttachments = <<<'TEXT'
        Attachments:
          #71  rows.csv (text/csv, 2 KB) — Failing rows
          #72  import.log (unknown type, 10 B)

        TEXT;

    expect($response->isError())->toBeFalse()
        ->and($response->content()->toArray()['text'])->toContain($expectedAttachments);

    Http::assertSent(fn ($request): bool => $request['include'] === 'journals,attachments');
});

it('renders journal change history with resolved names', function (): void {
    Http::fake([
        'redmine.test/issues/20.json*' => Http::response([
            'issue' => [
                'id' => 20,
                'subject' => 'Refactor auth',
                'project' => ['name' => 'App'],
                'status' => ['name' => 'Resolved'],
                'priority' => ['name' => 'Normal'],
                'author' => ['name' => 'Carol'],
                'created_on' => '2026-05-01T00:00:00Z',
                'updated_on' => '2026-05-15T00:00:00Z',
                'done_ratio' => 100,
                'journals' => [
                    [
                        'user' => ['name' => 'Alice'],
                        'created_on' => '2026-05-05T00:00:00Z',
                        'notes' => 'Started working on this.',
                        'details' => [
                            ['name' => 'status_id', 'old_value' => '1', 'new_value' => '2'],
                        ],
                    ],
                ],
            ],
        ], 200),
        'redmine.test/issue_statuses.json' => Http::response(['issue_statuses' => [
            ['id' => 1, 'name' => 'New'],
            ['id' => 2, 'name' => 'In Progress'],
        ]], 200),
        'redmine.test/enumerations/issue_priorities.json' => Http::response(['issue_priorities' => [
            ['id' => 1, 'name' => 'Normal'],
        ]], 200),
    ]);

    $response = (new GetIssueTool)->handle(
        new Request(['issue_id' => 20]),
        new RedmineService,
    );

    $text = $response->content()->toArray()['text'];

    expect($response->isError())->toBeFalse()
        ->and($text)->toContain('Change History')
        ->and($text)->toContain('Alice')
        ->and($text)->toContain('Started working on this.')
        ->and($text)->toContain('New')
        ->and($text)->toContain('In Progress');

    // No assignee changes, so no user lookups of any kind.
    Http::assertNotSent(fn ($req): bool => str_contains((string) $req->url(), '/users'));
    Http::assertNotSent(fn ($req): bool => str_contains((string) $req->url(), '/memberships.json'));

    // No tracker or milestone changes, so neither list is fetched.
    Http::assertNotSent(fn ($req): bool => str_contains((string) $req->url(), 'trackers.json'));
    Http::assertNotSent(fn ($req): bool => str_contains((string) $req->url(), 'versions.json'));
});

it('renders note-only journals without loading reference data', function (): void {
    Http::fake([
        'redmine.test/issues/25.json*' => Http::response([
            'issue' => [
                'id' => 25,
                'subject' => 'Notes only',
                'project' => ['name' => 'App'],
                'status' => ['name' => 'New'],
                'priority' => ['name' => 'Normal'],
                'author' => ['name' => 'Alice'],
                'created_on' => '2026-05-01T00:00:00Z',
                'updated_on' => '2026-05-01T00:00:00Z',
                'done_ratio' => 0,
                'journals' => [
                    [
                        'user' => ['name' => 'Bob'],
                        'created_on' => '2026-05-02T00:00:00Z',
                        'notes' => 'Just a comment.',
                        'details' => [],
                    ],
                ],
            ],
        ], 200),
    ]);

    $response = (new GetIssueTool)->handle(
        new Request(['issue_id' => 25]),
        new RedmineService,
    );

    $text = $response->content()->toArray()['text'];

    expect($response->isError())->toBeFalse()
        ->and($text)->toContain('Just a comment.');

    Http::assertNotSent(fn ($req): bool => str_contains((string) $req->url(), 'issue_statuses.json'));
});

it('returns error when issue not found', function (): void {
    Http::fake(['redmine.test/issues/9999.json*' => Http::response(null, 404)]);

    $response = (new GetIssueTool)->handle(
        new Request(['issue_id' => 9999]),
        new RedmineService,
    );

    expect($response->isError())->toBeTrue()
        ->and($response->content()->toArray()['text'])->toContain('Failed to retrieve issue');
});

it('skips journal entries that have no details and no notes', function (): void {
    Http::fake([
        'redmine.test/issues/15.json*' => Http::response([
            'issue' => [
                'id' => 15,
                'subject' => 'Test issue',
                'project' => ['name' => 'App'],
                'status' => ['name' => 'New'],
                'priority' => ['name' => 'Normal'],
                'author' => ['name' => 'Alice'],
                'created_on' => '2026-05-01T00:00:00Z',
                'updated_on' => '2026-05-01T00:00:00Z',
                'done_ratio' => 0,
                'journals' => [
                    ['user' => ['name' => 'Bob'], 'created_on' => '2026-05-02T00:00:00Z', 'notes' => '', 'details' => []],
                ],
            ],
        ], 200),
    ]);

    $response = (new GetIssueTool)->handle(
        new Request(['issue_id' => 15]),
        new RedmineService,
    );

    $text = $response->content()->toArray()['text'];

    expect($response->isError())->toBeFalse()
        ->and($text)->toContain('Change History')
        ->and($text)->not->toContain('Bob');
});

it('renders all supported journal detail field types', function (): void {
    Http::fake([
        'redmine.test/issues/30.json*' => Http::response([
            'issue' => [
                'id' => 30,
                'subject' => 'Field types test',
                'project' => ['id' => 7, 'name' => 'App'],
                'status' => ['name' => 'New'],
                'priority' => ['name' => 'Normal'],
                'author' => ['name' => 'Alice'],
                'created_on' => '2026-05-01T00:00:00Z',
                'updated_on' => '2026-05-01T00:00:00Z',
                'done_ratio' => 0,
                'journals' => [
                    [
                        'user' => ['name' => 'Alice'],
                        'created_on' => '2026-05-05T00:00:00Z',
                        'notes' => '',
                        'details' => [
                            ['name' => 'priority_id',    'old_value' => '1', 'new_value' => '3'],
                            ['name' => 'assigned_to_id', 'old_value' => '1', 'new_value' => '2'],
                            ['name' => 'done_ratio',     'old_value' => '0', 'new_value' => '50'],
                            ['name' => 'subject',        'old_value' => 'Old title', 'new_value' => 'New title'],
                            ['name' => 'description',    'old_value' => 'Old description text', 'new_value' => 'New description text'],
                            ['name' => 'due_date',       'old_value' => '2026-01-01', 'new_value' => '2026-02-01'],
                            ['name' => 'custom_field',   'old_value' => 'old_val', 'new_value' => 'new_val'],
                        ],
                    ],
                    [
                        'user' => ['name' => 'Bob Jones'],
                        'created_on' => '2026-05-06T00:00:00Z',
                        'notes' => '',
                        'details' => [
                            ['name' => 'assigned_to_id', 'old_value' => '2', 'new_value' => '3'],
                            ['name' => 'assigned_to_id', 'old_value' => '3', 'new_value' => '1'],
                        ],
                    ],
                ],
            ],
        ], 200),
        'redmine.test/issue_statuses.json' => Http::response(['issue_statuses' => [
            ['id' => 1, 'name' => 'New'],
            ['id' => 3, 'name' => 'Resolved'],
        ]], 200),
        'redmine.test/enumerations/issue_priorities.json' => Http::response(['issue_priorities' => [
            ['id' => 1, 'name' => 'Normal'],
            ['id' => 3, 'name' => 'High'],
        ]], 200),
        'redmine.test/projects/7/memberships.json*' => Http::response(['memberships' => [
            ['user' => ['id' => 1, 'name' => 'Alice Smith']],
            ['user' => ['id' => 2, 'name' => 'Bob Jones']],
            ['group' => ['id' => 5, 'name' => 'Developers']],
            ['project' => ['id' => 7]],
            ['user' => ['id' => 4, 'name' => '']],
        ], 'total_count' => 5], 200),
        // User 3 isn't a project member, so it resolves through the per-user fallback.
        'redmine.test/users/3.json' => Http::response(['user' => [
            'id' => 3, 'login' => 'svc-bot', 'firstname' => '', 'lastname' => '',
        ]], 200),
    ]);

    $response = (new GetIssueTool)->handle(
        new Request(['issue_id' => 30]),
        new RedmineService,
    );

    $text = $response->content()->toArray()['text'];

    expect($response->isError())->toBeFalse()
        ->and($text)->toContain('Priority')
        ->and($text)->toContain('High')
        ->and($text)->toContain('Done')
        ->and($text)->toContain('50')
        ->and($text)->toContain('Subject')
        ->and($text)->toContain('New title')
        ->and($text)->toContain('Due date')
        ->and($text)->toContain('2026-02-01')
        ->and($text)->toContain('Assigned to:')
        ->and($text)->toContain('Alice Smith')
        ->and($text)->toContain('Bob Jones')
        ->and($text)->toContain('svc-bot')
        ->and($text)->toContain('new_val')
        ->and($text)->toContain('custom_field');

    Http::assertNotSent(fn ($req): bool => str_contains((string) $req->url(), '/users.json'));
});

it('resolves assignees per user when project memberships are forbidden', function (): void {
    Http::fake([
        'redmine.test/issues/40.json*' => Http::response([
            'issue' => [
                'id' => 40,
                'subject' => 'Non-admin key',
                'project' => ['id' => 8, 'name' => 'App'],
                'status' => ['name' => 'New'],
                'priority' => ['name' => 'Normal'],
                'author' => ['name' => 'Alice'],
                'created_on' => '2026-05-01T00:00:00Z',
                'updated_on' => '2026-05-01T00:00:00Z',
                'done_ratio' => 0,
                'journals' => [
                    [
                        'user' => ['name' => 'Alice'],
                        'created_on' => '2026-05-02T00:00:00Z',
                        'notes' => '',
                        'details' => [
                            ['name' => 'assigned_to_id', 'old_value' => null, 'new_value' => '1'],
                            ['name' => 'assigned_to_id', 'old_value' => '1', 'new_value' => '2'],
                            ['name' => 'assigned_to_id', 'old_value' => '2', 'new_value' => '3'],
                        ],
                    ],
                ],
            ],
        ], 200),
        'redmine.test/issue_statuses.json' => Http::response(['issue_statuses' => []], 200),
        'redmine.test/enumerations/issue_priorities.json' => Http::response(['issue_priorities' => []], 200),
        'redmine.test/projects/8/memberships.json*' => Http::response(null, 403),
        'redmine.test/users/1.json' => Http::response(['user' => [
            'id' => 1, 'login' => 'alice', 'firstname' => 'Alice', 'lastname' => 'Smith',
        ]], 200),
        'redmine.test/users/2.json' => Http::response(null, 404),
        'redmine.test/users/3.json' => Http::response(['user' => [
            'id' => 0, 'login' => 'invalid', 'firstname' => '', 'lastname' => '',
        ]], 200),
        'redmine.test/users.json*' => Http::response(null, 403),
    ]);

    $response = (new GetIssueTool)->handle(
        new Request(['issue_id' => 40]),
        new RedmineService,
    );

    $text = $response->content()->toArray()['text'];

    expect($response->isError())->toBeFalse()
        ->and($text)->toContain('—  →  Alice Smith')
        ->and($text)->toContain('Alice Smith  →  user #2')
        ->and($text)->toContain('user #2  →  user #3');

    Http::assertNotSent(fn ($req): bool => str_contains((string) $req->url(), '/users.json'));
});

it('skips project memberships when the issue has no project id', function (): void {
    Http::fake([
        'redmine.test/issues/41.json*' => Http::response([
            'issue' => [
                'id' => 41,
                'subject' => 'No project id',
                'project' => ['name' => 'App'],
                'status' => ['name' => 'New'],
                'priority' => ['name' => 'Normal'],
                'author' => ['name' => 'Alice'],
                'created_on' => '2026-05-01T00:00:00Z',
                'updated_on' => '2026-05-01T00:00:00Z',
                'done_ratio' => 0,
                'journals' => [
                    [
                        'user' => ['name' => 'Alice'],
                        'created_on' => '2026-05-02T00:00:00Z',
                        'notes' => '',
                        'details' => [
                            ['name' => 'assigned_to_id', 'old_value' => '1', 'new_value' => '6'],
                        ],
                    ],
                ],
            ],
        ], 200),
        'redmine.test/issue_statuses.json' => Http::response(['issue_statuses' => []], 200),
        'redmine.test/enumerations/issue_priorities.json' => Http::response(['issue_priorities' => []], 200),
        'redmine.test/users/1.json' => Http::response(['user' => [
            'id' => 1, 'login' => 'alice', 'firstname' => 'Alice', 'lastname' => 'Smith',
        ]], 200),
        'redmine.test/users/6.json' => Http::response(['other' => []], 200),
    ]);

    $response = (new GetIssueTool)->handle(
        new Request(['issue_id' => 41]),
        new RedmineService,
    );

    expect($response->isError())->toBeFalse()
        ->and($response->content()->toArray()['text'])->toContain('Alice Smith  →  user #6');

    Http::assertNotSent(fn ($req): bool => str_contains((string) $req->url(), '/memberships.json'));
});

it('pages through project memberships to resolve assignees', function (): void {
    Http::fake([
        'redmine.test/issues/42.json*' => Http::response([
            'issue' => [
                'id' => 42,
                'subject' => 'Large project',
                'project' => ['id' => 9, 'name' => 'App'],
                'status' => ['name' => 'New'],
                'priority' => ['name' => 'Normal'],
                'author' => ['name' => 'Alice'],
                'created_on' => '2026-05-01T00:00:00Z',
                'updated_on' => '2026-05-01T00:00:00Z',
                'done_ratio' => 0,
                'journals' => [
                    [
                        'user' => ['name' => 'Alice'],
                        'created_on' => '2026-05-02T00:00:00Z',
                        'notes' => '',
                        'details' => [
                            ['name' => 'assigned_to_id', 'old_value' => '1', 'new_value' => '2'],
                        ],
                    ],
                ],
            ],
        ], 200),
        'redmine.test/issue_statuses.json' => Http::response(['issue_statuses' => []], 200),
        'redmine.test/enumerations/issue_priorities.json' => Http::response(['issue_priorities' => []], 200),
        'redmine.test/projects/9/memberships.json*' => Http::sequence()
            ->push(['memberships' => [['user' => ['id' => 1, 'name' => 'Alice Smith']]], 'total_count' => 3], 200)
            ->push(['memberships' => [['user' => ['id' => 2, 'name' => 'Bob Jones']]], 'total_count' => 3], 200)
            ->push(['memberships' => [], 'total_count' => 3], 200),
    ]);

    $response = (new GetIssueTool)->handle(
        new Request(['issue_id' => 42]),
        new RedmineService,
    );

    expect($response->isError())->toBeFalse()
        ->and($response->content()->toArray()['text'])->toContain('Alice Smith  →  Bob Jones');

    Http::assertSent(fn ($req): bool => str_contains((string) $req->url(), 'memberships.json') && str_contains((string) $req->url(), 'offset=2'));
    Http::assertNotSent(fn ($req): bool => str_contains((string) $req->url(), '/users/'));
});

it('does not resolve users when journals have no assignee changes', function (): void {
    Http::fake([
        'redmine.test/issues/40.json*' => Http::response([
            'issue' => [
                'id' => 40,
                'subject' => 'Meeting prep',
                'project' => ['id' => 12, 'name' => 'MCP Test Project'],
                'status' => ['name' => 'In Progress'],
                'priority' => ['name' => 'Normal'],
                'assigned_to' => ['name' => 'Alice Smith'],
                'author' => ['name' => 'Redmine Admin'],
                'created_on' => '2026-05-22T00:00:00Z',
                'updated_on' => '2026-05-22T00:00:00Z',
                'done_ratio' => 0,
                'journals' => [
                    [
                        'user' => ['name' => 'Alice Smith'],
                        'created_on' => '2026-05-22T00:00:00Z',
                        'notes' => '',
                        'details' => [
                            ['name' => 'status_id', 'old_value' => '1', 'new_value' => '2'],
                            ['name' => 'done_ratio', 'old_value' => '0', 'new_value' => '10'],
                        ],
                    ],
                ],
            ],
        ], 200),
        'redmine.test/issue_statuses.json' => Http::response(['issue_statuses' => [
            ['id' => 1, 'name' => 'New'],
            ['id' => 2, 'name' => 'In Progress'],
        ]], 200),
        'redmine.test/enumerations/issue_priorities.json' => Http::response(['issue_priorities' => [
            ['id' => 1, 'name' => 'Normal'],
        ]], 200),
    ]);

    $response = (new GetIssueTool)->handle(
        new Request(['issue_id' => 40]),
        new RedmineService,
    );

    $text = $response->content()->toArray()['text'];

    expect($response->isError())->toBeFalse()
        ->and($text)->toContain('Issue #40')
        ->and($text)->toContain('Change History')
        ->and($text)->toContain('New  →  In Progress')
        ->and($text)->toContain('0%  →  10%');

    Http::assertNotSent(fn ($req): bool => str_contains((string) $req->url(), 'memberships.json'));
    Http::assertNotSent(fn ($req): bool => str_contains((string) $req->url(), '/users'));
});
