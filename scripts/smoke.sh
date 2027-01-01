#!/usr/bin/env bash
#
# Proves the wiring no unit test can see, against the throwaway instance
# (compose.dev.yaml — `make instance-up` first). farmacia's smoke doctrine:
#
#   - the app page and the admin section answer 200 with the establishment
#     UNSET (the dev instance never sets it — only gestion's phase 16 does),
#     and the admin section carries the Spanish no-establishment notice (a1)
#   - the delegated admin write: a member of a group the section is delegated
#     to gets 200, a user outside it gets 403, and an out-of-range year gets
#     the Spanish 422 — no group name lives in the app (a10, docs/adr/0003)
#   - the REM job is registered by Nextcloud's cron (a18), the ingest state is
#     delegated like every admin action, and the drop door resolves a path in
#     the caller's own Files and refuses a non-zip in Spanish (a3, a4)
#   - the PIV: a FONASA CSV that adds a RUT column is refused whole through
#     the same door, and typing the establishment's figures is delegated:
#     refused in Spanish with no establishment, 403 to an outsider (a10, a11)
#   - the metas: the shipped 2026 seed is loaded, any user reads it month by
#     month over OCS, a metas file goes through the same door, and a delegate
#     commits a meta comprometida (200) where an outsider gets 403 (a9, a10,
#     a12, a14); any user reads the Resumen, the shipped 2027 seed's cards
#     without a typed denominador saying so (#188), a DEIS code that is not one is
#     a Spanish 400, and the commitment queues the Resumen's rebuild, which
#     the background work stores (docs/adr/0009)
#   - no route of preguntas, tableros, fuentes or consultas answers (404), and
#     openapi.json names indicadores, resumen, planillas, rem/buscar, rem/comparacion, rem/evolucion, rem/excel, rem/fila, rem/hojas, rem/manual and rem/seccion alone
#   - «Consultar el REM»: its routes are open to any user and refuse in
#     Spanish an install with no establishment and a serie the REM does not have;
#     a question is answered, one too long is refused, and neither is in the
#     database, in Nextcloud's log or in Apache's (#296); «Excel» is a workbook
#     to save under its own name, whose type no browser guesses (#300)
#   - the icon serves, the .htaccess holes stay shut, the bundles and the tabs'
#     chunks build and serve, and openapi.json regenerates without drift once
#     the OCS surface exists, from a composer.phar that must be the pinned build
#
# Output of every command is captured before it is matched, never piped into
# `grep -q` (epidemiologia's SIGPIPE lesson), and every curl carries --max-time.
# A body is matched on ASCII only: Nextcloud's JSON escapes the rest («año»
# arrives as «a\u00f1o», measured on the nextcloud:34 image).
#
# Usage: scripts/smoke.sh     (override with ESTADISTICA_CONTAINER=… and ESTADISTICA_DB_CONTAINER=…)
set -uo pipefail

CONTAINER="${ESTADISTICA_CONTAINER:-estadistica-dev-nextcloud-1}"
DB_CONTAINER="${ESTADISTICA_DB_CONTAINER:-estadistica-dev-db-1}"
APP=estadistica
BASE=http://localhost
RUN="smoke$(date +%s)"
GROUP="estadistica-$RUN"
DELEGATE="delegado-$RUN"
OUTSIDER="ajeno-$RUN"
SETTINGS_CLASS='OCA\Estadistica\Settings\AdminSettings'

# stderr is KEPT (epidemiologia B-003: a container that is down must not read
# as a check that failed for the app's own reasons).
occ() { docker exec -u www-data "$CONTAINER" php occ "$@"; }

# The credential arrives on STDIN as a curl config file, never argv or env —
# both are readable from /proc for the length of the run. $1 user, $2 token.
web_as() {
	local user="$1" token="$2"
	shift 2
	printf 'user = "%s:%s"\n' "$user" "$token" \
		| docker exec -i -u www-data "$CONTAINER" curl -sS --max-time 30 -K - "$@" 2>/dev/null
}

failures=0
pass() { printf '  ok    %s\n' "$1"; }
fail() { printf '  FAIL  %s\n' "$1"; failures=$((failures + 1)); }
# $1 haystack, $2 needle, $3 message on success, $4 message on failure.
# A failing check names what it actually got (farmacia 976592d): 200 bytes, one line.
expect() {
	case "$1" in
		*"$2"*) pass "$3" ;;
		*) fail "$4 — got: $(printf '%s' "$1" | head -c 200 | tr '\n' ' ')" ;;
	esac
}
# Status codes are compared whole, never found inside a body: a multi-line
# page whose markup happens to hold "200" must not pass a 200 check.
# $1 actual, $2 expected, $3 message on success, $4 message on failure.
is() {
	if [ "$1" = "$2" ]; then pass "$3"; else fail "$4 — got: $1"; fi
}
# $1 user, $2 token, rest curl args → BODY and CODE, split the way
# gestion/scripts/smoke.sh:44-46 splits them: the trailing status line is cut
# off exactly, so the body is checked for content and the code for equality.
fetch() {
	local out
	out="$(web_as "$@" -w '\n%{http_code}')"
	CODE="${out##*$'\n'}"
	BODY="${out%$'\n'*}"
}

# A throwaway app password; prints "<token> <token id>". tail, not head
# (farmacia's lesson): older runs may have left rows of the same name.
mint() {
	local user="$1" token id
	token="$(occ user:add-app-password "$user" --name="$RUN" -n | tail -1 | tr -d '\r')"
	id="$(occ user:auth-tokens:list "$user" | grep -F "| $RUN " | tail -1 \
		| awk -F'|' '{gsub(/[^0-9]/, "", $2); print $2}')"
	printf '%s %s' "$token" "$id"
}

