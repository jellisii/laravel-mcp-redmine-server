<?php

declare(strict_types=1);

use App\Mcp\Tools\CreateIssueRelationTool;
use App\Services\RedmineService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;

beforeEach(function (): void {
    config(['redmine.base_url' => 'https://redmine.test', 'redmine.api_key' => 'key']);
});

it('creates a relation and describes the result', function (): void {
    Http::fake([
        'redmine.test/issues/10/relations.json' => Http::response(['relation' => [
            'id' => 7, 'issue_id' => 10, 'issue_to_id' => 12, 'relation_type' => 'blocks', 'delay' => null,
        ]], 201),
    ]);

    $response = new CreateIssueRelationTool()->handle(
        new Request(['issue_id' => 10, 'issue_to_id' => 12, 'relation_type' => 'blocks']),
        new RedmineService,
    );

    expect($response->isError())->toBeFalse()
        ->and($response->content()->toArray()['text'])->toContain('Relation #7: #10 blocks #12');

    Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
        && str_ends_with($request->url(), '/issues/10/relations.json')
        && $request['relation'] === ['issue_to_id' => 12, 'relation_type' => 'blocks']);
});

it('sends the delay for precedes and follows relations', function (string $relationType): void {
    Http::fake([
        'redmine.test/issues/10/relations.json' => Http::response(['relation' => [
            'id' => 8, 'issue_id' => 10, 'issue_to_id' => 12, 'relation_type' => $relationType, 'delay' => 3,
        ]], 201),
    ]);

    $response = new CreateIssueRelationTool()->handle(
        new Request(['issue_id' => 10, 'issue_to_id' => 12, 'relation_type' => $relationType, 'delay' => 3]),
        new RedmineService,
    );

    expect($response->content()->toArray()['text'])->toContain('(delay: 3 days)');

    Http::assertSent(fn (HttpRequest $request): bool => $request['relation']['delay'] === 3);
})->with(['precedes', 'follows']);

it('rejects a delay for relation types other than precedes and follows', function (): void {
    Http::fake();

    expect(fn (): mixed => new CreateIssueRelationTool()->handle(
        new Request(['issue_id' => 10, 'issue_to_id' => 12, 'relation_type' => 'blocks', 'delay' => 3]),
        new RedmineService,
    ))->toThrow(ValidationException::class);

    Http::assertNothingSent();
});

it('rejects invalid relation requests', function (array $arguments): void {
    Http::fake();

    expect(fn (): mixed => new CreateIssueRelationTool()->handle(new Request($arguments), new RedmineService))
        ->toThrow(ValidationException::class);

    Http::assertNothingSent();
})->with([
    'unknown relation type' => [['issue_id' => 10, 'issue_to_id' => 12, 'relation_type' => 'parent']],
    'relation to itself' => [['issue_id' => 10, 'issue_to_id' => 10, 'relation_type' => 'relates']],
    'missing target issue' => [['issue_id' => 10, 'relation_type' => 'relates']],
]);

it('returns the Redmine error when the relation is rejected', function (): void {
    Http::fake([
        'redmine.test/issues/10/relations.json' => Http::response(['errors' => ['Related issue has already been taken']], 422),
    ]);

    $response = new CreateIssueRelationTool()->handle(
        new Request(['issue_id' => 10, 'issue_to_id' => 12, 'relation_type' => 'relates']),
        new RedmineService,
    );

    expect($response->isError())->toBeTrue()
        ->and($response->content()->toArray()['text'])->toContain('Failed to create issue relation')
        ->and($response->content()->toArray()['text'])->toContain('Related issue has already been taken');
});
