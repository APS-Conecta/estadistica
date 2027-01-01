# ADR-0012 — A form version is a checked pair, kept as published

- **Status:** accepted (2026-12-22)
- **Affects:** `lib/Form/FormVersions.php`, `lib/Form/FormCheck.php`, `lib/Form/HandLoad.php`, `lib/Catalog/Catalog.php`,
  `lib/BackgroundJob/RemJob.php`, `lib/Controller/AdminController.php`

## Context

- The REM is filled in DEIS's own blank form, one per serie, and DEIS publishes new versions of it during the year
  (APS-Conecta/estadistica#187).
- Each version has its DICCIONARIO CODIGOS, which says where each código and column sits. For 2027 it is a file beside
  the form with the same name, «DICCIONARIO CODIGOS <name>.xlsm», which DEIS's page does not link (measured
  2026-12-22). Earlier years' diccionarios travel in the yearly zip.
- DEIS's REM page, `https://deis.minsal.cl/sistemas/`, links the blank forms on `repositoriodeis.minsal.cl`, named
  `SA`, `SBM`, `SBS`, `SD` or `SP`, year and version (`SA_27_V1.0`).
- A diccionario is the form with the código inserted as column A. In 2027 the two agree on every label but two of
  Serie BM, where the form adds «o VPH».

## Decision

- **A form version** is a serie, a year and DEIS's version: the blank form and its diccionario, kept in the app's data
  as DEIS published them, with a SHA256SUMS. A version is added, never replaced.
- **A pair comes into use only when it agrees** (`FormVersions::add`): both NOMBRE sheets say the name they were
  published under, and on every row the diccionario points to, each label of the form, one column to the left, holds
  the diccionario's words in order. A label the form lacks, or one the diccionario lacks, refuses the pair.
- **The job looks once a day** (`FormCheck::check`), with the DEIS check of ADR-0005. It asks for nothing it holds. A
  pair it refused is downloaded again only when one of its files' ETags changes or the app has been updated since.
- **Only `repositoriodeis.minsal.cl` is asked for files**, whatever the page links.
- **The admin section says** the version in use per serie, and why a newer one is not in use.
- **`'has_internet_connection' => false`** makes no call.
- **A pair is also loaded by hand** (`HandLoad::load`), from the caller's own Files: the form keeps DEIS's file name,
  which is the version it is checked and kept under by the same `FormVersions::add`. «Formularios del DEIS» serves it.
- **A held version is read at once** (`Catalog::readHeldVersions`), at the end of each daily look and of a load by hand:
  the search of «Consultar el REM» has its rows before anyone opens its year. One that cannot be read is logged, and
  stops no other.

## Consequences

- A diccionario that drops or changes a word of a label is refused until a release reads it.
- A version of a year whose diccionario is not published beside the form costs one HEAD a day.
- The held files are never removed. A year's five pairs weigh ≈ 7 MB.
