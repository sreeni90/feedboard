<?php

namespace Database\Seeders;

use App\Actions\Feedback\AddComment;
use App\Actions\Feedback\ChangeStatus;
use App\Actions\Feedback\MarkDuplicate;
use App\Actions\Feedback\ModeratePost;
use App\Actions\Feedback\PublishRelease;
use App\Actions\Feedback\SubmitPost;
use App\Actions\Feedback\ToggleVote;
use App\Enums\Moderation;
use App\Enums\PostStatus;
use App\Models\Board;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Plays the handbook's demo script on an installed copy: a customer files a
 * request, a manager approves it, another account votes, the request moves
 * across the roadmap and a release is published.
 *
 *   php artisan db:seed --class=DemoSeeder
 *
 * Demo customers get random passwords: they exist to show public names and votes.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $workspace = Workspace::query()->orderBy('id')->first()
            ?? throw new RuntimeException('Install the application first (php artisan starter:install).');
        $manager = $workspace->owner;

        $board = Board::query()->firstOrNew(['slug' => 'feedback']);
        $board->forceFill(['workspace_id' => $workspace->id, 'title' => 'Product feedback', 'description' => 'Ask for features, vote on ideas and follow what ships.', 'enabled' => true])->save();
        $integrations = $board->categories()->firstOrCreate(['slug' => 'integrations'], ['name' => 'Integrations']);
        $board->categories()->firstOrCreate(['slug' => 'interface'], ['name' => 'Interface']);

        $customer = $this->customer('Asha Rao', 'asha@example.com');
        $voter = $this->customer('Ben Okafor', 'ben@example.com');

        $submit = app(SubmitPost::class);
        $moderate = app(ModeratePost::class);
        $status = app(ChangeStatus::class);

        $dark = $submit->handle($customer, $board, ['title' => 'Dark mode', 'body' => 'Working late is hard on the eyes. A dark theme would help.'], 'demo-dark');
        $night = $submit->handle($voter, $board, ['title' => 'Night theme for the dashboard', 'body' => 'Same idea as dark mode.'], 'demo-night');
        $slack = $submit->handle($customer, $board, ['title' => 'Post new requests to Slack', 'body' => 'Our team lives in Slack.', 'category_id' => $integrations->id], 'demo-slack');
        $submit->handle($voter, $board, ['title' => 'Export votes to CSV', 'body' => 'For our quarterly planning.'], 'demo-csv');

        foreach ([$dark, $night, $slack] as $post) {
            if ($post->moderation === Moderation::Pending) {
                $moderate->handle($manager, $post, Moderation::Approved);
            }
        }
        app(MarkDuplicate::class)->handle($manager, $night, $dark->id);
        app(ToggleVote::class)->cast($voter, $dark);
        app(ToggleVote::class)->cast($customer, $slack);
        app(AddComment::class)->handle($voter, $dark, 'Yes please, for the mobile view too.', 'demo-comment');

        if ($dark->fresh()->status === PostStatus::Open) {
            $status->handle($manager, $dark, PostStatus::Planned, 'Planned for the next release.');
            $status->handle($manager, $dark, PostStatus::InProgress);
            $status->handle($manager, $dark, PostStatus::Shipped, 'Dark mode is live. Switch it on in your profile.');
            app(PublishRelease::class)->handle($manager, $board, ['title' => 'Dark mode is here', 'body' => 'You can now choose a dark theme.'], [$dark->id]);
        }
        if ($slack->fresh()->status === PostStatus::Open) {
            $status->handle($manager, $slack, PostStatus::Planned);
        }
    }

    private function customer(string $name, string $email): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        if (! $user->exists) {
            $user->fill(['name' => $name, 'password' => Str::password(32)]);
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $user;
    }
}
