# Threat model

*What an attacker would want from this repository, and where they would try. Read before any security
work.*

## Data this repository holds

- **Aggregate published figures:** REM series, the establishment directory, code dictionaries,
  population (PIV) and yearly Metas Sanitarias goals. Tables: `estadistica_rem`,
  `estadistica_establishment`, `estadistica_code`, `estadistica_hoja`, `estadistica_dictionary`, `estadistica_piv`,
  `estadistica_goal`, `estadistica_commitment`, `estadistica_ingest` (`lib/Migration/`). `estadistica_rem`
  holds the configured establishment's rows alone (ADR-0014).
- **The establishment's planillas:** what reading each file in the planilla folders found, and a read
  planilla's aggregate figures, kept apart from DEIS's (`estadistica_planilla`, `estadistica_planilla_rem`;
  `lib/Service/Planillas.php`, ADR-0010). The workbooks stay in Nextcloud Files; the app keeps no copy. `estadistica_planilla_save` holds the account that last saved a file, until that version's verdict, a newer save, or the hourly reading that finds the file gone.
- **DEIS's blank forms and diccionarios,** as published, in the app's data (`lib/Form/FormVersions.php`, ADR-0012).
- **The stored Resumen:** the configured establishment's Resumen document (`estadistica_resumen`;
  `lib/Goals/ResumenStore.php`).
- **No patient data.** The README says (in Spanish) that the app stores only aggregate counts that DEIS
  and FONASA publish, or that the establishment writes in its planilla REM, and
  touches no patient data (`## Qué hace`), and `CONTEXT.md` says "no patient data enters this context".

## What an attacker wants

1. **Patient data elsewhere in the same Nextcloud.** The path is acting in a staff session: XSS
   through published labels, or a forged request.
2. **Tampering with the figures** a CESFAM reports and plans against: REM data, PIV population, goals,
   the establishment's planillas. These are integrity attacks on management decisions.
3. **Database access through a metas file**: injection via the ruta of a seed an admin or a delegate loads.
4. **SSRF** through the DEIS download; **XXE and zip bombs** through the XLSX parser; **formula injection**
   through the PIV CSV; **macro execution** through a staff-supplied `.xlsm` planilla.

## Entry points

