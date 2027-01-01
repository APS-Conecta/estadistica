# ADR-0016 — What the REM page ships as reviewed lists

- **Status:** accepted (2027-01-01, APS-Conecta/estadistica#295)
- **Affects:** `seeds/lectura-rem.json`, `lib/Consult/AddedMonths.php`, `lib/Consult/RemForm.php`

## Context

- A person asks for what the centre did from January to October. The form does not say which of its figures may be added
  over months: a control of March and one of April are two, and a person under control in both is one.
- DEIS's manual says it, sección by sección, in words: «personas atendidas en el mes», «a la fecha de corte», «número de
  consultas realizadas». The words of a title do not decide: A07 G, «Actividades comité oncológico», counts patients.
- A wrong sum looks like a right one. A figure shown month by month is never wrong.

## Decision

- **What only a reading of the manual can tell ships as a list a person can review,** a data file of the app read with
  fixed rules. What the form itself says is never in it: the app reads that from the year's diccionario (ADR-0015).
- **`seeds/lectura-rem.json` says whose months may be added.** It has one line for each sección of DEIS's forms of 2026 and
  2027, in the form's order, by the name `RemForm::keyed()` gives it:

  ```
  "C.2": {"suma": true, "no_suman": {"personas": {"columnas": [6]}}, "pagina": 179}
  ```

  - `suma` is whether its months are added; when they are not, `motivo` says why.
  - `no_suman` are the exceptions, by motivo: rows by código and columns by their number in the sheet.
  - `pagina` is the page of the manual that settles it, by the number printed on it; `documentos` has each manual's title
    and its length. The manual of 2027 for A, BS, BM and D prints 596 to 618 twice: A34, BS, BM and D are in the second
    run.
- **The motivos.** What is done in the month is added. What is not:

  | motivo | what the cell counts |
  |---|---|
  | `personas` | different people in the month, who may come back in the next |
  | `lugares` | establishments or organisations, the same way |
  | `existencias` | what there is on a day: people under control, claims pending |
  | `capacidad` | what was available: hours, beds, places |
  | `no_consta` | the manual does not say |
  | `sin_codigos` | nothing: no row of the sección has a código |

- **The default is not to add.** Where the manual leaves a doubt, the entry is `no_consta`, never the other way round. A
  cell the list does not cover is not added either (`sin_revisar`), and nothing in the app guesses one from its words. Serie
  P is of two days a year and adds nowhere.
- **A cell is read by its código and its column in the nearest form of the list.** One of another year is the same cell
  only when `Comparison` says so (ADR-0015), and a listed form the app has not loaded says nothing.
  - A total's months are added when those of everything its formula adds are. In a form of another year, older or newer, the
    ones it adds there count too.
  - A row of a form newer than the list with a código or a text that form has for the first time is `nueva`. The page marks
    it «Nueva» and shows it month by month.
- **«Desde enero» adds the figures there are,** of the year's months from January to the date shown, cell by cell. A
  month with no figure adds nothing and is named. A cell with none in every month stays blank, never 0. A total adds
  what its own formula gives each month, in the years whose own form lets it (`AddedMonths::ofYears()`). «% del total»
  is not offered over a total with a month missing. «Evolución» and a row's dates stay month by month.

## Who reviewed it

- The list was read from the manuals of DEIS, versions 1.2 (A, BS, BM and D) and 1.1 (P) of 2026 and 1.0 of both of 2027,
  by the AI agent that built it, one sección after the other, and checked in the review of its pull request. Nobody of a
  centre's statistics has read it yet: one who finds a wrong entry changes its line.
- `AddedMonthsTest` walks the ten forms. It fails when a sección is missing, a código or a column does not exist, a page is
  not one of the manual, or the two years read the same cell in two ways.

## A new form

1. Until someone reads its manual, its rows follow the list of the newest year in it, and its new ones are `nueva`.
2. Add the year to `documentos` and `formularios`, with an entry for each sección, from that year's manual.
3. Add its five diccionarios to `tests/fixtures/diccionarios` and the year to the test, which names what is missing.

## Consequences

- A sección of an old year whose rows have changed since offers the sum for the rows that are the same, and says of the
  others that nobody has reviewed them.
- Reading a sección of 2017 walks every form up to 2026: a second for A06 A.1. The page of a total does so for each of its
  years: a second and a half. Each form is read once and stays in memory until the answer, some 20 MB each of Serie A.
