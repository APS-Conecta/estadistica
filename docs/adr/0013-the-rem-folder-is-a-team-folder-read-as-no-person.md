# ADR-0013 — The REM folder is a team folder, read as no person

- **Status:** accepted (2026-12-22)
- **Affects:** `lib/Service/TeamFolder.php`, `lib/Service/Planillas.php`, `lib/BackgroundJob/RemJob.php`

## Context

- The folder an administrator chooses lives in that person's Files: it depends on their account.
- The suite keeps shared work in team folders, which belong to no person (APS-Conecta/estadistica#187).

## Decision

- **The REM folder is the team folder «REM»**, at the root of the team folders. The suite's Provisionador creates it
  and grants it: all staff read it; the jefaturas (`cat-jefaturas`), «Encargado/a de Estadística (REM)»
  (`role-estadistica-rem`) and the administrators (`admin`) read, create, change and delete, and do not share. The app
  creates no team folder.
- **The app keeps the folder's groups from then on** (`TeamFolder::choose`, saved in «Configuración» → «Planillas y
  permisos»): those three and each group chosen to fill the planillas get that same grant; `all-staff` gets
  read. A group taken out, and one added by hand that writes or shares and is not chosen, is left reading. No grant is
  removed.
- **The folder's groups are the only record of who fills**; the app stores no copy of the choice.
- **Inside it, `<año>/Serie <serie>`** holds a planilla of that year and serie (`Planillas::serieFolder`).
- **The app reads the whole tree, as no person:** it mounts the folder through the Team folders app's own classes,
  outside every user's Files (`TeamFolder::find`).
- **The folder an administrator chose before keeps being read**, at any depth, as the person who chose it. Without
  the team folder, «Planillas y permisos» offers that choice.

## Consequences

- Disabling whoever chose a folder leaves the team folder read.
- A team folder's advanced permissions do not narrow what the app reads: every file in it can count.
- The Team folders app has no public interface in Nextcloud 34, so a release of it can break the reading; the
  integration suite drives it.
- Without that app, or without the folder, only the chosen folder is read.
