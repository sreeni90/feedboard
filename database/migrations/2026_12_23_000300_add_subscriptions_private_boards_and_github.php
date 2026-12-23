<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FeedBoard 0.2.0: private boards, email subscriptions and GitHub issue sync.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            // public: anyone can read. private: workspace members and the people on board_viewers.
            $table->string('visibility', 16)->default('public')->after('enabled');
        });

        // People outside the workspace who may read a private board. Access follows the
        // verified email address of the signed-in account, so removing a row ends access at once.
        Schema::create('board_viewers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            // The emailed link only lets this address create an account in invite-only mode.
            // It grants no access by itself: access always needs the signed-in, verified address.
            $table->char('token_hash', 64)->nullable()->unique();
            $table->text('token_encrypted')->nullable();
            $table->timestamps();
            $table->unique(['board_id', 'email']);
            $table->index('email');
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->nullable()->constrained()->cascadeOnDelete();
            // "board:{id}" or "post:{id}", so one address follows one thing once on every database.
            $table->string('target', 40);
            $table->string('email');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // The emailed token is looked up by its hash; the encrypted copy rebuilds links at send time.
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->timestamp('confirmation_sent_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();
            $table->unique(['target', 'email']);
            $table->index(['board_id', 'confirmed_at']);
            $table->index('email');
        });

        Schema::table('deliveries', function (Blueprint $table) {
            $table->foreignId('subscription_id')->nullable()->after('subject_id')->constrained()->nullOnDelete();
        });

        Schema::create('github_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('repository', 140);
            // True when GitHub said the repository is private. Comments from a private board
            // are never copied to a public repository.
            $table->boolean('repository_private')->default(true);
            $table->text('token_encrypted');
            $table->string('token_hint', 8)->nullable();
            // Public part of the webhook address; the secret signs every delivery.
            $table->char('webhook_key', 32)->unique();
            $table->text('webhook_secret_encrypted');
            $table->boolean('sync_status')->default(true);
            $table->boolean('sync_comments')->default(true);
            $table->string('last_error', 255)->nullable();
            $table->timestamp('last_event_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('github_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('github_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('issue_number');
            $table->string('issue_url', 255);
            $table->string('issue_title', 256)->nullable();
            $table->string('issue_state', 16)->default('open');
            $table->timestamp('last_synced_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['github_connection_id', 'issue_number']);
        });

        // Webhook deliveries already handled, by GitHub's delivery id, so a redelivery does nothing twice.
        Schema::create('github_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('github_connection_id')->constrained()->cascadeOnDelete();
            $table->string('delivery_id', 64);
            $table->string('event', 40);
            $table->string('action', 40)->nullable();
            $table->string('result', 40);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['github_connection_id', 'delivery_id']);
            $table->index('created_at');
        });

        // Changes waiting to be sent to GitHub (comments, close, reopen), retried on failure.
        Schema::create('github_outbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('github_link_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('dedupe_key', 120)->unique();
            $table->string('state', 16)->default('pending');
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestamp('next_try_at')->nullable();
            $table->timestamp('lease_until')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
            $table->index(['state', 'next_try_at']);
        });

        Schema::table('comments', function (Blueprint $table) {
            // feedboard or github. Comments from GitHub wait for moderation like any other.
            $table->string('source', 16)->default('feedboard')->after('by_team');
            $table->unsignedBigInteger('github_comment_id')->nullable()->unique()->after('source');
            $table->string('github_author', 64)->nullable()->after('github_comment_id');
        });
    }

    public function down(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->dropUnique(['github_comment_id']);
            $table->dropColumn(['source', 'github_comment_id', 'github_author']);
        });
        Schema::dropIfExists('github_outbox');
        Schema::dropIfExists('github_events');
        Schema::dropIfExists('github_links');
        Schema::dropIfExists('github_connections');
        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('subscription_id');
        });
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('board_viewers');
        Schema::table('boards', function (Blueprint $table) {
            $table->dropColumn('visibility');
        });
    }
};
