# FeedBoard

Self-hosted product feedback for small teams. Customers post feature requests and vote on them, a maintainer moderates and ranks them by unique votes, and everyone can follow the decision on a public roadmap and changelog without joining the internal team.

FeedBoard is one of ten small open-source Laravel applications built on the shared [Laravel SaaS Starter](https://github.com/sreeni90/laravel-saas-starter) (starter 0.1.0, see `STARTER_VERSION` and `.starter-origin`). It runs on ordinary shared hosting: PHP, MySQL or MariaDB, and optionally cron. No Redis, queue worker or Docker.

Status: **0.1.0, released 2026-12-22** ([release page](https://github.com/sreeni90/feedboard/releases/tag/v0.1.0)). The release checks still to do are listed in [docs/CHECKS.md](docs/CHECKS.md).

## How it works

| Who | What they can do |
| --- | --- |
| Visitors | Browse approved requests on enabled boards, search, sort by newest or most votes, follow the roadmap and changelog. |
| Verified accounts | Post a request (it waits for review), vote once per request, comment (comments wait for review too). |
| Managers and the owner of a workspace | Create boards and categories, approve or hide requests and comments with a reason, link duplicates, move requests through Open, Planned, In progress and Shipped (or decline and reopen with a public explanation), and publish dated release notes that link shipped requests. Team replies are published at once and marked as the team's. |

A typical visit: five customers ask for dark mode. The maintainer approves one request, links the others to it as duplicates (their votes stay where they were cast), moves it to Planned and later Shipped, and publishes a release entry that links back to the original discussion.

### Guarantees

- **Only approved content is public.** Pending and hidden requests never appear in search results, counts, the roadmap or release links, even to their own author. Their pages return 404, and so does commenting or voting on them.
- **One vote per account.** A unique key decides, so retries and simultaneous requests settle on one vote. Totals always count current rows.
- **Audit trail.** Every moderation, status and duplicate change records the actor, old and new value, the explanation and the time. Status explanations are public; moderation reasons stay internal.
- **No duplicate cycles.** A request cannot be a duplicate of itself, of a request on another board, or of a request that already points back to it, however long the chain.
- **Fresh public pages.** The roadmap and changelog are cached per board version, and every visible change starts a new version, so hiding a request removes it from the next public view.
- **Releases only link shipped work.** Publishing names any selected request that is not shipped, not public or not on the board, and publishes nothing.
- **Repeated form submissions** (double clicks, retried requests) create one request or one comment.

### Screens and routes

| Screen | Path |
| --- | --- |
| Public boards | `/` |
| Board: search, sort, category, post a request | `/b/{board}` |
| Request detail: votes, team updates, approved comments | `/b/{board}/posts/{id}` |
| Roadmap and changelog | `/b/{board}/roadmap`, `/b/{board}/changelog` |
| Boards, Moderation, Requests, Releases (managers) | `/w/{workspace}/boards`, `/moderation`, `/posts`, `/releases` |

Voting is `PUT` and `DELETE /posts/{id}/vote` (JSON or HTML), comments are `POST /posts/{id}/comments`, moderation and status changes are `PATCH /w/{workspace}/posts/{id}`, and releases are `POST /w/{workspace}/releases`.

### Opening the board to customers

Fresh installs are invite-only. To let customers create their own accounts, the operator sends a test email and then sets registration to Open on the Installation page (`/operator`). New accounts get no workspace membership: they can post, vote and comment, and nothing else.

### Try the demo

On an installed copy, `php artisan db:seed --class=DemoSeeder` plays the handbook's demo script: two customers file requests, the first workspace's owner approves them and links a duplicate, a customer votes, the request moves across the roadmap and a release is published. It creates a public board at `/b/feedback` and two demo customer accounts with random passwords. Use it on a development copy only.

## Screenshots

At 360 px, from the keyboard-only browser pass (more, and 1280 px versions, in [docs/screenshots](docs/screenshots/README.md)):

<p>
<img src="docs/screenshots/public-board-360.png" alt="Public board at 360 px with a long request title" width="200">
<img src="docs/screenshots/roadmap-360.png" alt="Roadmap at 360 px" width="200">
<img src="docs/screenshots/moderation-360.png" alt="Moderation queue at 360 px" width="200">
</p>

## Requirements

| Component | Supported targets |
| --- | --- |
| PHP | 8.3 and 8.4 (web and CLI) |
| Laravel | 13.48 (security fixes until March 17, 2028) |
| Database | MySQL 8.4 or MariaDB 10.11, InnoDB, utf8mb4 |
| Services | SMTP recommended, cron optional. No Redis, queue worker, daemon or Docker. |

Tested in development on PHP 8.3 with MariaDB 10.11 and SQLite. MySQL 8.4 and PHP 8.4 are covered by CI. See [docs/CHECKS.md](docs/CHECKS.md).

## Download and install

From v0.1.1 on, each [release](https://github.com/sreeni90/feedboard/releases) has an install ZIP, `feedboard-<version>-install.zip`, and its `.sha256` file. The `Release package` workflow builds both from the release's tag and attaches them when the release is published. The ZIP holds production dependencies and compiled assets, so the host needs neither Composer nor npm. Follow [docs/INSTALL.md](docs/INSTALL.md) to upload it and run the browser installer.

v0.1.0 has no ZIP on its release page. Install it from source (`composer install --no-dev --optimize-autoloader`, then `npm ci && npm run build`, then the steps under "Source checkout" in [docs/INSTALL.md](docs/INSTALL.md)), or build the ZIP yourself from the `v0.1.0` tag with `scripts/build-release.sh 0.1.0`.

## Quick start for developers

```bash
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate
# set DB_* in .env
php artisan migrate
php artisan starter:install
php artisan db:seed --class=DemoSeeder   # optional sample board
php artisan serve
php artisan test
```

## Documentation

- [Install](docs/INSTALL.md): release ZIP with the browser installer, or a source checkout
- [Hosting](docs/HOSTING.md): host checklist, cron, troubleshooting
- [Upgrade](docs/UPGRADE.md) and [Backup and recovery](docs/RECOVERY.md)
- [Architecture](docs/ARCHITECTURE.md) and [Generating an application](docs/GENERATING-AN-APP.md)
- [Checks](docs/CHECKS.md) (FeedBoard cases and the shared cases) and the [release checklist](docs/release-checklist.md)
- [Contributing](CONTRIBUTING.md), [Security policy](SECURITY.md), [Changelog](CHANGELOG.md)

## License

MIT. See [LICENSE](LICENSE) and [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
