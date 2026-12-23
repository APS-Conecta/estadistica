# ADR-0013 — The REM folder is a team folder, read as no person

- **Status:** accepted (2026-12-22)
- **Affects:** `lib/Service/TeamFolder.php`, `lib/Service/Planillas.php`, `lib/BackgroundJob/RemJob.php`

## Context

- The folder an administrator chooses lives in that person's Files: it depends on their account.
- The suite keeps shared work in team folders, which belong to no person (APS-Conecta/estadistica#187).

## Decision

- **The REM folder is the team folder «REM»**, at the root of the team folders. The suite's Provisionador creates it
  and grants it: all staff read it; `role-jefe-some` and the groups chosen to fill the planillas read, create, change
  and delete, and do not share. The app creates no team folder.
- **Inside it, `<año>/Serie <serie>`** holds a planilla of that year and serie (`Planillas::serieFolder`).
- **The app reads the whole tree, as no person:** it mounts the folder through the Team folders app's own classes,
  outside every user's Files (`TeamFolder::find`).
- **The folder an administrator chose before keeps being read**, at any depth, as the person who chose it.

## Consequences

- Disabling whoever chose a folder leaves the team folder read.
- A team folder's advanced permissions do not narrow what the app reads: every file in it can count.
- The Team folders app has no public interface in Nextcloud 34, so a release of it can break the reading; the
  integration suite drives it.
- Without that app, or without the folder, only the chosen folder is read.
