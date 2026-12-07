# Dashboard Saldo SSE Implementation Plan

> **For agentic workers:** Use `subagent-driven-development` for independent slices or `executing-plans` for inline execution. No recursive delegation.

Status: `proposed` | Owner: this plan
Next action: approve execution and assign SSE1–SSE3.

## Current resume state

- In progress: none. Design approved; implementation not started.
- Existing converter and workbook files are user-owned. Add the app under `dashboard/`; do not move or publish the sample workbooks.
- Verified locally: sample encoding UTF-16LE, 1 parent plus 23 detail rows, and nonzero differences in four of the nine amount columns. No implementation tests run.
- Running processes: none.

**Goal:** Deploy one internal app that publishes auditable, reconciled SSE balances without stale or partial changes.

**Architecture:** Django server-rendered pages, Django sessions and model permissions, PostgreSQL transactions. Pure readers normalize spreadsheets to rows before the publication service stages and commits an immutable snapshot. The existing converter remains standalone.

**Tech Stack:** Python 3.12+, Django 5.2 LTS, psycopg, xlrd for BIFF, openpyxl for export, PostgreSQL 16+, Django TestCase and Playwright for browser smoke verification.

**Spec:** [Approved design](../specs/2026-12-07-dashboard-sse-design.md)

## Global constraints

One app, no public signup or use of real financial rows in published test fixtures. Import one EFS category per file; require explicit period and date. Preserve opaque IDs and exact decimal amounts. No guessed mapping, parent double-counting, silent data loss, or publication across a changed basis. XLSX export uses typed text IDs. OPEX joins are out of scope.

## Review focus

- Bad encoding, truncated or oversized workbook, malformed header and decimal fail before publication (SSE1).
- Same file after mapping correction, historical period bases, and contention between publishers are distinct cases (SSE2).
- Direct URLs and forged requests cannot expose drafts or change state as a reader (SSE2–SSE3).
- Display/export shows the requested version and does not leak account or source paths (SSE3).

## Status ledger

| ID | Task | Status | Evidence |
|---|---|---|---|
| SSE1 | Spreadsheet readers and reconciliation | `todo` | |
| SSE2 | Accounts, mappings, staged imports and publication | `todo` | |
| SSE3 | Dashboard, import review and export | `todo` | |
| SSE4 | Integration, security review and deployment instructions | `todo` | |
| SSE9 | Archive plan after final merge | `todo` | |

## Tasks

### SSE1 — Read and reconcile source files

**Files:** `dashboard/sse/sources.py`, `dashboard/sse/tests/test_sources.py`.

**Interfaces:** `parse_efs(data: bytes) -> EfsReport`; `list_rekap_sheets(data: bytes) -> list[str]`; `parse_rekap(data: bytes, config: RekapColumns) -> list[RekapRow]`. Report rows carry 1-based source row, text task ID/name, and decimal fields by stable metric key; parent ID and per-metric differences remain separate from the leaf rows. Rekap row includes source sheet/row, code, name, balance, and subtotal classification.

- [ ] Add red tests for UTF-16LE and UTF-8/BOM, 11-column header with optional empty terminal column, `01` / `01.001` / `1.10`, exact decimal with rejected ambiguous or blank amounts, duplicate keys, hierarchy mismatch, and invalid BIFF/column selection.
- [ ] Implement bounded readers, type contracts, and reconciliation; add a synthetic BIFF fixture or generate one in the test process.
- [ ] Run `python manage.py test sse.tests.test_sources` from `dashboard/`. Verify the local real EFS sample using the reader with count-only output; verify the local `.xls` opens without printing balances.

### SSE2 — Protect and publish records

**Files:** `dashboard/manage.py`, `dashboard/requirements.txt`, `dashboard/config/`, `dashboard/sse/{models,services,admin,permissions}.py`, `dashboard/sse/migrations/`, `dashboard/sse/tests/test_publication.py`.

**Interfaces:** `stage_rekap(*, actor, category, file, columns) -> ImportDraft`; `stage_efs(*, actor, category, period, effective_on, file) -> ImportDraft`; `publish(*, actor, draft_id, acknowledge_differences) -> Snapshot`. Models: `CategoryState` keyed by BK/BT/BL for locking, immutable `MappingVersion`, `ImportDraft`, `Snapshot`, `SnapshotRow`. A snapshot owns its rows and audit provenance.

- [ ] Add red tests for permissions, duplicate identities, mapping correction with same file, unmapped row, carried balance, prior-period base, stale draft and conflicting PostgreSQL transactions, failed publish rollback, and diff acknowledgement.
- [ ] Implement Django setup, login roles, admin-controlled mappings, snapshots and provenance. Serialize publication with a category lock and check mapping and basis inside the transaction. Scope every read to the correct role and published status.
- [ ] Run `python manage.py test sse.tests.test_publication` against PostgreSQL; run `python manage.py check` and `python manage.py makemigrations --check --dry-run`.

### SSE3 — Build the web interface

**Files:** `dashboard/sse/{urls,views,forms,exports}.py`, `dashboard/sse/templates/sse/`, `dashboard/sse/static/sse/`, `dashboard/sse/tests/test_views.py`.

**Interfaces:** `GET /` overview; `GET /balances/` category, period, version and search; `GET /balances/export/` applies the same published snapshot selection; operator-only `/imports/`, `/imports/<id>/` and POST publish route. Use `Snapshot`/`SnapshotRow` and SSE2 service contracts.

- [ ] Add red tests for reader access denial on import POST, upload-review-publish, rejected content, filters, historical version, exported text IDs and exact amounts.
- [ ] Implement responsive overview, history/filters, XLS sheet/column picker, mapping and import review, login and export. Show differences without silently publishing. Generate XLSX using strings for user-controlled text and no formulas.
- [ ] Run `python manage.py test sse.tests.test_views`. Browser smoke: log in as reader and as operator, open review with discrepancies, publish a synthetic draft, confirm it appears in history and download the matching sheet. Verify narrow viewport and keyboard access.

### SSE4 — Integrate and verify deployment

**Files:** `dashboard/README.md`, `dashboard/.env.example` and deploy config plus test proof.

- [ ] Document PostgreSQL 16+ setup, environment, migrations, private TLS, account/role creation, operate/import, backup and restore. Keep the existing converter instructions intact.
- [ ] Independent security and functional review before final verification. Check upload limits and invalid files, CSRF, HTTP methods, secret handling, permissions, concurrent publish, safe download and local fixture privacy.
- [ ] **Completion gate:** all three focused test modules pass after the last application edit, migration check is clean, browser smoke and production settings check succeed, and real source structure checks are recorded without amounts. Operator confirms real source mapping before any production import.

### SSE9 — Close the plan once merged

- [ ] After merge, archive or remove the plan and evidence per repository convention. No commit or PR without an explicit workflow request; use selective commit when applicable.

## Goal block

Execute SSE1–SSE4 after activation, with SSE1 and SSE2 scaffold/contracts as prerequisites for integration. Run genuine independent slices in parallel with non-overlapping files; keep security review and verification independent. Update the ledger with commands and results, bind proof to the source checked, and never declare a skipped verifier green. SSE9 triggers only after merge.

## Execution log

| Item | Action | Evidence |
|---|---|---|
| Design | Reviewed and approved | Team selected single internal web app and approved the design after clarifying the source contract. |
