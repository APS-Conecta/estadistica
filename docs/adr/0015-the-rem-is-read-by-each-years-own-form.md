# ADR-0015 — The REM is read by each year's own form

- **Status:** accepted (2026-12-31, APS-Conecta/estadistica#285); amends ADR-0004; what a faulty diccionario
  leaves blank added the same day (APS-Conecta/estadistica#286), and so was the sección of another year
  (APS-Conecta/estadistica#289)
- **Affects:** `lib/Catalog/`, `lib/Xlsx/XlsxReader.php`, `lib/Migration/Version000023Date20261231180000.php`

## Context

- The labels (ADR-0004) name one código and column at a time, for the metas. They lose the hoja's title, the order of its
  rows, the rows with no código, and what the form's own totals add.
- DEIS changes hojas, secciones, códigos and columns every year, and closes rows by shading them.
- A person who reads the REM reads it on the form of its year. What that form does not say stays blank.

## Decision

- **Reading a diccionario also keeps each hoja as the form draws it.** The form of a year is that year's own
  diccionario: the yearly zip's, or the held versión de formulario's. A year with none has no hojas, and no other year's
  are lent to it.
- **One JSON document per hoja,** in `estadistica_hoja` (año, serie, hoja), written in the transaction that writes the
  labels and forgotten with the year. `Catalog::hojas()` reads them. Its shape is the psalm type `Hoja` of
  `lib/Catalog/FormStructure.php`:

  ```
  {titulo, secciones: [{letra, titulo, fila, tablas: [{
      columnas: {<sheet column>: [heading by levels]},
      filas: [{fila, niveles: [text by levels], codigo | null, cerrada,
               celdas: {<number of «COLnn»>: <sheet column>},
               totales: {<sheet column>: [[código, number of «COLnn», times]]}}]
  }]}]}
  ```

  - A sección has one tabla per header. A title or a letter the form does not write is `''`.
  - A sección starts at a row whose text starts with «SECCIÓN», or holds «SECCIÓN <letter>:» after other text, which its
    title leaves out: «B. ATENCIÓN DE ESPECIALIDADES SECCION B.1: …», in P6 of 2017 to 2024. With no colon after the
    letter it is a mention, and starts none. The metas' labels know the first way alone.
  - `times` is 1 for a figure added and -1 for one subtracted. A código can come more than once in a total.
  - A fila with no código, not closed, with no celdas and no totales is a heading, a «Total» the form writes with no
    formula, or the «Total» of a table with códigos in which no column is left (every row shifted, or a hoja with no
    mark): its formulas are not kept. A código listed twice belongs to its first row; the second has none.
  - A código DEIS lists with no «COLnn» mark keeps its row, with no celdas, and names no row below.
  - Below a sección's last código, total or closed row, a text with a «*» is a note and is left out («Nota: (*)
    Información referencial…»). Any other heads what comes next, and is a row: P1 «NIVEL SECUNDARIO», P6 «B. ATENCION DE
    ESPECIALIDADES». Below the hoja's last sección, all text is left out.
- **A closed row is one with no código whose name sits on grey:** a solid fill with its three colours equal, except
  white, or one of the theme's two background colours (0 and 2) darkened. It keeps its place and names no row below.
  - Checked on the 27 hojas of A and the 11 of P of 2027: 23 and 11 rows, all on white darkened 25 % (#BFBFBF). No row
    with a código has its name on grey there, nor in A and P of 2023–2026.
  - Grey over the figures' cells alone closes a column of that row, not the row: P6 A.1 «Factores de riesgo y
    condicionantes de la salud mental» is a heading.
  - A grey of the old indexed palette does not count: B17 of 2017 heads a block with one.
- **A total keeps the códigos and columns its formula adds and subtracts,** followed through other totals and other hojas
  (`lib/Catalog/FormTotals.php`). It is kept as written: A09 A «TOTAL» adds rows 18 to 20 alone.
  - It keeps no terms, and is shown blank, when the formula is anything but cells added and subtracted, or when it
    reaches a figure the diccionario gives no código or column (D15 E «Saldo mes siguiente»). Part of a total is never
    given as the total.
- **Where a diccionario contradicts itself, the row stays and the column is left out.** Nothing is corrected by guess, and
  no other year's columns are lent. The rules hold for the metas' labels and for the structure (`HojaReader`):
  - «Col1», «Col 12» and «COL01» are the same mark (BS of 2018).
  - A number a row writes twice names neither of its two columns there (A25 of 2026, rows 12 to 17; A09 and A27 of 2023;
    BM18 and BM18A of 2017). A table with no código is not read this way: its marks name no figure (D15 E).
  - A row is shifted, and names no column, when its marks start under the table's headings and more than half of them run
    past the last one: 1,388 rows of B of 2021, 30 marks of 36. Fewer are columns with no heading, which keep their place
    with an empty one: one of 36 in the other 1,285 rows of that hoja, two of six in A08 of 2018. A table with no heading
    over its figures shifts nothing.
  - A hoja with no mark at all keeps its rows and has no columns: B of 2017 and 2019, B17 of 2018. Its rows that report
    are the ones with a código and a text.
  - What a formula or an error writes in a header is no heading.
  - A total that reaches a mark left out has no terms.
- **A row with a código is a prestación, whatever its text starts with.** «Sección de nervio…» in B of 2017 and 2019 has
  one, and none of the 4,762 rows that title a sección in the 55 diccionarios of 2017 to 2027 does.
- **A sección of another year is the one of the same hoja with most of the same códigos** (`RemForm::counterpart()`): with
  a tie, the one with the same letter, then the first of the form. The letter alone does not say it: P9 B of 2026 is P9 A
  of 2017 to 2024. When none shares a código, that year's form did not have it, and the page says so.
- **A figure with no column is said, not dropped in silence.** DEIS's file numbers a código's columns from 1. A row whose
  numbers skip one, or that has none, and a row with a figure past its last one, are marked (`sin_columna` in
  `GET rem/seccion`): the figure is in no cell, and its sección does not read as «sin informar».
- **The metas' labels do not change.** They are read as before, closed rows included, but for the columns left out
  above: in P3 of 2027, «Glaucoma» is still stored as «Asperger › Glaucoma» for the metas, and is «Glaucoma» in the
  structure.
- **ADR-0004's rule that a código takes its label from the nearest later year holds for the metas' labels only.**
- **The upgrade queues every stored diccionario to be read again,** as migration 19 did. A held versión de formulario is
  read again the first time it is asked for.

## Consequences

- The five diccionarios of 2027 take about 6 MB of documents, half of it hoja B's.
- Reading Serie BS of 2023, the slowest, takes 7 s instead of 5, in the job.
- Until the job has read a year again, `Catalog::hojas()` gives none for it; the metas do not wait.
