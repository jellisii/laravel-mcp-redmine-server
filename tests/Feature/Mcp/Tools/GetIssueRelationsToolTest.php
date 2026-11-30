<?php

declare(strict_types=1);

use App\Mcp\Tools\GetIssueRelationsTool;
use App\Services\RedmineService;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Request;

beforeEach(function (): void {
    config(['redmine.base_url' => 'https://redmine.test', 'redmine.api_key' => 'key']);
});

it('lists each relation with its ID, direction and delay', function (): void {
    Http::fake([
        'redmine.test/issues/10/relations.json' => Http::response(['relations' => [
            ['id' => 7, 'issue_id' => 10, 'issue_to_id' => 12, 'relation_type' => 'blocks', 'delay' => null],
            ['id' => 8, 'issue_id' => 5, 'issue_to_id' => 10, 'relation_type' => 'precedes', 'delay' => 2],
        ]], 200),
    ]);

    $response = new GetIssueRelationsTool()->handle(new Request(['issue_id' => 10]), new RedmineService);
    $text = $response->content()->toArray()['text'];

    expect($response->isError())->toBeFalse()
        ->and($text)->toContain('Issue #10 has 2 relation(s):')
        ->and($text)->toContain('Relation #7: #10 blocks #12')
        ->and($text)->not->toContain('Relation #7: #10 blocks #12 (delay')
        ->and($text)->toContain('Relation #8: #5 precedes #10 (delay: 2 days)');
});

it('says so when the issue has no relations', function (): void {
    Http::fake([
        'redmine.test/issues/10/relations.json' => Http::response(['relations' => []], 200),
    ]);

    $response = new GetIssueRelationsTool()->handle(new Request(['issue_id' => 10]), new RedmineService);

    expect($response->isError())->toBeFalse()
        ->and($response->content()->toArray()['text'])->toBe('Issue #10 has no relations.');
});

it('returns an error when the issue is not found', function (): void {
    Http::fake([
        'redmine.test/issues/999/relations.json' => Http::response('', 404),
    ]);

    $response = new GetIssueRelationsTool()->handle(new Request(['issue_id' => 999]), new RedmineService);

    expect($response->isError())->toBeTrue()
        ->and($response->content()->toArray()['text'])->toContain('Failed to retrieve issue relations')
        ->and($response->content()->toArray()['text'])->toContain('not found');
});
