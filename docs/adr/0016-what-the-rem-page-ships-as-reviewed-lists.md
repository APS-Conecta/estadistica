# ADR-0016 — What the REM page ships as reviewed lists

- **Status:** accepted (2027-01-01, APS-Conecta/estadistica#295); the words of a question and the main
  rows added the same day (APS-Conecta/estadistica#296, APS-Conecta/estadistica#297), and the manual's texts
  (APS-Conecta/estadistica#298)
- **Affects:** `seeds/lectura-rem.json`, `seeds/palabras-rem.json`, `seeds/filas-principales-rem.json`,
  `seeds/manual-rem.json`, `tools/manual-rem.py`, `lib/Consult/`

## Context

- A person asks for what the centre did from January to October. The form does not say which of its figures may be added
  over months: a control of March and one of April are two, and a person under control in both is one.
- DEIS's manual says it, sección by sección, in words: «personas atendidas en el mes», «a la fecha de corte», «número de
  consultas realizadas». The words of a title do not decide: A07 G, «Actividades comité oncológico», counts patients.
- A wrong sum looks like a right one. A figure shown month by month is never wrong.
- A person who asks writes «embarazadas», and P1 says «Gestantes». No form says that both are the same people.
- A person who asks for «salud mental» wants the whole programme. Forty rows of P6 have those words, and no form says which
  one is its main row.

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

- **`seeds/palabras-rem.json` says which words of a question are the form's own in other words.** One entry a line:

  ```
  {"formulario": "gestantes", "palabras": ["embarazadas"], "fuente": "P1 B"}
  ```

  - `formulario` is what the form writes, `palabras` what a person may write in its place, and `fuente` the hoja and the
    sección of the form of 2027 where the form's word is.
  - Only two names of one thing go in. Two things the form tells apart are never joined, and no entry names a group the
    form does not have. «PAP» is not «tamizaje»: P12 of 2024 counts both, each in its own sección.
- **`seeds/filas-principales-rem.json` says which row is the main one of each programme,** in control (Serie P) and monthly.
  The owner approved its table in APS-Conecta/estadistica#284. One entry a line:

  ```
  {"preguntas": ["salud mental"], "hoja": "P6", "seccion": "A.1", "codigo": "P6221000", "niveles": ["Número de personas en control en el programa"]}
  ```

  - `preguntas` are the names of the programme, and `niveles` the row's whole text in the form of 2027, with its headings. A
    total with no código has its sección's `titulo` in the place of `codigo`. `junto` is a row that goes beside it, and its
    `edad` the age its sección is of.
  - The row is found in the form in use by its código and its text, or by its sección, that one's title and its text, never
    by its number. Where a later form has changed it, the question gives the list, not a guess.
  - A question opens it when it has the programme's words, asks for the same of «controles», «ingresos», «egresos» and
    «consultas» as the entry, and has no other word that the row, its headings, its sección and its columns have not.
    «Depresión en salud mental» has one, so it is looked for as any other question.
  - When the main row has no column of an age asked, the row that has every age asked opens in its place, with the main row
    beside it: `junto`, by its columns or its `edad`, or else the only row of the main row's sección whose text is that age
    (`Question::ofItsAges()`). With none, or two, the main row opens.
  - «PAP» opens P12 A1, the cervical screening in force, because that is where the form of 2027 counts it, and it is still no
    equivalent word of «tamizaje», because the form of 2024 tells the two apart.
- **A question is read by fixed rules** (`Question`), so the same one gives the same answer. Nothing guesses, and no
  question is stored or logged (docs/threat-model.md).
  - Words are compared with no case, accents, plural, gender or «-ión». Those that ask, join or say when, whose age or which
    sex are not looked for, nor is a number.
  - Nor are those that only say «by age» («grupo de edad», «rango etario», «tramo de edad»): they set no age and mark no
    column. «Grupo» alone is a word.
  - Words for people in general, «paciente», «usuario» and «cantidad» as «persona» and «número», alone find no row, and a
    question with them still names its programme.
  - Words that ask or say now, as «quiero saber», «dame» and «actual», are not looked for.
  - Nor is our own centre, «en nuestro centro» or «del cesfam», when nothing, a number or a word that is not looked for
    follows it. «Centro privativo de libertad» has a word of its own and stays.
  - Each word is looked for in a row's text (5), its headings (4), its sección's title (3), its hoja's (2) and its columns'
    (1), and counts once, where it is worth most. A row that says nothing the question does not ask has 8 more; a «no» the
    question has not says something else.
  - A row needs half the words, and two at least when the question has two; one only an earlier form had needs them all.
  - First is the row with most words, then those of the serie preferred, then those of the form in use, then the one worth
    most, and last the order of the forms. «En control», «bajo control» and «población» prefer Serie P; «controles»,
    «ingresos», «egresos» and «consultas», the monthly series.
  - The first row opens at once only when it has every word, none of them in its columns alone, and no row beside it by
    those rules has them all in its text and headings or is worth within 4 of it. In doubt there is a list, of ten.
  - A hoja, a sección or a código alone is that place, and a programme of the list its main row, before any other is looked
    for.
- **What a question sets of the page is read by fixed rules too, and said back on it** (`Setting`): ages, one of the two
  sexes, years, a month, «desde enero», and «compara» or «evolución».
  - «Entre 2019 y 2026» is every year of them; «desde 2019» has no end. Two years or more open «Comparar años». A year with
    no month opens «Desde enero» where the serie has months to add. «Este año» is not read.
  - Whether the centre has a figure of a year is seen in its dates. One with none is said, and the page opens at what there
    is.
  - An age is matched to the form's own columns by the days it goes from and up to (`ColumnGroups::marks()`): «menor de 5
    años» is «0 a 4 años». One the form has not is never approximated, split or added up, and the page says which it has.
  - «Mayores de 65 a 69 años» is one age, 65 to 69; «mayores de 65 años» is everyone over it.
  - An age that the row's own text or its sección says is not missing, in those words or in others of the same days:
    «Menos de 15 años» is «menores de 15 años».
  - Words the form has only in some of the row's columns («migrantes») mark them. An age, a sex and those words mark the
    columns that are all of them at once; where the form has none, it does not cross them, and the page gives the figures of
    each and no estimate.
- **A row only an earlier form had is found in the last form that had it** (`SearchIndex`): the one no later form has with
  the same text, as `Comparison` says it (ADR-0015).
- **`seeds/manual-rem.json` has what DEIS's manuals of 2026 and 2027 say of each sección,** which the page shows behind
  «Qué dice el manual». `tools/manual-rem.py` writes it from the four PDFs, and nobody edits it by hand. One entry a line:

  ```
  "A.1": {"titulo": "Población en control en APS al corte", "pagina": 114, "texto": ["Definiciones operacionales:", "En esta…"]}
  ```

  - `documentos` names each PDF by its address and its checksum. The PDFs are not in the repository, and the script neither
    downloads one nor opens one with another checksum.
  - `texto` is DEIS's, word for word, in its paragraphs: only the lines and the spaces of the page's layout are mended. It is
    the sección's «Definiciones operacionales», what DEIS asks to register; where there are none, its «Definiciones
    conceptuales», and else what is under its title. Consistency rules are not in it.
  - `titulo` is the sección's in the manual, and `pagina` the number printed on the page where the text starts. In
    `lectura-rem.json` it is the page that settles the sum, which may be another of the same sección.
  - A text is whole but for a table, which cannot be read as prose: it stops before one, at the end of a sentence, and `sigue`
    is the page where the manual goes on. A few end with no full stop, because DEIS wrote none.
  - A sección is matched by its hoja and its letter. Where the manual has the wrong letter over the right title, the script's
    `SLIPS` says so: B17 S of 2026 is headed «Sección O».
  - A sección the manual does not describe has no entry, and the page no button. Two secciones are never joined, nor a
    text given for the ones a heading covers.
- **A text is of the form of its own year.** The letters change between years, so no year shows another's. Only a form newer
  than the last manual shows that one's, for a sección with the same letter and the same title, and the page says of which
  year it is (`Manual`). A form older than 2026 has none.
- **What a question is looked for in is made once for the forms the app holds** and kept in the server's cache
  (`RemSearch`), since eleven years of forms are some 200 MB. It is made again when a form or the app changes.

## Who reviewed it

- The list was read from the manuals of DEIS, versions 1.2 (A, BS, BM and D) and 1.1 (P) of 2026 and 1.0 of both of 2027,
  by the AI agent that built it, one sección after the other, and checked in the review of its pull request. Nobody of a
  centre's statistics has read it yet: one who finds a wrong entry changes its line.
- `AddedMonthsTest` walks the ten forms. It fails when a sección is missing, a código or a column does not exist, a page is
  not one of the manual, or the two years read the same cell in two ways.
- `QuestionTest` walks the words: it fails when the form of 2027 does not have an entry's word where `fuente` says, or a
  word is in two entries. It walks the main rows: it fails when the form of 2027 has not one, once, with the text of the
  list, or when no trial question opens it. It also asks each question of `tests/fixtures/preguntas-rem.json`, whose answers were read in
  the forms of 2027.

- `ManualTest` walks the ten forms beside the texts. It fails when a text is of no sección of its form or shares no word with
  its title, a page is not one of the manual, a sección gains or loses its text, or one that is not in its list ends with no
  full stop.

## A new form

1. Until someone reads its manual, its rows follow the list of the newest year in it, and its new ones are `nueva`.
2. Add the year to `documentos` and `formularios`, with an entry for each sección, from that year's manual.
3. Add its five diccionarios to `tests/fixtures/diccionarios` and the year to the test, which names what is missing.
4. The words need nothing: a question reads the newest form of each serie as soon as the app has it.
5. A main row whose código, title or text has changed gives the list until its line is changed.
6. Until the manual's texts have the year, a sección with the letter and the title it had shows the last ones, with their
   year. To add it, put its PDFs in `DOCUMENTS` of `tools/manual-rem.py`, with their address and checksum, run the script over
   a folder that has every PDF of the list, and read what it prints: the secciones with no text, the pages that are not the
   ones of `lectura-rem.json`, and the texts that stop before a table or end with no full stop. Those go in `ManualTest`.

## Consequences

- A sección of an old year whose rows have changed since offers the sum for the rows that are the same, and says of the
  others that nobody has reviewed them.
- Reading a sección of 2017 walks every form up to 2026: a second for A06 A.1. The page of a total does so for each of its
  years: a second and a half. Each form is read once and stays in memory until the answer, some 20 MB each of Serie A.
- The first question after a form changes waits for all of them to be read: some four seconds with eleven years, and less
  than one with the forms of one. Without a cache in the server, every question does.
