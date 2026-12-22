<?php

use App\Actions\Feedback\ToggleVote;
use App\Models\Post;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

// Child process for VoteRaceTest: boots the app, waits for a shared start
// time, then casts one vote. Usage: php cast-vote.php <base> <post> <user> <start>
[, $base, $postId, $userId, $startAt] = $argv;

require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

while (microtime(true) < (float) $startAt) {
    usleep(200);
}

$post = Post::query()->findOrFail($postId);
$user = User::query()->findOrFail($userId);
echo $app->make(ToggleVote::class)->cast($user, $post);
