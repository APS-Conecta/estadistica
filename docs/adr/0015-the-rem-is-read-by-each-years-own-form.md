# ADR-0015 — The REM is read by each year's own form

- **Status:** accepted (2026-12-31, APS-Conecta/estadistica#285); amends ADR-0004; what a faulty diccionario
  leaves blank added the same day (APS-Conecta/estadistica#286), and so was the sección of another year
  (APS-Conecta/estadistica#289); when a row and a column are the same in two years added 2027-01-01
  (APS-Conecta/estadistica#291), and the same day the years a person chooses to compare (APS-Conecta/estadistica#292)
  and what each column of a row is (APS-Conecta/estadistica#293), and the ages another year's form had
  (APS-Conecta/estadistica#294)
- **Affects:** `lib/Catalog/`, `lib/Consult/`, `lib/Xlsx/XlsxReader.php`, `lib/Migration/Version000023Date20261231180000.php`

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
- **A figure is set beside another year's only where its row and its column are the same.** `Comparison::follow()` decides
  it for any row and column of a serie, and nothing else does. It is not the metas' «comparable» (ADR-0009), which reads
  the labels of a ruta and folds plurals: that one stays as it is.
  - The form in use is the one of the year shown. The years are followed one by one from it, back and forward, and stop at
    the first that fails: each is set beside the form in use, and the text of its row also beside the year before in that
    walk. A year with no form, or whose file names no column (B of 2017 and 2019), stops it too: a year is never skipped.
  - **A row** is the same with the same código, in whatever sección and hoja, and the same text, with the headings above it.
    Two texts are the same when they are equal, or one is the ending of the other in whole words, once case, accents and
    punctuation are folded. «<», «≥» and the other signs of arithmetic are not punctuation.
  - Below the headings both texts start with, one may leave out the next ones. «Depresión leve» is under «Factores de
    riesgo… › Trastornos del humor» in every form of P6 but 2025's, where it is under «Factores de riesgo…» alone: no
    ending of the other, and the same row.
  - **A total with no código** is the one of the sección `RemForm::counterpart()` gives with the same text. Its formula may
    add other rows each year: each date has its own form's.
  - **A column** is the same with its whole heading, in the table of the row. When none has it, without the first level, if
    no other column of the sección has the rest in either year: «Rango etario › 15 a 19 años» was «Grupo de edad (en años) ›
    15 a 19 años».
  - What could be two is none: two totals of a sección with one text (P2 A «Indicador Talla/Edad › Total»), or two columns
    of a table with one heading (A09 F.1 «Implantes dentales»). A código listed twice is its first row's, above.
  - DEIS's spelling is not corrected: «D.I.U. T de Cobre» of 2017 is not «con Cobre» of 2018.
  - `GET rem/evolucion` gives a column over every date of the serie, blank where it does not compare, and for each row the
    first year that fails on each side, why, and that year's text when it is another.
  - `GET rem/comparacion` gives a column in the years a person chooses, at one month of each. The form in use is the newest
    of them, so a year between two chosen ones counts, chosen or not. It says what each year of a row is: its figure,
    `sin_informar`, `no_comparable`, `cerrada` in the form in use, `ilegible` (that year's file does not let the app know
    the figure), or `sin_celda` (that year's file has no column there for the row). Every figure is of one snapshot.
  - `GET rem/fila` gives one row in each of its columns over every date of the serie, with the same words. A row is named
    by its código, in the year shown; a total, which has none, by its number in the form of a year, and it is then the
    row that compares with that one.
  - `GET rem/fila` also says in `otras_edades` which years' forms have the same row with an age this one does not have, by
    the days it goes from and up to and not by its text: «55 y más años» in P1 A, of 2018 to 2020, but not «Adolescentes
    10 a 14 años» in P9 A, which is «10 a 14 años» in 2026. An age this form does not have is never added to it. It goes
    up to the first year where none of the row's columns compares.
- **What a column of a row is comes from its heading alone,** by fixed rules (`ColumnGroups`), and the page draws it so. A
  column no rule knows is one of the rest, and a group has the form's own heading or none.
  - **An age** is a heading, at any level, that says a range of days, months or years and nothing else, but «De» or
    «Niños/as» before it: «15 a 19 años», «80 y más», «Menor de 1 año». «Madre de hijo menor de 5 años» is not one. A
    number without its unit is one only under a heading that says «edad» or «etario», or after an age; so «Peso al nacer ›
    500 a 999» is not.
  - **A sex** is a last level that says «Hombres» or «Mujeres». Under «Migrantes» or «Trans» it is of some of the people
    the row counts, and is one of the rest.
  - **The ages of one heading are drawn together only when they are parts of one whole.** Each is read as the days it goes
    from and up to (a month, 30; a year, 12 months). If two overlap, as «55 a 60» and «60 a 64», none is drawn and all are
    of the rest. A column under another heading that overlaps one before it is counted there already («60 años», beside «60
    a 64 años»): it alone is of the rest. So is an age with a text more, «(incluido en el grupo de 10-14 años)».
  - With hombres and mujeres in every age it is a pyramid, and with neither, bars. With one sex missing in some age, it is
    neither.
  - **A total** is the first column, unless it is an age's, with the others of that total and the same one by sex. A group
    of ages has one when a «Total» or «Ambos sexos» is under the same headings, those that only say «edad» or «sexo»
    aside. «% del total» is of it, or of the same sex's, at that date. Without one, none is offered.
- **A figure with no column is said, not dropped in silence.** DEIS's file numbers a código's columns from 1. A row whose
  numbers skip one, or that has none, and a row with a figure past its last one, are marked (`sin_columna` in
  `GET rem/seccion`): the figure is in no cell, and its sección does not read as «sin informar».
- **The metas' labels do not change.** They are read as before, closed rows included, but for the columns left out
  above: in P3 of 2027, «Glaucoma» is still stored as «Asperger › Glaucoma» for the metas, and is «Glaucoma» in the
  structure.
- **ADR-0004's rule that a código takes its label from the nearest later year holds for the metas' labels only.**
- **The upgrade queues every stored diccionario to be read again,** as migration 19 did. A held versión de formulario is
  read again at the next daily look, or the first time it is asked for.

## Consequences

- The five diccionarios of 2027 take about 6 MB of documents, half of it hoja B's.
- Reading Serie BS of 2023, the slowest, takes 7 s instead of 5, in the job.
- Until the job has read a year again, `Catalog::hojas()` gives none for it; the metas do not wait.
