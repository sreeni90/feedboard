<?php

namespace App\Support\GitHub;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The few GitHub REST calls FeedBoard makes. The API address comes from configuration
 * (GitHub Enterprise Server works too), never from a request.
 */
class GitHubClient
{
    public function __construct(private string $token) {}

    public static function validRepository(string $value): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})\/[A-Za-z0-9._-]{1,100}$/', $value)
            && ! str_contains($value, '..');
    }

    /** @return array{full_name: string, private: bool, permissions: array} */
    public function repository(string $repository): array
    {
        return $this->send(fn () => $this->http()->get($this->path($repository)));
    }

    public function issue(string $repository, int $number): array
    {
        return $this->send(fn () => $this->http()->get($this->path($repository, "/issues/{$number}")));
    }

    public function createIssue(string $repository, string $title, string $body): array
    {
        return $this->send(fn () => $this->http()->post($this->path($repository, '/issues'), ['title' => $title, 'body' => $body]));
    }

    /** @param  'open'|'closed'  $state */
    public function setIssueState(string $repository, int $number, string $state, ?string $reason = null): array
    {
        return $this->send(fn () => $this->http()->patch($this->path($repository, "/issues/{$number}"), array_filter([
            'state' => $state,
            'state_reason' => $reason,
        ])));
    }

    public function comment(string $repository, int $number, string $body): array
    {
        return $this->send(fn () => $this->http()->post($this->path($repository, "/issues/{$number}/comments"), ['body' => $body]));
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('feedboard.github.api_url'), '/'))
            ->withToken($this->token)
            ->withHeaders([
                'Accept' => 'application/vnd.github+json',
                'X-GitHub-Api-Version' => '2022-11-28',
                'User-Agent' => 'FeedBoard',
            ])
            ->withOptions(['allow_redirects' => false])
            ->connectTimeout(5)
            ->timeout(10);
    }

    private function path(string $repository, string $suffix = ''): string
    {
        if (! self::validRepository($repository)) {
            throw new GitHubException('The repository name is not valid.', 0);
        }

        return '/repos/'.$repository.$suffix;
    }

    private function json(Response $response): array
    {
        if ($response->successful()) {
            return (array) $response->json();
        }

        throw new GitHubException(match ($response->status()) {
            401 => 'GitHub did not accept the token. It may have expired or been revoked.',
            403 => 'The token is not allowed to do this, or GitHub is limiting requests. Check its Issues permission.',
            404 => 'GitHub could not find that repository or issue with this token.',
            410 => 'That issue was deleted on GitHub.',
            422 => 'GitHub did not accept the change.',
            default => 'GitHub answered with an error ('.$response->status().').',
        }, $response->status());
    }

    /** Runs one call. Network errors read like GitHub errors and never carry the token. */
    private function send(callable $call): array
    {
        try {
            $response = $call();
        } catch (ConnectionException) {
            throw new GitHubException('Could not reach GitHub. Try again in a moment.', 0);
        }

        return $this->json($response);
    }
}
