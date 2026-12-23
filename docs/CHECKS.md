# Checks

Results of FeedBoard's own cases (A04-T01 to A04-T06) and the shared release cases (S-T01 to S-T10).

## FeedBoard 0.2.0 run of 23 December 2026

Environment: Laravel 13.49.0, PHP 8.3.6, MariaDB 10.11.14 and SQLite. The suite has 178 tests (37 new for 0.2.0); on MariaDB 174 pass and 4 are skipped, and on SQLite 175 pass and 3 are skipped (the process-race tests and the browser install).

| Feature | Result | Evidence |
| --- | --- | --- |
| Private boards | Pass | `PrivateBoardTest`: a visitor and a signed-in outsider get 404 on the board, search, roadmap, changelog, release and request pages, submitting, voting (form and JSON), commenting and following, and nothing is stored; the home page does not list the board. Members and invited verified addresses can read and take part; an unverified address, a removed person, a revoked member and an account that changed its address cannot. Private pages send `X-Robots-Tag: noindex, nofollow`. Added people are emailed a link that opens invite-only registration for their own address only. Managers of another workspace and plain members cannot change the list. |
| Email subscriptions | Pass | `SubscriptionTest`: opening the confirmation link confirms nothing, the button does; the form answers the same whether or not the address follows and resends at most every 10 minutes, and only the newest link works; status changes reach request and board followers once each (one email for an address that follows both), not the person who made the change; pending comments and requests notify nobody, a reply is announced once even if hidden and restored; the RFC 8058 POST unsubscribes without a session; an unsubscribe or a hidden request after the email was queued cancels it; followers who lost access to a private board get nothing; unconfirmed requests are deleted after 7 days. |
| GitHub sync | Pass (with a stand-in for GitHub) | `GitHubSyncTest` with `Http::fake()` for the REST API and signed requests to the webhook: the token is checked with GitHub, stored encrypted and never shown; the webhook secret is shown once; a wrong or missing signature, an unknown key and an oversized body change nothing; a redelivery is handled once; closing, not-planned and reopening move the request and email followers without calling GitHub back; issue comments wait for moderation and bots, FeedBoard's own comments and repeats are skipped; FeedBoard status changes close and reopen the issue and team replies are posted with mentions defused; a GitHub outage leaves the change saved and is retried; a 404 stops retries at once; pull requests and issues linked elsewhere are refused; a private board is never copied to a public repository. Not run against a real GitHub repository. |
| S-T06 SMTP and cron disabled | Pass | Follower emails are outbox rows written with the change; with mail or cron down the change is saved and the emails wait, as in the starter's `MailAndCronOutageTest`. |
| S-T08 Long labels, keyboard and 360 px | Pass | Browser pass on a fresh install with long names: 12 guest pages, 34 signed-in pages and 9 forms with bad input, 55 checks and no problems. New pages covered: board settings with the visibility choice, people and GitHub sections, a request with a linked issue, a private board, the follow form (and its error) and the unsubscribe page. Screenshots in [docs/screenshots](screenshots/README.md). |
| S-T10 Upgrade the previous release | Pass | The 0.2.0 migration applies on top of 0.1.0 data and rolls back cleanly on MariaDB. Existing boards stay public. |

Not tried for real: delivery through a real SMTP server and a real mailbox's one-click unsubscribe button, a real GitHub repository and webhook, a screen reader and a real phone.

## FeedBoard run of 22 December 2026 (0.1.0, pre-release)

Environment: FeedBoard from starter 0.1.0 (eb6c821), Laravel 13.48.0, PHP 8.3.6, MariaDB 10.11.14 and SQLite. The automated suite (138 tests: 104 from the starter, 34 for FeedBoard) passes on MariaDB; on SQLite 135 pass and 3 are skipped (the two process-race tests and the full browser install). CI run 50994472497 on commit 7a84885 passed all 138 tests, the race tests included, on PHP 8.3 with MySQL 8.4 and on PHP 8.4 with MariaDB 10.11, along with the code style check and the command-line install.

