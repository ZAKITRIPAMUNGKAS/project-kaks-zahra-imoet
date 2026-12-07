# Serap Laravel Implementation Plan

Status: `active` | Owner: Serap implementation | Created: 2026-12-07  
Baseline: `main` at `917974e` plus the existing local `dashboard/laravel` app  
Next action: run the documented migration and admin provisioning in the authorized internal environment; archive only after merge.

> **For agentic workers:** Use `subagent-driven-development` for independent slices. Do not delegate recursively. Keep raw financial files, credentials, and runtime databases local.

## Current resume state

Local implementation is verified. Existing user database and source files were not modified. PostgreSQL checks used a disposable PostgreSQL 18 cluster, not the production target. Real EFS structure check: 1 parent, 23 details, 0 parse errors. The local rekap workbook opened with eight sheets; no source values were printed or published.

## Outcome and architecture

One internal Laravel/Blade application for role-scoped access, exact financial imports, reconciliation before publication, historical snapshots and Excel output. Preserve the current route and table conventions. PostgreSQL is the deployment target; SQLite in memory is for deterministic feature tests, not evidence for PostgreSQL locking behavior. Use the existing CSS and server-rendered forms, with no separate SPA or external identity integration without an approved contract.

## Scope and global constraints

- Keep the standalone TSV converter, old prototype and presentation artifacts untouched.
- No real datasets in new fixtures. No public signup, guessed mappings, parent double-counting or silent rounding. Never run destructive migrations on the existing database.
- Respect roles, CSRF, bounded inputs, immutable published versions and category/period basis semantics. No OPEX join or unverified SSO claim.

## Status ledger

| ID | Task | Status | Evidence |
|---|---|---|---|
| L1 | Complete Blade operator/admin workflow | `done` | Login and browser import-to-publish round trip; 390 px workbook preview verified at AA32 |
| L2 | Correct input and publication invariants | `done` | PostgreSQL race: 1 pass / 14 assertions; 2 PostgreSQL exactness/stale-basis checks / 20 assertions |
| L3 | Complete balance detail, review and verification | `done` | Focused SQLite run: 24 pass / 191 assertions, 1 PostgreSQL-only skip; browser confirmed detail and exact version download; Blade cache and Composer validation/audit passed |
| L9 | Archive after final merge | `todo` | Triggers only after merge |

## Tasks

### L1 — Complete operational pages

Add `resources/views/import/{efs,rekap,review}.blade.php`, `mapping/index.blade.php` and `users/index.blade.php` using existing controller data, route names and layout. Verify readers cannot enter these views; operator and admin flows render, with validation errors, absence of configurations, and live/blocked status clearly marked. Write a scoped HTTP test before implementation.

### L2 — Input and snapshot correctness

Cover encoding, optional terminal column, dotted string identifiers, exact cents, hierarchical reconciliation, duplicate/unmapped rows, stale mapping and basis, role protection and rollback. Add synthetic fixtures and red tests before changes in `SpreadsheetReader`, `PublicationService`, upload controllers and export as needed. PostgreSQL concurrency must be tested separately if an isolated runtime is available.

### L3 — User-facing balances and integration

Use the same published-snapshot selection to drill into an account and download the Excel file. Verify at least login, import/preview, acknowledgment, publish, history, detail and export; run focused Laravel tests and browser smoke. Audit dependencies and independently review access, session, upload and publish boundaries. Missing production connectivity is recorded as unverified, not as passing.

## Goal

Complete L1–L3 in the existing Laravel workspace without modifying real data or publishing externally. Record proof and remaining deployment prerequisites here. Archive only after merge.
