# ADR-0006 — one consulta spec, compiled to bound SQL, run read-only

- **Status:** accepted (2026-09-28, Slice 5).
- **Affects:** `lib/Query/`, `lib/Consult/`, `GoalSeed`, `GoalEvaluator` and the Resumen.

## Context

A meta's ruta is data: the códigos, columns and months it counts are named by a seed file, which an admin can load
(docs/adr/0008). The metas view, the Resumen and the API must show the same numbers for it (a15), and a file must not be
a door for injection.

The REM table is typed (docs/adr/0004). Its figures are `col01`…`col50` columns, not keys inside a document, so a column
cannot be a bound value. Research measured the guards in PostgreSQL 18: inside `SET TRANSACTION READ ONLY` an INSERT
fails, and `statement_timeout` cancels a slow statement.

## Decision

- **A consulta is one term of a ruta**: a REM serie's fuente (`rem-a`, `rem-p`), a periodo, códigos and columns.
  `QuerySpec::from()` is its only reader. It judges a term when its seed is read, and refuses in Spanish a month or
  a column that does not exist and a código not written as one, before any SQL exists (a16).
  - The periodo is a month range (`AAAA-MM`). It may cross a year, which Meta I's window does.
  - A term names at least one código and one column: each REM column counts something different.
- **Parameter-only SQL.** `QueryCompiler` writes SQL from its own fixed text and from the columns the spec checked. Every
  value is bound. Two consultas that differ only in values compile to the same statement, and none of their values
  appears in it (QueryCompilerTest).
- **Only reported cells count.** A row's value is its reported cells among the chosen columns, summed. An empty cell is
  NULL, never 0, so a month whose chosen cells are all blank has no figure.
- **The series is the establishment's, by month.** It is app config's (`deis_code`, suite ADR-0009), with its planillas
  over DEIS's rows (docs/adr/0010). A request to the API that names another establishment is refused. The códigos are one
  bound `text[]`, a constant the planner hashes.
- **One snapshot.** `GoalEvaluator` asks every term of the year inside one `QueryExecutor::readOnly()`: a transaction
  opened with `SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY`, with `statement_timeout` set locally through
  `set_config(…, true)` (10 s). JIT is set off the same way: compiling 50 columns took 2.9 s of the limit. A write that
  reached it fails in PostgreSQL. A statement past the timeout is cancelled and answered as a Spanish 422.
- **The metas ask on the server.** A meta is more than its consultas: it subtracts terms (Meta I), divides by FONASA's
  inscritos or a commitment, and turns months into running sums or cortes (a12). The page reads
  `GET /api/v1/indicadores` and `GET /api/v1/resumen`, so it shows what the API answers.

## Consequences

- The per-request cost is bounded: each term is one statement of 10 s at most. On 5.76M synthetic rows a local series
  takes ≈ 20 ms.
- A figure no meta counts can be read: «Consultar el REM» (`lib/Consult/RemForm.php`) shows every cell of the form as
  reported, and adds none but those of the form's own total rows (docs/adr/0010). It is no consulta: a request names a year, a serie, a hoja and a sección, each looked up in
  the stored form (docs/adr/0015), and the códigos asked are the form's own. The figures are the same local series
  (`QueryCompiler::local()`), with every value bound, inside the same `QueryExecutor::readOnly()`.
