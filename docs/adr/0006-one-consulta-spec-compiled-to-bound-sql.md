# ADR-0006 — one consulta spec, compiled to bound SQL, run read-only

- **Status:** accepted (2026-09-28, Slice 5).
- **Affects:** `lib/Query/`, `ApiController::consultas`, and every later caller of a consulta: the builder
  (Slice 6), preguntas and tableros (Slice 7), the metas view (Slice 9), suite apps and M3's AI.

## Context

The same questions reach Estadística from several places: the Spanish builder, a saved tablero card, the metas
view, another suite app and, later, an AI. If each of them wrote its own SQL, they would disagree about the numbers.
The API must return the UI's numbers (a15). Every one of them would also be a door for injection.

Unlike the JSONB rows the run plan's baseline assumed, the REM table is typed (docs/adr/0004). Its figures are
`col01`…`col50` columns, not keys inside a document, so a column cannot be a bound value. Research measured the
guards in PostgreSQL 18: inside `SET TRANSACTION READ ONLY` an INSERT fails, and `statement_timeout` cancels a slow
statement.

## Decision

- **One spec, Spanish keys.** A consulta is one JSON document: `fuente`, `periodo`, `filtros`, `agrupar`, `metrica`
  and `comparar`. The builder, tableros, metas, the OCS route (`POST /api/v1/consultas`) and M3 all send it.
  `QuerySpec::from()` is its only reader. It refuses in Spanish, as a 422, every key, column, dimension or metric it
  does not know, before any SQL exists (a16).
  - `fuente` is a fuente id (`rem-a`, `rem-p`, or an Archivo de la unidad's `archivo-<id>`).
  - `periodo` is a month range (`AAAA-MM`). It is required, and may cross a year, which Meta I's window does.
  - The filtros must name what is summed (a hoja, a sección within it, códigos) and the columns.
  - At most two of `anio`, `mes`, `codigo`, `columna`, and the register traits are grouped by (a7).
  - `metrica` is `suma` or `promedio_establecimiento`, which is the suma ÷ the establishments that reported.
  - `comparar` is accepted and ignored (#194): the answer is the local series alone, so a stored spec that asks to
    compare keeps answering.
  - Over an Archivo de la unidad (docs/adr/0011), the filtros name its number columns (`columnas`) and, for any of
    its dimensions, the values kept (`dimensiones`); `agrupar` takes `anio`, `mes` and its dimensions, at most two;
    `metrica` is `suma`; `promedio_establecimiento` is refused.
- **Parameter-only SQL.** `QueryCompiler` writes SQL from its own fixed text and from names the spec checked against
  closed sets: the columns, the dimensions, the traits and the two aggregates. Every value is bound. Two consultas
  that differ only in values compile to the same statement, and none of their values appears in it
  (QueryCompilerTest). Over an Archivo de la unidad, `QueryCompiler::archivo` is a second branch over its cifras: it
  checks each column and dimension the spec names against that file's own, then binds the file, those names and
  their values.
- **Only reported cells count.** A row's value is its reported cells among the chosen columns, summed; grouped by
  `columna`, the chosen columns are unpivoted (`LATERAL VALUES`) instead, one value per cell. An empty cell is NULL,
  never 0, so an «informante» is an establishment with at least one reported cell among the chosen columns.
- **Each establishment is summed first.** Its sums are then summed and counted, without `count(DISTINCT)`, so
  PostgreSQL aggregates in parallel, and a trait joins those sums rather than the rows. The códigos are one bound
  `text[]`, a constant the planner hashes.
- **One statement per series, one snapshot.** The local series is the one a consulta and the metas ask. They run in
  one transaction opened with `SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY`, and
  `statement_timeout` is set locally through `set_config(…, true)` (10 s), and JIT is set off the same way: compiling
  a whole hoja's 50 columns took 2.9 s of the limit. A write that reached the executor fails
  in PostgreSQL. A statement past the timeout is cancelled and answered as a Spanish 422.
- **Names resolve on the server.** A hoja or sección becomes the códigos that the periodo's dictionaries put there:
  each year's own (the yearly zip's diccionario, else the held versión de formulario's), or the nearest later year's
  (`Catalog::scope`). One that nothing resolves is refused in Spanish.
- **The establishment is app config's** (`deis_code`, suite ADR-0009). A request whose `establecimiento` names
  another is refused, and without one configured a REM consulta is refused: there are no figures to show.

## Consequences

- The answer is `{series: {local, nacional, pares}, etiquetas: {local, pares, codigos}, fuente}`. That is the M3
  contract, and it is only extended, never reshaped: `series.nacional`, `series.pares` and `etiquetas.pares` are
  null. Each series is a list of `{grupo, valor, informantes}`, and
  `grupo` lists the group's values in `agrupar`'s order.
- Preguntas store specs verbatim from Slice 7. From then on a key is only ever added, never renamed. An unknown key
  stays a 422, so a spec that is refused today can become valid later, and a valid one never changes meaning.
- A hoja filter is the union of its códigos over the periodo's dictionaries, not year by year (`ponytail:` in
  `Catalog::scope`). Per-year pairs measured 2–3× slower, and nothing yet shows DEIS moving a código between hojas.
- The per-request cost is bounded: a consulta runs one series statement, of 10 s and 5,000 groups at most.
  Measured on 5.76M synthetic rows, a national series takes ≈ 2 s and a local one ≈ 20 ms.
- M2's file fuentes add a second compiler branch under the same spec and the same executor. A fuente interface is
  extracted then, not before (epidemiologia ADR-0010/0011).

## Amendment (2026-09-29, Slice 7): a pregunta keeps its consulta as sent

- **Judged, then stored as sent.** `POST /api/v1/preguntas` stores the consulta only if `QuerySpec::from()` accepts
  it. What is stored is the document that came in, re-encoded with its keys and values unchanged. It is never the
  normalized form: a consulta sent without `metrica` stays without one, and still reads as suma. So a stored spec
  says exactly what its author asked, in the contract's own words, and the key-freeze above protects it.
- **Judged again every time it runs.** A tablero card and an opened pregunta post the stored consulta to
  `POST /api/v1/consultas` like any other caller. A consulta the dictionaries no longer resolve (a hoja gone from
  every dictionary of its periodo) answers its own Spanish 422, in its own card, and the cards beside it still draw.
- **The chart type is not part of the spec.** A pregunta keeps it beside the consulta (`tipo`: barra, linea or
  tabla), because it says how an answer is drawn, not what is asked.

## Amendment (2026-09-29, Slice 9): the metas ask on the server

- **The metas' routes are consultas, but the metas view does not post them.** Where the Decision says the metas send
  the spec to `POST /api/v1/consultas`, read: each term of a meta's route is a consulta that `QuerySpec::from()`
  judges when its seed is read (docs/adr/0008). `GoalEvaluator` then asks every term of the year on the server:
  `QueryCompiler` compiles the same statements, and `QueryExecutor::series()` runs them inside one `readOnly()`, so
  the same guard applies and the whole year reads one snapshot.
- **Why not from the page.** A meta is more than a consulta: it subtracts terms (Meta I), divides by FONASA's
  inscritos or a commitment, and turns months into running sums or cortes (a12). Done in the browser, that would be
  fourteen consultas and the PIV rules copied into JavaScript. The view reads `GET /api/v1/indicadores` instead, so
  the page shows what the API answers (a15) through that route, and a meta's numbers equal a consulta's for the same
  códigos, columns and months.