# Everything this run made is removed however it leaves: the credentials, the
# two throwaway users (and with them the files the drop and planilla checks put
# in Files), the group and its delegation, the window it moved and the planilla
# folder it chose.
cleanup() {
	# A run that died halfway leaves a commitment and the establishment it
	# needed: the commitments are cleared while the key still names it.
	if [ -n "${METAS_ESTABLISHMENT:-}" ]; then
		web_as admin "$ADMIN_TOKEN" -H 'OCS-APIRequest: true' -H 'Content-Type: application/json' -o /dev/null \
			-X PUT --data '{"year":2027,"commitments":[{"codigo":"I","meta":null}]}' "$BASE/index.php/apps/$APP/admin/goals"
		occ config:app:delete "$APP" deis_code >/dev/null 2>&1
	fi
	[ -n "${ADMIN_TOKEN_ID:-}" ] && occ user:auth-tokens:delete admin "$ADMIN_TOKEN_ID" >/dev/null 2>&1
	occ admin-delegation:remove "$SETTINGS_CLASS" "$GROUP" >/dev/null 2>&1
	occ user:delete "$DELEGATE" >/dev/null 2>&1
	occ user:delete "$OUTSIDER" >/dev/null 2>&1
	occ group:delete "$GROUP" >/dev/null 2>&1
	occ config:app:delete "$APP" first_year >/dev/null 2>&1
	occ config:app:delete "$APP" planilla_owner >/dev/null 2>&1
	occ config:app:delete "$APP" planilla_folder >/dev/null 2>&1
	return 0
}
trap cleanup EXIT

printf '\nEstadística — checking %s\n\n' "$CONTAINER"

occ app:enable "$APP" >/dev/null 2>&1
expect "$(occ app:list --enabled)" " $APP:" \
	"the app is installed and enabled" \
	"the app does not show as enabled"

read -r ADMIN_TOKEN ADMIN_TOKEN_ID <<< "$(mint admin)"
if [ -z "${ADMIN_TOKEN:-}" ]; then
	fail "could not create an app password for admin"
	printf '\n%d check(s) failed\n\n' "$failures"
	exit 1
fi

# --- an unconfigured install: no page crashes, the section says why -------
# The dev instance never sets the establishment keys (phase 16 is gestion's),
# so this is exactly the fresh-install case a1 names. Deleted first anyway, so
# a key left by a manual test cannot turn this into a check of something else.
for key in deis_code establishment_type comuna_cut; do
	occ config:app:delete "$APP" "$key" >/dev/null 2>&1
done

is "$(web_as admin "$ADMIN_TOKEN" -o /dev/null -w '%{http_code}' "$BASE/index.php/apps/$APP/")" '200' \
	"the app page answers 200 with no establishment configured" \
	"the app page does NOT answer 200 with no establishment configured"

fetch admin "$ADMIN_TOKEN" "$BASE/index.php/settings/admin/$APP"
is "$CODE" '200' \
	"the admin section answers 200 with no establishment configured" \
	"the admin section does NOT answer 200 with no establishment configured"
expect "$BODY" 'Todavía no se ha configurado el establecimiento' \
	"the admin section carries the Spanish no-establishment notice" \
	"the admin section does NOT carry the no-establishment notice"

# --- delegation: declared by attribute, enforced by core --------------------
PASSWORD="$(head -c 18 /dev/urandom | base64 | tr -d '/+=')Aa1!"
occ group:add "$GROUP" >/dev/null
docker exec -e OC_PASS="$PASSWORD" -u www-data "$CONTAINER" php occ user:add --password-from-env "$DELEGATE" >/dev/null
docker exec -e OC_PASS="$PASSWORD" -u www-data "$CONTAINER" php occ user:add --password-from-env "$OUTSIDER" >/dev/null
occ group:adduser "$GROUP" "$DELEGATE" >/dev/null
delegated="$(occ admin-delegation:add "$SETTINGS_CLASS" "$GROUP" 2>&1)"
case "$delegated" in
	*rror*|*xception*) fail "occ admin-delegation:add refused the section — got: $(printf '%s' "$delegated" | head -c 200)" ;;
	*) pass "the section is delegable (occ admin-delegation:add accepted AdminSettings)" ;;
esac

read -r DELEGATE_TOKEN _ <<< "$(mint "$DELEGATE")"
read -r OUTSIDER_TOKEN _ <<< "$(mint "$OUTSIDER")"
WINDOW="$BASE/index.php/apps/$APP/admin/window"
YEAR="$(date -u +%Y)"
# OCS-APIRequest: true stands in for the CSRF token on any controller
# (Request::passesCSRFCheck); no Accept: html, so a refusal answers JSON.
OCSH='OCS-APIRequest: true'

is "$(web_as "$DELEGATE" "$DELEGATE_TOKEN" -H "$OCSH" -o /dev/null -w '%{http_code}' \
	-X PUT -d "firstYear=$((YEAR - 3))" "$WINDOW")" '200' \
	"a member of the delegated group saves the window (200)" \
	"a member of the delegated group was NOT let through — the delegation is not wired"

is "$(web_as "$OUTSIDER" "$OUTSIDER_TOKEN" -H "$OCSH" -o /dev/null -w '%{http_code}' \
	-X PUT -d "firstYear=$((YEAR - 3))" "$WINDOW")" '403' \
	"a user outside the delegated group is refused (403)" \
	"a user outside the delegated group was NOT refused with 403"

fetch "$DELEGATE" "$DELEGATE_TOKEN" -H "$OCSH" -X PUT -d 'firstYear=1990' "$WINDOW"
is "$CODE" '422' \
	"a year before 2009 is refused with 422" \
	"a year before 2009 was NOT refused with 422"
