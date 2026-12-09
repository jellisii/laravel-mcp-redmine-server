<?php

declare(strict_types=1);

use App\Mcp\Servers\RedmineServer;
use App\Mcp\Tools\GetIssueStatusesTool;
use App\Models\RedmineRequest;
use App\Services\RedmineRequestLog;
use App\Services\RedmineService;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;

beforeEach(function (): void {
    config([
        'redmine.base_url' => 'https://redmine.test',
        'redmine.api_key' => 'test-api-key',
        'redmine.request_log.enabled' => true,
        'redmine.request_log.instance' => 'test-instance',
    ]);
});

/**
 * Fakes Redmine with a key owner and an issue-status list.
 *
 * @param  array<string, mixed>  $keyOwner
 */
function fakeRedmineWithKeyOwner(array $keyOwner = ['id' => 7]): void
{
    Http::fake([
        'redmine.test/users/current.json' => Http::response(['user' => $keyOwner]),
        'redmine.test/issue_statuses.json*' => Http::response(['issue_statuses' => [['id' => 1, 'name' => 'New']]]),
        'redmine.test/time_entries.json*' => Http::response(['time_entry' => ['id' => 101]], 201),
    ]);
}

function scheduledPruneEvent(): ScheduledEvent
{
    // Schedules from bootstrap/app.php register once the console application starts.
    Artisan::call('schedule:list');

    $pruneEvents = array_filter(
        resolve(Schedule::class)->events(),
        fn (ScheduledEvent $event): bool => str_contains((string) $event->command, 'model:prune'),
    );

    return array_values($pruneEvents)[0];
}

it('records nothing and skips the key owner lookup when disabled', function (): void {
    config(['redmine.request_log.enabled' => false]);
    fakeRedmineWithKeyOwner();

    new RedmineService()->getIssueStatuses();

    expect(RedmineRequest::query()->count())->toBe(0);
    Http::assertSentCount(1);
});

it('records a GET request with its query, status, duration and key owner', function (): void {
    fakeRedmineWithKeyOwner();

    new RedmineService()->getUserTimeLogs('me', '2026-12-01', '2026-12-05');

    $recorded = RedmineRequest::query()->sole();

    expect($recorded->instance)->toBe('test-instance')
        ->and($recorded->redmine_url)->toBe('https://redmine.test')
        ->and($recorded->redmine_user_id)->toBe(7)
        ->and($recorded->mcp_tool)->toBeNull()
        ->and($recorded->method)->toBe('GET')
        ->and($recorded->path)->toBe('/time_entries.json')
        ->and($recorded->query)->toMatchArray(['user_id' => 'me', 'from' => '2026-12-01', 'to' => '2026-12-05'])
        ->and($recorded->status)->toBe(201)
        ->and($recorded->duration_ms)->toBeGreaterThanOrEqual(0)
        ->and($recorded->error)->toBeNull();
});

it('never stores request bodies', function (): void {
    fakeRedmineWithKeyOwner();

    new RedmineService()->logTime(42, 1.5, 'Private comment', '2026-12-09');

    $recorded = RedmineRequest::query()->sole();

    expect($recorded->method)->toBe('POST')
        ->and($recorded->query)->toBeNull();
});

it('looks up the key owner once and reuses it for later requests', function (): void {
    fakeRedmineWithKeyOwner();
    $redmine = new RedmineService;

    $redmine->getIssueStatuses();
    $redmine->getIssueStatuses();

    expect(RedmineRequest::query()->pluck('redmine_user_id')->all())->toBe([7, 7]);
    Http::assertSentCount(3);
});

it('records a null key owner when Redmine returns no usable user id', function (): void {
    fakeRedmineWithKeyOwner(['id' => 'not-a-number']);

    new RedmineService()->getIssueStatuses();

    expect(RedmineRequest::query()->sole()->redmine_user_id)->toBeNull();
});

