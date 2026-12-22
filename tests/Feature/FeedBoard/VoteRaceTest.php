<?php

namespace Tests\Feature\FeedBoard;

use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A04-T01: concurrent votes from one user add exactly one vote. Separate PHP
 * processes hit a real MySQL or MariaDB database at the same moment, so the
 * unique key is what decides, not a check in PHP.
 */
class VoteRaceTest extends TestCase
{
    private const PROCESSES = 8;

    private string $database;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = config('database.default');
        if (! in_array(config("database.connections.$connection.driver"), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Runs on MySQL or MariaDB: SQLite has no concurrent writers.');
        }

        // A scratch database of its own: the other tests' transactions are invisible to child processes.
        $this->database = config("database.connections.$connection.database").'_race';
        DB::statement("CREATE DATABASE IF NOT EXISTS `{$this->database}`");
        config(['database.connections.race' => array_merge(config("database.connections.$connection"), ['database' => $this->database])]);
        Artisan::call('migrate:fresh', ['--database' => 'race', '--force' => true]);
    }

    protected function tearDown(): void
    {
        if (isset($this->database)) {
            DB::purge('race');
            DB::statement("DROP DATABASE IF EXISTS `{$this->database}`");
        }

        parent::tearDown();
    }

    public function test_concurrent_votes_from_one_user_count_once(): void
    {
        [$post, $voter] = $this->fixture();

        $totals = $this->race($post, array_fill(0, self::PROCESSES, $voter->id));

        $this->assertSame(1, DB::connection('race')->table('votes')->where('post_id', $post->id)->count());
        $this->assertSame(array_fill(0, self::PROCESSES, '1'), $totals);
    }

    public function test_concurrent_votes_from_different_users_all_count(): void
    {
        [$post] = $this->fixture();
        $users = collect(range(1, 4))->map(fn () => $this->user()->id)->all();

        $this->race($post, [...$users, ...$users]);

        $this->assertSame(4, DB::connection('race')->table('votes')->where('post_id', $post->id)->count());
    }

    private function fixture(): array
    {
        $db = DB::connection('race');
        $owner = $this->user();
        $workspace = $db->table('workspaces')->insertGetId(['slug' => 'race', 'name' => 'Race', 'owner_user_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
        $board = $db->table('boards')->insertGetId(['workspace_id' => $workspace, 'slug' => 'race', 'title' => 'Race', 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        $post = $db->table('posts')->insertGetId(['board_id' => $board, 'author_id' => $owner->id, 'title' => 'Race', 'body' => 'x', 'moderation' => 'approved', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);

        return [Post::on('race')->findOrFail($post), $this->user()];
    }

    private function user(): User
    {
        return User::factory()->connection('race')->create();
    }

    /** @return list<string> each child's reported total */
    private function race(Post $post, array $userIds): array
    {
        $config = config('database.connections.race');
        $env = array_merge(getenv(), [
            'DB_CONNECTION' => $config['driver'],
            'DB_HOST' => (string) $config['host'],
            'DB_PORT' => (string) $config['port'],
            'DB_DATABASE' => $this->database,
            'DB_USERNAME' => (string) $config['username'],
            'DB_PASSWORD' => (string) $config['password'],
            'DB_URL' => '',
            'APP_ENV' => 'testing',
        ]);
        $script = base_path('tests/Fixtures/cast-vote.php');
        $start = microtime(true) + 1.5;

        $processes = [];
        foreach ($userIds as $userId) {
            $proc = proc_open([PHP_BINARY, $script, base_path(), $post->id, $userId, (string) $start], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $this->assertIsResource($proc);
            $processes[] = [$proc, $pipes];
        }

        $outputs = [];
        foreach ($processes as [$proc, $pipes]) {
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            $code = proc_close($proc);
            $this->assertSame(0, $code, "Child process failed: $err");
            $outputs[] = trim($out);
        }

        return $outputs;
    }
}