| Entry point | Who can call it | Guard |
|---|---|---|
| `GET /` (`PageController`) | logged-in users | `#[NoAdminRequired]`, `#[NoCSRFRequired]` (GET) |
| OCS `GET /api/v1/indicadores`, `/resumen` (`ApiController`) | logged-in users | `#[NoAdminRequired]`, `#[UserRateLimit]` |
| OCS `GET /api/v1/planillas` (`ApiController`) | logged-in users | `#[NoAdminRequired]`, `#[UserRateLimit]`. Every account gets each planilla's state, refusal reason, file name, folder path and version, the chosen folder's included, and those of every read planilla of a repeated month, whether the centre reports each serie, and no figure; a file's link and whether it may edit come from the asker's own Files (`Planillas::year`) |
| OCS `GET /api/v1/rem/hojas`, `/rem/seccion`, `/rem/evolucion`, `/rem/comparacion`, `/rem/fila`, `/rem/manual`, `/rem/excel` (`RemController`), «Consultar el REM» | logged-in users | `#[NoAdminRequired]`, `#[UserRateLimit]`. Every account reads any figure of this establishment's local series, aggregated counts alone; no parameter names an establishment. The years, serie, hoja, sección, fila and column asked are looked up in the stored forms and refused (422) when they do not have them, what `rem/fila` is asked to mark is an age, a sex or column numbers compared with the form's and refused (422) when it is anything else, and so is a year asked to compare with no figure of the establishment that month, so their number has the years with one as its limit; no asked text reaches the SQL's own text, and only the form's own códigos are asked (ADR-0006). Every account is told which months a planilla covers and the day each was saved. `rem/seccion` alone gives a link to one: of the file whose figures it gives, when the asker's own Files hold it (`Planillas::linkForMe`), else null. No answer has a file's name, its folder or its owner. `rem/manual` gives no figure: a text of DEIS's manual that ships with the app (ADR-0016), as plain text, which the page never writes as HTML. `rem/excel` gives the figures of the routes above as a workbook (`RemWorkbook`): what is asked is looked up as theirs is, and its lists of years and columns are read as numbers alone. Its cells are figures and texts, the form's and the app's own, and none is a formula (`RemWorkbookTest`), so a text that starts with «=» runs nothing in Excel. It is written to Nextcloud's temporary folder, and deleted before the answer leaves; its name has the hoja, the sección, the row's number and the dates, in plain letters |
| OCS `POST /api/v1/rem/buscar` (`RemController`), the search of «Consultar el REM» | logged-in users | `#[NoAdminRequired]`, `#[UserRateLimit]`, CSRF token. It answers what the routes above do, and it writes nothing. **The question is not kept:** staff may write a person's name in it. It goes in the body of the POST, so it is not in the page's address, the browser's history or the web server's log; only the ages, the sex, the years and the month read in it, and column numbers, go in the address of the row it opens; the app neither stores it, logs it nor gives it back, and keeps only the forms' own texts in the server's cache. The parameters of `RemController::buscar`, `RemSearch::answer`, `Question` and `Setting` that carry it are `#[SensitiveParameter]`, so an exception raised while the forms, the cache or the figures are read has no question in its trace (`RemSearchTest`). The smoke asks one and looks for it in the database and in both logs. At most 200 characters (422), and its words are compared as text: none reaches SQL or a pattern |
| OCS `POST /api/v1/planillas` (`ApiController`), «Crear» | logged-in users | `#[NoAdminRequired]`, `#[UserRateLimit]`, CSRF token. It takes a year, a serie and a month alone, so the path is the app's own. Refused (403) unless the asker's own Files give them create and update on the team folder «REM», without one on the chosen folder (`Planillas::destination`), and writes as that person, so a subfolder's permissions still apply. Refused (422) for a serie the centre does not report, a month not begun, Serie P outside June and December, or a year with no form held. It copies the held blank form unchanged and never writes over a file there; one «Crear» runs at a time (a PostgreSQL advisory lock) |
| Admin: `PUT /admin/window`, `POST /admin/drop`, `GET /admin/ingests`, `GET /admin/planillas`, `PUT /admin/planillas`, `PUT /admin/planillas/groups`, `PUT /admin/planillas/series`, `PUT /admin/piv`, `GET /admin/goals`, `PUT /admin/goals`, `GET /admin/forms`, `POST /admin/forms` (`AdminController`) | **admins, and users delegated the Estadística admin setting** | `#[AuthorizedAdminSetting(settings: AdminSettings::class)]` on each action (`lib/Controller/AdminController.php:75,96,112,126,136,146,155,166,179,196,205,217`; ADR-0003) |
| Background job `RemJob` (`appinfo/info.xml:38`) | the server, on schedule | fetches DEIS at run time (ADR-0005, `lib/Rem/DeisRepository.php`), its REM page `https://deis.minsal.cl/sistemas/` and the forms it links included (ADR-0012, `lib/Form/FormCheck.php`: files are asked of `repositoriodeis.minsal.cl` alone, at most 64 MB each, then XlsxReader's guards); reads the team folder «REM» as no person and the chosen planilla folder as the person who chose it (`Planillas::scan`) |
| XLSX parser `lib/Xlsx/XlsxReader.php` (ZipArchive, then `XMLReader` and `DOMDocument`) | DEIS downloads (REM zips, the register, blank forms and diccionarios); zips an admin drops; planillas staff save in the folder | `LIBXML_NONET` and no `LIBXML_NOENT` (`XlsxReader.php:460,470`); a 256 MiB inflate cap summed from the sizes the zip declares about itself (`:39`, `:70-78`), and a workbook with a part that inflates past its declared size is refused (`holdToSize`, `:106`); a diccionario's formulas are read as text, and following its totals stops after 1,000,000 cells and terms (`lib/Catalog/FormTotals.php`) |
| PIV reader `lib/Piv/PivReader.php` | a CSV an admin drops | a locked eleven-column header; a file that adds a RUT or a name is refused whole, because that would be patient data (`PivReader.php:22`). Risks left: formula prefixes, encoding |
| Dropped files: the path given to `POST /admin/drop` (`lib/Service/DroppedFiles.php`) | admins and delegates | resolved only inside the caller's own Nextcloud files; `Folder::get()` normalises `..` away (`DroppedFiles.php:237`) |
| A form loaded by hand: the two paths given to `POST /admin/forms` (`lib/Form/HandLoad.php`) | admins and delegates | each resolves only inside the caller's own Files and must be a file of at most 64 MB, then XlsxReader's guards and `FormVersions::add`'s checks, as a downloaded pair's (ADR-0012); a refused pair stores nothing and a held version is never replaced |
| The planilla folder: the path given to `PUT /admin/planillas` (`lib/Service/Planillas.php`) | admins and delegates choose it; **anyone who can write in it** supplies the workbooks | the path resolves only inside the chooser's own Files and must be a folder; the job reads it, at any depth, as the chooser, so it reaches nothing they cannot. Each file: at most 64 MB, then XlsxReader's guards; read by `lib/Rem/PlanillaReader.php`, which refuses it whole unless its NOMBRE sheet carries the configured establishment and a version whose diccionario this install holds (kept beside its form, or the yearly zip's when it is that same version), or when its formulas make the reader look at more than 10,000,000 rows and cells, and keeps only numeric cell values |
| The team folder «REM» at the root of the team folders (`lib/Service/TeamFolder.php`, ADR-0013) | the suite's Provisionador creates it and grants its first groups. The jefaturas, «Encargado/a de Estadística (REM)» and the administrators always write in it (`TeamFolder::ALWAYS`), and admins and delegates choose which other groups do (`PUT /admin/planillas/groups`); **anyone who can write in it** supplies the workbooks | the job mounts it outside every user's Files and reads it at any depth as no person, so a team folder's advanced permissions do not narrow what is read; it is found by its mount point alone, which only an administrator of team folders can create. A choice grants no share and removes no group (`TeamFolder::choose`). Each file: the same limits and refusals as the chosen planilla folder's |
| The notification of a refused planilla (`lib/Notification/Notifier.php`), queued read by a save (`lib/Listener/PlanillaListener.php`, `PlanillaJob`) | **anyone who can write a file of a planilla folder** | it goes to the person in session at the save alone, with the file name and the refusal sentence, no figure; its link is given only while that person can open the file (`Planillas::reach`) |

## Trust boundaries

- **DEIS/FONASA/MINSAL files are untrusted** until parsed: XLSX is a zip of XML; PIV is a CSV an admin
  or a delegate drops.
- **Staff-supplied workbooks are untrusted.** A planilla is DEIS's macro-enabled form, saved by whoever can
  write in the folder. Macros never run: only the workbook's XML parts are read, `xl/vbaProject.bin` is
  never opened, and a formula counts as the value last saved with it: its text is read only to find which
  cells a total showing 0 adds up, and it is never evaluated. Its file name and refusal reason reach every account and the admin
  section as text, which Vue escapes.
- **A metas file is untrusted** until judged: its rutas name the códigos, columns and months the database is asked.
  Each is checked and reaches SQL as a bound value or a column of `col01`…`col50` (ADR-0006).
- **Published labels are untrusted on output.** `src/` has no `v-html`, and Vue text binding escapes them.
- **The platform (Nextcloud)** owns authentication, sessions and CSRF tokens; PostgreSQL only (ADR-0002).

## Accepted risks

- **Whoever can write in the team folder «REM» or the chosen planilla folder sets the establishment's local
  series** for the months their planillas cover (ADR-0010, ADR-0013). A planilla's figures, its cached formula values included, are taken as saved,
  like the report the establishment sends its Servicio de Salud. Who may write there is the team folder's
  groups and the chosen folder's sharing, which the establishment controls; the admin section lists every file and its
  state.
