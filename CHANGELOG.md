# Changelog

## Unreleased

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
