<?php

namespace App\Actions\Feedback;

use App\Enums\Moderation;
use App\Enums\PostStatus;
use App\Models\Board;
use App\Models\Changelog;
use App\Models\Post;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PublishRelease
{
    /**
     * Publish a dated changelog entry linking shipped, public requests. Any
     * item that is not eligible is named in the error and nothing is published.
     *
     * @param  list<int>  $postIds
     */
    public function handle(User $actor, Board $board, array $data, array $postIds): Changelog
    {
        $postIds = array_values(array_unique(array_map('intval', $postIds)));

        $changelog = DB::transaction(function () use ($actor, $board, $data, $postIds) {
            $posts = Post::query()->whereIn('id', $postIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $errors = [];
            foreach ($postIds as $i => $id) {
                $post = $posts->get($id);
                $error = match (true) {
                    ! $post || (int) $post->board_id !== (int) $board->getKey() => "Request #{$id} is not on this board.",
                    $post->moderation !== Moderation::Approved => "“{$post->title}” (#{$id}) is not public.",
                    $post->status !== PostStatus::Shipped => "“{$post->title}” (#{$id}) is {$post->status->label()}, not shipped.",
                    default => null,
                };
                if ($error) {
                    $errors["post_ids.{$i}"] = $error;
                }
            }
            if ($errors) {
                throw ValidationException::withMessages($errors + ['post_ids' => 'Only shipped, public requests can be published. Nothing was published.']);
            }

            $changelog = $board->changelogs()->create([
                'published_by' => $actor->getKey(),
                'slug' => $this->uniqueSlug($board, $data['title']),
                'title' => $data['title'],
                'body' => $data['body'],
                'published_on' => Carbon::parse($data['published_on'] ?? now()->toDateString())->toDateString(),
                'published_at' => now(),
            ]);
            $changelog->posts()->attach($postIds);

            ActivityLogger::record($board->workspace, $actor, 'release.published', $changelog, ['name' => $changelog->title]);

            return $changelog;
        });

        $board->bumpPublicVersion();

        return $changelog;
    }

    private function uniqueSlug(Board $board, string $title): string
    {
        $base = Str::slug(Str::limit($title, 60, '')) ?: 'release';
        $slug = $base;
        $i = 2;
        while ($board->changelogs()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
