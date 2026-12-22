<?php

declare(strict_types=1);

use App\Mcp\Tools\GetAttachmentTool;
use App\Services\RedmineService;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

const TINY_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

beforeEach(function (): void {
    config(['redmine.base_url' => 'https://redmine.test', 'redmine.api_key' => 'key']);
});

function fakeAttachment(string $contents, string $filename = 'file.txt', string $contentType = 'text/plain'): void
{
    Http::fake([
        'redmine.test/attachments/7.json' => Http::response(['attachment' => [
            'id' => 7,
            'filename' => $filename,
            'filesize' => mb_strlen($contents, '8bit'),
            'content_type' => $contentType,
            'content_url' => 'https://elsewhere.test/attachments/download/7/'.$filename,
        ]], 200),
        'redmine.test/attachments/download/7' => Http::response($contents, 200),
    ]);
}

/**
 * @param  array<string, int>  $arguments
 */
function getAttachment(array $arguments = []): Response
{
    return (new GetAttachmentTool)->handle(new Request(['attachment_id' => 7, ...$arguments]), new RedmineService);
}

it('returns the contents of a text file', function (): void {
    fakeAttachment("id,name\n1,Zoë\n", 'rows.csv', 'text/csv');

    $response = getAttachment();

    expect($response->isError())->toBeFalse()
        ->and($response->content()->toArray()['text'])
        ->toBe("Attachment #7  rows.csv (text/csv, 15 B)\n\nid,name\n1,Zoë\n");
});

it('only sends requests to the configured redmine server', function (): void {
    fakeAttachment('hello');

    getAttachment();

    Http::assertSentCount(2);
    Http::assertNotSent(fn ($request): bool => ! str_starts_with((string) $request->url(), 'https://redmine.test/'));
});

it('converts windows-1252 text to utf-8', function (): void {
    fakeAttachment("name\nZo\xEB\n", 'rows.csv', 'text/csv');

    expect(getAttachment()->content()->toArray()['text'])->toEndWith("name\nZoë\n");
});

it('returns long text in parts', function (): void {
    fakeAttachment(str_repeat('a', 50_000).'the end');

    $firstPart = getAttachment()->content()->toArray()['text'];
    $lastPart = getAttachment(['offset' => 50_000])->content()->toArray()['text'];

    expect($firstPart)->toContain('Showing characters 1–50000 of 50007. Use offset=50000 for the next part.')
        ->not->toContain('the end')
        ->and($lastPart)->toEndWith("\n\nthe end")
        ->not->toContain('Showing characters');
});

it('returns images as image content, whatever type redmine reports', function (): void {
    fakeAttachment(base64_decode(TINY_PNG), 'screenshot.png', 'application/octet-stream');

    $response = getAttachment();

    expect($response->isError())->toBeFalse()
        ->and($response->content()->toArray())->toBe([
            'type' => 'image',
            'data' => TINY_PNG,
            'mimeType' => 'image/png',
        ]);
});

it('returns an error for unsupported file types', function (string $contents): void {
    fakeAttachment($contents, 'file.bin', 'application/octet-stream');

    $response = getAttachment();

    expect($response->isError())->toBeTrue()
        ->and($response->content()->toArray()['text'])
        ->toContain('file.bin')
        ->toContain('is not supported yet');
})->with([
    'pdf made of printable characters' => "%PDF-1.4\n1 0 obj\n<< >>\nendobj\n",
    'zip archive, as used by office files' => "PK\x03\x04\x14\x00\x00\x00",
    'binary without null bytes' => "\x1F\x8B\x08\xFF\xFE\xFD\x81\x90",
]);

it('does not download files over the size limit', function (): void {
    Http::fake([
        'redmine.test/attachments/7.json' => Http::response(['attachment' => [
            'id' => 7, 'filename' => 'huge.log', 'filesize' => 3_750_001, 'content_type' => 'text/plain',
        ]], 200),
    ]);

    $response = getAttachment();

    expect($response->isError())->toBeTrue()
        ->and($response->content()->toArray()['text'])->toContain('too large to download');

    Http::assertSentCount(1);
});

it('returns an error when the attachment is not found', function (): void {
    Http::fake(['redmine.test/attachments/7.json' => Http::response(null, 404)]);

    $response = getAttachment();

    expect($response->isError())->toBeTrue()
        ->and($response->content()->toArray()['text'])->toContain('Attachment #7 not found.');
});

it('returns an error when the download fails', function (int $status, string $message): void {
    Http::fake([
        'redmine.test/attachments/7.json' => Http::response(['attachment' => ['id' => 7, 'filename' => 'a.txt', 'filesize' => 1]], 200),
        'redmine.test/attachments/download/7' => Http::response(null, $status),
    ]);

    $response = getAttachment();

    expect($response->isError())->toBeTrue()
        ->and($response->content()->toArray()['text'])->toContain($message);
})->with([
    'file missing' => [404, 'Attachment #7 not found.'],
    'forbidden' => [403, 'HTTP 403'],
]);
