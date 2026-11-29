# ADR-0011 — An Archivo de la unidad is a long table of cifras, behind a whole-file guard

- **Status:** accepted (2026-11-28, owner grill, spec #135)
- **Affects:** `lib/Archivo/ArchivoReader.php`, `lib/Archivo/IdentifierGuard.php`, `lib/Xlsx/XlsxReader.php`, `lib/Service/Archivos.php`, `lib/Listener/ArchivoListener.php`, `lib/BackgroundJob/ArchivoJob.php`, `lib/BackgroundJob/RemJob.php`, `lib/Service/Sources.php`, the admin
  section, the tables `estadistica_archivo` and `estadistica_archivo_cifra`

## Context

- A CESFAM's units keep their own monthly figures in spreadsheets: a program's controls, a sector's activities, a
  waiting list's counts. Estadística could ask only what DEIS, FONASA and the establishment's planilla publish.
- A unit's file has no fixed layout, unlike the REM form (ADR-0010). The app has to learn its columns from the file
  itself, and a file kept by hand can hold a person's data.
- A refusal that keeps part of a file would leave a fuente that answers differently from the file the unit sees.

## Decision

**The shape** (`ArchivoReader::read`, which `ArchivoReader::csv` and `ArchivoReader::xlsx` feed):

- A file is a CSV, or one sheet of an XLSX: the sheet the admin picks, its first when none is named
  (`Archivos::register`). A sheet the workbook lacks refuses the file, naming the sheet (`ArchivoReader::xlsx`).
- Row 1 is the header. Exactly one column is headed «mes», «periodo» or «fecha», compared without accents or case.
  Its cell is a month as `AAAA-MM`, a date as `DD-MM-AAAA` (or with `/`), or an Excel date (a number of days, five
  whole digits and any fraction after a point, the time of day), of a year from 1900 to 2099. A date counts in its month.
- Every other column is typed by its cells. A column with only numbers and blanks is a number column, and is
  summed. Any other column is a dimension.
- The rule for text in a number column: a column with text in some cells and numbers in more than half of its
  written cells is refused, naming its first text cell's row. A column with as many text cells as number cells, or
  more, is a dimension.
- A number is read with Chilean separators first (`1.234,5`, `1.234`, `12,5`), then plain (`1234.5`). A blank
  cell is sin informar and stores nothing.
- A CSV's delimiter is read off its header, and a cell that is not UTF-8 is read as Windows-1252 (aps-common's
  `Csv`).
- An XLSX sheet is read by its saved cell values (`XlsxReader`): a formula cell is the value Excel saved, a date is
  its day count, and a saved number's point is a decimal point (`1.234` is one point two three four); a shared or
  inline string cell is read as the same CSV cell (`ArchivoReader::xlsx`). No macro or formula runs. A row's number is its row in the sheet, and the cells a sheet leaves out are blank.
- The whole file is refused, with a Spanish reason naming the column and the row, when it has no month column or
  two, a row with no readable month, text in a number column, a number of more than 14 integer digits in a number
  column, a column with no name or a name another column has, or a row of another width than the header; when a
  number column's name is over 255 characters (`ArchivoReader::read`); and when it is over 50 MB
  (`Archivos::file`, before `Archivos::register` reads it or `Archivos::sheets` lists its sheets), 1,000,000 rows or
  50 columns.

**The guard** (`IdentifierGuard`): every reader must hand it the header, each row of its first pass, then the
dimensions, before it stores anything (`ArchivoReader::read` does). It refuses the whole file, naming the column, when:

- a header is a person field: RUT, nombre, apellido, ficha, fecha de nacimiento, dirección, teléfono or correo,
  compared without accents or case;
- any cell is a valid RUT: 7 or 8 digits, with or without the thousands' dots and the dash, and a check digit that
  modulo 11 verifies (`K` or `k` for 10), naming its row too;
- a dimension is distinct on every row of a file of at least 10 rows.

A refusal never quotes the cell. A file holding a person's data is refused, never masked. Small counts are allowed.

**The storage** (`Archivos::register`):

- The fuente is `archivo-<id>`, where the id is the file's Nextcloud file id: a file moved or renamed keeps its
  fuente, and one file is one fuente. The file is read in the Files of whoever registers it, and an XLSX's sheet
  is kept with it (`estadistica_archivo.hoja`).
- Its cifras are a long table: one row per written number, with its año and mes, its row's dimension values as a
  JSON object, its column and its value, indexed by fuente and mes. The file is read twice, row by row: once to
  check every row and type the columns, then to store the cifras, all in one transaction. A refused file stores
  nothing.
- GET fuentes lists it with `tipo: "archivo"`, origen «archivo de la unidad, guardado el DD-MM-AAAA» (the day its
  read version was saved), fecha de corte its last month with a figure, the reason its last read was refused and
  when (`rechazado_el`), and its columns (`Sources::archivo`). Removing it deletes its cifras; the file stays in Files.
  Its confirmation first names the preguntas whose consulta asks it (`Archivos::preguntas`); each stays, and its card
  says «La fuente ya no existe.» in a warning note, asking nothing, when GET fuentes no longer lists the fuente
  (`QuestionCard`); a consulta over it answers that sentence too (`QueryExecutor::archivo`).

**The re-read** (`Archivos::reread`): the file is read again, by its file id in the Files of whoever registered it,
and a good read replaces the fuente's cifras in one transaction, as registering does. A save through Nextcloud's
Files queues one read job for the file (`ArchivoListener`, `ArchivoJob`); a job already queued for it absorbs later
saves, so a burst of saves gives one read of the latest version. The hourly job (`RemJob`, through
`Archivos::catchUp`) reads again every registered file whose etag is not that of the version last read
(`estadistica_archivo.etag`), for a change that reached Files without the event. «Leer ahora» in the admin section
reads it at once (`POST /admin/archivos/{id}/leer`). A version refused by the shape, the limits or the guard leaves
the last good read in place and records the reason and the time; a file that is deleted or can no longer be reached
does the same, with the reason «El archivo ya no está.».

**The consulta** (docs/adr/0006): a consulta over `archivo-<id>` sums the cifras of the number columns it names, kept
to the dimension values it names, by `anio`, `mes` or the file's dimensions (`QueryCompiler::archivo`). It answers
one series, the local one, and refuses `comparar` and `promedio_establecimiento` (`QuerySpec::from`). A meta's ruta
must name a REM fuente (`GoalSeed::parse`), so an Archivo de la unidad never feeds a meta.

## Consequences

- A unit keeps one table per file, with its header in row 1. Several tables in one file, or a header lower down,
  are refused, not guessed at.
- A column of codes written as numbers («Sector 1» as `1`) is a number column, and is summed. A unit that wants it
  as a dimension writes it as text.
- A file's figures are only as current as its last read.
- A figure of 8 or 9 digits whose last digit is the RUT check digit of the others is read as a RUT, and refuses the
  file: the guard can't tell it from one written without dots and dash.
