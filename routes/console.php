<?php

use App\Models\GitHubEvent;
use App\Models\GitHubOutboxItem;
use App\Models\Invitation;
use App\Support\GitHub\IssueSync;
use App\Support\Outbox;
use App\Support\Scheduler;
use App\Support\Subscriptions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('deliveries:retry {--limit=}', function () {
    $count = Outbox::retryDue($this->option('limit') ? (int) $this->option('limit') : null);
    $this->info("Processed {$count} due deliveries.");
})->purpose('Retry outbox emails that are due, in a bounded batch');

Artisan::command('starter:heartbeat', function () {
    Scheduler::beat();
})->purpose('Record that the scheduler ran');

Artisan::command('invitations:purge {--days=30}', function () {
    // Access control never waits for this job: expiry is checked on every request.
    $count = Invitation::query()
        ->where(fn ($q) => $q->where('expires_at', '<', now()->subDays((int) $this->option('days')))
            ->orWhere('revoked_at', '<', now()->subDays((int) $this->option('days'))))
        ->whereNull('accepted_at')
        ->delete();
    $this->info("Removed {$count} expired or revoked invitations.");
})->purpose('Remove old expired and revoked invitations');

Schedule::command('starter:heartbeat')->everyMinute();
Schedule::command('deliveries:retry')->everyMinute()->withoutOverlapping(10);
Schedule::command('invitations:purge')->daily();

Artisan::command('github:sync {--limit=25}', function () {
    $count = IssueSync::retryDue((int) $this->option('limit'));
    $this->info("Tried {$count} GitHub changes.");
})->purpose('Send status changes and comments that are waiting for GitHub');

Artisan::command('feedboard:prune', function () {
    $pending = Subscriptions::purgePending();
    $events = GitHubEvent::query()->where('created_at', '<', now()->subDays(30))->delete();
    $outbox = GitHubOutboxItem::query()->whereIn('state', [GitHubOutboxItem::DONE, GitHubOutboxItem::CANCELLED, GitHubOutboxItem::FAILED])
        ->where('updated_at', '<', now()->subDays(30))->delete();
    $this->info("Removed {$pending} unconfirmed subscriptions, {$events} webhook records and {$outbox} finished GitHub changes.");
})->purpose('Remove unconfirmed subscriptions and old GitHub sync records');

Schedule::command('github:sync')->everyMinute()->withoutOverlapping(10);
Schedule::command('feedboard:prune')->daily();