it('records a null key owner and retries the lookup when it fails', function (): void {
    Http::fake([
        'redmine.test/users/current.json' => Http::response(['errors' => ['Forbidden']], 403),
        'redmine.test/issue_statuses.json*' => Http::response(['issue_statuses' => []]),
    ]);
    $redmine = new RedmineService;

    $redmine->getIssueStatuses();
    $redmine->getIssueStatuses();

    expect(RedmineRequest::query()->whereNull('redmine_user_id')->count())->toBe(2);
    Http::assertSentCount(4);
});

it('records a null key owner when the lookup cannot connect', function (): void {
    Http::fake([
        'redmine.test/users/current.json' => Http::failedConnection(),
        'redmine.test/issue_statuses.json*' => Http::response(['issue_statuses' => []]),
    ]);

    new RedmineService()->getIssueStatuses();

    expect(RedmineRequest::query()->sole()->redmine_user_id)->toBeNull();
});

it('records a request that could not connect, then rethrows', function (): void {
    Http::fake([
        'redmine.test/users/current.json' => Http::response(['user' => ['id' => 7]]),
        'redmine.test/issue_statuses.json*' => Http::failedConnection('Connection timed out'),
    ]);

    expect(fn () => new RedmineService()->getIssueStatuses())->toThrow(ConnectionException::class);

    $recorded = RedmineRequest::query()->sole();

    expect($recorded->status)->toBeNull()
        ->and($recorded->error)->toContain('Connection timed out');
});

it('falls back to an unknown instance name', function (): void {
    config(['redmine.request_log.instance' => false]);
    fakeRedmineWithKeyOwner();

    new RedmineService()->getIssueStatuses();

    expect(RedmineRequest::query()->sole()->instance)->toBe('unknown');
});

it('reports a recording failure without breaking the Redmine request', function (): void {
    config(['redmine.request_log.connection' => 'missing-connection']);
    fakeRedmineWithKeyOwner();
    Event::fake([MessageLogged::class]);

    $statuses = new RedmineService()->getIssueStatuses();

    expect($statuses)->toHaveCount(1);
    Event::assertDispatched(
        MessageLogged::class,
        fn (MessageLogged $logged): bool => $logged->level === 'warning'
            && str_starts_with($logged->message, 'Could not record Redmine request:'),
    );
});

it('records the MCP tool that made the request and clears it afterwards', function (): void {
    fakeRedmineWithKeyOwner();

    RedmineServer::tool(GetIssueStatusesTool::class)->assertOk();

    $toolRequest = RedmineRequest::query()->where('path', '/issue_statuses.json')->sole();

    expect($toolRequest->mcp_tool)->toBe('get-issue-statuses-tool')
        ->and(Context::getHidden(RedmineRequestLog::MCP_TOOL_CONTEXT_KEY))->toBeNull();
});

it('handles MCP methods other than tool calls without a tool name', function (): void {
    $server = new RedmineServer(new FakeTransporter);

    $response = (fn (): iterable|JsonRpcResponse => $this->runMethodHandle(
        new JsonRpcRequest(1, 'ping', []),
        $this->createContext(),
    ))->call($server);

    expect($response)->toBeInstanceOf(JsonRpcResponse::class)
        ->and(Context::hasHidden(RedmineRequestLog::MCP_TOOL_CONTEXT_KEY))->toBeFalse();
});

it('prunes rows older than the retention period', function (): void {
    config(['redmine.request_log.retention_days' => 30]);
    $this->travelTo('2026-12-09 12:00:00');

    RedmineRequest::factory()->create(['path' => '/old.json', 'created_at' => '2026-11-01 12:00:00']);
    RedmineRequest::factory()->create(['path' => '/recent.json', 'created_at' => '2026-12-01 12:00:00']);

    $this->artisan('model:prune', ['--model' => [RedmineRequest::class]])->assertSuccessful();

    expect(RedmineRequest::query()->pluck('path')->all())->toBe(['/recent.json']);
});

it('schedules daily pruning only while the request log is enabled', function (bool $enabled): void {
    config(['redmine.request_log.enabled' => $enabled]);

    $pruneEvent = scheduledPruneEvent();

    expect($pruneEvent->expression)->toBe('0 0 * * *')
        ->and($pruneEvent->filtersPass(app()))->toBe($enabled);
})->with([
    'enabled' => true,
    'disabled' => false,
]);