expect "$BODY" 'debe estar entre 2009' \
	"the refusal is the Spanish sentence" \
	"the refusal does NOT carry the Spanish sentence"

# --- the REM ingest: the job, the state, the drop door ----------------------
# The job is Nextcloud's to schedule, from info.xml — never the host's (a18).
expect "$(occ background-job:list --class='OCA\Estadistica\BackgroundJob\RemJob' 2>&1)" 'RemJob' \
	"the REM job is registered with Nextcloud's cron from info.xml" \
	"the REM job is NOT registered — check <background-jobs> in info.xml"

INGESTS="$BASE/index.php/apps/$APP/admin/ingests"
DROP="$BASE/index.php/apps/$APP/admin/drop"

fetch "$DELEGATE" "$DELEGATE_TOKEN" -H "$OCSH" "$INGESTS"
is "$CODE" '200' \
	"a delegate reads the ingest state (200)" \
	"a delegate could NOT read the ingest state"
expect "$BODY" '"ingests"' \
	"the ingest state is the list the section renders" \
	"the ingest state does NOT carry the ingests list"
expect "$BODY" '"forms":{"inUse":[{"serie":"A"' \
	"the ingest state lists the versión de formulario in use per serie" \
	"the ingest state does NOT carry the versiones de formulario"

is "$(web_as "$OUTSIDER" "$OUTSIDER_TOKEN" -H "$OCSH" -o /dev/null -w '%{http_code}' "$INGESTS")" '403' \
	"a user outside the delegated group cannot read the ingest state (403)" \
	"a user outside the delegated group was NOT refused the ingest state with 403"

# The drop door, as the FilePicker drives it: a file in the delegate's OWN
# Files, handed over by path. A text file must come back as a Spanish 422
# from the zip check, which proves the path resolved in the caller's tree.
is "$(web_as "$DELEGATE" "$DELEGATE_TOKEN" -o /dev/null -w '%{http_code}' \
	-X PUT --data-binary 'esto no es un zip' "$BASE/remote.php/dav/files/$DELEGATE/nota.txt")" '201' \
	"a file lands in the delegate's Files (WebDAV 201)" \
	"could NOT put a file in the delegate's Files"

fetch "$DELEGATE" "$DELEGATE_TOKEN" -H "$OCSH" -X POST -d 'path=/nota.txt' "$DROP"
is "$CODE" '422' \
	"a dropped file that is not a zip is refused with 422" \
	"a dropped file that is not a zip was NOT refused with 422"
expect "$BODY" 'no es un ZIP' \
	"the drop refusal is the Spanish sentence" \
	"the drop refusal does NOT carry the Spanish sentence"

is "$(web_as "$OUTSIDER" "$OUTSIDER_TOKEN" -H "$OCSH" -o /dev/null -w '%{http_code}' \
	-X POST -d 'path=/nota.txt' "$DROP")" '403' \
	"a user outside the delegated group cannot drop a file (403)" \
	"a user outside the delegated group was NOT refused the drop with 403"

# --- the planilla folder: a delegated write (ADR-0003, ADR-0010) -------------
# A folder in the delegate's OWN Files, handed over by path the way the
# FilePicker hands it; the section's state then names it. An outsider gets
# core's 403.
PLANILLAS="$BASE/index.php/apps/$APP/admin/planillas"
is "$(web_as "$DELEGATE" "$DELEGATE_TOKEN" -o /dev/null -w '%{http_code}' \
	-X MKCOL "$BASE/remote.php/dav/files/$DELEGATE/planillas")" '201' \
	"a folder lands in the delegate's Files (WebDAV 201)" \
	"could NOT make a folder in the delegate's Files"

fetch "$DELEGATE" "$DELEGATE_TOKEN" -H "$OCSH" -H 'Content-Type: application/json' \
	-X PUT --data '{"path":"/planillas"}' "$PLANILLAS"
is "$CODE" '200' \
	"a delegate chooses the planilla folder (200)" \
	"a delegate could NOT choose the planilla folder"
expect "$BODY" "\"owner\":\"$DELEGATE\"" \
	"the planilla state names the folder's owner" \
	"the planilla state does NOT name the delegate as the folder's owner"

is "$(web_as "$OUTSIDER" "$OUTSIDER_TOKEN" -H "$OCSH" -H 'Content-Type: application/json' -o /dev/null -w '%{http_code}' \
	-X PUT --data '{"path":"/planillas"}' "$PLANILLAS")" '403' \
	"a user outside the delegated group cannot choose the planilla folder (403)" \
	"a user outside the delegated group was NOT refused the planilla folder with 403"

# «Planillas y permisos» (#207): who fills is the integration suite's; here, who may read and save it.
fetch "$DELEGATE" "$DELEGATE_TOKEN" -H "$OCSH" "$PLANILLAS"
is "$CODE" '200' \
	"a delegate reads «Planillas y permisos» (200)" \
	"a delegate could NOT read «Planillas y permisos»"
is "$(web_as "$OUTSIDER" "$OUTSIDER_TOKEN" -H "$OCSH" -o /dev/null -w '%{http_code}' "$PLANILLAS")" '403' \
	"a user outside the delegated group cannot read «Planillas y permisos» (403)" \
	"a user outside the delegated group was NOT refused «Planillas y permisos» with 403"
is "$(web_as "$OUTSIDER" "$OUTSIDER_TOKEN" -H "$OCSH" -H 'Content-Type: application/json' -o /dev/null -w '%{http_code}' \
	-X PUT --data '{"groups":[]}' "$PLANILLAS/groups")" '403' \
	"a user outside the delegated group cannot choose who fills (403)" \
	"a user outside the delegated group was NOT refused choosing who fills with 403"
