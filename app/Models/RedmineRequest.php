<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\RedmineRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One request this server sent to the Redmine API.
 *
 * @property int $id
 * @property string $instance
 * @property string $redmine_url
 * @property int|null $redmine_user_id
 * @property string|null $mcp_tool
 * @property string $method
 * @property string $path
 * @property array<string, mixed>|null $query
 * @property int|null $status
 * @property int $duration_ms
 * @property string|null $error
 * @property Carbon $created_at
 */
#[Fillable([
    'instance',
    'redmine_url',
    'redmine_user_id',
    'mcp_tool',
    'method',
    'path',
    'query',
    'status',
    'duration_ms',
    'error',
])]
final class RedmineRequest extends Model
{
    /** @use HasFactory<RedmineRequestFactory> */
    use HasFactory;

    use MassPrunable;

    public const null UPDATED_AT = null;

    public function getConnectionName(): string
    {
        return config()->string('redmine.request_log.connection');
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        $retentionDays = config()->integer('redmine.request_log.retention_days');

        return self::query()->where('created_at', '<', now()->subDays($retentionDays));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'query' => 'array',
        ];
    }
}
