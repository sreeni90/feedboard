<?php

namespace Database\Factories;

use App\Enums\Moderation;
use App\Enums\PostStatus;
use App\Models\Board;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    protected $model = Post::class;

    public function definition(): array
    {
        return [
            'board_id' => Board::factory(),
            'author_id' => User::factory(),
            'title' => ucfirst(fake()->words(4, true)),
            'body' => fake()->paragraph(),
            'moderation' => Moderation::Pending,
            'status' => PostStatus::Open,
        ];
    }

    public function approved(): static
    {
        return $this->state(['moderation' => Moderation::Approved, 'approved_at' => now()]);
    }

    public function hidden(): static
    {
        return $this->state(['moderation' => Moderation::Hidden, 'hidden_reason' => 'Spam']);
    }

    public function status(PostStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