is "$(web_as "$DELEGATE" "$DELEGATE_TOKEN" -H "$OCSH" -H 'Content-Type: application/json' -o /dev/null -w '%{http_code}' \
	-X PUT --data '{"groups":[]}' "$PLANILLAS/groups")" '422' \
	"a delegate's choice without a team folder «REM» is refused (422)" \
	"a delegate's choice without a team folder was NOT refused with 422"

# The series the centre reports (#208): what they change is the integration suite's; here, the route and who may.
is "$(web_as "$OUTSIDER" "$OUTSIDER_TOKEN" -H "$OCSH" -H 'Content-Type: application/json' -o /dev/null -w '%{http_code}' \
	-X PUT --data '{"series":[]}' "$PLANILLAS/series")" '403' \
	"a user outside the delegated group cannot choose the series reported (403)" \
	"a user outside the delegated group was NOT refused choosing the series with 403"
fetch "$DELEGATE" "$DELEGATE_TOKEN" -H "$OCSH" -H 'Content-Type: application/json' \
	-X PUT --data '{"series":["A","P","BM","BS","D"]}' "$PLANILLAS/series"
is "$CODE" '200' \
	"a delegate chooses the series the centre reports (200)" \
	"a delegate could NOT choose the series the centre reports"

# A save of a spreadsheet there queues its reading; refused, whoever saved it is notified (#204).
is "$(web_as "$DELEGATE" "$DELEGATE_TOKEN" -o /dev/null -w '%{http_code}' \
	-X PUT --data-binary 'no es un formulario' "$BASE/remote.php/dav/files/$DELEGATE/planillas/mala.xlsx")" '201' \
	"a file lands in the planilla folder (WebDAV 201)" \
	"could NOT put a file in the planilla folder"
occ background-job:worker --once 'OCA\Estadistica\BackgroundJob\PlanillaJob' >/dev/null 2>&1
fetch "$DELEGATE" "$DELEGATE_TOKEN" -H "$OCSH" -H 'Accept: application/json' "$BASE/ocs/v2.php/apps/notifications/api/v2/notifications"
expect "$BODY" 'fue rechazada' \
	"whoever saved the refused planilla is notified" \
	"whoever saved the refused planilla is NOT notified"
expect "$BODY" 'no es una planilla Excel' \
	"the notification says why" \
	"the notification does NOT say why"
expect "$BODY" 'openfile=true' \
	"the notification links the file" \
	"the notification does NOT link the file"

# --- «Formularios del DEIS»: a delegated read and write (ADR-0003, ADR-0012) -
# What comes into use and what is refused is the integration suite's; here, who
# may ask, and that a path resolves in the caller's own Files.
FORMS="$BASE/index.php/apps/$APP/admin/forms"
fetch "$DELEGATE" "$DELEGATE_TOKEN" -H "$OCSH" "$FORMS"
is "$CODE" '200' \
	"a delegate reads the forms in use (200)" \
	"a delegate could NOT read the forms in use"
expect "$BODY" '{"inUse":[{"serie":"A"' \
	"the forms answer lists the versión de formulario in use per serie" \
	"the forms answer does NOT carry the versiones de formulario"

fetch "$DELEGATE" "$DELEGATE_TOKEN" -H "$OCSH" -X POST -d 'form=/SA_27_V1.0.xlsm' -d 'dictionary=/nota.txt' "$FORMS"
is "$CODE" '422' \
	"a form that is not in the caller's Files is refused with 422" \
	"a form that is not in the caller's Files was NOT refused with 422"
expect "$BODY" 'No se encontr' \
	"the form refusal is the Spanish sentence" \
	"the form refusal does NOT carry the Spanish sentence"

is "$(web_as "$OUTSIDER" "$OUTSIDER_TOKEN" -H "$OCSH" -o /dev/null -w '%{http_code}' "$FORMS")" '403' \
	"a user outside the delegated group cannot read the forms (403)" \
	"a user outside the delegated group was NOT refused the forms with 403"
is "$(web_as "$OUTSIDER" "$OUTSIDER_TOKEN" -H "$OCSH" -o /dev/null -w '%{http_code}' \
	-X POST -d 'form=/nota.txt' -d 'dictionary=/nota.txt' "$FORMS")" '403' \
	"a user outside the delegated group cannot load a form (403)" \
	"a user outside the delegated group was NOT refused the load with 403"

# --- the PIV: FONASA's export through the same door (a10, a11) ---------------
# A CSV that adds a RUT to FONASA's eleven columns is refused whole: the header
# lock is what keeps patients' data out (D5). Nothing is stored, so there is
# nothing to clean up. The dev instance has no establishment, so a delegate's
# typed figures are refused in Spanish, and an outsider gets core's 403.
PIV_HEADER='"PERIODO","SERVICIO_SALUD","REGIÓN","COMUNA","COD_CENTRO","NOMBRE_CENTRO","DEPENDENCIA_ADMINISTRATIVA","TRAMO_FONASA","EDAD_TRAMO","SEXO","TOTAL_INSCRITOS","RUT"'
is "$(web_as "$DELEGATE" "$DELEGATE_TOKEN" -o /dev/null -w '%{http_code}' \
	-X PUT --data-binary "$PIV_HEADER" "$BASE/remote.php/dav/files/$DELEGATE/inscritos.csv")" '201' \
	"a CSV lands in the delegate's Files (WebDAV 201)" \
	"could NOT put the CSV in the delegate's Files"

