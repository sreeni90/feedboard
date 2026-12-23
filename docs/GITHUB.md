# GitHub issue sync

A board can be connected to one GitHub repository. Each request on that board can then be linked to one issue in it, and the two stay in step:

| On GitHub | On FeedBoard |
| --- | --- |
| Issue closed as completed | Request moves to Shipped |
| Issue closed as not planned | Request moves to Declined, with the public note "Closed on GitHub as not planned." |
| Issue reopened | A shipped or declined request moves back to Open, with the public note "Reopened on GitHub." |
| New issue comment | A comment marked "@login on GitHub" waits in the moderation queue. Nothing from GitHub is published without a manager's approval. |
| Issue edited, deleted or transferred | The stored title and state are updated; a deleted or transferred issue is unlinked. |

| On FeedBoard | On GitHub |
| --- | --- |
| Request moves to Shipped | Issue closed as completed |
| Request moves to Declined | Issue closed as not planned |
| Shipped or declined request reopened | Issue reopened |
| Comment published (approved, or a team reply) | Comment posted on the issue, quoted, with a link back to the request |

Planned and In progress are not sent to GitHub. Followers of a request get their usual email when GitHub changes its status. A change that came from GitHub is never sent back, and comments FeedBoard writes on GitHub carry a hidden `<!-- feedboard:... -->` marker so the webhook does not copy them back.

## Set it up

1. On GitHub, create a **fine-grained personal access token** (Settings, Developer settings, Personal access tokens). Give it access to the one repository only, with **Issues: Read and write** (Metadata: Read is added by GitHub). A GitHub App installation token works too.
2. In FeedBoard open **Boards**, the board, then **GitHub**. Enter the repository as `owner/name` and paste the token. FeedBoard checks the token with GitHub before saving; it is stored encrypted with `APP_KEY` and never shown again (only its last four characters).
3. FeedBoard then shows the webhook address and a webhook secret, **once**. On GitHub open the repository's **Settings, Webhooks, Add webhook**:
   - Payload URL: the webhook address shown (`https://your-host/github/webhook/<key>`)
   - Content type: `application/json`
   - Secret: the secret shown
   - Events: **Issues** and **Issue comments**
4. Open a request in **Requests** and link it to an issue number, or open a new issue from an approved request.

Lost the secret, or shared it by mistake? Use **Make a new webhook secret** and paste the new one into the webhook on GitHub; the old one stops working at once. **Disconnect GitHub** deletes the token, the links and any changes still waiting; issues on GitHub are not touched.

GitHub Enterprise Server: set `FEEDBOARD_GITHUB_API_URL=https://your-github-host/api/v3` in `.env`.

## Security

- Every webhook delivery must carry a valid `X-Hub-Signature-256` HMAC of the raw body with the board's secret; anything else gets 401 and changes nothing. Bodies over 1 MB are refused before the check.
- Each GitHub delivery id is handled once, so GitHub's redeliveries do nothing twice. Events for another repository are ignored.
- The webhook address contains a random 32-character key, and requests to it are rate limited.
- Text FeedBoard posts on GitHub has `@mentions` defused, so a visitor's comment cannot notify people on GitHub.
- A **private board is never copied to a public repository**: with that pair, comments are not sent and no issue can be opened from a request. Status sync still works.

## Failures and retries

Changes for GitHub are saved in the `github_outbox` table together with the change itself, tried straight away, and retried by the scheduler (`github:sync`, every minute) after 1, 5, 15, 60 and 180 minutes. A GitHub outage never blocks or undoes a change on FeedBoard. Errors that will not go away by waiting (a revoked token, a deleted issue) stop the retries at once. The last problem is shown in the board's GitHub section. Webhook records and finished changes are deleted after 30 days (`feedboard:prune`, daily).

## How this was tested

The automated tests (`tests/Feature/FeedBoard/GitHubSyncTest.php`) replace GitHub's REST API with Laravel's `Http::fake()` and call the webhook route with signed requests built the way GitHub builds them. They have not been run against a real repository.
