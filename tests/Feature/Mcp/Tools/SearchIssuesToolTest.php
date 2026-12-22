<?php

declare(strict_types=1);

use App\Mcp\Tools\SearchIssuesTool;
use App\Services\RedmineService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;

beforeEach(function (): void {
    config(['redmine.base_url' => 'https://redmine.test', 'redmine.api_key' => 'key']);
});

it('lists matching issues with their project', function (): void {
    Http::fake([
        'redmine.test/issues.json*' => Http::response([
            'issues' => [
                ['id' => 1, 'subject' => 'Fix login page', 'project' => ['id' => 3, 'name' => 'Website'], 'status' => ['name' => 'New'], 'priority' => ['name' => 'Normal'], 'tracker' => ['id' => 1, 'name' => 'Bug'], 'fixed_version' => ['id' => 12, 'name' => '2.4 Release'], 'assigned_to' => ['name' => 'Alice']],
                ['id' => 2, 'subject' => 'Login page typo', 'project' => ['id' => 4, 'name' => 'Portal'], 'status' => ['name' => 'Closed'], 'priority' => ['name' => 'Low']],
            ],
            'total_count' => 2,
        ], 200),
    ]);

    $response = (new SearchIssuesTool)->handle(new Request(['subject' => 'login page']), new RedmineService);

    expect($response->isError())->toBeFalse()
        ->and($response->content()->toArray()['text'])
        ->toContain('2 issue(s) matching "login page":')
        ->toContain("• #1 [Normal] Fix login page\n  Project: Website (#3) | Status: New | Tracker: Bug (#1) | Milestone: 2.4 Release (#12) | Assigned: Alice")
        ->toContain("• #2 [Low] Login page typo\n  Project: Portal (#4) | Status: Closed | Tracker: — | Milestone: None | Assigned: Unassigned");
});

it('searches open and closed issues in every project by default', function (): void {
    Http::fake(['redmine.test/issues.json*' => Http::response(['issues' => []], 200)]);

    (new SearchIssuesTool)->handle(new Request(['subject' => ' login page ']), new RedmineService);

    Http::assertSent(fn (HttpRequest $request): bool => $request->data() === [
        'subject' => '~login page',
        'status_id' => '*',
        'limit' => 25,
        'offset' => 0,
    ]);
});

it('passes project, status, limit and offset to the api', function (): void {
    Http::fake(['redmine.test/issues.json*' => Http::response(['issues' => []], 200)]);

    (new SearchIssuesTool)->handle(
        new Request(['subject' => 'login', 'project_id' => 3, 'status' => 'open', 'limit' => 10, 'offset' => 20]),
        new RedmineService,
    );

    Http::assertSent(fn (HttpRequest $request): bool => $request->data() === [
        'subject' => '~login',
        'status_id' => 'open',
        'limit' => 10,
        'offset' => 20,
        'project_id' => 3,
    ]);
});

it('shows a pagination hint when more issues match', function (): void {
    Http::fake([
        'redmine.test/issues.json*' => Http::response([
            'issues' => [['id' => 1, 'subject' => 'Login']],
            'total_count' => 50,
        ], 200),
    ]);

    $response = (new SearchIssuesTool)->handle(
        new Request(['subject' => 'login', 'limit' => 1, 'offset' => 10]),
        new RedmineService,
    );

    expect($response->content()->toArray()['text'])
        ->toContain('50 total issue(s) matching "login", showing 11–11. Use offset=11 for the next page.');
});

it('returns a message when nothing matches', function (): void {
    Http::fake(['redmine.test/issues.json*' => Http::response(['issues' => [], 'total_count' => 0], 200)]);

    $response = (new SearchIssuesTool)->handle(new Request(['subject' => 'login']), new RedmineService);

    expect($response->isError())->toBeFalse()
        ->and($response->content()->toArray()['text'])->toBe('No issues found with a subject matching "login".');
});

it('rejects an invalid subject without calling Redmine', function (array $arguments): void {
    Http::fake();

    expect(fn (): mixed => (new SearchIssuesTool)->handle(new Request($arguments), new RedmineService))
        ->toThrow(ValidationException::class);

    Http::assertNothingSent();
})->with([
    'missing' => [[]],
    'blank' => [['subject' => '   ']],
    'contains a pipe' => [['subject' => 'login | logout']],
]);

it('returns error on api failure', function (): void {
    Http::fake(['redmine.test/issues.json*' => Http::response(null, 500)]);

    $response = (new SearchIssuesTool)->handle(new Request(['subject' => 'login']), new RedmineService);

    expect($response->isError())->toBeTrue()
        ->and($response->content()->toArray()['text'])->toContain('Failed to search issues');
});