fetch "$DELEGATE" "$DELEGATE_TOKEN" -H "$OCSH" -X POST -d 'path=/inscritos.csv' "$DROP"
is "$CODE" '422' \
	"a FONASA CSV with a RUT column is refused with 422" \
	"a FONASA CSV with a RUT column was NOT refused with 422"
expect "$BODY" 'Sobra: RUT' \
	"the refusal names the column that is not FONASA's" \
	"the PIV refusal does NOT name the RUT column"

PIV="$BASE/index.php/apps/$APP/admin/piv"
CELLS="{\"year\":$((YEAR - 1)),\"cells\":[{\"edad\":0,\"sexo\":\"M\",\"inscritos\":1}]}"

fetch "$DELEGATE" "$DELEGATE_TOKEN" -H "$OCSH" -H 'Content-Type: application/json' -X PUT --data "$CELLS" "$PIV"
is "$CODE" '422' \
	"a delegate's typed PIV is refused with 422 while no establishment is configured" \
	"a typed PIV with no establishment configured was NOT refused with 422"
expect "$BODY" 'no se ha configurado el establecimiento' \
	"the refusal is the Spanish sentence" \
	"the typed-PIV refusal does NOT carry the Spanish sentence"

is "$(web_as "$OUTSIDER" "$OUTSIDER_TOKEN" -H "$OCSH" -H 'Content-Type: application/json' -o /dev/null -w '%{http_code}' \
	-X PUT --data "$CELLS" "$PIV")" '403' \
	"a user outside the delegated group cannot type PIV figures (403)" \
	"a user outside the delegated group was NOT refused the PIV with 403"

# --- the metas: the shipped seed, the door, the commitments (a9, a10, a12) ---
# The 2026 seed ships with the app and loads when it is enabled (EnsureSeedData).
# Any user reads it; the dev instance holds no REM, so the months carry no
# figures, and that is an answer.
INDICADORES="$BASE/ocs/v2.php/apps/$APP/api/v1/indicadores"

fetch "$OUTSIDER" "$OUTSIDER_TOKEN" -H 'OCS-APIRequest: true' -H 'Accept: application/json' "$INDICADORES?anio=2026"
is "$CODE" '200' \
	"any user reads the 2026 metas over OCS (200)" \
	"the 2026 metas did NOT answer 200 — is the seed loaded, and the route registered?"
expect "$BODY" '"status":"ok"' \
	"the metas answer in the OCS envelope with status ok" \
	"the metas answer does NOT carry status ok"
expect "$BODY" '"diccionarios":{"rem-a":"SA_25_V1.5","rem-p":"SP_25_V1.2"}' \
	"the metas cite the REM dictionaries of their routes" \
	"the metas do NOT cite SA_25_V1.5 / SP_25_V1.2"
expect "$BODY" '"codigo":"VIII"' \
	"the metas run from I to VIII" \
	"the metas do NOT reach Meta VIII"

fetch "$OUTSIDER" "$OUTSIDER_TOKEN" -H 'OCS-APIRequest: true' -H 'Accept: application/json' "$INDICADORES?anio=2026&establecimiento=900002"
is "$CODE" '422' \
	"the metas of another establishment are refused with 422" \
	"the metas of another establishment were NOT refused with 422"
expect "$BODY" 'Solo se muestran las cifras de tu establecimiento' \
	"the 422 is the Spanish sentence" \
	"the 422 does NOT carry the Spanish sentence"

# The Resumen: the newest metas' cards, built on request (docs/adr/0009).
RESUMEN="$BASE/ocs/v2.php/apps/$APP/api/v1/resumen"

fetch "$OUTSIDER" "$OUTSIDER_TOKEN" -H 'OCS-APIRequest: true' -H 'Accept: application/json' "$RESUMEN"
is "$CODE" '200' \
	"any user reads the Resumen over OCS (200)" \
	"the Resumen did NOT answer 200 — is the route registered?"
expect "$BODY" '"codigo":"VIII"' \
	"the Resumen carries a card per meta, to Meta VIII" \
	"the Resumen does NOT reach Meta VIII"
expect "$BODY" '"anio":2027' \
	"the Resumen is the newest metas, the shipped 2027 seed (Res. Exenta 732)" \
	"the Resumen is NOT the 2027 metas — did EnsureSeedData load metas-2027.json?"
expect "$BODY" '"estado":"falta el denominador oficial de ' \
	"a 2027 meta over the centre's figure says it lacks it" \
	"no 2027 meta says it lacks the centre's denominador"

# «Planillas REM»: the year's states, for every account (#202).
fetch "$OUTSIDER" "$OUTSIDER_TOKEN" -H 'OCS-APIRequest: true' -H 'Accept: application/json' "$BASE/ocs/v2.php/apps/$APP/api/v1/planillas"
is "$CODE" '200' \
	"any user reads the planillas over OCS (200)" \
	"the planillas did NOT answer 200 — is the route registered?"
expect "$BODY" '"serie":"BS"' \
	"the planillas list each serie" \
	"the planillas do NOT list Serie BS"

# «Consultar el REM»: open to every account, and with no establishment it says what is missing.
REM="$BASE/ocs/v2.php/apps/$APP/api/v1/rem"
for route in 'hojas' 'seccion?anio=2026&serie=P&hoja=P6&seccion=A.1' 'fila?anio=2026&serie=P&hoja=P6&seccion=A.1&fila=P6221000' 'excel?anio=2026&mes=6&serie=P&hoja=P6&seccion=A.1'; do
	fetch "$OUTSIDER" "$OUTSIDER_TOKEN" -H 'OCS-APIRequest: true' -H 'Accept: application/json' "$REM/$route"
	is "$CODE" '422' \
		"rem/${route%%\?*} refuses an install with no establishment (422)" \
		"rem/${route%%\?*} did NOT refuse an install with no establishment with 422 — is the route registered?"
	expect "$BODY" 'no tiene su establecimiento configurado' \
		"the 422 is the Spanish sentence" \
		"the 422 does NOT carry the Spanish sentence"
