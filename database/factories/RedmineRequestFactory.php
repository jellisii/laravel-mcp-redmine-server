<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\RedmineRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RedmineRequest>
 */
final class RedmineRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'instance' => fake()->domainWord(),
            'redmine_url' => 'https://redmine.test',
            'redmine_user_id' => fake()->numberBetween(1, 500),
            'mcp_tool' => 'get-issue-tool',
            'method' => 'GET',
            'path' => sprintf('/issues/%d.json', fake()->numberBetween(1, 9999)),
            'query' => null,
            'status' => 200,
            'duration_ms' => fake()->numberBetween(5, 2000),
            'error' => null,
        ];
    }
}