| Case | Result | Evidence |
| --- | --- | --- |
| A04-T01 Two concurrent votes from one user | Pass | `VoteRaceTest` starts 8 separate PHP processes that cast the same user's vote on a real MariaDB database at the same instant: one row is stored and every process reports a total of 1. Four users voting twice each at once store 4 rows. Mutation check: replacing the insert-or-ignore with a check-then-insert (with a short pause) makes the test fail on the duplicate key, so the test does exercise the race. |
| A04-T02 Search for the exact title of a pending post | Pass | `PublicBoardTest`: the title, body, link and count of pending and hidden posts never appear in search results, totals or the home page, also for the post's own author; the post page is a 404. |
| A04-T03 Mark two posts as duplicates of each other | Pass | `ModerationTest`: the second link is rejected and nothing is stored; a three-post cycle, a self-link and a link to another board are rejected too. Duplicate edits lock the board row, so two concurrent edits cannot close a cycle. |
| A04-T04 Comment on a hidden request | Pass | `VoteAndCommentTest`: 404 for hidden, pending and missing requests, and no comment row. |
| A04-T05 Publish an unshipped item | Pass | `ReleaseTest`: the error names the item (“Still planned” (#2) is Planned, not shipped.), as it does for hidden items and items from another board; no changelog or link row is written. The form shows the errors in an alert. |
| A04-T06 Hide an item after a roadmap view is cached | Pass | `ReleaseTest`: after a cached roadmap view, hiding the shipped item removes it from the next roadmap, the release page's links, search and the counts. Caches are keyed by `boards.public_version`, which every visible change bumps. |

Demo script: `DemoSeeder` plays it through the application's own actions (request filed, approved, duplicate linked, voted on by another account, moved across the roadmap, release published). It ran twice on MariaDB without creating duplicates, and the public board, request, roadmap, changelog and release pages returned 200 over HTTP while the pending request returned 404.

Fresh install from the release ZIP (`scripts/build-release.sh 0.1.0`, built from commit 1d8be47): extracted into an empty folder and served with PHP's built-in server on an empty MariaDB database. `/install` returned 403 before the setup secret existed; after unlocking, the browser installer (driven with curl) installed the owner and redirected to sign-in; `/install` then returned 404 and the secret file was gone. With the demo data, the public board, roadmap and release pages returned 200, the pending request 404, `/.env` and `/composer.json` 404, and the owner signed in and opened Boards, Moderation (showing the pending request) and Releases. Not yet repeated on a real shared-hosting account.

### Shared cases for FeedBoard

| Case | Result | Evidence |
| --- | --- | --- |
| S-T01 Installer | Pass | Starter's `InstallerTest` passes unchanged (full install on MariaDB). Release ZIP: see the fresh-install run below. |
| S-T02 Cross-workspace replay | Pass | Starter's `WorkspaceIsolationTest` plus `ModerationTest::test_managers_cannot_reach_another_workspaces_requests`: viewing or changing another workspace's requests, comments or boards returns 404, publishing to its board is refused, and no status event or change is written. |
| S-T03 Removed member with an open screen | Pass | Starter's `MembershipTest`. FeedBoard's manager screens are plain forms that re-check the membership and role on every request; exports run synchronously. |
| S-T04 Hidden fields | Pass | `BoardSetupTest`: `workspace_id` and `public_version` on boards, and `moderation`, `status` and `board_id` on submissions are ignored; `VoteAndCommentTest` shows `moderation` and `by_team` cannot be set by a commenter. Starter's `PrivilegeEscalationTest` passes. |
| S-T05 Repeat a successful public request | Pass | Votes are idempotent (unique key, insert-or-ignore, delete by key). Request and comment forms carry a one-time submission key with a unique index; repeating the request returns the first record. |
| S-T06 SMTP and cron disabled | Pass | Starter's `MailAndCronOutageTest`. FeedBoard sends no email and has no timed work, so saving requests, votes and moderation never depend on mail or cron. |
| S-T07 Disallowed upload and private path | Pass | Starter's `PrivateFilesTest`. FeedBoard adds no uploads. |
| S-T08 Long labels, keyboard and 360 px | Pass | `FeedBoardInterfaceTest`: every public and manager page has a skip link, a main landmark and a viewport, every control has a label, buttons have text, long titles wrap, the current page is marked, and release errors use `role="alert"`. Browser pass (`tests/Browser/run.mjs`, workflow `Browser pass`): headless Chrome at 360 x 800 with an 82-character workspace name, a 66-character owner name and long demo content signs in by keyboard, walks 11 guest pages and 28 signed-in pages with Tab only (opening the mobile menu with Enter), and sends 6 forms with bad input. Every control was reached, every focused control showed a visible change and stayed inside the 360 px view, every error was visible, tied to its field and inside the view, and no page scrolled sideways. Fixed on the way: fields with help text lost the help when they showed an error, password errors showed in both forms on the profile page and errors called three text boxes "the body field". Screenshots at 360 px and 1280 px: [docs/screenshots](screenshots/README.md). Not covered: a screen reader and a real phone. |
| S-T09 Restore a snapshot | Pass | Starter's `BackupRestoreTest`, plus a manual run with the demo data on MariaDB: an encrypted `starter:backup`, then `starter:restore` into an empty database; boards, categories, posts, votes, comments, status events, changelogs and links all matched. |
| S-T10 Upgrade the previous release | Not applicable | 0.1.0 is the first release. The FeedBoard migration rolls back and re-applies cleanly. |

## Starter run, inherited from laravel-saas-starter 0.1.0

Results of the shared release cases (S-T01 to S-T10) for the starter. Each generated application repeats these with its own product cases before release.

Environment: Laravel 13.48.0, Livewire 4.4.13, PHP 8.3.6 (CLI and the PHP built-in web server), Composer 2.8.12, Node 22.24. Databases: MariaDB 10.11.14, MySQL 8.0.46 and SQLite. The automated suite (104 tests) passed on all three, including the full browser install and the restore into a second database.

Not run in this environment, and covered by CI or still open: MySQL 8.4 (CI job), PHP 8.4 (CI job), a real shared-hosting account, a real SMTP server, and a real browser at 360 px (FeedBoard's browser pass now covers it, see S-T08 above).

| Case | Result | Evidence |
| --- | --- | --- |
| S-T01 Installer without a secret, then after setup | Pass | `InstallerTest`: locked page reveals no paths; short secrets ignored; wrong secrets rate-limited after 5 tries; failed database check writes nothing; after setup `/install`, unlock and submit all return 404 even with a new secret. Release ZIP run: `/install` 403 before the secret, 404 after setup, secret file removed, `.env` mode 600. |
| S-T02 Cross-workspace replay | Pass | `WorkspaceIsolationTest`: overlapping slugs; replayed show, settings, activity, export, download, delete, retry and transfer requests return 404; no record, email, activity or delivery change on the target. Operators get 404 on workspaces they do not belong to. |
| S-T03 Member removed with an open Livewire screen | Pass | `MembershipTest`: the next Livewire request fails while rehydrating and the change is not saved; the full page and the CSV export return 404. Exports run synchronously, so no queued export can outlive the revocation. A demoted manager is refused (403) on the next action. |
| S-T04 Hidden fields to raise privileges | Pass | `PrivilegeEscalationTest` and `RegistrationTest`: `is_operator`, `email_verified_at`, `current_workspace_id`, `owner_user_id` and `slug` are ignored; the owner role cannot be granted by invitation or role change; the locked Livewire workspace id cannot be changed. |
| S-T05 Repeat a successful public request | Pass for the starter's flows | Accepting an invitation twice creates one membership and one activity entry; each email has a unique outbox key and a sent email is not retried. The starter has no public business form; products that add one (forms, bookings, payments) must add an idempotency key and their own test. |
| S-T06 SMTP and cron disabled | Pass | `MailAndCronOutageTest`: invitations are saved when SMTP fails; the members page shows "Email not sent yet" with a Retry button; the dashboard counts waiting emails and says scheduled tasks are not running; expiry is enforced on every request without cron; retries stop after the configured limit. |
| S-T07 Disallowed upload and private path | Pass | `PrivateFilesTest`: PHP, HTML, SVG, a PHP file renamed to .png, a .txt with a script tag and an oversized PDF are rejected; nothing is written to disk. `/storage/...` paths return 404; guests are sent to sign in and non-members get 404; quarantined files are not served. Release ZIP run: `/.env`, `/composer.json`, `/storage/logs/laravel.log` and `/.git/config` return 404. |
| S-T08 Long labels, keyboard and 360 px | Partly verified | `InterfaceTest`: every page has a skip link, a main landmark and a viewport; every control has a label; errors use `role="alert"`, `aria-invalid` and `aria-describedby`; the mobile menu is a native disclosure that works by keyboard without scripts; long names wrap. Covered since by the browser pass in the S-T08 row above. |
| S-T09 Restore a snapshot to a separate account | Pass | `BackupRestoreTest` on SQLite, MariaDB and MySQL: sign-in hash, encrypted invitation token, file bytes and every table's row count match. Release ZIP drill: backup with a password, restore into a fresh extraction and an empty MariaDB database, `/install` stays closed, owner signs in and opens the private file. Total drill time 4.4 s, restore step 0.2 s. |
| S-T10 Upgrade the previous release | Not applicable | 0.1.0 is the first release, so there is no earlier version to upgrade from. Migrations were rolled back and re-applied on MariaDB without errors. The procedure is in `docs/UPGRADE.md`. |

## Problems found and fixed during these checks

- The installer's empty-database check could see tables from other databases on the same MySQL or MariaDB server. It now lists only the target database.
- The release ZIP returned errors before setup because the framework defaults expected a database session store. Defaults are now file sessions and cache, the sync queue and MySQL.
- Source installs could leave version history inside `vendor/` in the ZIP; the release script now removes it.
- A test email sent with the log mailer counted as working email. It no longer does.

## Generated application

`scripts/new-app.sh ../linkbio "LinkBio"` produced a separate repository that installed its dependencies, built assets, migrated on MariaDB, installed an owner with `starter:install`, passed its copy of the test suite and served the sign-in page and the owner's dashboard.