done
fetch "$OUTSIDER" "$OUTSIDER_TOKEN" -H 'OCS-APIRequest: true' -H 'Accept: application/json' -X POST -d 'pregunta=asma' "$REM/buscar"
is "$CODE" '422' \
	"rem/buscar refuses an install with no establishment (422)" \
	"rem/buscar did NOT refuse an install with no establishment with 422 — is the route registered?"

# «Crear» (#203): the write behind the button, refused to whoever cannot write in the planilla folder.
CREAR="$BASE/ocs/v2.php/apps/$APP/api/v1/planillas"
is "$(web_as "$OUTSIDER" "$OUTSIDER_TOKEN" -H 'OCS-APIRequest: true' -o /dev/null -w '%{http_code}' \
	-X POST -d "anio=$(($(date -u +%Y) - 1))&serie=A&mes=1" "$CREAR")" '403' \
	"a user who cannot write in the planilla folder cannot «Crear» (403)" \
	"«Crear» did NOT refuse a user who cannot write in the planilla folder with 403"
fetch "$DELEGATE" "$DELEGATE_TOKEN" -H 'OCS-APIRequest: true' -H 'Accept: application/json' \
	-X POST -d "anio=$(($(date -u +%Y) + 1))&serie=A&mes=12" "$CREAR"
is "$CODE" '422' \
	"«Crear» refuses a month that has not begun (422)" \
	"«Crear» did NOT refuse a month that has not begun with 422"
expect "$BODY" 'Ese mes' \
	"the 422 is the Spanish sentence" \
	"the 422 does NOT carry the Spanish sentence"

fetch "$OUTSIDER" "$OUTSIDER_TOKEN" -H 'OCS-APIRequest: true' -H 'Accept: application/json' "$RESUMEN?establecimiento=900002"
is "$CODE" '422' \
	"the Resumen of another establishment is refused with 422" \
	"the Resumen of another establishment was NOT refused with 422"
expect "$BODY" 'Solo se muestran las cifras de tu establecimiento' \
	"the 422 is the Spanish sentence" \
	"the 422 does NOT carry the Spanish sentence"

# A metas file is told apart by its opening brace and judged by the seed's
# rules: a year no metas can have is refused, and nothing is stored.
is "$(web_as "$DELEGATE" "$DELEGATE_TOKEN" -o /dev/null -w '%{http_code}' \
	-X PUT --data-binary '{"anio":1990}' "$BASE/remote.php/dav/files/$DELEGATE/metas.json")" '201' \
	"a metas file lands in the delegate's Files (WebDAV 201)" \
	"could NOT put the metas file in the delegate's Files"
fetch "$DELEGATE" "$DELEGATE_TOKEN" -H 'OCS-APIRequest: true' -X POST -d 'path=/metas.json' "$DROP"
is "$CODE" '422' \
	"a metas file for a year no metas can have is refused with 422" \
	"a metas file for 1990 was NOT refused with 422"
expect "$BODY" '(anio) debe estar entre 2009' \
	"the refusal is the seed's Spanish sentence" \
	"the metas refusal does NOT carry the seed's sentence"

# The commitments are this establishment's own, so one is configured for the
# check (a fabricated code, a2) and removed after. App-config values reach the
# web process within a few seconds of occ writing them.
GOALS="$BASE/index.php/apps/$APP/admin/goals"
COMMITMENT='{"year":2027,"commitments":[{"codigo":"I","meta":75}]}'
occ config:app:set "$APP" deis_code --value=900001 >/dev/null
METAS_ESTABLISHMENT=1
sleep 4

fetch "$DELEGATE" "$DELEGATE_TOKEN" -H "$OCSH" -H 'Content-Type: application/json' -X PUT --data "$COMMITMENT" "$GOALS"
is "$CODE" '200' \
	"a member of the delegated group commits a meta comprometida (200)" \
	"a member of the delegated group could NOT commit a meta comprometida"
expect "$BODY" '"comprometida":75' \
	"the commitment is kept as typed" \
	"the commitment does NOT come back as typed"

is "$(web_as admin "$ADMIN_TOKEN" -H "$OCSH" -H 'Content-Type: application/json' -o /dev/null -w '%{http_code}' \
	-X PUT --data "$COMMITMENT" "$GOALS")" '200' \
	"an administrator commits a meta comprometida (200)" \
	"an administrator could NOT commit a meta comprometida"

is "$(web_as "$DELEGATE" "$DELEGATE_TOKEN" -H "$OCSH" -o /dev/null -w '%{http_code}' "$GOALS")" '200' \
	"a delegate reads Configuración (200)" \
	"a delegate could NOT read Configuración"

is "$(web_as "$OUTSIDER" "$OUTSIDER_TOKEN" -H "$OCSH" -o /dev/null -w '%{http_code}' "$GOALS")" '403' \
	"a user outside the delegated group cannot read Configuración (403)" \
	"a user outside the delegated group was NOT refused Configuración with 403"

is "$(web_as "$OUTSIDER" "$OUTSIDER_TOKEN" -H "$OCSH" -H 'Content-Type: application/json' -o /dev/null -w '%{http_code}' \
	-X PUT --data "$COMMITMENT" "$GOALS")" '403' \
	"a user outside the delegated group cannot commit a meta (403)" \
	"a user outside the delegated group was NOT refused the commitment with 403"

