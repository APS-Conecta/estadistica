# ADR-0015 — The REM is read by each year's own form

- **Status:** accepted (2026-12-31, APS-Conecta/estadistica#285); amends ADR-0004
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
  - A fila with no código, not closed, with no celdas and no totales is a heading, or a «Total» the form writes with no
    formula. A código listed twice belongs to its first row; the second has none.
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
- **The metas' labels do not change.** They are read as before, closed rows included: in P3 of 2027, «Glaucoma» is still
  stored as «Asperger › Glaucoma» for the metas, and is «Glaucoma» in the structure.
- **ADR-0004's rule that a código takes its label from the nearest later year holds for the metas' labels only.**
- **The upgrade queues every stored diccionario to be read again,** as migration 19 did. A held versión de formulario is
  read again the first time it is asked for.

## Consequences

- The five diccionarios of 2027 take about 6 MB of documents, half of it hoja B's.
- Reading Serie BS of 2023, the slowest, takes 7 s instead of 5, in the job.
- Until the job has read a year again, `Catalog::hojas()` gives none for it; the metas do not wait.
