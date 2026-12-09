<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Always target the request log connection, which may be a different
     * database from the one `php artisan migrate` was pointed at.
     */
    public function getConnection(): string
    {
        return config()->string('redmine.request_log.connection');
    }

    public function up(): void
    {
        Schema::create('redmine_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('instance');
            $table->string('redmine_url');
            $table->unsignedInteger('redmine_user_id')->nullable();
            $table->string('mcp_tool')->nullable();
            $table->string('method', 10);
            $table->string('path');
            $table->json('query')->nullable();
            $table->unsignedSmallInteger('status')->nullable();
            $table->unsignedInteger('duration_ms');
            $table->text('error')->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('redmine_requests');
    }
};
