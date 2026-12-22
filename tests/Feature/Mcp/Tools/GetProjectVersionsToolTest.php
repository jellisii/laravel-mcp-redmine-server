<?php

declare(strict_types=1);

use App\Mcp\Tools\GetProjectVersionsTool;
use App\Services\RedmineService;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;

beforeEach(function (): void {
    config(['redmine.base_url' => 'https://redmine.test', 'redmine.api_key' => 'key']);

    Http::fake([
        'redmine.test/projects/4/versions.json' => Http::response([
            'versions' => [
                ['id' => 12, 'name' => '2.4 Release', 'status' => 'open', 'due_date' => '2026-12-31', 'project' => ['id' => 4, 'name' => 'App']],
                ['id' => 13, 'name' => 'Backlog', 'status' => 'open', 'project' => ['id' => 4, 'name' => 'App']],
                ['id' => 7, 'name' => 'Platform Q1', 'status' => 'open', 'project' => ['id' => 1, 'name' => 'Platform']],
                ['id' => 5, 'name' => '2.3 Release', 'status' => 'closed', 'due_date' => '2026-09-30', 'project' => ['id' => 4, 'name' => 'App']],
            ],
            'total_count' => 4,
        ], 200),
        'redmine.test/projects/8/versions.json' => Http::response(['versions' => [], 'total_count' => 0], 200),
        'redmine.test/projects/999/versions.json' => Http::response(null, 404),
    ]);
});

it('lists open milestones by default', function (): void {
    $response = (new GetProjectVersionsTool)->handle(new Request(['project_id' => 4]), new RedmineService);
    $text = $response->content()->toArray()['text'];

    expect($response->isError())->toBeFalse()
        ->and($text)->toContain('3 open milestone(s) for project #4')
        ->and($text)->toContain('• #12  2.4 Release  — open, due 2026-12-31')
        ->and($text)->toContain('• #13  Backlog  — open')
        ->and($text)->not->toContain('2.3 Release');
});

it('notes milestones shared from another project', function (): void {
    $response = (new GetProjectVersionsTool)->handle(new Request(['project_id' => 4]), new RedmineService);

    expect($response->content()->toArray()['text'])
        ->toContain('• #7  Platform Q1  — open, shared from Platform');
});

it('lists every milestone when status is all', function (): void {
    $response = (new GetProjectVersionsTool)->handle(
        new Request(['project_id' => 4, 'status' => 'all']),
        new RedmineService,
    );

    expect($response->content()->toArray()['text'])
        ->toContain('4 milestone(s) for project #4')
        ->toContain('• #5  2.3 Release  — closed, due 2026-09-30');
});

it('reports when no milestones match', function (): void {
    $response = (new GetProjectVersionsTool)->handle(new Request(['project_id' => 8]), new RedmineService);

    expect($response->isError())->toBeFalse()
        ->and($response->content()->toArray()['text'])->toBe('No open milestone(s) found for project #8.');
});

it('returns an error when the project does not exist', function (): void {
    $response = (new GetProjectVersionsTool)->handle(new Request(['project_id' => 999]), new RedmineService);

    expect($response->isError())->toBeTrue()
        ->and($response->content()->toArray()['text'])->toContain('Failed to retrieve milestones');
});

it('rejects an unknown status', function (): void {
    expect(fn () => (new GetProjectVersionsTool)->handle(
        new Request(['project_id' => 4, 'status' => 'archived']),
        new RedmineService,
    ))->toThrow(ValidationException::class);
});
