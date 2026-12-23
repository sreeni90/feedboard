<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\GitHubConnection;
use App\Support\ActivityLogger;
use App\Support\CurrentWorkspace;
use App\Support\GitHub\GitHubClient;
use App\Support\GitHub\GitHubException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Connects one board to one GitHub repository. The person setting it up pastes a token
 * with read and write access to the repository's issues; FeedBoard checks it with GitHub,
 * stores it encrypted and never shows it again. The webhook secret is shown once.
 */
class GitHubConnectionController extends Controller
{
    public function update(Request $request, CurrentWorkspace $current, string $board): RedirectResponse
    {
        $this->authorize('manageFeedback', $current->workspace);
        $board = $this->find($current, $board);
        $connection = $board->githubConnection;

        $data = $request->validate([
            'repository' => ['required', 'string', 'max:140', function ($attribute, $value, $fail) {
                if (! GitHubClient::validRepository(trim((string) $value))) {
                    $fail('Enter the repository as owner/name, for example acme/app.');
                }
            }],
            'token' => ['nullable', 'string', 'max:255'],
            'sync_status' => ['boolean'],
            'sync_comments' => ['boolean'],
        ], [], ['token' => 'access token']);
        $repository = trim($data['repository']);
        $token = trim((string) ($data['token'] ?? ''));
        $changedRepo = ! $connection || strcasecmp($connection->repository, $repository) !== 0;

        if ($changedRepo && $connection && $connection->links()->exists()) {
            throw ValidationException::withMessages(['repository' => 'Unlink the requests linked to '.$connection->repository.' first, or disconnect GitHub and connect again.']);
        }
        if ($changedRepo && $token === '') {
            throw ValidationException::withMessages(['token' => 'Paste an access token for this repository.']);
        }

        $connection ??= new GitHubConnection(['board_id' => $board->id]);
        $secret = null;

        if ($token !== '') {
            try {
                $repo = (new GitHubClient($token))->repository($repository);
            } catch (GitHubException $e) {
                throw ValidationException::withMessages(['token' => $e->getMessage()]);
            }
            $connection->repository = (string) ($repo['full_name'] ?? $repository);
            $connection->repository_private = (bool) ($repo['private'] ?? true);
            $connection->token_encrypted = $token;
            $connection->token_hint = substr($token, -4);
        }
        if (! $connection->exists) {
            $connection->webhook_key = Str::random(32);
            $connection->webhook_secret_encrypted = $secret = Str::random(40);
            $connection->created_by = $request->user()->getKey();
        }
        $connection->sync_status = $request->boolean('sync_status');
        $connection->sync_comments = $request->boolean('sync_comments');
        $connection->last_error = null;
        $connection->save();

        ActivityLogger::record($current->workspace, $request->user(), 'board.github', $board, ['name' => $connection->repository]);

        $redirect = redirect()->to(route('manage.boards.edit', [$current->workspace->slug, $board->id]).'#github')
            ->with('status', 'GitHub settings saved for '.$connection->repository.'.');
        if ($secret) {
            $redirect->with('github_secret', $secret);
        }

        return $redirect->setStatusCode(303);
    }

    /** Replace the webhook secret, for example after it was shared by mistake. */
    public function secret(Request $request, CurrentWorkspace $current, string $board): RedirectResponse
    {
        $this->authorize('manageFeedback', $current->workspace);
        $board = $this->find($current, $board);
        $connection = $board->githubConnection ?? abort(404);
        $secret = Str::random(40);
        $connection->forceFill(['webhook_secret_encrypted' => $secret])->save();
        ActivityLogger::record($current->workspace, $request->user(), 'board.github_secret', $board);

        return redirect()->to(route('manage.boards.edit', [$current->workspace->slug, $board->id]).'#github')
            ->with('status', 'New webhook secret made. Paste it into the webhook on GitHub; the old one no longer works.')
            ->with('github_secret', $secret)->setStatusCode(303);
    }

    /** Disconnect: links, pending changes and the stored token are deleted. Issues on GitHub stay as they are. */
    public function destroy(Request $request, CurrentWorkspace $current, string $board): RedirectResponse
    {
        $this->authorize('manageFeedback', $current->workspace);
        $board = $this->find($current, $board);
        $connection = $board->githubConnection ?? abort(404);
        $connection->delete();
        ActivityLogger::record($current->workspace, $request->user(), 'board.github_removed', $board, ['name' => $connection->repository]);

        return redirect()->to(route('manage.boards.edit', [$current->workspace->slug, $board->id]).'#github')
            ->with('status', 'GitHub disconnected. Remove the webhook on GitHub too.')->setStatusCode(303);
    }

    private function find(CurrentWorkspace $current, string $board): Board
    {
        return Board::query()->where('workspace_id', $current->workspace->id)->whereKey((int) $board)->firstOrFail();
    }
}
