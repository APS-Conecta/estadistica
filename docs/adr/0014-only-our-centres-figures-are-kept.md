# ADR-0014 — Only our centre's figures are kept

- **Status:** accepted (2026-12-23, APS-Conecta/estadistica#197); amends ADR-0004
- **Affects:** `lib/Rem/RemImporter.php`, `lib/Rem/RemLoader.php`, `lib/BackgroundJob/RemJob.php`, `lib/Query/`

## Context

- The app compares the establishment with no other (APS-Conecta/estadistica#187).
- A yearly zip holds the whole country, millions of rows a year, and ADR-0004 stored all of them.

## Decision

- **A member is read whole and judged whole** (completeness, ADR-0004); only the configured establishment's rows are
  stored.
- **The date a serie reaches** is that establishment's own last month with a written number.
- **Without a configured establishment nothing is loaded:** the queue waits, and the administration section says why.
- **The job makes the stored rows the configured establishment's** (`RemImporter::keepOnly`), one (año, serie) per
  transaction, and remembers whose they are (`rem_estab`):
  - rows an earlier version stored, the whole country's, lose the other establishments';
  - rows of another code are deleted and their years queued to be read again.
- **Planillas' rows are the centre's own** and are never removed.

## Consequences

- The window costs little disk, and a consulta has one series.
- A changed code needs the members again: from DEIS, or, offline, from a zip the admin drops.
