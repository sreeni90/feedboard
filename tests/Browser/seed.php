<?php

// Demo data for the browser pass (tests/Browser/run.mjs): the handbook's demo
// script plus a request with a long title. Run after `starter:install`:
//   php tests/Browser/seed.php

use App\Actions\Feedback\ModeratePost;
use App\Actions\Feedback\SubmitPost;
use App\Enums\Moderation;
use App\Models\Board;
use App\Models\GitHubConnection;
use App\Models\GitHubLink;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

app(DemoSeeder::class)->run();

$owner = User::query()->where('email', 'owner@example.org')->firstOrFail();
$board = Board::query()->where('slug', 'feedback')->firstOrFail();
$post = app(SubmitPost::class)->handle($owner, $board, [
    'title' => 'Let volunteers export the whole seed catalogue with germination notes as a printable spreadsheet',
    'body' => 'Our cooperative keeps germination rates, sowing dates and storage notes for every heritage variety. A printable export would let the volunteers who staff the library on Saturday mornings work offline.',
], 'browser-long-post');
if ($post->moderation === Moderation::Pending) {
    app(ModeratePost::class)->handle($owner, $post, Moderation::Approved);
}

// 0.2.0: a private board with an invited person, a GitHub connection with a linked
// issue (the token is fake and never used by these pages), and a follower whose
// unsubscribe page the guest pass opens with a fixed test token.
$partners = Board::query()->firstOrNew(['slug' => 'partners']);
$partners->forceFill(['workspace_id' => $board->workspace_id, 'title' => 'Partner programme', 'description' => 'Ideas from our partner gardens. Only the team and invited partners can see this board.', 'enabled' => true, 'visibility' => Board::PRIVATE])->save();
$partners->viewers()->firstOrCreate(['email' => 'partner@example.org']);
$shared = app(SubmitPost::class)->handle($owner, $partners, ['title' => 'Share surplus seedlings between partner gardens', 'body' => 'A simple list of spare seedlings each spring.'], 'browser-partner-post');
if ($shared->moderation === Moderation::Pending) {
    app(ModeratePost::class)->handle($owner, $shared, Moderation::Approved);
}

$connection = GitHubConnection::query()->firstOrNew(['board_id' => $board->id]);
$connection->forceFill([
    'repository' => 'example/seed-library', 'repository_private' => true,
    'token_encrypted' => 'browser-check-placeholder', 'token_hint' => 'lder',
    'webhook_key' => $connection->webhook_key ?? Str::random(32), 'webhook_secret_encrypted' => Str::random(40),
    'sync_status' => true, 'sync_comments' => true,
])->save();
$first = $board->posts()->orderBy('id')->firstOrFail();
GitHubLink::query()->firstOrCreate(['post_id' => $first->id], [
    'github_connection_id' => $connection->id, 'issue_number' => 12, 'issue_title' => $first->title,
    'issue_url' => 'https://github.com/example/seed-library/issues/12', 'issue_state' => 'open', 'last_synced_at' => now(),
]);

$token = 'browser-check-unsubscribe-token-0123456789abcdef';
Subscription::query()->firstOrNew(['target' => 'board:'.$board->id, 'email' => 'fan@example.org'])->forceFill([
    'board_id' => $board->id, 'token_hash' => Subscription::hashToken($token), 'token_encrypted' => $token, 'confirmed_at' => now(),
])->save();

echo "Seeded the demo board.\n";
