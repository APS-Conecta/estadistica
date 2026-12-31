# ADR-0009 — The Resumen asks the newest metas over every comparable year, once per change

- **Status:** accepted (2026-11-05, owner grill), amended (2026-12-22, APS-Conecta/estadistica#187; 2026-12-31,
  APS-Conecta/estadistica#288)
- **Affects:** the Resumen view, the 2027 metas seed, `lib/Goals/`, a new OCS `resumen` route, `lib/BackgroundJob/`

## Context

- Nothing shows staff their own metas this year beside past years.
- The reference the owner gave is SSMO's «Metas Sanitarias 2026» Power BI report. Each meta has a percentage with
  «N de D», red or green against the meta, and a monthly chart. It has no past years, and it shows a month not loaded
  as 0,00 %.
- Res. Exenta 732 (Diario Oficial, 2026-10-07) fixes the 2027 metas. Metas III, V, VI and VII measure something
  other than 2026's metas of the same number. Each meta comprometida 2027 follows a rule over the center's December
  2026 result.
- The diccionario changes every year: between 2025 and 2026, Serie A dropped 20 códigos and moved the columns of 68.
- The owner requires the numbers to be deterministic and certain. National consultas reach the 10 s limit (#27).

## Decision

- **One set of metas: the newest resolución's.** The Resumen shows only the metas of the newest seed. The metas
  view shows the same metas, as one table. A past year's official result, under its own year's seed (ADR-0008), is
  served by `GET /api/v1/indicadores`.
- **The histórico shifts periodos by whole years.** A ruta asked over an earlier year moves each periodo by the same
  number of years. Meta I's October-to-September window moves with it.
- **The resolución's formulas.** Each ruta counts what the resolución's numerador and denominador say, on the
  codes of the year's diccionario; no meta waits for the OOTT. If the OOTT later fix another route, it arrives as a
  newer seed (ADR-0008).
- **Only comparable years.** A year counts only when every código × columna of the ruta carries the same label in
  that year's diccionario as in the metas year's. Labels are compared after folding case, accents and plurals. No
  mapping of ours stands in. Any other year shows «sin datos comparables», with nothing estimated.
- **The metas have their own years** (amended 2026-12-31). Every comparable year is one from the chosen first year or,
  without one, from three years before the current (`YearWindow::metasFirstYear`), however far back the REM is kept
  (ADR-0004). A ruta whose moved periodo starts before them does not compare, and DEIS's figures before them never
  make the current year. The Resumen, the metas and Configuración all count over these years.
- **Computed once per change, then read.** After each load of REM or of a planilla, and only then, the job asks every
  ruta of every comparable year for the establishment, with the same statements as the metas (ADR-0006).
  It stores the results with their sources. The view and `GET /api/v1/resumen` read only what was stored, so every
  reader sees the same numbers until the next change.
- **Only the establishment.** The Resumen sets each meta beside the establishment's own past years only, and
  compares it with no other establishment.
- **Each meta shows:** its percentage and «N de D» for the last month with a figure, whether it cumple, one line per
  comparable year with the meta as a line, and the table under the chart. Clicking a number shows its hoja, códigos,
  columnas, ruta and the date of its fuente. Sin informar is shown as a gap, never as 0.
- **People are counted only from official figures** (ADR-0007 amendment). A meta whose denominador is the figure
  the center types (2027's II, III and IV), or whose age range cuts a PIV band, shows a percentage only where the
  admin typed that year's denominador comprometido.
- **Meta mínima from the proyección.** The minimum each meta's rule allows is computed from the proyección to
  December of the year before the metas': the one typed in Configuración, else the last figure read of that year.
  It is shown as a reference. A rule with a fixed minimum (Metas VII and VIII) needs none. Meta II's rule asks 50 %
  from 40 % or less; above it, it depends on «Cumple la de <año>», ticked in Configuración. Unticked, the Resumen
  applies the stricter branch.

## Consequences

- The metas view and the Resumen read the same stored Resumen. Each Resumen label names its metas year
  («Meta V 2027»).
- A figure changes only when DEIS or a planilla changes, and it changes for every reader at once.
- Metas II–IV show only their numerador in the Resumen, past years included, until Configuración holds those years'
  official denominators. The Resumen names the year and meta each one is missing. Configuración takes a denominador of
  the year being counted for every meta of the newest seed, also one that year's own seed lacks (2026 for III and IV).
- A past year drops out as «sin datos comparables» whenever DEIS relabels a código of the ruta, even cosmetically
  beyond case, accents and plurals.
