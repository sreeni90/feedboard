<?php

namespace Database\Factories;

use App\Models\Board;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Board>
 */
class BoardFactory extends Factory
{
    protected $model = Board::class;

    public function definition(): array
    {
        $title = fake()->words(2, true);

        return [
            'workspace_id' => Workspace::factory(),
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(6)),
            'title' => ucfirst($title),
            'description' => fake()->sentence(),
            'enabled' => true,
        ];
    }

    public function private(): static
    {
        return $this->state(['visibility' => Board::PRIVATE]);
    }

    public function disabled(): static
    {
        return $this->state(['enabled' => false]);
    }
}