fetch "$OUTSIDER" "$OUTSIDER_TOKEN" -H 'OCS-APIRequest: true' -H 'Accept: application/json' "$INDICADORES?anio=2027"
expect "$BODY" '"meta_comprometida":75' \
	"the metas view reads the commitment back" \
	"the metas do NOT carry the meta comprometida"

# The commitment is a change the stored Resumen reads (docs/adr/0009): it
# queues ResumenJob, which the background work runs as Nextcloud wires it.
expect "$(occ background-job:list --class='OCA\Estadistica\BackgroundJob\ResumenJob' 2>&1)" 'ResumenJob' \
	"the commitment queues a rebuild of the stored Resumen" \
	"the commitment did NOT queue a rebuild of the stored Resumen"
occ background-job:worker --once 'OCA\Estadistica\BackgroundJob\ResumenJob' >/dev/null 2>&1
fetch "$DELEGATE" "$DELEGATE_TOKEN" -H "$OCSH" "$INGESTS"
expect "$BODY" '"resumen":{"builtAt":' \
	"the background work stores the Resumen, and the section says when" \
	"the background work did NOT store the Resumen"
expect "$(printf '%s' "$BODY" | grep -o '"resumen":{[^}]*}')" '"error":null}' \
	"the stored Resumen's rebuild reports no failure" \
	"the stored Resumen's rebuild failed"

# «Consultar el REM» over the web, with an establishment and a serie the REM does not have.
fetch "$OUTSIDER" "$OUTSIDER_TOKEN" -H 'OCS-APIRequest: true' -H 'Accept: application/json' "$REM/seccion?anio=2026&serie=Z&hoja=Z1&seccion=A"
is "$CODE" '422' \
	"a serie the REM does not have is refused (422)" \
	"a serie the REM does not have did NOT answer 422"
expect "$BODY" 'Esa serie no existe' \
	"the 422 is the Spanish sentence" \
	"the 422 does NOT carry the Spanish sentence"

# «Excel» (#300): what the page saves comes as a workbook, under its name.
excel="$(web_as "$OUTSIDER" "$OUTSIDER_TOKEN" -H 'OCS-APIRequest: true' -o /dev/null -D - "$REM/excel?anio=2026&mes=6&serie=P&hoja=P6&seccion=A.1" | tr -d '\r')"
for header in ' 200 ' 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' \
	'Content-Disposition: attachment; filename=REM-P6-A.1-2026-06.xlsx' 'X-Content-Type-Options: nosniff'; do
	expect "$excel" "$header" \
		"rem/excel answers «$header»" \
		"rem/excel does NOT answer «$header»"
done

# A question stays in the request (#296): with the log at its most, none of its words is kept anywhere. The mark is no
# other text of this run.
MARK="xqztpregunta$(date +%s%N)"
SINCE="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
LEVEL="$(occ config:system:get loglevel 2>/dev/null | tr -d '\r')"
occ config:system:set loglevel --type=integer --value=0 >/dev/null 2>&1
fetch "$OUTSIDER" "$OUTSIDER_TOKEN" -H 'OCS-APIRequest: true' -H 'Accept: application/json' -H 'Content-Type: application/json' \
	-X POST --data "{\"pregunta\":\"$MARK en control\"}" "$REM/buscar"
is "$CODE" '200' \
	"a question is answered (200)" \
	"a question did NOT answer 200"
expect "$BODY" '"abre":false,"filas":[]' \
	"a word of no form finds no row" \
	"a word of no form found a row"
fetch "$OUTSIDER" "$OUTSIDER_TOKEN" -H 'OCS-APIRequest: true' -H 'Accept: application/json' -H 'Content-Type: application/json' \
	-X POST --data "{\"pregunta\":\"$MARK $(printf 'a%.0s' {1..200})\"}" "$REM/buscar"
is "$CODE" '422' \
	"a question over 200 characters is refused (422)" \
	"a question over 200 characters did NOT answer 422"
expect "$BODY" 'Tu pregunta es muy larga' \
	"the 422 is the Spanish sentence" \
	"the 422 does NOT carry the Spanish sentence"
is "$(web_as "$OUTSIDER" "$OUTSIDER_TOKEN" -o /dev/null -w '%{http_code}' -X POST -d "pregunta=$MARK" "$REM/buscar")" '412' \
	"a question without the request's token is refused (412)" \
	"a question without the request's token was NOT refused with 412"
occ config:system:set loglevel --type=integer --value="${LEVEL:-2}" >/dev/null 2>&1
apache="$(docker logs --since "$SINCE" "$CONTAINER" 2>&1)"
expect "$apache" 'POST /ocs/v2.php/apps/estadistica/api/v1/rem/buscar' \
	"Apache's log has the request" \
	"Apache's log does NOT have the request, so it proves nothing"
case "$apache" in
	*"$MARK"*) fail "Apache's log has the question" ;;
	*) pass "Apache's log does not have the question" ;;
esac
is "$(docker exec -u www-data "$CONTAINER" sh -c 'cat data/nextcloud.log*' 2>/dev/null | grep -c "$MARK")" '0' \
	"Nextcloud's log does not have the question" \
	"Nextcloud's log has the question"
dump="$(docker exec "$DB_CONTAINER" pg_dump -U nextcloud nextcloud 2>/dev/null | grep -oE "$MARK|CREATE TABLE [a-z.]*oc_estadistica_hoja " | sort | uniq -c | tr -s ' \n' ' ')"
is "$dump" ' 1 CREATE TABLE public.oc_estadistica_hoja ' \
	"the database does not have the question" \
	"the database has the question, or could not be read"

web_as admin "$ADMIN_TOKEN" -H "$OCSH" -H 'Content-Type: application/json' -o /dev/null \
	-X PUT --data '{"year":2026,"commitments":[]}' "$GOALS"
