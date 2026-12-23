# Changelog

## 0.2.0 (2026-12-23)

- **Private boards:** a board can be public or private. A private board is readable only by active members of its workspace and by the verified email addresses a manager adds; everyone else gets 404 on every page, the follow form and the vote, comment and submission endpoints. Private pages send `X-Robots-Tag: noindex` and `Cache-Control: no-store`. Added people get an email whose link lets that address register in invite-only mode.
- **Email subscriptions:** follow a request (status changes and published replies) or a board (new requests and status changes). Visitors confirm by a button on the emailed link (double opt-in); signed-in accounts with a verified address follow at once, and authors follow their own request by default. Every update has a one-click unsubscribe link and RFC 8058 `List-Unsubscribe` headers, plus "stop all emails to this address". Updates are queued in the outbox with the change (up to 20 sent right after the page answers, the rest by cron) and rebuilt at send time, so unsubscribed people and people who lost access get nothing.
- **GitHub sync:** connect a board to a repository with a fine-grained token (stored encrypted), link requests to issues or open an issue from a request. Closing, not-planned and reopening sync both ways; FeedBoard comments are copied to the issue and issue comments wait for moderation. Signed webhook (`X-Hub-Signature-256`), one handling per delivery id, retries for outgoing changes. A private board is never copied to a public repository. See `docs/GITHUB.md`.
- New scheduled commands: `github:sync` (every minute) and `feedboard:prune` (daily).
- Updated Laravel to 13.49.
- Publishing a release now builds the install ZIP and its SHA-256 file and attaches both to the release (`.github/workflows/release.yml`). The README explains how to install v0.1.0, which has no ZIP.

## 0.1.0 (2026-12-22)

- Generated from the shared starter 0.1.0 (eb6c821).
- Boards with board-local categories; submitted requests wait in a private review queue.
- Public board with search and sort over approved requests only, request detail, roadmap and changelog.
- One vote per account on a unique key; idempotent vote, comment and submission requests.
- Moderation of requests and comments, status workflow with public explanations, duplicate links without cycles, and an audit trail for every change.
- Dated release notes that link shipped requests; public caches refresh on every visible change.
- Team replies from workspace managers, and a seven-day response metric on the Boards screen.
- `DemoSeeder` that plays the handbook demo script.
- Browser pass for check S-T08 in GitHub Actions: headless Chrome at 360 px with long names, keyboard only, plus screenshots at 360 px and 1280 px.
- Fixed: a field with help text kept only its error message for screen readers; it now announces both.
- Fixed: a wrong current password in the change-password form also showed beside the profile form's password field; each form now keeps its own errors.
- Fixed: errors for a request description, a comment and a release summary said "the body field"; they now name the field people see.
