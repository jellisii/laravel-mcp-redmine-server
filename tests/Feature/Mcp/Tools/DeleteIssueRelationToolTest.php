<?php

declare(strict_types=1);

use App\Mcp\Tools\DeleteIssueRelationTool;
use App\Services\RedmineService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Request;

beforeEach(function (): void {
    config(['redmine.base_url' => 'https://redmine.test', 'redmine.api_key' => 'key']);
});

it('deletes the relation through the relations endpoint', function (): void {
    Http::fake([
        'redmine.test/relations/7.json' => Http::response('', 204),
    ]);

    $response = new DeleteIssueRelationTool()->handle(new Request(['relation_id' => 7]), new RedmineService);

    expect($response->isError())->toBeFalse()
        ->and($response->content()->toArray()['text'])->toBe('Relation #7 has been deleted.');

    Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'DELETE'
        && str_ends_with($request->url(), '/relations/7.json'));
});

it('returns an error when the relation is not found', function (): void {
    Http::fake([
        'redmine.test/relations/999.json' => Http::response('', 404),
    ]);

    $response = new DeleteIssueRelationTool()->handle(new Request(['relation_id' => 999]), new RedmineService);

    expect($response->isError())->toBeTrue()
        ->and($response->content()->toArray()['text'])->toContain('Failed to delete issue relation')
        ->and($response->content()->toArray()['text'])->toContain('not found');
});

it('returns an error when deletion is not allowed', function (): void {
    Http::fake([
        'redmine.test/relations/7.json' => Http::response(['errors' => ['You are not authorized']], 403),
    ]);

    $response = new DeleteIssueRelationTool()->handle(new Request(['relation_id' => 7]), new RedmineService);

    expect($response->isError())->toBeTrue()
        ->and($response->content()->toArray()['text'])->toContain('You are not authorized');
});
