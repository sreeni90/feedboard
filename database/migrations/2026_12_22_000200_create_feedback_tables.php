<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 64)->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->boolean('enabled')->default(true);
            // Bumped on every change a visitor can see. Public caches are keyed by it.
            $table->unsignedInteger('public_version')->default(1);
            $table->timestamps();
            $table->index(['workspace_id', 'enabled']);
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 64);
            $table->string('name', 80);
            $table->timestamps();
            $table->unique(['board_id', 'slug']);
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 160);
            $table->text('body');
            $table->string('moderation', 16)->default('pending');
            $table->string('hidden_reason', 500)->nullable();
            $table->string('status', 16)->default('open');
            $table->foreignId('duplicate_of')->nullable()->constrained('posts')->nullOnDelete();
            // Idempotency key from the submission form: a repeated request returns the first post.
            $table->char('submission_key', 36)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['board_id', 'moderation', 'status']);
            $table->index('status');
            $table->unique(['author_id', 'submission_key']);
        });

        Schema::create('votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['post_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->string('moderation', 16)->default('pending');
            $table->string('hidden_reason', 500)->nullable();
            // Written by a manager of the board's workspace: published at once and marked as the team's.
            $table->boolean('by_team')->default(false);
            $table->char('submission_key', 36)->nullable();
            $table->timestamps();
            $table->index(['post_id', 'moderation']);
            $table->unique(['author_id', 'submission_key']);
        });

        Schema::create('status_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            // status, moderation or duplicate. old_status and new_status hold that field's values.
            $table->string('kind', 16)->default('status');
            $table->string('old_status', 32)->nullable();
            $table->string('new_status', 32)->nullable();
            $table->string('explanation', 1000)->nullable();
            // Only status explanations are public. Moderation reasons stay internal.
            $table->boolean('public')->default(false);
            $table->timestamp('changed_at')->useCurrent();
            $table->index(['post_id', 'changed_at']);
        });

        Schema::create('changelogs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('slug', 80);
            $table->string('title', 160);
            $table->text('body');
            $table->date('published_on');
            $table->timestamp('published_at');
            $table->timestamps();
            $table->unique(['board_id', 'slug']);
            $table->index(['board_id', 'published_at']);
        });

        Schema::create('changelog_post', function (Blueprint $table) {
            $table->id();
            $table->foreignId('changelog_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->unique(['changelog_id', 'post_id']);
            $table->index('post_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('changelog_post');
        Schema::dropIfExists('changelogs');
        Schema::dropIfExists('status_events');
        Schema::dropIfExists('comments');
        Schema::dropIfExists('votes');
        Schema::dropIfExists('posts');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('boards');
    }
};