occ config:app:delete "$APP" deis_code >/dev/null 2>&1
METAS_ESTABLISHMENT=''

# --- what the app does not serve ----------------------------------------------
for route in 'GET preguntas' 'GET preguntas/1' 'GET tableros' 'GET tableros/1' 'GET fuentes' 'GET fuentes/rem-a' 'POST consultas'; do
	is "$(web_as admin "$ADMIN_TOKEN" -H "$OCSH" -o /dev/null -w '%{http_code}' -X "${route% *}" "$BASE/ocs/v2.php/apps/$APP/api/v1/${route#* }")" '404' \
		"$route is 404" \
		"$route is NOT 404"
done
is "$(grep -oE '"/ocs/[^"]+"' openapi.json | sed 's|.*/api/v1/||; s|"||' | sort | paste -sd' ')" 'indicadores planillas rem/buscar rem/comparacion rem/evolucion rem/excel rem/fila rem/hojas rem/manual rem/seccion resumen' \
	"openapi.json names indicadores, resumen, planillas and those of «Consultar el REM» alone" \
	"openapi.json names other routes than indicadores, resumen, planillas, rem/buscar, rem/comparacion, rem/evolucion, rem/excel, rem/fila, rem/hojas, rem/manual and rem/seccion"

# --- the icon ----------------------------------------------------------------
icon="$(web_as admin "$ADMIN_TOKEN" -o /dev/null -w '%{http_code} %{content_type} %{size_download}' \
	"$BASE/custom_apps/$APP/img/app.svg")"
case "$icon" in
	'200 image/svg+xml'*) pass "the app icon is served ($icon)" ;;
	*) fail "the icon is not served ($icon) — the menu would show the generic placeholder" ;;
esac

# --- what Apache hands to ANYONE --------------------------------------------
# Measured with no credentials at all: an authenticated probe would pass while
# the hole was open (epidemiologia's lesson).
for path in package.json openapi.json src/main.js scripts/smoke.sh lib/AppInfo/Application.php; do
	code="$(docker exec -u www-data "$CONTAINER" \
		curl -sS --max-time 30 -o /dev/null -w '%{http_code}' "$BASE/custom_apps/$APP/$path")"
	case "$code" in
		404|403) pass "$path is not served to anonymous callers" ;;
		000) fail "$path did not answer within 30 s — that is the instance, not the .htaccess" ;;
		*) fail "$path answers $code with NO credentials — check .htaccess" ;;
	esac
done

# --- the bundle is the deployment --------------------------------------------
# js/ is built, not committed (the release packs it): `make bundles` builds and
# asserts the list CI's js job and the release assert, for the local answer. Then
# every .js the build made — the tabs' chunks included (#43) — must be one the
# instance serves, since a tab fetches its chunk only when it first opens.
if command -v npm >/dev/null 2>&1 && [ -d node_modules ]; then
	if built="$(make -s bundles 2>&1)"; then
		pass "the build produces the js/ bundles"
	else
		fail "make bundles failed — $(printf '%s' "$built" | tail -n 1)"
	fi
	unserved=''
	for f in js/*.js; do
		code="$(docker exec -u www-data "$CONTAINER" \
			curl -sS --max-time 30 -o /dev/null -w '%{http_code}' "$BASE/custom_apps/$APP/$f")"
		[ "$code" = 200 ] || unserved="$unserved $f ($code)"
	done
	is "${unserved:-none}" none "the instance serves every js/ bundle and chunk" \
		"the instance does not serve every js/ bundle and chunk"
else
	printf '  --    no node_modules: not checking whether the bundles build\n'
fi

# --- the contract is generated, not hand-edited ------------------------------
# openapi.json is born with the OCS surface (Slice 4); from then on
# MetadataTest and ApiContractTest read it, so a deleted spec fails there
# instead of skipping here. A failed regeneration is not a clean tree.
if [ ! -f openapi.json ]; then
	printf '  --    no OCS surface yet: openapi.json arrives with ApiController\n'
elif scripts/openapi.sh >/dev/null 2>&1; then
	drift="$(git status --porcelain openapi.json 2>/dev/null)"
	if [ -z "$drift" ]; then
		pass "openapi.json regenerates without drift"
	else
		fail "openapi.json drifted from ApiController or RemController — run scripts/openapi.sh and commit the result"
		printf '%s\n' "$drift" | sed 's/^/        /'
	fi
	# A composer.phar already in tools/ that is not the pinned build stops the
	# script before anything runs it (#105). Swapped inside the container: root
	# owns tools/ there. The pinned one is put back either way.
	docker exec -u root -w "/var/www/html/custom_apps/$APP" "$CONTAINER" \
		sh -c 'cp tools/composer.phar /tmp/composer.phar.pinned && printf x >> tools/composer.phar'
	if refused="$(scripts/openapi.sh 2>&1)"; then
		fail "scripts/openapi.sh ran with a composer.phar that is not the pinned build"
	else
		expect "$refused" "sha256" "scripts/openapi.sh refuses a composer.phar that is not the pinned build" \
			"scripts/openapi.sh failed, but not on the composer.phar checksum"
	fi
	docker exec -u root -w "/var/www/html/custom_apps/$APP" "$CONTAINER" \
		mv /tmp/composer.phar.pinned tools/composer.phar
else
	fail "scripts/openapi.sh did not run — the extractor needs the instance up (and, on a first run, the network)"
fi

if [ "$failures" -eq 0 ]; then
	printf '\nAll good.\n\n'
else
	printf '\n%d check(s) failed\n\n' "$failures"
	exit 1
fi
