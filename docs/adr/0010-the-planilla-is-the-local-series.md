# ADR-0010 — The establishment's planilla is its local series wherever it exists

- **Status:** accepted (2026-11-05, owner grill); amended 2026-12-22 (APS-Conecta/estadistica#200), 2026-12-31
  (APS-Conecta/estadistica#290) and by ADR-0013
- **Affects:** a new planilla reader in `lib/Rem/`, the local series of `rem-a` and `rem-p`, the admin section,
  `lib/BackgroundJob/`

## Context

- DEIS publishes a month 3–4 weeks after it closes (September 2026 appeared on 2026-10-23). It then rewrites earlier
  months: about 2–3 % of a month's Serie A rows change in later files.
- A center fills its REM planilla during the month. Servicios de Salud already report from it: SSMO's metas report
  cites «Fuente: REM - Local».
- The owner ruled that the planilla comes first: «we base ourselves locally, from the most updated», and «the excel
  planilla will be filled».
- Every figure must be official (owner). The planilla is: it is the establishment's own REM, the report it sends to
  its Servicio de Salud.

## Decision

- **The planilla is DEIS's own form**, `.xlsm` or `.xlsx`, for one serie (A, BM, BS, D or P) and one month. The
  establishment saves it in one of the folders of ADR-0013. It is read with the diccionario of the version it says it is
  (ADR-0012), else the yearly zip's when that is the same version, and its macros never run. An empty cell, and a total
  whose cells are all empty, are sin informar; no formula of it is recalculated.
- **The form's own total rows are calculated,** and only they (`RemForm::total()`). DEIS gives them no código, so
  neither its figures nor a read planilla has one for them. Each is the form's own formula, as ADR-0015 keeps it, over
  the local series of that serie and date.
  - Its cells all blank, it is sin informar; one reported 0 among blanks is a figure. With a formula that needs a cell
    the app cannot read, or with none in DEIS's file, it is blank and says so.
  - It is blank too in a column where a row it adds in others has no cell, when DEIS's file skips a number of that row's
    «COLnn»: the figure may be the one with no name, and part of a total is never given as the total (A21 J «TOTAL» of
    2026, column «TOTAL (Ambos sexos)»).
  - It says which rows it adds, and which it takes away, when that is not every row of its table: A09 A «TOTAL» of 2027
    adds the three results of the oral mucosa exam alone. It says in which columns it adds fewer: P5 A.1 «TOTAL (EFAM)»
    of 2026 adds its three rows, and in the ages 60 to 64 the first alone.
  - The app makes no total the form does not have.
- **Refused whole, with a Spanish reason,** when its establishment code is not the configured one (suite ADR-0009), or
  the install holds no diccionario of its version, which the reason names.
- **A file is read again** only when it changes, the configured establishment changes, or the version it was refused
  for arrives.
- **The newest wins.** For each serie and month, the newest saved planilla is the local series. DEIS's figures for
  that serie and month do not count for the establishment. A blank cell in the planilla is sin informar, even where
  DEIS has a number.
- **DEIS fills only what no planilla covers.** A serie and month with no planilla reads DEIS.
- **Every month says where it came from:** «planilla del establecimiento» with the file's date, or «datos públicos
  DEIS» with the zip's date.

## Consequences

- The establishment's figures can differ from the ones the SEREMI evaluates, which come from DEIS. The Resumen says
  which month came from which source, and does not reconcile them.
- A planilla left as it was keeps counting after DEIS corrects the month. Correcting it is the establishment's job,
  by saving the planilla again.
- A planilla saved mid-month makes that month partial, and the month shows what it holds. The Resumen states the
  month's source and date; it never fills in the rest from DEIS.
- A consulta answers the local series, DEIS overlaid by planillas.
