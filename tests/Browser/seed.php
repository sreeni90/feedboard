<?php

// Demo data for the browser pass (tests/Browser/run.mjs): the handbook's demo
// script plus a request with a long title. Run after `starter:install`:
//   php tests/Browser/seed.php

use App\Actions\Feedback\ModeratePost;
use App\Actions\Feedback\SubmitPost;
use App\Enums\Moderation;
use App\Models\Board;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Contracts\Console\Kernel;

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

echo "Seeded the demo board.\n";
