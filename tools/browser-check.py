#!/usr/bin/env python3
"""Drive the running app the way a person would, and say what actually happened.

    make instance-up && npm run build && make test-browser

territorio's browser check, the org's pattern: what only a browser can answer.
Here that is acceptance a15. A tablero card and the OCS API must give the same
local and national figures for the same pregunta, because a card that drew
something else would look exactly as right. So the check reads the figures
off the card's table and compares them with POST consultas, called with an
app password.

It also checks a8 in a browser: a second user, who is no admin and in no
delegated group, opens the same tablero and sees the same figures with no
controls to change it.

And the Resumen (docs/adr/0009), the view the app opens on: it counts the metas
below, above and waiting as GET resumen answers them, and its rows show that
answer's figures, which are GET indicadores' local series for each meta's month;
a keyboard reaches every row's button, and it fits a phone's width. Over figures
routed into GET resumen (with_metas_figures), in the light and the dark theme,
the furthest meta from its goal is listed first, each waiting one says its figure
and its people, a press on a row opens its panel, and no name is cut, with the
panel open and on a phone too (#196).
Metas Sanitarias is one table of the newest metas, grouped as below, above and
waiting, whose rows open by keyboard to a panel with Avance, Por mes and
Cálculo, and read as cards on a phone (#195). Meta II's Cálculo says its
missing denominador is the figure the centre writes, and names no FONASA age
bands (#188).

And a meta's detail (#86), in Chromium and Firefox, light and dark: a row's
name opens it on Avance, whose chart draws at its container's width with
13 px text and the newest year in the theme's primary, and reads a month by
keyboard, its status in Nextcloud's own colours (#85); Cálculo names the REM
sheet; Escape gives the focus back; an evolution's name opens it too. The newest
metas have no figures of their own here, so that page alone gets GET resumen
with one meta given a figure and two years of histórico (with_a_historico).

And the shell (#84), in Chromium and in Firefox under the CSP Nextcloud
serves: every view opens from the navigation, marked as the open one,
with its title beside the toggle and its own chunk fetched; «Ajustes de
Estadística» takes an admin to the admin section and is not offered to the
second user; and on a phone the navigation folds away. No page logs a
console error or a CSP violation. Every view opens so again in the dark
theme (#92), set as the admin's theming user setting through occ.

And Consultar (#88), in Chromium, light and dark, and in Firefox: the search
finds the synthetic prestación by its código, and the consulta shows the
API's figures. At Nextcloud's narrowest desktop width every control stays in
its step, with the answer beside the steps; on a phone the answer follows
them.

And every view's address (#127), in Chromium and Firefox: each opens its view, and a reload keeps it; Back
and Forward step between the views opened; an unknown address opens the Resumen as #/resumen; and a
half-built consulta survives a visit to Tableros without reaching the address.

And «Planillas y permisos» (#207), in Chromium and Firefox: without a team folder «REM» a folder is picked in
Files; with one, a group ticked is read back from it, and a refused or aborted save and read are said.

And «Informe del mes» (#210), in Chromium and Firefox: it opens from the Resumen and from Metas Sanitarias with the
eight metas, the month's planillas and the sources, «Imprimir» opens the browser's print, and printed it is one Carta
page, black on white from the dark theme too, with no menu, bar or panel.

And the waits (#255), in Chromium and Firefox: with the app's scripts blocked, the app page and the admin section show
aps-common's startup screen at once and its failure line only after 20 s; with them, the app replaces it. Every wait
shows the shared spinner, named by what it waits for, with no wait's text on screen, in the middle of a view that only
waits, and a busy button keeps its label, disabled, with the small spinner as its icon.

And a tablero's address (#128), in Chromium and Firefox: #/tableros/<id> opens it, and a reload keeps it, and so
does a change of the hash to a tablero created after the view opened; Back from a tablero chosen in the picker
returns to the list; «Copiar enlace» copies the absolute address with a toast, and a refused copy says «No se pudo
copiar el enlace.»; and a link to a tablero the server doesn't have, deleted on its own page or a wrong number,
shows «Este tablero ya no existe» above the list at #/tableros, until a tablero is chosen, and Back from it returns
to the address before it.

And reopening a pregunta (#129), in Chromium and Firefox: a pregunta the builder saved reopens at
#/preguntas/<id>/editar in the four steps it was built from, every control as it was, and a reload reopens it;
«Guardar como nueva» adds a pregunta and leaves the original; the second user is offered «Editar consulta» on the
admin's pregunta; and a pregunta the steps can't show, made through the API, has «Editar consulta» disabled with the
reason, and its address shows the reason over a fresh builder.

And «Reemplazar» (#130), in Chromium and Firefox: a reopened pregunta's dialog says when no tablero shows it, and
names the tableros made since it was reopened; confirmed, the pregunta and each tablero's card ask the new consulta
under the new title; a pregunta deleted while the dialog is open shows «La pregunta ya no existe.» with the steps as
they were, and «Guardar como nueva» saves them; and the second user is offered no «Reemplazar» on the admin's
pregunta.

And Administración → Estadística on a phone (#22): every table fits its
section or scrolls inside it, and the page does not scroll sideways.

And «Archivos de la unidad» (#136), in Chromium and Firefox: the sample file the section offers, registered under a
name, is listed with its months and columns and GET fuentes lists it; «Quitar» says when no pregunta asks it, and
names the preguntas that do (#141), then removes it, and a tablero card over it, and the pregunta in Preguntas, say
«La fuente ya no existe.» in the warning note a card over a deleted pregunta uses; a file
of the wrong shape and one holding a RUT (#137) show the server's reason; and a POST or DELETE that never arrives, a GET
of its preguntas that never arrives, a missing picker, and GET ingests answering a refused archivo whose file is gone
each say so, and a card whose GET fuentes never arrives asks its consulta and shows the refusal. An XLSX (#139) lists its sheets with the first chosen, and the sheet
picked instead is registered and GET fuentes lists it; sheets that never arrive and a sheet the workbook lacks each
say so.

And an Archivo de la unidad in Consultar (#138), in Chromium and Firefox: the registered sample is offered in Datos
under its name, and a consulta over it, one number column summed for one sector by month, shows the API's figures;
saved as a pregunta, its card on a tablero shows them too; its columns that never arrive, a number column the file
lacks and a pregunta that never saves each say so.

And every chart the app draws for an answer (#91): Consultar's, a pregunta's
and a tablero card's, in the light and the dark theme, and in Firefox. Each
draws as SVG at its container's width, our establishment in the theme's
primary and the country in its muted text colour, with a legend naming both;
a column is a keyboard stop that says its value, and a line chart reads a
point by the arrow keys.

It makes everything it needs and removes it all however it ends:
- a few synthetic REM rows under a código of its own. They sit in 2009, the
  window's floor: outside the default window the REM job neither loads that
  year (which would replace its rows) nor forgets it (which reads the ingest
  state these rows have none of);
- for Consultar, that código's catálogo: a 2009 diccionario and ingest row,
  which GET fuentes reads. The REM job would forget that year on its next
  tick, so the run sets Nextcloud's background jobs to cron mode, where no
  page load runs a job, and puts back the mode it found;
- for the metas, four rows in 2026 under the 2026 seed's Meta VI códigos,
  for the fabricated establishment only;
- the establishment code, set to a fabricated one and put back after;
- a pregunta, a tablero, an app password and a throwaway user, the preguntas reopening saves, and the preguntas
  and tableros «Reemplazar» is checked on;
- the admin's dark theme, for one Consultar run and for each browser's walk
  through the views;
- two CSV files and an XLSX in the admin's Files for each browser, and the Archivos de la unidad registered from
  them, with a pregunta and a tablero over the sample.

Screenshots land in tools/.browser-check/ for a person to look at afterwards.

ponytail: one script, no framework, no page objects. It grows a function per
slice that has a screen; when that stops fitting, it wants a real suite.
"""

import base64
import io
import json
import os
import re
import secrets
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid
import zipfile
from contextlib import contextmanager
from pathlib import Path

from playwright.sync_api import TimeoutError as PlaywrightTimeout
from playwright.sync_api import expect, sync_playwright

BASE = os.environ.get("ESTADISTICA_URL", "http://localhost:8092")
APP = f"{BASE}/index.php/apps/estadistica/"
CONTAINER = os.environ.get("ESTADISTICA_CONTAINER", "estadistica-dev-nextcloud-1")
DB_CONTAINER = os.environ.get("ESTADISTICA_DB_CONTAINER", "estadistica-dev-db-1")
ADMIN, ADMIN_PASSWORD = "admin", "admin"
SHOTS = Path(__file__).parent / ".browser-check"

RUN = uuid.uuid4().hex[:6]
YEAR = 2009
CODE = f"BC{RUN}"
READER = f"lector-{RUN}"
READER_PASSWORD = secrets.token_urlsafe(18) + "Aa1!"

# The local establishment and two others, all fabricated (acceptance a2).
LOCAL = "900001"
# (estab, mes, col01): the other two establishments' rows must never reach a screen.
ROWS = [(900001, 1, 4), (900001, 2, 6), (900002, 1, 3), (900002, 2, 5), (900003, 1, 2)]

# The metas rows sit in 2026, the year whose shipped seed names their códigos:
METAS_YEAR = 2026  # the shipped 2026 seed's Meta VI: A0200002 over A0200001, col06
# (código, mes, col06): 5 de 8 by February.
METAS_ROWS = [
    ("A0200002", 1, 3),
    ("A0200001", 1, 4),
    ("A0200002", 2, 2),
    ("A0200001", 2, 4),
]

# Its catálogo, as Catalog::tree serves it: one hoja, one sección, one column.
HOJA, SECCION, PRESTACION = "BC", "SECCIÓN A: NAVEGADOR", f"Prueba del navegador {RUN}"
# Nextcloud keeps the navigation open from 1024 px: the narrowest desktop.
NARROWEST_DESKTOP = {"width": 1024, "height": 768}

SPEC = {
    "fuente": "rem-a",
    "periodo": {"desde": f"{YEAR}-01", "hasta": f"{YEAR}-02"},
    "filtros": {"codigos": [CODE], "columnas": ["col01"]},
    "agrupar": ["mes"],
    "metrica": "promedio_establecimiento",
    "comparar": {"nacional": True},
}

# The navigation's views, in its order: the chunk each fetches when it first
# opens, and what it shows once it has its figures.
VIEWS = [
    ("Resumen", "resumen", ".estadistica-resumen__meta"),
    ("Metas Sanitarias", "metas", ".estadistica-goals h2"),
    ("Planillas REM", "planillas", ".estadistica-forms__grid"),
    # Its steps, or «Todavía no hay cifras REM» on an instance that has loaded none.
    (
        "Consultar",
        "consultar",
        ".estadistica-builder :is(.estadistica-builder__steps, .empty-content)",
    ),
    (
        "Preguntas",
        "preguntas",
        f".estadistica-questions__item strong:text-is('Navegador {RUN}')",
    ),
    ("Tableros", "tableros", ".estadistica-dashboards__picker"),
    ("Configuración", "configuracion", ".estadistica-settings__table"),
]
SETTINGS = "Ajustes de Estadística"

MONTHS = [
    "enero",
    "febrero",
    "marzo",
    "abril",
    "mayo",
    "junio",
    "julio",
    "agosto",
    "septiembre",
    "octubre",
    "noviembre",
    "diciembre",
]


def occ(*args, env=None, check=True):
    command = ["docker", "exec", "-u", "www-data"]
    for key, value in (env or {}).items():
        command += ["-e", f"{key}={value}"]
    result = subprocess.run(
        [*command, CONTAINER, "php", "occ", *args],
        capture_output=True,
        text=True,
        timeout=120,
        check=False,
    )
    if check and result.returncode != 0:
        raise RuntimeError(
            f"occ {' '.join(args)} failed: {result.stdout}{result.stderr}"
        )
    return result


def psql(sql):
    subprocess.run(
        [
            "docker",
            "exec",
            "-i",
            DB_CONTAINER,
            "psql",
            "-v",
            "ON_ERROR_STOP=1",
            "-q",
            "-U",
            "nextcloud",
            "-d",
            "nextcloud",
        ],
        input=sql,
        text=True,
        check=True,
        timeout=60,
    )


def ocs(method, path, token, body=None):
    """One OCS call as ADMIN with an app password; the payload inside the envelope."""
    request = urllib.request.Request(
        f"{BASE}/ocs/v2.php/apps/estadistica/api/v1/{path}",
        method=method,
        data=None if body is None else json.dumps(body).encode(),
        headers={
            "Authorization": "Basic "
            + base64.b64encode(f"{ADMIN}:{token}".encode()).decode(),
            "OCS-APIRequest": "true",
            "Accept": "application/json",
            "Content-Type": "application/json",
        },
    )
    with urllib.request.urlopen(request, timeout=30) as response:
        return json.load(response)["ocs"]["data"]


def in_files(method, name, token, content=None):
    """One WebDAV call on a file at the root of ADMIN's Files, with an app password."""
    request = urllib.request.Request(
        f"{BASE}/remote.php/dav/files/{ADMIN}/{urllib.parse.quote(name)}",
        method=method,
        data=None
        if content is None
        else content
        if isinstance(content, bytes)
        else content.encode(),
        headers={
            "Authorization": "Basic "
            + base64.b64encode(f"{ADMIN}:{token}".encode()).decode()
        },
    )
    with urllib.request.urlopen(request, timeout=30):
        pass


def es_cl(value):
    """formatValue (src/charts.js): es-CL, at most one decimal. The figures here stay under 1000."""
    text = f"{round(float(value), 1):.1f}"
    return text[:-2] if text.endswith(".0") else text.replace(".", ",")


def month_name(year_month):
    year, month = year_month.split("-")
    return f"{MONTHS[int(month) - 1]} de {year}"


def dismiss_first_run_wizard():
    """Nextcloud's welcome modal swallows every click on a fresh instance (territorio's lesson)."""
    for args in (
        ["app:disable", "firstrunwizard"],
        ["user:setting", ADMIN, "firstrunwizard", "show", "0"],
    ):
        occ(*args, check=False)


FIRST_LOG_IN_MS = 90_000


def log_in(page, user, password):
    page.goto(APP, wait_until="domcontentloaded")
    if "/login" in page.url:
        page.wait_for_selector("#user", timeout=30_000)
        page.fill("#user", user)
        page.fill("#password", password)
        # A user's first log-in does Nextcloud's first-run work (home folder, app hooks) before the redirect; on a
        # loaded host that took longer than 30 s, so the log-in gets its own budget.
        page.click('button[type="submit"]', timeout=FIRST_LOG_IN_MS)
        page.wait_for_url(f"{APP}**", timeout=FIRST_LOG_IN_MS)


# Nextcloud's own noise on a fresh instance, not the app's: the header asks for
# the person's user status before one exists, gets a 404, and logs it twice
# (measured on nextcloud:34.0.4). Matched by where it came from, so a 404 of
# the app's own still fails the check.
CORE_NOISE = ("/ocs/v2.php/apps/user_status/api/", "Failed to load user status")

# What was let through as CORE_NOISE, said at the end: an ignored line is never silent.
IGNORED = []

# The refusals a step asks for on purpose, by URL: GET tableros/<id>
# for a tablero the server doesn't have (#128) and PUT preguntas/<id> for a pregunta deleted meanwhile (#130), which
# the browser logs as a failed resource; and, until archivo_in_consultar's end only, its GET fuentes/<id>, POST
# consultas and POST preguntas (#138), configuracion_page's refused PUT admin/goals (#206) and formularios_page's refused,
# aborted and already-held loads of admin/forms (#209), and permisos_page's refused and aborted admin/planillas (#207). Let through as IGNORED is, and said at the end with it.
ASKED_REFUSALS = []


def console_errors(page):
    """Everything logged as an error, with where it came from; stacks, not just messages (territorio's).
    And every CSP violation: the page reports each one through a listener added before its own scripts."""
    found = []
    page.expose_function(
        "reportViolation", lambda text: found.append(f"CSP violation: {text}")
    )
    page.add_init_script(
        "document.addEventListener('securitypolicyviolation', (e) => window.reportViolation("
        "`${e.effectiveDirective} blocked ${e.blockedURI} [${e.sourceFile}:${e.lineNumber}]`))"
    )

    def console(message):
        text = f"{message.text} [{message.location.get('url', '')}]"
        if message.type != "error":
            return
        if any(noise in text for noise in (*CORE_NOISE, *ASKED_REFUSALS)):
            IGNORED.append(text)
        else:
            found.append(text)

    page.on("console", console)
    page.on("pageerror", lambda e: found.append((e.stack or str(e))[:2000]))
    return found


def chunks_fetched(page):
    """The names of the app's js/ files the page fetched and got."""
    fetched = set()
    page.on(
        "response",
        lambda r: (
            fetched.add(r.url.split("/js/")[-1].split("?")[0])
            if "/estadistica/js/" in r.url and r.ok
            else None
        ),
    )
    return fetched


def navigation_entry(page, name):
    return page.locator(".app-navigation").get_by_role("link", name=name, exact=True)


def title_clears_the_toggle(page, where):
    """The view's title sits beside NcAppNavigation's toggle, not under it."""
    toggle = page.locator("button.app-navigation-toggle").bounding_box()
    title = page.locator(".estadistica-heading h2").bounding_box()
    overlaps = (
        toggle["x"] < title["x"] + title["width"]
        and title["x"] < toggle["x"] + toggle["width"]
        and toggle["y"] < title["y"] + title["height"]
        and title["y"] < toggle["y"] + toggle["height"]
    )
    return [f"{where}: the title sits under the navigation toggle"] if overlaps else []


def says(scope, where, text, what, exact=True):
    """[] once `scope` (the page or a section of it) shows `text` (within a longer text, unless `exact`), else the
    failure naming `what`. archivo_in_consultar keeps each refusal it waits on here an ASKED_REFUSALS entry until its
    own end, since the browser can log the refusal after `text` shows."""
    try:
        scope.get_by_text(text, exact=exact).wait_for(timeout=30_000)
        return []
    except PlaywrightTimeout:
        return [f"{where}: {what} does not say «{text}»"]


# A wait's text written on screen, a gerund and an ellipsis: no wait shows one, its spinner's label says it (#255).
LOADING_TEXT = re.compile(r"\b\w+(ando|endo)\b[^.]*…")


@contextmanager
def unanswered(page, pattern):
    """`pattern`'s requests stay unanswered inside the block, for a step to look at the wait. They are aborted at its
    end, and so is any later one until the caller unroutes `pattern`."""
    routes = []
    page.route(pattern, lambda route: routes.append(route))
    yield
    page.route(pattern, lambda route: route.abort())
    for route in routes:
        route.abort()


def spinner_shows(page, where, label):
    """[] once the page shows the shared spinner named `label`, its ring of 32 px (an icon of 38), and no wait's text on
    screen (#255), else the failures."""
    spinner = page.get_by_role("img", name=label, exact=True)
    try:
        spinner.wait_for(timeout=30_000)
    except PlaywrightTimeout:
        return [f"{where}: no spinner is named «{label}»"]
    failures = []
    if (size := spinner.locator("svg").get_attribute("width")) != "38":
        failures.append(
            f"{where}: the icon of the spinner «{label}» is {size} px, not 38"
        )
    # The app's own area: Nextcloud's bar holds loading texts of its own.
    area = page.locator(".app-content, #app-content")
    if shown := area.get_by_text(LOADING_TEXT).filter(visible=True).all_inner_texts():
        failures.append(f"{where}: the wait «{label}» shows the text {shown}")
    return failures


def centred(page, where, label):
    """[] when the spinner named `label` is in the middle of the content area under the view's title, as Nextcloud's
    Files draws its own (#255), else the failure. A spinner that is not there is spinner_shows's failure."""
    spinner = page.get_by_role("img", name=label, exact=True).locator("svg")
    if spinner.count() == 0:
        return []
    title = page.locator(".estadistica-heading").bounding_box()
    area = page.locator(".app-content").bounding_box()
    ring = spinner.bounding_box()
    top = title["y"] + title["height"]
    off = (
        ring["x"] + ring["width"] / 2 - (area["x"] + area["width"] / 2),
        ring["y"] + ring["height"] / 2 - (top + area["y"] + area["height"]) / 2,
    )
    if max(map(abs, off)) > 8:
        return [f"{where}: the spinner «{label}» is {off} px off the view's middle"]
    return []


def busy(button, where, label):
    """[] while `button` works as a busy button does (#255): disabled, its label `label` kept, and the 20 px spinner
    as its icon; else the failure."""
    try:
        expect(button).to_be_disabled()
        expect(button.locator(".button-vue__text")).to_have_text(label)
        expect(button.locator(".button-vue__icon svg[width='20']")).to_be_visible()
    except AssertionError:
        return [
            f"{where}: «{label}» is not disabled, under its label, with the 20 px spinner while it works"
        ]
    return []


# An Archivo de la unidad as GET ingests answers it when its file is gone and its last read was refused: no step of
# the section's own reaches that state, so a page.route adds it to the answer.
REFUSED_ARCHIVO = {
    "id": "archivo-999999999",
    "nombre": f"Refusado {RUN}",
    "path": None,
    "mtime": 1790000000,
    "fecha_corte": "2026-02",
    "filas": 4,
    "rechazo": "Fila 3, columna «controles»: «diez» es texto.",
    "rechazado_el": 1790000000,
    "dimensiones": ["sector"],
    "numericas": ["controles"],
}


# GET fuentes, as page.route matches it, and not GET fuentes/<id>.
FUENTES = "**/api/v1/fuentes*"


def archivos_section(page):
    """The admin page's «Archivos de la unidad» section."""
    return page.locator(
        ".settings-section",
        has=page.get_by_role("heading", name="Archivos de la unidad"),
    )


def pick_in_files(page, *paths):
    """The platform's file picker replaced to hand over `paths`, one per opening, as a person's picks in Files do; the
    last one again on every later opening."""
    page.evaluate(
        "(paths) => { window.OC.dialogs.filepicker = (title, callback) => callback(paths.length > 1 ? paths.shift() : paths[0]) }",
        list(paths),
    )


def unit_files(page, where, token):
    """«Archivos de la unidad» (#136): the sample the section offers registers under a name, GET fuentes lists it with
    its columns, and «Quitar» removes it once its dialog names the preguntas that ask it (removal_names_preguntas); a
    file of the wrong shape, and one the identifier guard refuses (#137), are refused with the server's reason. Each
    call outside the controls refuses too: POST and DELETE admin/archivos and GET admin/archivos/<id>/preguntas
    aborted, the platform's picker missing (it is
    replaced to hand over a path, as a person's pick does), and GET ingests answering a refused archivo whose file is
    gone."""
    failures = []
    bad, sample, nombre = (
        f"mal-{RUN}-{where}.csv",
        f"ejemplo-{RUN}-{where}.csv",
        f"Ejemplo {RUN} {where}",
    )
    person = f"persona-{RUN}-{where}.csv"
    in_files("PUT", bad, token, "mes;controles\n2026-01;4\n2026-02;diez\n2026-03;6\n")
    in_files("PUT", person, token, "mes;sector;controles\n2026-01;12.345.678-5;4\n")
    try:
        page.goto(f"{BASE}/index.php/settings/admin/estadistica")
        section = archivos_section(page)
        with page.expect_download() as download:
            section.get_by_role("link", name="Descargar un archivo de ejemplo").click()
        sample_text = Path(download.value.path()).read_text()
        in_files("PUT", sample, token, sample_text)
        nombre_field = section.get_by_label("Nombre de la fuente")
        choose = section.get_by_role("button", name="Elegir el CSV o XLSX en Archivos…")

        def register(path, name):
            pick_in_files(page, path)
            nombre_field.fill(name)
            choose.click()

        ASKED_REFUSALS.append("/apps/estadistica/admin/archivos]")
        register(f"/{bad}", f"Mal {RUN}")
        failures += says(
            section,
            where,
            "Fila 3, columna «controles»: «diez» es texto en una columna de números, que "
            "lleva solo números o celdas en blanco. Nada se guardó.",
            "a file of the wrong shape",
        )
        register(f"/{person}", f"Persona {RUN}")
        failures += says(
            section,
            where,
            "Fila 2, columna «sector»: lleva un RUT. Estadística no guarda datos de "
            "personas. Nada se guardó.",
            "a file holding a RUT",
        )

        register(f"/{sample}", nombre)
        row = section.locator("tr", has_text=nombre)
        row.wait_for(timeout=30_000)
        cells = row.locator("td").all_inner_texts()
        if [cells[0], cells[1], cells[3], cells[4]] != [
            nombre,
            f"/{sample}",
            "febrero de 2026",
            "suma controles, inasistencias; por sector.",
        ]:
            failures.append(f"{where}: the registered sample shows {cells}")
        fuente = next(
            (f for f in ocs("GET", "fuentes", token) if f["nombre"] == nombre), {}
        )
        if (fuente.get("tipo"), fuente.get("fecha_corte"), fuente.get("archivo")) != (
            "archivo",
            "2026-02",
            {
                "rechazo": None,
                "rechazado_el": None,
                "dimensiones": ["sector"],
                "numericas": ["controles", "inasistencias"],
            },
        ):
            failures.append(f"{where}: GET fuentes lists the sample as {fuente}")
        page.screenshot(path=str(SHOTS / f"archivos-{where}.png"), full_page=True)
        failures += archivo_in_consultar(page, where, token, fuente)
        page.goto(f"{BASE}/index.php/settings/admin/estadistica")
        failures += read_now(page, where, token, sample, sample_text, fuente)

        page.route("**/apps/estadistica/admin/archivos", lambda route: route.abort())
        register(f"/{sample}", f"Otra {RUN}")
        failures += says(
            section,
            where,
            "No se pudo registrar el archivo. Revisa la conexión e inténtalo de nuevo.",
            "a POST that never arrives",
        )
        page.unroute("**/apps/estadistica/admin/archivos")
        removal, asking = (
            f"**/apps/estadistica/admin/archivos/{fuente.get('id')}",
            f"**/apps/estadistica/admin/archivos/{fuente.get('id')}/preguntas",
        )
        ASKED_REFUSALS.extend(
            [
                f"/apps/estadistica/admin/archivos/{fuente.get('id')}]",
                f"/apps/estadistica/admin/archivos/{fuente.get('id')}/preguntas]",
            ]
        )
        page.route(asking, lambda route: route.abort())
        section.get_by_role("button", name=f"Quitar la fuente «{nombre}»").click()
        failures += says(
            section,
            where,
            "No se pudieron leer las preguntas de la fuente. Revisa la conexión e inténtalo de nuevo.",
            "a GET preguntas that never arrives",
        )
        page.unroute(asking)
        page.route(removal, lambda route: route.abort())
        section.get_by_role("button", name=f"Quitar la fuente «{nombre}»").click()
        failures += says(
            page.get_by_role("dialog", name="Quitar la fuente"),
            where,
            f"¿Quitar la fuente «{nombre}» y sus cifras? Ninguna pregunta la consulta.",
            "«Quitar» on a fuente no pregunta asks",
        )
        page.get_by_role("dialog", name="Quitar la fuente").get_by_role(
            "button", name="Quitar la fuente"
        ).click()
        failures += says(
            section,
            where,
            "No se pudo quitar la fuente. Revisa la conexión e inténtalo de nuevo.",
            "a DELETE that never arrives",
        )
        page.unroute(removal)
        page.evaluate("() => { delete window.OC.dialogs.filepicker }")
        nombre_field.fill(f"Otra {RUN}")
        choose.click()
        failures += says(
            section,
            where,
            "Esta versión de Nextcloud no ofrece el selector de archivos.",
            "a missing picker",
        )

        failures += removal_names_preguntas(page, where, token, fuente)

        def with_a_refused_archivo(route):
            response = route.fetch()
            route.fulfill(
                response=response,
                json={**response.json(), "archivos": [REFUSED_ARCHIVO]},
            )

        page.route("**/apps/estadistica/admin/ingests", with_a_refused_archivo)
        page.goto(f"{BASE}/index.php/settings/admin/estadistica")
        failures += says(
            section,
            where,
            REFUSED_ARCHIVO["rechazo"],
            "an archivo whose last read was refused",
            exact=False,
        )
        failures += says(
            section, where, "El archivo ya no está.", "an archivo whose file is gone"
        )
        page.unroute("**/apps/estadistica/admin/ingests")
    finally:
        for name in (bad, person, sample):
            try:
                in_files("DELETE", name, token)
            except urllib.error.HTTPError:
                pass
        psql(
            f"DELETE FROM oc_estadistica_archivo_cifra WHERE file_id IN (SELECT file_id FROM oc_estadistica_archivo WHERE nombre LIKE '%{RUN}%');"
            f"DELETE FROM oc_estadistica_archivo WHERE nombre LIKE '%{RUN}%';"
        )
    return failures


def removal_names_preguntas(page, where, token, fuente):
    """«Quitar» on the registered sample's fuente (#141), two preguntas asking it and one on a tablero: the dialog names
    both, the most recently changed first, and once confirmed the row and GET fuentes' entry go, the preguntas stay,
    and the tablero card, with no figures, and the pregunta seen in Preguntas say «La fuente ya no existe.» in a warning
    note. A card whose GET fuentes never arrives asks its consulta and shows that refusal in its error note."""
    failures = []
    section, nombre = archivos_section(page), fuente.get("nombre")
    spec = {
        "fuente": fuente.get("id"),
        "periodo": {"desde": "2026-01", "hasta": "2026-02"},
        "filtros": {"columnas": ["controles"]},
    }
    titulos = [f"Quitada {RUN} {where} {n}" for n in (1, 2)]
    preguntas = [
        ocs(
            "POST",
            "preguntas",
            token,
            {"titulo": titulo, "consulta": spec, "tipo": "tabla"},
        )
        for titulo in titulos
    ]
    tablero = ocs(
        "POST",
        "tableros",
        token,
        {
            "titulo": f"Tablero {titulos[0]}",
            "tarjetas": [{"pregunta": preguntas[0]["id"]}],
        },
    )
    # Let through only once GET fuentes is refused below: until then a card over the removed fuente asks nothing.
    refusals = ["/api/v1/fuentes]", "/api/v1/consultas]"]
    try:
        page.reload()
        section.get_by_role("button", name=f"Quitar la fuente «{nombre}»").click()
        dialog = page.get_by_role("dialog", name="Quitar la fuente")
        failures += says(
            dialog,
            where,
            f"¿Quitar la fuente «{nombre}» y sus cifras? Estas preguntas la consultan, y dirán "
            f"«La fuente ya no existe.»: «{titulos[1]}», «{titulos[0]}».",
            "«Quitar» on a fuente two preguntas ask",
        )
        dialog.get_by_role("button", name="Quitar la fuente").click()
        try:
            section.locator("tr", has_text=nombre).wait_for(
                state="detached", timeout=30_000
            )
        except PlaywrightTimeout:
            failures.append(f"{where}: «Quitar» left the sample listed")
        if any(f["nombre"] == nombre for f in ocs("GET", "fuentes", token)):
            failures.append(f"{where}: GET fuentes still lists the removed sample")
        if {p["titulo"] for p in ocs("GET", "preguntas", token)} & set(titulos) != set(
            titulos
        ):
            failures.append(
                f"{where}: removing the fuente removed a pregunta that asks it"
            )
        open_address(page, f"#/tableros/{tablero['id']}")
        card = page.locator(".estadistica-card")
        # The warning note a card over a deleted pregunta shows, not the error note of a refused consulta.
        failures += says(
            card.locator(".notecard--warning"),
            where,
            "La fuente ya no existe.",
            "a card over a removed fuente's warning note",
        )
        if card.locator(".estadistica-answer__table").count() > 0:
            failures.append(f"{where}: a card over a removed fuente shows figures")
        page.screenshot(
            path=str(SHOTS / f"{where}-tablero-fuente-quitada.png"), full_page=True
        )
        navigation_entry(page, "Preguntas").click()
        page.get_by_role("button", name=f"Ver la pregunta «{titulos[1]}»").click()
        item = page.locator(".estadistica-questions__item", has_text=titulos[1])
        failures += says(
            item.locator(".notecard--warning"),
            where,
            "La fuente ya no existe.",
            "a pregunta over a removed fuente in Preguntas",
        )
        ASKED_REFUSALS.extend(refusals)
        page.route(FUENTES, lambda route: route.abort())
        open_address(page, f"#/tableros/{tablero['id']}")
        failures += says(
            card.locator(".notecard--error"),
            where,
            "La fuente ya no existe.",
            "a card over a removed fuente whose GET fuentes never arrives, asking its consulta,",
        )
        page.unroute(FUENTES)
    finally:
        for refusal in refusals:
            if refusal in ASKED_REFUSALS:
                ASKED_REFUSALS.remove(refusal)
        # Off the tablero first, so nothing open asks for it once it is deleted.
        page.goto("about:blank")
        ocs("DELETE", f"tableros/{tablero['id']}", token)
        # Through the database: DELETE preguntas' write limit is main()'s, whose clean-up spends it in one burst.
        psql(
            f"DELETE FROM oc_estadistica_question WHERE title LIKE 'Quitada {RUN} {where}%';"
        )
    return failures


def read_now(page, where, token, sample, sample_text, fuente):
    """«Leer ahora» (#140) on the registered sample's fuente, its page open: a version saved over the sample with text
    in a number column is read at once and refused, its reason and time shown in the section, in GET fuentes and in
    Consultar, while the last good read's cifras stay; a good version read then replaces them. A call outside the
    controls refuses too: POST admin/archivos/<id>/leer aborted."""
    failures = []
    section = archivos_section(page)
    row = section.locator("tr", has_text=fuente.get("nombre"))
    read = section.get_by_role(
        "button", name=f"Leer ahora la fuente «{fuente.get('nombre')}»"
    )
    reason = (
        "Fila 3, columna «controles»: «diez» es texto en una columna de números, que lleva solo números o celdas "
        "en blanco. Nada se guardó."
    )
    leer = f"**/apps/estadistica/admin/archivos/{fuente.get('id')}/leer"

    ASKED_REFUSALS.append(f"/apps/estadistica/admin/archivos/{fuente.get('id')}/leer]")
    page.route(leer, lambda route: route.abort())
    read.click()
    failures += says(
        section,
        where,
        "No se pudo leer el archivo. Revisa la conexión e inténtalo de nuevo.",
        "a POST leer that never arrives",
    )
    page.unroute(leer)

    in_files(
        "PUT",
        sample,
        token,
        "mes;sector;controles;inasistencias\n2026-01;Norte;120;8\n2026-02;Norte;diez;5\n"
        "2026-03;Sur;102;4\n",
    )
    read.click()
    failures += says(row, where, reason, "a refused version read now", exact=False)
    if not row.locator("td").nth(4).inner_text().startswith("Lectura del "):
        failures.append(
            f"{where}: the refused version shows no time: {row.locator('td').nth(4).inner_text()}"
        )
    if row.locator("td").nth(3).inner_text() != "febrero de 2026":
        failures.append(
            f"{where}: a refused version left the cifras up to {row.locator('td').nth(3).inner_text()}"
        )
    listed = next(
        (f for f in ocs("GET", "fuentes", token) if f["id"] == fuente.get("id")), {}
    )
    archivo = listed.get("archivo") or {}
    if (
        listed.get("fecha_corte"),
        archivo.get("rechazo"),
        type(archivo.get("rechazado_el")),
    ) != ("2026-02", reason, int):
        failures.append(f"{where}: GET fuentes lists the refused version as {listed}")
    page.screenshot(path=str(SHOTS / f"archivos-rechazo-{where}.png"), full_page=True)
    open_address(page, "#/consultar")
    failures += says(
        page.locator(".estadistica-sources"),
        where,
        reason,
        "Consultar's Datos, of a refused version",
        exact=False,
    )

    page.goto(f"{BASE}/index.php/settings/admin/estadistica")
    in_files("PUT", sample, token, sample_text + "2026-03;Norte;140;6\r\n")
    read.click()
    failures += says(row, where, "marzo de 2026", "a good version read now")
    if (
        row.locator("td").nth(4).inner_text()
        != "suma controles, inasistencias; por sector."
    ):
        failures.append(
            f"{where}: the good version read now shows {row.locator('td').nth(4).inner_text()}"
        )
    return failures


def workbook(sheets):
    """An XLSX of `sheets` (name → rows of cells, row 1 first): a str is an inline string, a number a number."""

    def cell(value):
        if isinstance(value, str):
            return f'<c t="inlineStr"><is><t>{value}</t></is></c>'
        return f"<c><v>{value}</v></c>"

    main = "http://schemas.openxmlformats.org/spreadsheetml/2006/main"
    relationships = (
        "http://schemas.openxmlformats.org/officeDocument/2006/relationships"
    )
    body = io.BytesIO()
    with zipfile.ZipFile(body, "w") as xlsx:
        entries, targets = "", ""
        for n, (name, rows) in enumerate(sheets.items(), start=1):
            data = "".join(
                f'<row r="{r}">{"".join(cell(v) for v in row)}</row>'
                for r, row in enumerate(rows, start=1)
            )
            xlsx.writestr(
                f"xl/worksheets/sheet{n}.xml",
                f'<worksheet xmlns="{main}"><sheetData>{data}</sheetData></worksheet>',
            )
            entries += f'<sheet name="{name}" sheetId="{n}" r:id="rId{n}"/>'
            targets += f'<Relationship Id="rId{n}" Type="{relationships}/worksheet" Target="worksheets/sheet{n}.xml"/>'
        xlsx.writestr(
            "xl/workbook.xml",
            f'<workbook xmlns="{main}" xmlns:r="{relationships}"><sheets>{entries}</sheets></workbook>',
        )
        xlsx.writestr(
            "xl/_rels/workbook.xml.rels",
            f'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">{targets}</Relationships>',
        )
    return body.getvalue()


def unit_workbook(page, where, token):
    """An XLSX Archivo de la unidad (#139): picking it lists the workbook's sheets with the first chosen, and the sheet
    the admin picks instead is the one registered and GET fuentes lists. Each call outside the controls refuses too:
    GET admin/archivos/hojas aborted, and answering a sheet the workbook lacks, whose POST the server refuses with its
    reason."""
    failures = []
    libro, nombre = f"libro-{RUN}-{where}.xlsx", f"Libro {RUN} {where}"
    in_files(
        "PUT",
        libro,
        token,
        workbook(
            {
                "Portada": [["mes", "altas"], ["2026-05", 4]],
                "Controles": [
                    ["mes", "sector", "controles"],
                    ["2026-01", "Norte", 3],
                    ["2026-02", "Sur", 5.5],
                ],
            }
        ),
    )
    hojas = "**/apps/estadistica/admin/archivos/hojas?*"
    try:
        page.goto(f"{BASE}/index.php/settings/admin/estadistica")
        section = archivos_section(page)
        pick_in_files(page, f"/{libro}")
        section.get_by_label("Nombre de la fuente").fill(nombre)
        pick = section.get_by_role("button", name="Elegir el CSV o XLSX en Archivos…")
        register = section.get_by_role("button", name="Registrar la hoja")

        # GET admin/archivos/hojas and POST admin/archivos, refused below: let through, as unit_files's refusals are.
        ASKED_REFUSALS.extend(
            [
                "/apps/estadistica/admin/archivos/hojas?path=",
                "/apps/estadistica/admin/archivos]",
            ]
        )
        page.route(hojas, lambda route: route.abort())
        pick.click()
        failures += says(
            section,
            where,
            "No se pudieron leer las hojas del archivo. Revisa la conexión e inténtalo de "
            "nuevo.",
            "sheets that never arrive",
        )
        page.unroute(hojas)
        page.route(hojas, lambda route: route.fulfill(json=["Borrada"]))
        pick.click()
        register.click()
        failures += says(
            section,
            where,
            "El archivo no tiene una hoja «Borrada». Nada se guardó.",
            "a sheet the workbook lacks",
        )
        page.unroute(hojas)

        pick.click()
        shown = section.locator(".vs__selected").first
        shown.wait_for(timeout=30_000)
        if shown.inner_text().strip() != "Portada":
            failures.append(
                f"{where}: the sheet chosen first is «{shown.inner_text().strip()}», not the workbook's first"
            )
        choose(page, "Hoja", "Controles")
        register.click()
        row = section.locator("tr", has_text=nombre)
        row.wait_for(timeout=30_000)
        cells = row.locator("td").all_inner_texts()
        if [cells[1], cells[3], cells[4]] != [
            f"/{libro}",
            "febrero de 2026",
            "suma controles; por sector.",
        ]:
            failures.append(f"{where}: the registered sheet shows {cells}")
        fuente = next(
            (f for f in ocs("GET", "fuentes", token) if f["nombre"] == nombre), {}
        )
        if fuente.get("archivo") != {
            "rechazo": None,
            "rechazado_el": None,
            "dimensiones": ["sector"],
            "numericas": ["controles"],
        }:
            failures.append(f"{where}: GET fuentes lists the sheet as {fuente}")
        if register.count() != 0:
            failures.append(
                f"{where}: «Registrar la hoja» stays after the sheet registered"
            )
        page.screenshot(path=str(SHOTS / f"archivos-xlsx-{where}.png"), full_page=True)
    finally:
        in_files("DELETE", libro, token)
        psql(
            f"DELETE FROM oc_estadistica_archivo_cifra WHERE file_id IN (SELECT file_id FROM oc_estadistica_archivo WHERE nombre = '{nombre}');"
            f"DELETE FROM oc_estadistica_archivo WHERE nombre = '{nombre}';"
        )
    return failures


def archivo_in_consultar(page, where, token, fuente):
    """An Archivo de la unidad in Consultar (#138), given the registered sample's fuente: offered in Datos under its
    name, its «controles» summed for sector «Norte», grouped by month and by its dimension «sector» (which Resumir
    offers), show POST consultas' figures, and saved as a pregunta, its card on a tablero shows them too. Each call outside the controls says so: GET fuentes/<id> aborted, GET fuentes
    offering a number column the file lacks (which POST consultas refuses), and POST preguntas aborted."""
    failures = []
    spec = {
        "fuente": fuente.get("id"),
        "periodo": {"desde": "2026-01", "hasta": "2026-02"},
        "filtros": {"dimensiones": {"sector": ["Norte"]}, "columnas": ["controles"]},
        "agrupar": ["mes", "sector"],
        "metrica": "suma",
    }
    expected = {
        f"{month_name(point['grupo'][0])} · {point['grupo'][1]}": (
            es_cl(point["valor"]),
        )
        for point in ocs("POST", "consultas", token, {"consulta": spec})["series"][
            "local"
        ]
    }
    if expected != {
        "enero de 2026 · Norte": ("120",),
        "febrero de 2026 · Norte": ("131",),
    }:
        failures.append(
            f"{where}: POST consultas answers the sample's Norte controles as {expected}"
        )
    titulo = f"Archivo {RUN} {where}"
    tablero = None
    columns, preguntas = (
        f"**/api/v1/fuentes/{fuente.get('id')}*",
        "**/api/v1/preguntas*",
    )

    def with_a_column_it_lacks(route):
        response = route.fetch()
        body = response.json()
        for listed in body["ocs"]["data"]:
            if listed["id"] == fuente.get("id"):
                listed["archivo"]["numericas"].append("altas")
        route.fulfill(response=response, json=body)

    # GET fuentes/<id>, POST consultas and POST preguntas, refused below: the browser can log each one after the page
    # says so, so each stays let through until this step's end.
    refusals = [
        f"/api/v1/fuentes/{fuente.get('id')}",
        "/api/v1/consultas]",
        "/api/v1/preguntas]",
    ]

    def ask_norte(column):
        page.get_by_text(fuente.get("nombre"), exact=True).click()
        choose(page, "Columnas que se suman", column)
        choose(page, "sector (vacío: todos)", "Norte")
        choose(page, "Agrupar por (hasta 2)", "sector")
        page.get_by_role("button", name="Consultar", exact=True).click()

    ASKED_REFUSALS.extend(refusals)
    try:
        page.route(FUENTES, with_a_column_it_lacks)
        with unanswered(page, columns):
            open_address(page, "#/consultar")
            page.get_by_text(fuente.get("nombre"), exact=True).click()
            failures += spinner_shows(page, where, "Cargando las columnas del archivo…")
        failures += says(
            page,
            where,
            "No se pudieron leer las columnas del archivo. Inténtalo de nuevo.",
            "its columns that never arrive",
        )
        page.unroute(columns)
        page.get_by_text("REM Serie A", exact=True).click()
        ask_norte("altas")
        failures += says(
            page,
            where,
            "El archivo no tiene una columna de números «altas»: tiene controles o inasistencias.",
            "a number column the file lacks",
        )
        page.unroute(FUENTES)

        open_address(page, "#/consultar")
        ask_norte("controles")
        rows = page.locator(
            ".estadistica-builder__answer .estadistica-answer__table tbody tr"
        )
        rows.first.wait_for(timeout=30_000)
        if (shown := card_figures(rows)) != expected:
            failures.append(
                f"{where}: Consultar shows the archivo's {shown}, the API answers {expected}"
            )
        page.screenshot(
            path=str(SHOTS / f"{where}-consultar-archivo.png"), full_page=True
        )

        page.get_by_label("Título de la pregunta").fill(titulo)
        page.route(preguntas, lambda route: route.abort())
        page.get_by_role("button", name="Guardar como pregunta").click()
        failures += says(
            page,
            where,
            "No se pudo guardar la pregunta. Inténtalo de nuevo.",
            "a POST preguntas that never arrives",
        )
        page.unroute(preguntas)
        page.get_by_role("button", name="Guardar como pregunta").click()
        page.get_by_text(f"«{titulo}» quedó guardada en Preguntas.").wait_for(
            timeout=30_000
        )
        pregunta = next(
            p for p in ocs("GET", "preguntas", token) if p["titulo"] == titulo
        )
        tablero = ocs(
            "POST",
            "tableros",
            token,
            {
                "titulo": f"Tablero {titulo}",
                "tarjetas": [{"pregunta": pregunta["id"], "ancho": 3}],
            },
        )
        if (
            shown := card_figures(open_the_tablero(page, f"Tablero {titulo}"))
        ) != expected:
            failures.append(
                f"{where}: the archivo's card shows {shown}, the API answers {expected}"
            )
        page.screenshot(
            path=str(SHOTS / f"{where}-tablero-archivo.png"), full_page=True
        )
    finally:
        for refusal in refusals:
            ASKED_REFUSALS.remove(refusal)
        page.unroute_all()
        if tablero is not None:
            ocs("DELETE", f"tableros/{tablero['id']}", token)
        # Through the database: DELETE preguntas' write limit is main()'s, whose clean-up spends it in one burst.
        psql(f"DELETE FROM oc_estadistica_question WHERE title = '{titulo}';")
    return failures


def admin_fits_a_phone(page):
    """Administración → Estadística on a phone (#22): every table fits its section or scrolls inside it, and the
    page, which Nextcloud scrolls in its .app-content, never scrolls sideways. The archivos table shows only with an
    archivo, so GET ingests answers one more."""

    def with_a_refused_one(route):
        response = route.fetch()
        body = response.json()
        body["archivos"].append(REFUSED_ARCHIVO)
        route.fulfill(response=response, json=body)

    page.route("**/apps/estadistica/admin/ingests", with_a_refused_one)
    page.goto(f"{BASE}/index.php/settings/admin/estadistica")
    for shown in (
        ".estadistica-admin__archivos",
        "input[aria-label='Mujeres de 0 a 9 años']",
    ):
        page.locator(shown).first.wait_for(timeout=30_000)
    # Nextcloud scrolls the page in its .app-content, which a full-page screenshot does not reach.
    page.locator(".estadistica-admin__archivos").scroll_into_view_if_needed()
    page.screenshot(path=str(SHOTS / "ajustes-telefono.png"))
    return page.evaluate("""() => [...document.querySelectorAll('.settings-section')]
        .filter((section) => section.querySelector('table') && section.scrollWidth > section.clientWidth)
        .map((section) => `on a phone a table in «${section.querySelector('h2').textContent.trim()}» is wider than its section (${section.scrollWidth} px against ${section.clientWidth} px)`)
        .concat([document.querySelector('.app-content')].filter((page) => page.scrollWidth > page.clientWidth)
            .map((page) => `on a phone Administración → Estadística scrolls sideways (${page.scrollWidth} px against ${page.clientWidth} px)`))""")


def walk_the_navigation(page, fetched, browser):
    """Every view from the navigation, as a person clicks through, then «Ajustes de Estadística»."""
    failures = []
    for name, chunk, shown in VIEWS:
        navigation_entry(page, name).click()
        try:
            page.locator(shown).first.wait_for(timeout=30_000)
        except PlaywrightTimeout:
            failures.append(
                f"{browser}: {name} opened from the navigation never showed {shown}"
            )
        page.screenshot(path=str(SHOTS / f"{browser}-{chunk}.png"))
        if navigation_entry(page, name).get_attribute("aria-current") != "page":
            failures.append(
                f"{browser}: the navigation does not mark {name} as the open view"
            )
        if page.locator(".estadistica-heading h2").inner_text().strip() != name:
            failures.append(
                f"{browser}: {name}'s title reads {page.locator('.estadistica-heading h2').inner_text()!r}"
            )
        if f"estadistica-{chunk}.js" not in fetched:
            failures.append(
                f"{browser}: {name} opened without fetching its chunk estadistica-{chunk}.js"
            )
    failures += title_clears_the_toggle(page, browser)

    navigation_entry(page, SETTINGS).click()
    try:
        page.wait_for_url("**/settings/admin/estadistica", timeout=30_000)
        page.locator("#estadistica-establishment").wait_for(timeout=30_000)
    except PlaywrightTimeout:
        failures.append(
            f"{browser}: «{SETTINGS}» did not open the admin section (at {page.url})"
        )
    return failures


def open_address(page, address):
    """The app at `address`, as a link opens it: a fresh page load, not a change of the hash."""
    page.goto("about:blank")
    page.goto(APP + address)


def change_hash(page, address):
    """The open app sent to `address` by a change of the hash alone, as a person edits the address bar."""
    page.evaluate("(address) => { location.hash = address }", address)


def addresses(page, where, pregunta):
    """Every view's address (#127), given a pregunta: each opens its view, and a reload keeps it; Back and Forward step
    between the views opened; an unknown address, the pregunta's #/preguntas/<id> and #/metas/<año> among them, opens
    the Resumen as #/resumen; and a half-built consulta survives a visit to another view, out of the address."""
    failures = []
    shown = {view: selector for _, view, selector in VIEWS}

    def shows(name, at, selector, how):
        try:
            page.locator(selector).first.wait_for(timeout=30_000)
            title = page.locator(".estadistica-heading h2").inner_text().strip()
        except PlaywrightTimeout:
            title = None
        if (title, page.evaluate("() => location.hash")) != (name, at):
            failures.append(
                f"{where}: {how} shows {title!r} at {page.evaluate('() => location.hash')!r}, not {name} at {at}"
            )

    for name, view, selector in VIEWS:
        at = f"#/{view}"
        open_address(page, at)
        shows(name, at, selector, f"opening {at}")
        page.reload()
        shows(name, at, selector, f"a reload of {at}")

    open_address(page, "#/resumen")
    for name in ("Consultar", "Tableros", "Metas Sanitarias"):
        navigation_entry(page, name).click()
    shows(
        "Metas Sanitarias",
        "#/metas",
        shown["metas"],
        "Metas Sanitarias from the navigation",
    )
    for step, name, view in (
        (page.go_back, "Tableros", "tableros"),
        (page.go_back, "Consultar", "consultar"),
        (page.go_forward, "Tableros", "tableros"),
        (page.go_forward, "Metas Sanitarias", "metas"),
    ):
        step()
        shows(name, f"#/{view}", shown[view], f"{step.__name__} to {name}")

    for unknown in ("#/no-existe", f"#/preguntas/{pregunta['id']}", "#/metas/2027"):
        open_address(page, unknown)
        shows("Resumen", "#/resumen", shown["resumen"], f"opening {unknown}")

    navigation_entry(page, "Consultar").click()
    search_the_prestacion(page)
    navigation_entry(page, "Tableros").click()
    page.go_back()
    shows(
        "Consultar", "#/consultar", shown["consultar"], "Back to a half-built consulta"
    )
    if (
        not page.locator(".estadistica-builder .vs__selected")
        .filter(has_text=CODE)
        .is_visible()
    ):
        failures.append(
            f"{where}: the half-built consulta lost its prestación on a visit to Tableros"
        )
    page.screenshot(path=str(SHOTS / f"{where}-direcciones.png"))
    return failures


def search_the_prestacion(page):
    """Consultar's search, given the synthetic prestación's código: its option chooses it with its hoja and sección."""
    page.get_by_label("Buscar una prestación").fill(CODE)
    page.get_by_role("option").filter(
        has_text=f"{PRESTACION} ({CODE}) — {HOJA}"
    ).click()


# What Consultar's answer shows beside the sizes every view has.
ANSWERED = (".estadistica-builder__step > legend", ".estadistica-answer__table td")


def ask_in_consultar(page, where):
    """Consultar end to end (#88): the search finds the prestación by its código, col01 is summed; the answer's figures."""
    navigation_entry(page, "Consultar").click()
    search_the_prestacion(page)
    choose(page, "Columnas que se suman", "Total (col01)")
    page.get_by_role("button", name="Consultar", exact=True).click()
    rows = page.locator(
        ".estadistica-builder__answer .estadistica-answer__table tbody tr"
    )
    rows.first.wait_for(timeout=30_000)
    page.screenshot(path=str(SHOTS / f"{where}-consultar.png"), full_page=True)
    return card_figures(rows)


def steps_beside_the_answer(page, where, beside):
    """Every control inside its step, nothing wider than the view, and the answer beside the steps or under them."""
    found = page.evaluate("""() => {
        const box = (el) => el.getBoundingClientRect()
        const outside = []
        for (const step of document.querySelectorAll('.estadistica-builder__step')) {
            for (const control of step.querySelectorAll('.v-select, .checkbox-radio-switch')) {
                if (box(control).left < box(step).left - 1 || box(control).right > box(step).right + 1) {
                    outside.push(control.textContent.trim().slice(0, 40))
                }
            }
        }
        const builder = document.querySelector('.estadistica-builder')
        const steps = box(document.querySelector('.estadistica-builder__steps'))
        const answer = box(document.querySelector('.estadistica-builder__answer'))
        return { outside, wide: builder.scrollWidth > builder.clientWidth, beside: answer.left >= steps.right, under: answer.top >= steps.bottom }
    }""")
    page.screenshot(path=str(SHOTS / f"{where}-consultar-ancho.png"), full_page=True)
    failures = [
        f"{where}: Consultar's control «{text}» leaves its step"
        for text in found["outside"]
    ]
    if found["wide"]:
        failures.append(f"{where}: Consultar is wider than the view")
    if beside and not found["beside"]:
        failures.append(f"{where}: Consultar's answer is not beside its steps")
    if not beside and not found["under"]:
        failures.append(f"{where}: Consultar's answer does not follow its steps")
    return failures


UNCONFIGURED = (
    "Falta configurar el establecimiento de esta instalación: "
    "sin él no hay cifras REM que mostrar."
)
UNSHOWABLE = "Esta pregunta pide algo que Consultar no puede mostrar"


def choose(page, label, option):
    """One choice in the NcSelect labelled `label`, by the option's text."""
    page.get_by_label(label, exact=True).click()
    # By text, not accessible name: NcSelect draws an option's label in two flex items, and a browser
    # joins those with a space ("Total ( col01)").
    page.get_by_role("option").filter(has_text=option).first.click()


def builder_controls(page):
    """What each control of Consultar's four steps shows, in their order: a select's label and its choices, a radio's
    or a checkbox's text and whether it is on."""
    return page.evaluate("""() => {
        const text = (el) => el.textContent.replace(/\\s+/g, ' ').trim()
        return [...document.querySelectorAll('.estadistica-builder__steps :is(.v-select, .checkbox-radio-switch)')]
            .map((control) => control.matches('.v-select')
                ? `${text(control.querySelector('.select__label'))}: ${[...control.querySelectorAll('.vs__selected')].map(text).join(' + ')}`
                : `${text(control)}: ${control.querySelector('input').checked}`)
    }""")


def fresh_builder(page, address):
    """Consultar opened at `address`, once its hojas are read."""
    open_address(page, address)
    page.get_by_label("Buscar una prestación").wait_for(timeout=30_000)


def every_filter(page):
    """Every step away from a fresh builder's: from February, the prestación found by the search with its column,
    grouped by month and column, as lines."""
    choose(page, "Desde", f"febrero de {YEAR}")
    search_the_prestacion(page)
    choose(page, "Columnas que se suman", "Total (col01)")
    choose(page, "Agrupar por (hasta 2)", "Columna")
    page.get_by_text("Líneas", exact=True).click()


def as_a_table(page):
    """The prestación's column summed, as a table."""
    search_the_prestacion(page)
    choose(page, "Columnas que se suman", "Total (col01)")
    page.get_by_text("Solo tabla", exact=True).click()


def whole_seccion(page):
    """The hoja whose one sección has no name, chosen with it: each of its prestaciones (an empty Prestaciones choice),
    its column."""
    choose(page, "Hoja del REM", HOJA)
    choose(page, "Columnas que se suman", "Total (col01)")


CATALOGO = "**/api/v1/fuentes/rem-a?*"


def nameless_seccion(route):
    """The catálogo read, its secciones with no name: the instance's one sección has a name."""
    response = route.fetch()
    answer = response.json()
    for hoja in answer["ocs"]["data"]["catalogo"]["hojas"]:
        for seccion in hoja["secciones"]:
            seccion["seccion"] = ""
    route.fulfill(response=response, json=answer)


def unconfigured(route):
    """The app's page as an install with no establishment configured serves it."""
    response = route.fetch()
    html = response.text()
    field = 'id="initial-state-estadistica-establishment" value="'
    start = html.index(field) + len(field)
    end = html.index('"', start)
    establishment = {
        **json.loads(base64.b64decode(html[start:end])),
        "configured": False,
    }
    route.fulfill(
        response=response,
        body=html[:start]
        + base64.b64encode(json.dumps(establishment).encode()).decode()
        + html[end:],
    )


def reopen(page, where, token, unshowable):
    """Reopening a pregunta (#129): one the builder saved reopens at #/preguntas/<id>/editar in the four steps it was
    built from, every control as it was and its title in the save form, and a reload reopens it, a nameless sección's
    too; «Guardar como nueva» adds a pregunta and leaves the original. `unshowable`, made through the API with no hoja,
    has «Editar consulta» disabled with the reason in Preguntas; at their addresses, it and preguntas naming a
    prestación their sección lacks or a month with no figures show the reason over a fresh builder. One saved while
    the app compared with the country and the pares reopens. Where no establishment is configured, Consultar says
    what is missing."""
    failures = []
    for n, (build, catalogo) in enumerate(
        ((every_filter, None), (whole_seccion, nameless_seccion), (as_a_table, None))
    ):
        if catalogo:
            page.route(CATALOGO, catalogo)
        title = f"Reabierta {where} {RUN} {n}"
        fresh_builder(page, "#/consultar")
        build(page)
        built = builder_controls(page)
        page.get_by_role("button", name="Consultar", exact=True).click()
        page.get_by_label("Título de la pregunta").fill(title)
        page.get_by_role("button", name="Guardar como pregunta").click()
        page.get_by_text(f"«{title}» quedó guardada en Preguntas.").wait_for(
            timeout=30_000
        )
        saved = next(
            pregunta
            for pregunta in ocs("GET", "preguntas", token)
            if pregunta["titulo"] == title
        )
        navigation_entry(page, "Preguntas").click()
        page.get_by_role("button", name=f"Editar la consulta de «{title}»").click()
        for how in ("«Editar consulta»", "a reload"):
            if how == "a reload":
                page.reload()
            page.get_by_role("button", name="Guardar como nueva").wait_for(
                timeout=30_000
            )
            expected = (f"#/preguntas/{saved['id']}/editar", built, title)
            shown = (
                page.evaluate("() => location.hash"),
                builder_controls(page),
                page.get_by_label("Título de la pregunta").input_value(),
            )
            if shown != expected:
                failures.append(
                    f"{where}: {how} reopens «{title}» as {shown}, not {expected}"
                )
        if catalogo:
            page.unroute(CATALOGO, catalogo)
    page.screenshot(path=str(SHOTS / f"{where}-reabierta.png"), full_page=True)

    before = ocs("GET", f"preguntas/{saved['id']}", token)
    page.get_by_text("Barras", exact=True).click()
    page.get_by_label("Título de la pregunta").fill(f"{title} nueva")
    page.get_by_role("button", name="Guardar como nueva").click()
    page.get_by_text(f"«{title} nueva» quedó guardada en Preguntas.").wait_for(
        timeout=30_000
    )
    added = [
        (p["consulta"], p["tipo"])
        for p in ocs("GET", "preguntas", token)
        if p["titulo"] == f"{title} nueva"
    ]
    if added != [(before["consulta"], "barra")]:
        failures.append(
            f"{where}: «Guardar como nueva» added {added}, not one pregunta asking {before['consulta']} as barra"
        )
    if (after := ocs("GET", f"preguntas/{saved['id']}", token)) != before:
        failures.append(
            f"{where}: «Guardar como nueva» changed the original pregunta from {before} to {after}"
        )
    consulta = {
        **SPEC,
        "filtros": {
            "hoja": HOJA,
            "seccion": SECCION,
            "codigos": [CODE],
            "columnas": ["col01"],
        },
    }
    lacking, compared, late = (
        ocs(
            "POST",
            "preguntas",
            token,
            {
                "titulo": f"{titulo} {where} {RUN}",
                "tipo": "barra",
                "consulta": {**consulta, **part},
            },
        )
        for titulo, part in (
            (
                "Sin prestación",
                {"filtros": {**consulta["filtros"], "codigos": [f"ZZ{RUN}"]}},
            ),
            (
                "Comparada",
                {"comparar": {"nacional": True, "pares": {"comuna": "Valdivia"}}},
            ),
            (
                "Mes sin cifras",
                {"periodo": {"desde": f"{YEAR}-01", "hasta": f"{YEAR}-03"}},
            ),
        )
    )
    navigation_entry(page, "Preguntas").click()
    for pregunta, disabled in ((unshowable, True), (compared, False)):
        button = page.get_by_role(
            "button", name=f"Editar la consulta de «{pregunta['titulo']}»"
        )
        item = page.locator(".estadistica-questions__item").filter(has=button)
        if (button.is_disabled(), UNSHOWABLE in item.inner_text()) != (
            disabled,
            disabled,
        ):
            failures.append(
                f"{where}: «Editar consulta» of «{pregunta['titulo']}» is not {'disabled' if disabled else 'offered'}"
            )
    open_address(page, f"#/preguntas/{compared['id']}/editar")
    try:
        page.get_by_role("button", name="Guardar como nueva").wait_for(timeout=30_000)
    except PlaywrightTimeout:
        failures.append(f"{where}: a pregunta saved with a comparison does not reopen")
    page.route(APP, unconfigured)
    fresh_builder(page, "#/consultar")
    try:
        page.get_by_text(UNCONFIGURED).wait_for(timeout=30_000)
    except PlaywrightTimeout:
        failures.append(
            f"{where}: with no establishment, Consultar does not say «{UNCONFIGURED}»"
        )
    if page.get_by_text("Todo el país").count():
        failures.append(f"{where}: with no establishment, Consultar offers the country")
    page.unroute(APP, unconfigured)
    fresh_builder(page, "#/consultar")
    steps = page.locator(".estadistica-builder__steps")
    for gone in ("Comparar con", "Todo el país", "Métrica", "se eligen los pares"):
        if steps.get_by_text(gone).count():
            failures.append(f"{where}: Consultar still shows «{gone}»")
    fresh = builder_controls(page)
    page.get_by_label("Agrupar por (hasta 2)", exact=True).click()
    page.get_by_role("option").first.wait_for(timeout=30_000)
    offered = [
        "".join(option.split())
        for option in page.get_by_role("option").all_inner_texts()
    ]
    if offered != ["Año", "Mes", "Prestación", "Columna"]:
        failures.append(f"{where}: «Agrupar por» offers {offered}")
    page.keyboard.press("Escape")
    failures += by_a_trait(page, where, token, consulta)
    for pregunta in (unshowable, lacking, late):
        open_address(page, f"#/preguntas/{pregunta['id']}/editar")
        try:
            page.get_by_text(UNSHOWABLE).wait_for(timeout=30_000)
            page.get_by_label("Buscar una prestación").wait_for(timeout=30_000)
            shown = builder_controls(page)
        except PlaywrightTimeout:
            shown = None
        if shown != fresh:
            failures.append(
                f"{where}: #/preguntas/{pregunta['id']}/editar of «{pregunta['titulo']}» shows {shown},"
                f" not «{UNSHOWABLE}» over a fresh builder"
            )
    return failures


def by_a_trait(page, where, token, consulta):
    """A pregunta saved while Consultar grouped by a trait still opens (#230): in Preguntas, in a tablero, and in
    the four steps with its grouping under the trait's name."""
    failures = []
    title = f"Por comuna {where} {RUN}"
    pregunta = ocs(
        "POST",
        "preguntas",
        token,
        {
            "titulo": title,
            "tipo": "barra",
            "consulta": {**consulta, "agrupar": ["comuna"]},
        },
    )
    tablero = ocs(
        "POST",
        "tableros",
        token,
        {
            "titulo": f"Tablero {title}",
            "tarjetas": [{"pregunta": pregunta["id"], "ancho": 3}],
        },
    )
    try:
        open_address(page, "#/consultar")
        navigation_entry(page, "Preguntas").click()
        page.get_by_role("button", name=f"Ver la pregunta «{title}»").click()
        page.locator(".estadistica-questions__item").filter(has_text=title).locator(
            ".estadistica-chart__plot svg"
        ).wait_for(timeout=30_000)
        open_address(page, f"#/tableros/{tablero['id']}")
        page.locator(".estadistica-card").filter(has_text=title).locator(
            ".estadistica-answer__table tbody tr"
        ).first.wait_for(timeout=30_000)
        open_address(page, f"#/preguntas/{pregunta['id']}/editar")
        page.get_by_role("button", name="Guardar como nueva").wait_for(timeout=30_000)
        if "Agrupar por (hasta 2): Comuna" not in (shown := builder_controls(page)):
            failures.append(f"{where}: «{title}» reopens as {shown}, not by Comuna")
    except PlaywrightTimeout as error:
        failures.append(f"{where}: «{title}» does not open: {error}")
    finally:
        ocs("DELETE", f"tableros/{tablero['id']}", token)
    return failures


def replace(page, where, token):
    """«Reemplazar» (#130): a reopened pregunta's dialog says when no tablero shows it, and names the tableros made since
    it was reopened; confirmed, the pregunta asks the new consulta under its new title, and so does each tablero's card.
    A pregunta deleted while the dialog is open shows «La pregunta ya no existe.», the steps keep the work, and «Guardar
    como nueva» saves it."""
    failures = []
    title = f"Por reemplazar {where} {RUN}"
    fresh_builder(page, "#/consultar")
    as_a_table(page)
    page.get_by_role("button", name="Consultar", exact=True).click()
    page.get_by_label("Título de la pregunta").fill(title)
    page.get_by_role("button", name="Guardar como pregunta").click()
    page.get_by_text(f"«{title}» quedó guardada en Preguntas.").wait_for(timeout=30_000)
    pregunta = next(p for p in ocs("GET", "preguntas", token) if p["titulo"] == title)
    form = page.locator(".estadistica-builder__save")
    dialog = page.get_by_role("dialog")

    open_address(page, f"#/preguntas/{pregunta['id']}/editar")
    form.get_by_role("button", name="Reemplazar", exact=True).click()
    if "Ningún tablero la muestra." not in dialog.inner_text():
        failures.append(
            f"{where}: the «Reemplazar» dialog of a pregunta no tablero shows says {dialog.inner_text()!r}"
        )
    dialog.get_by_role("button", name="Cancelar").click()
    tableros = [
        ocs(
            "POST",
            "tableros",
            token,
            {
                "titulo": f"{name} {where} {RUN}",
                "tarjetas": [{"pregunta": pregunta["id"]}],
            },
        )
        for name in ("Reemplazo uno", "Reemplazo dos")
    ]
    asks = {
        **pregunta["consulta"],
        "periodo": {**pregunta["consulta"]["periodo"], "desde": f"{YEAR}-02"},
    }
    try:
        choose(page, "Desde", f"febrero de {YEAR}")
        page.get_by_role("button", name="Consultar", exact=True).click()
        page.get_by_label("Título de la pregunta").fill(f"{title} nueva")
        form.get_by_role("button", name="Reemplazar", exact=True).click()
        named = [t["titulo"] for t in reversed(tableros)]
        if (
            f"preguntarán lo nuevo: «{named[0]}», «{named[1]}»."
            not in dialog.inner_text()
        ):
            failures.append(
                f"{where}: the «Reemplazar» dialog does not name {named}: {dialog.inner_text()!r}"
            )
        dialog.get_by_role("button", name="Reemplazar", exact=True).click()
        page.get_by_text(f"«{title} nueva» quedó guardada en Preguntas.").wait_for(
            timeout=30_000
        )
        if (after := ocs("GET", f"preguntas/{pregunta['id']}", token))[
            "consulta"
        ] != asks:
            failures.append(
                f"{where}: «Reemplazar» left the pregunta asking {after['consulta']}, not {asks}"
            )
        for tablero in tableros:
            with page.expect_request(
                lambda r: "/api/v1/consultas" in r.url and r.method == "POST"
            ) as card:
                open_address(page, f"#/tableros/{tablero['id']}")
            page.locator(".estadistica-card h3").filter(
                has_text=f"{title} nueva"
            ).wait_for(timeout=30_000)
            if card.value.post_data_json["consulta"] != asks:
                failures.append(
                    f"{where}: the card of «{tablero['titulo']}» asks {card.value.post_data_json['consulta']}, not {asks}"
                )
    finally:
        for tablero in tableros:
            ocs("DELETE", f"tableros/{tablero['id']}", token)

    open_address(page, f"#/preguntas/{pregunta['id']}/editar")
    form.get_by_role("button", name="Reemplazar", exact=True).click()
    dialog.wait_for(timeout=30_000)
    work = builder_controls(page)
    ASKED_REFUSALS.append(f"/api/v1/preguntas/{pregunta['id']}]")
    ocs("DELETE", f"preguntas/{pregunta['id']}", token)
    dialog.get_by_role("button", name="Reemplazar", exact=True).click()
    try:
        page.get_by_text("La pregunta ya no existe.").wait_for(timeout=30_000)
    except PlaywrightTimeout:
        failures.append(
            f"{where}: «Reemplazar» on a pregunta deleted meanwhile does not say «La pregunta ya no existe.»"
        )
    if (kept := builder_controls(page)) != work:
        failures.append(
            f"{where}: after «La pregunta ya no existe.» the steps show {kept}, not {work}"
        )
    page.get_by_label("Título de la pregunta").fill(f"{title} rescatada")
    page.get_by_role("button", name="Guardar como nueva").click()
    page.get_by_text(f"«{title} rescatada» quedó guardada en Preguntas.").wait_for(
        timeout=30_000
    )
    rescued = [
        p["consulta"]
        for p in ocs("GET", "preguntas", token)
        if p["titulo"] == f"{title} rescatada"
    ]
    if rescued != [asks]:
        failures.append(
            f"{where}: «Guardar como nueva» after the delete saved {rescued}, not one pregunta asking {asks}"
        )
    return failures


def open_the_tablero(page, title):
    """Tableros → the tablero, chosen in the picker → its one card's table, as a person clicks through."""
    navigation_entry(page, "Tableros").click()
    page.locator(".estadistica-dashboards__picker input[role='combobox']").click()
    # By its text: NcSelect splits a long label into two parts, which its accessible name spaces apart.
    page.get_by_role("option").filter(has_text=title).click()
    rows = page.locator(".estadistica-card .estadistica-answer__table tbody tr")
    rows.first.wait_for(timeout=30_000)
    return rows


def tablero_links(page, where, tablero, token):
    """A tablero's address (#128): #/tableros/<id> opens it, and a reload keeps it, and so does a change of the hash
    to a tablero created after the view opened; Back from a tablero chosen in the picker returns to the list;
    «Copiar enlace» copies the absolute address and says so in a toast, and a refused copy says so in an error
    toast; and a link to a tablero the server doesn't have, a wrong number or one deleted on its own page, shows
    «Este tablero ya no existe» above the list at #/tableros, until a tablero is chosen, and Back from it returns to
    the address before it."""
    failures = []
    link = f"#/tableros/{tablero['id']}"
    notice = page.get_by_text("Este tablero ya no existe")

    def shows(titulo, at, how):
        """The tablero titled `titulo`, or the list alone when None, at the address `at`."""
        board = page.locator(".estadistica-dashboards__board h2")
        try:
            page.locator(".estadistica-dashboards__picker").wait_for(timeout=30_000)
            if titulo:
                board.filter(has_text=titulo).wait_for(timeout=30_000)
            else:
                board.wait_for(state="detached", timeout=30_000)
            page.wait_for_function(
                "(at) => location.hash === at", arg=at, timeout=30_000
            )
        except PlaywrightTimeout:
            pass
        shown = board.inner_text().strip() if board.count() else None
        if (shown, page.evaluate("() => location.hash")) != (titulo, at):
            failures.append(
                f"{where}: {how} shows the tablero {shown!r} at {page.evaluate('() => location.hash')!r}, not {titulo!r} at {at}"
            )

    open_address(page, link)
    shows(tablero["titulo"], link, f"opening {link}")
    page.reload()
    shows(tablero["titulo"], link, f"a reload of {link}")
    open_address(page, "#/tableros")
    open_the_tablero(page, tablero["titulo"])
    shows(tablero["titulo"], link, "choosing the tablero in the picker")
    page.go_back()
    shows(None, "#/tableros", "Back from the tablero chosen in the picker")

    later = ocs(
        "POST",
        "tableros",
        token,
        {"titulo": f"Tablero posterior {RUN}", "tarjetas": []},
    )
    try:
        change_hash(page, f"#/tableros/{later['id']}")
        shows(
            later["titulo"],
            f"#/tableros/{later['id']}",
            "a change of the hash to a tablero created after the view opened",
        )
        if notice.is_visible():
            failures.append(
                f"{where}: a tablero created after the view opened says «Este tablero ya no existe»"
            )
    finally:
        ocs("DELETE", f"tableros/{later['id']}", token)

    open_address(page, link)
    page.get_by_role(
        "button", name=f"Acciones del tablero «{tablero['titulo']}»"
    ).click()
    page.get_by_role("menuitem", name="Copiar enlace").click()
    try:
        page.get_by_text("Enlace copiado").wait_for(timeout=30_000)
    except PlaywrightTimeout:
        failures.append(f"{where}: «Copiar enlace» showed no toast")
    # Nextcloud's URL for the app drops index.php where its rewrite works: the copied address is checked by opening it.
    copied = page.evaluate("() => navigator.clipboard.readText()")
    if copied.startswith(f"{BASE}/") and copied.endswith(link):
        page.goto("about:blank")
        page.goto(copied)
        shows(tablero["titulo"], link, f"opening the copied {copied}")
    else:
        failures.append(
            f"{where}: «Copiar enlace» copied {copied!r}, not an absolute address on {BASE} ending in {link}"
        )

    # A copy the browser refuses: its Clipboard API rejects the write.
    refused = page.context.browser.new_context(
        viewport={"width": 1400, "height": 900}
    ).new_page()
    refused.add_init_script(
        "navigator.clipboard.writeText = () => Promise.reject(new DOMException('denied', 'NotAllowedError'))"
    )
    log_in(refused, ADMIN, ADMIN_PASSWORD)
    refused.goto(APP + link)
    refused.get_by_role(
        "button", name=f"Acciones del tablero «{tablero['titulo']}»"
    ).click()
    refused.get_by_role("menuitem", name="Copiar enlace").click()
    try:
        refused.get_by_text("No se pudo copiar el enlace.").wait_for(timeout=30_000)
    except PlaywrightTimeout:
        failures.append(
            f"{where}: a refused «Copiar enlace» does not say «No se pudo copiar el enlace.»"
        )
    refused.context.close()

    gone = ocs(
        "POST", "tableros", token, {"titulo": f"Tablero borrado {RUN}", "tarjetas": []}
    )
    wrong = f"#/tableros/{gone['id'] + 1000}"
    # GET tableros/<id> answers 404 for the deleted tablero and the wrong number.
    ASKED_REFUSALS.extend(
        f"/api/v1/tableros/{absent}]" for absent in (gone["id"], gone["id"] + 1000)
    )
    try:
        open_address(page, f"#/tableros/{gone['id']}")
        shows(
            gone["titulo"], f"#/tableros/{gone['id']}", "opening the tablero to delete"
        )
        page.get_by_role("button", name="Eliminar el tablero", exact=True).click()
        page.get_by_role("dialog", name="Eliminar el tablero").get_by_role(
            "button", name="Eliminar el tablero"
        ).click()
        shows(None, "#/tableros", "deleting the tablero on its page")
        page.go_back()
    finally:
        try:
            ocs("DELETE", f"tableros/{gone['id']}", token)
        except urllib.error.HTTPError:
            pass  # deleted on its page, as it should be
    for how, step in (
        ("Back to the deleted tablero", None),
        ("a wrong number", lambda: open_address(page, wrong)),
    ):
        if step:
            step()
        shows(None, "#/tableros", how)
        if not notice.is_visible():
            failures.append(f"{where}: {how} does not say «Este tablero ya no existe»")
        open_the_tablero(page, tablero["titulo"])
        shows(tablero["titulo"], link, f"choosing a tablero after {how}")
        if notice.is_visible():
            failures.append(
                f"{where}: «Este tablero ya no existe» stays after choosing a tablero"
            )
    # The address of a tablero gone replaces its own history entry, so Back returns to the address before it.
    change_hash(page, wrong)
    shows(None, "#/tableros", "a change of the hash to a wrong number")
    page.go_back()
    shows(tablero["titulo"], link, "Back from a wrong number")
    page.screenshot(path=str(SHOTS / f"{where}-enlace-tablero.png"))
    return failures


def arrange_the_card(page, pregunta):
    """The card's actions menu: its width radio shows the card's three columns and «2 columnas» saves two;
    «Eliminar el tablero» asks in a dialog first, and «Cancelar» keeps the tablero."""
    failures = []
    page.get_by_role("button", name=f"Acciones de la tarjeta «{pregunta}»").click()
    page.get_by_role(
        "menuitemradio", name="3 columnas"
    ).hover()  # waits until the menu sits in place
    if (
        page.get_by_role("menuitemradio", name="3 columnas").get_attribute(
            "aria-checked"
        )
        != "true"
    ):
        failures.append("the card's menu does not mark the card's 3 columns")
    for name in ("Subir", "Bajar", "Quitar"):
        if page.get_by_role("menuitem", name=name, exact=True).count() != 1:
            failures.append(f"the card's menu offers no «{name}»")
    page.screenshot(path=str(SHOTS / "tablero-acciones.png"))
    page.get_by_role("menuitemradio", name="2 columnas").click()
    try:
        page.locator(".estadistica-dashboards__cell--span-2").wait_for(timeout=30_000)
    except PlaywrightTimeout:
        failures.append("«2 columnas» did not lay the card out two columns wide")

    # A click outside the menu closes it, as it does for a person.
    page.get_by_role("button", name="Eliminar el tablero", exact=True).click()
    dialog = page.get_by_role("dialog", name="Eliminar el tablero")
    try:
        dialog.get_by_text("Sus preguntas no se eliminan.").wait_for(timeout=30_000)
        page.wait_for_function(
            "(d) => getComputedStyle(d).opacity === '1'", arg=dialog.element_handle()
        )  # faded in
        page.screenshot(path=str(SHOTS / "tablero-eliminar.png"))
        dialog.get_by_role("button", name="Cancelar").click()
        dialog.wait_for(state="hidden", timeout=30_000)
    except PlaywrightTimeout:
        failures.append(
            "«Eliminar el tablero» did not ask in a dialog that «Cancelar» closes"
        )
    return failures


def answer_chart(page, scope, where):
    """The answer's chart in `scope` (#91): SVG at its container's width, ours alone in the theme's primary, named in
    its legend, and its first value read by keyboard above the plot."""
    chart = page.locator(f"{scope} .estadistica-chart").first
    try:
        chart.locator(".estadistica-chart__plot svg").wait_for(timeout=30_000)
        page.wait_for_function(
            "(svg) => Math.abs(svg.getAttribute('width') - svg.parentElement.getBoundingClientRect().width) <= 1",
            arg=chart.locator(".estadistica-chart__plot svg").element_handle(),
            timeout=10_000,
        )
    except PlaywrightTimeout:
        return [f"{where}: the answer's chart never drew at its container's width"]
    failures = []
    legend = [
        key.strip()
        for key in chart.locator(".estadistica-chart__legend li").all_inner_texts()
    ]
    if legend != ["Tu establecimiento"]:
        failures.append(f"{where}: the chart's legend reads {legend}")
    columns = chart.locator(".estadistica-chart__column[role=img]").count() > 0
    # A column is filled; a line is its path's stroke.
    ours = (
        ".estadistica-chart__column.estadistica-chart__line--emphasis"
        if columns
        else ".estadistica-chart__line--emphasis path"
    )
    painted = chart.evaluate(
        """(figure, ours) => {
        const probe = document.createElement('span'); probe.style.color = 'var(--color-primary-element)';
        figure.append(probe); const primary = getComputedStyle(probe).color; probe.remove()
        const style = getComputedStyle(figure.querySelector(`.estadistica-chart__plot ${ours}`))
        return { primary, ours: style.fill === 'none' ? style.stroke : style.fill }
    }""",
        ours,
    )
    if painted["ours"] != painted["primary"]:
        failures.append(
            f"{where}: ours is painted {painted['ours']}, not the primary {painted['primary']}"
        )
    if columns:
        first = chart.locator(".estadistica-chart__column[role=img]").first
        first.focus()
        said = first.get_attribute("aria-label")
        if said != f"enero de {YEAR}: 4 Tu establecimiento":
            failures.append(f"{where}: the first column says {said!r}")
    else:
        chart.locator("svg[role=img]").focus()
        page.keyboard.press("ArrowLeft")
    readout = " ".join(
        chart.locator(".estadistica-chart__readout").inner_text().split()
    )
    if readout != f"enero de {YEAR}: 4 Tu establecimiento":
        failures.append(f"{where}: the chart's readout says {readout!r}")
    page.screenshot(
        path=str(SHOTS / f"{where.replace(' ', '-')}-grafico.png"), full_page=True
    )
    return failures


def open_the_pregunta(page, title, where):
    """Preguntas → «Ver» the pregunta → its answer's chart."""
    navigation_entry(page, "Preguntas").click()
    page.get_by_role("button", name=f"Ver la pregunta «{title}»").click()
    return answer_chart(page, ".estadistica-questions__item", where)


def card_figures(rows):
    """{grupo: (local,)} as the card's table shows them, a grupo of two dimensions as «month · value»."""
    figures = {}
    for i in range(rows.count()):
        row = rows.nth(i)
        cells = [
            row.locator("td").nth(j).inner_text().strip()
            for j in range(row.locator("td").count())
        ]
        figures[
            " · ".join(th.strip() for th in row.locator("th").all_inner_texts())
        ] = tuple(cells)
    return figures


def api_figures(answer):
    """The same, from POST consultas: month → (local,), formatted as the card formats them."""
    return {
        month_name(point["grupo"][0]): (es_cl(point["valor"]),)
        for point in answer["series"]["local"]
    }


def resumen_figures(page):
    """{código: the percentage} as the Resumen's rows show them; None where a row has none."""
    rows = page.locator(".estadistica-resumen__meta")
    rows.first.wait_for(timeout=30_000)
    figures = {}
    for i in range(rows.count()):
        row = rows.nth(i)
        shown = row.locator(".estadistica-resumen__porcentaje")
        codigo = row.locator("button").inner_text().strip().split(". ")[0]
        figures[codigo] = shown.inner_text().strip() if shown.count() else None
    return figures


def resumen_api_figures(answer):
    """The same, from GET resumen, formatted as the rows format them."""
    return {
        meta["codigo"]: None
        if meta["cumple"] is None
        else f"{es_cl(meta['porcentaje'])} %"
        for meta in answer["metas"]
    }


def counts_of(answers):
    """The Resumen's three counts, from each meta's cumple."""
    below, above, waiting = (
        sum(meta["cumple"] is cumple for meta in answers)
        for cumple in (False, True, None)
    )
    return [
        f"{below} bajo la meta",
        f"{above} sobre la meta",
        f"{waiting} {'espera' if waiting == 1 else 'esperan'} un dato",
    ]


def resumen_counts(page):
    """The three counts of the metas; planillas_page checks the fourth, the planillas'."""
    return [
        " ".join(c.split())
        for c in page.locator(".estadistica-resumen__cuentas li").all_inner_texts()
    ][:3]


def resumen_against_indicadores(resumen, indicadores):
    """Each card's N, D and % are GET indicadores' local series for its month; a card with no
    month is a manual meta or one whose local series has no
    porcentaje (AC 2)."""
    series = {
        meta["codigo"]: {mes["mes"]: mes for mes in meta["meses"]}
        for meta in indicadores["indicadores"]
    }
    failures = []
    for card in resumen["metas"]:
        meses = series.get(card["codigo"], {})
        if card["mes"] is not None:
            local = meses.get(card["mes"], {})
            shown = {
                key: card[key] for key in ("numerador", "denominador", "porcentaje")
            }
            expected = {key: local.get(key) for key in shown}
            if shown != expected:
                failures.append(
                    f"Meta {card['codigo']}'s card shows {shown} for {card['mes']}, GET indicadores' local series {expected}"
                )
        elif (
            not card["manual"]
            and card["estado"] is None
            and any(mes["porcentaje"] is not None for mes in meses.values())
        ):
            failures.append(
                f"Meta {card['codigo']}'s card has no month, while GET indicadores' local series has a porcentaje"
            )
    return failures


def keyboard_reaches(page, count):
    """The rows whose buttons a keyboard focuses, tabbing from the top of the page."""
    reached = []
    for _ in range(80 + 2 * count):
        page.keyboard.press("Tab")
        codigo = page.evaluate(
            "() => document.activeElement.matches('.estadistica-resumen__meta button')"
            " ? document.activeElement.innerText.trim().split('. ')[0] : null"
        )
        if codigo and codigo not in reached:
            reached.append(codigo)
        if len(reached) == count:
            break
    # NcContent's skip links, focused by the first Tab, cover the page until the focus leaves them.
    page.evaluate("() => document.activeElement.blur()")
    return reached


def resumen_theme(page, theme):
    """Each status badge in Nextcloud's own pair, in this theme: a background the theme gives, and text unlike it (#85)."""
    page.locator(".estadistica-estado").first.wait_for(timeout=30_000)
    painted = page.evaluate(
        "() => [...document.querySelectorAll('.estadistica-estado')].map((badge) => {"
        " const style = getComputedStyle(badge); return [badge.innerText.trim(), style.backgroundColor, style.color] })"
    )
    return [
        f"{theme} theme: the «{word}» badge has no colour of the theme's ({background} behind {color})"
        for word, background, color in painted
        if background in ("rgba(0, 0, 0, 0)", "transparent") or background == color
    ]


def with_metas_figures(answer):
    """GET resumen with every figure of the year before the metas': Metas I and VI below their goal, VI the further,
    Meta V above it, the rest waiting."""
    year = answer["anio"] - 1
    # código: meta_nacional, numerador, denominador, porcentaje, cumple
    figures = {
        "I": (90, 18, 31, 58.06, False),
        "V": (50, 30, 50, 60, True),
        "VI": (72, 2, 20, 10, False),
    }
    for meta in answer["metas"]:
        if not meta["manual"]:
            meta["historico"] = [
                {
                    "anio": year,
                    "estado": None,
                    "cierre": None,
                    "meses": historico_months(year, 6),
                    "ruta": historico_ruta(year),
                }
            ]
        if meta["codigo"] in figures:
            nacional, numerador, denominador, porcentaje, cumple = figures[
                meta["codigo"]
            ]
            meta.update(
                meta_nacional=nacional,
                meta_comprometida=None,
                estado=None,
                numerador=numerador,
                denominador=denominador,
                porcentaje=porcentaje,
                cumple=cumple,
                datos_al=f"{year}-06",
                origen="datos públicos DEIS",
                fecha_corte=f"{year}-07",
            )
        else:
            meta.update(porcentaje=None, cumple=None)
        if meta["codigo"] == "VII":
            for month in meta["historico"][0]["meses"]:
                month.update(denominador=0, porcentaje=None)
    return answer, year


@contextmanager
def routed_figures(page):
    """GET resumen answered by with_metas_figures while the block runs; yields what it served: the answer and the year."""
    shown = {}
    resumen = "**/apps/estadistica/api/v1/resumen*"

    def synthetic(route):
        response = route.fetch()
        body = response.json()
        body["ocs"]["data"], shown["year"] = with_metas_figures(body["ocs"]["data"])
        shown["answer"] = body["ocs"]["data"]
        route.fulfill(response=response, json=body)

    page.route(resumen, synthetic)
    try:
        yield shown
    finally:
        page.unroute(resumen, synthetic)


def names_whole(page, selector, metas, where):
    """Every meta's name, III's and IV's too, is written whole by the buttons `selector` matches: it wraps, never cut."""
    shown = page.locator(selector).evaluate_all(
        "(buttons) => buttons.map((button) => { const text = button.querySelector('.button-vue__text');"
        " return [text.textContent.trim().replace(/\\s+/g, ' '),"
        " text.scrollWidth - text.clientWidth, text.scrollHeight - text.clientHeight,"
        " button.getBoundingClientRect().right - button.parentElement.getBoundingClientRect().right] })"
    )
    said = {text for text, *over in shown if max(over) <= 1}
    cut = [
        f"{meta['codigo']}. {meta['nombre']}"
        for meta in metas
        if f"{meta['codigo']}. {meta['nombre']}" not in said
    ]
    return [f"{where}: {selector} does not write whole: {cut}"] if cut else []


def metas_figures(page, where, year):
    """The routed answer as the table says it: the groups, Meta I's and Meta V's cells, and the earlier year."""
    failures = []
    groups = [
        g.strip() for g in page.locator(".estadistica-goals__group").all_inner_texts()
    ]
    expected = ["Bajo la meta (2)", "Sobre la meta (1)", "Esperan un dato (5)"]
    if groups != expected:
        failures.append(f"{where}: the metas table is grouped {groups!r}")
    cells = {}
    for codigo in ("I", "V"):
        row = page.locator(".estadistica-goals__meta").filter(
            has=page.get_by_role("button", name=re.compile(rf"^{codigo}\. "))
        )
        cells[codigo] = [
            " ".join(c.split()) for c in row.locator("td").all_inner_texts()
        ]
    wanted = [
        "58,1 %",
        "18 de 31",
        # 90 % of 31 is 27.9: 9.9 people missing, rounded up.
        "10",
        "90 % nacional",
        f"junio de {year}",
    ]
    if cells["I"] != wanted:
        failures.append(f"{where}: Meta I's cells are {cells['I']!r}, not {wanted!r}")
    if cells["V"][:3] != ["60 %", "30 de 50", "Alcanzada"]:
        failures.append(f"{where}: Meta V's cells are {cells['V']!r}")
    if (
        f"se calculan con las cifras de {year}"
        not in page.locator(".estadistica-goals").inner_text()
    ):
        failures.append(f"{where}: the view does not say the figures are of {year}")
    return failures


def metas_beside_the_panel(page, where):
    """With the panel open on a desktop the table stays a table, without «Meta exigida» and «Datos a»."""
    failures = []
    table = page.locator(".estadistica-goals__table")
    try:
        table.locator("thead th").nth(4).wait_for(state="hidden", timeout=10_000)
    except PlaywrightTimeout:
        failures.append(f"{where}: beside the panel the table keeps «Meta exigida»")
    if not table.locator("thead").is_visible():
        failures.append(f"{where}: beside the panel the metas table turned into cards")
    shown = table.evaluate(
        "(table) => [...table.querySelectorAll('thead th:nth-child(n+5), td:nth-child(n+5)')]"
        ".filter((cell) => cell.getClientRects().length).length"
    )
    if shown:
        failures.append(
            f"{where}: beside the panel {shown} cells of «Meta exigida» and «Datos a» show"
        )
    over = table.evaluate(
        "(table) => { const edge = table.closest('.estadistica-goals').getBoundingClientRect().right;"
        " return [...table.querySelectorAll('tr')].filter((row) => row.getBoundingClientRect().right > edge + 1).length }"
    )
    if over:
        failures.append(
            f"{where}: beside the panel {over} rows overflow the table's container"
        )
    return failures


def calculo_facts(sidebar, where):
    """Each fact of «Cálculo» has its value on its own line, to its right."""
    facts = sidebar.locator("[role=tabpanel]:not([aria-hidden=true]) dl dt")
    pairs = facts.evaluate_all(
        "(terms) => terms.map((dt) => { const dd = dt.nextElementSibling, a = dt.getBoundingClientRect(),"
        " b = dd?.tagName === 'DD' ? dd.getBoundingClientRect() : null;"
        " return [dt.innerText, b !== null && Math.abs(a.top - b.top) < 2 && b.left >= a.right - 1] })"
    )
    if not pairs:
        return [f"{where}: the Cálculo tab has no fact ([role=tabpanel] dl dt)"]
    return [
        f"{where}: the value of «{term}» is not beside it"
        for term, beside in pairs
        if not beside
    ]


def escape_gives_focus_back(page, opener, where):
    """Escape on an open panel: the sidebar detaches and the focus is back on the button that opened it."""
    failures = []
    page.keyboard.press("Escape")
    try:
        page.locator("aside.app-sidebar").wait_for(state="detached", timeout=10_000)
    except PlaywrightTimeout:
        failures.append(f"{where}: Escape did not close the panel")
    if not opener.evaluate("(button) => document.activeElement === button"):
        failures.append(f"{where}: closing the panel did not give the focus back")
    return failures


def metas_rows(page, where):
    """Metas Sanitarias as one table (#195), over figures of the year before: the groups and their figures, every name
    whole, a row opening its panel by keyboard, the panel's three tabs, the table beside the open panel, and on a
    phone the rows as cards."""
    with routed_figures(page) as shown:
        navigation_entry(page, "Metas Sanitarias").click()
        button = page.locator(".estadistica-goals__open").first
        try:
            button.wait_for(timeout=30_000)
        except PlaywrightTimeout:
            return [
                f"{where}: Metas Sanitarias shows no meta row (.estadistica-goals__open)"
            ]
    metas = shown["answer"]["metas"]
    failures = metas_figures(page, where, shown["year"])
    failures += names_whole(page, ".estadistica-goals__open", metas, where)
    page.screenshot(path=str(SHOTS / f"{where}-metas-tabla.png"), full_page=True)
    failures += letters(page, f"{where}, the metas table")
    button.focus()
    page.keyboard.press("Enter")
    sidebar = page.locator("aside.app-sidebar")
    try:
        sidebar.wait_for(timeout=30_000)
        slid_in(page)
    except PlaywrightTimeout:
        return failures + [f"{where}: Enter on a meta's row did not open its panel"]
    tabs = [tab.strip() for tab in sidebar.locator("[role=tab]").all_inner_texts()]
    if tabs != ["Avance", "Por mes", "Cálculo"]:
        failures.append(f"{where}: the panel's tabs are {tabs!r}")
    failures += metas_beside_the_panel(page, where)
    failures += names_whole(
        page, ".estadistica-goals__open", metas, f"{where}, beside the panel"
    )
    page.screenshot(path=str(SHOTS / f"{where}-metas-panel.png"), full_page=True)
    failures += letters(page, f"{where}, a meta's panel open")
    sidebar.get_by_role("tab", name="Cálculo").click()
    said = sidebar.locator("[role=tabpanel]:not([aria-hidden=true])").inner_text()
    if "Referencia:" not in said or re.search(
        r"casilla|c[óo]digo", said, re.IGNORECASE
    ):
        failures.append(f"{where}: the Cálculo tab shows {said[:200]!r}")
    failures += calculo_facts(sidebar, where)
    page.screenshot(path=str(SHOTS / f"{where}-metas-calculo.png"), full_page=True)
    failures += escape_gives_focus_back(page, button, f"{where}, a meta's row")
    size = page.viewport_size
    page.set_viewport_size({"width": 390, "height": 800})
    head = page.locator(".estadistica-goals__table thead")
    try:
        head.wait_for(state="hidden", timeout=10_000)
    except PlaywrightTimeout:
        failures.append(f"{where}: at 390 px the metas table keeps its header row")
    page.screenshot(path=str(SHOTS / f"{where}-metas-telefono.png"), full_page=True)
    failures += letters(page, f"{where}, the metas table at 390 px")
    failures += names_whole(
        page, ".estadistica-goals__open", metas, f"{where}, at 390 px"
    )
    page.set_viewport_size(size)
    return failures


def planillas_answer(anio, writes=True):
    """GET planillas as the year of March `anio` answers it: a month of each estado, one file to open and edit, one to
    read, one out of reach, a file no month can be told of, and a refused one listed apart. `writes`: whether the
    person may «Crear»."""

    def archivo(nombre, enlace, puede_editar):
        return {
            "nombre": nombre,
            "carpeta": f"REM / {anio} / Serie A",
            "version": "1.0",
            "enlace": enlace,
            "puede_editar": puede_editar,
        }

    def cell(mes, estado, motivo=None, cifras=None, file=None, repetidas=()):
        return {
            "repetidas": list(repetidas),
            "crear": writes and estado in ("falta", "deis") and file is None,
            "mes": mes,
            "estado": estado,
            "motivo": motivo,
            "cifras": cifras,
            "archivo": file,
        }

    enero = [
        archivo("enero.xlsm", "/f/11?openfile=true", True),
        archivo("enero anterior.xlsm", None, False),
    ]
    a = [
        cell(1, "leida", cifras="planilla", file=enero[0], repetidas=enero),
        cell(
            2,
            "rechazada",
            "La planilla dice febrero, pero está guardada como enero.",
            "deis",
            archivo(f"{anio}-01 Serie A.xlsm", "/f/12?openfile=true", False),
            repetidas=[
                archivo("febrero.xlsm", None, False),
                archivo("febrero anterior.xlsm", None, False),
            ],
        ),
        cell(3, "en_llenado", file=archivo("marzo.xlsm", None, False)),
    ] + [cell(mes, None) for mes in range(4, 13)]
    return {
        "anio": anio,
        "mes": 3,
        "anios": [anio - 1, anio],
        "rechazadas": 2,
        "series": [
            {"serie": "A", "informa": True, "meses": a},
            {"serie": "P", "informa": True, "meses": [cell(6, None), cell(12, None)]},
            {
                "serie": "BM",
                "informa": True,
                "meses": [cell(1, "deis", cifras="deis"), cell(2, "falta")]
                + [cell(mes, None) for mes in range(3, 13)],
            },
            {"serie": "BS", "informa": False, "meses": []},
        ],
        "otros": [
            {
                "estado": "en_llenado",
                "motivo": None,
                "archivo": archivo("sin mes.xlsm", None, False),
            },
            {
                "estado": "rechazada",
                "motivo": "La planilla dice enero, pero está guardada como mayo.",
                "archivo": archivo(f"{anio}-05 Serie A.xlsm", None, False),
            },
        ],
    }


def refuse(route):
    """A routed OCS refusal: 422 with the reason «Rechazado por la prueba.»."""
    route.fulfill(
        status=422,
        json={
            "ocs": {
                "meta": {"status": "failure"},
                "data": {"message": "Rechazado por la prueba."},
            }
        },
    )


def planillas_page(page, where):
    """«Planillas REM» (#202) over a routed GET planillas: each month's estado in words, P in June and December alone,
    an empty month not begun, the refused counted in the menu, the panel's reason, file and link by what the person may
    do, the Resumen's count of the month, a refused read, a late answer of another year dropped; wide and at 390 px."""
    state = {
        "refuse": False,
        "held": None,
        "hold": None,
        "writes": True,
        "crear": [],
        "held_crear": None,
    }

    def planillas(route):
        if route.request.method == "POST":
            state["crear"].append(route.request.post_data_json)
            if state["crear"][-1]["mes"] == 2:
                state["held_crear"] = route
            else:
                refuse(route)
            return
        if state["refuse"]:
            refuse(route)
            return
        asked = re.search(r"anio=(\d{4})", route.request.url)
        anio = int(asked.group(1)) if asked else 2027
        if state["hold"] == anio:
            state["hold"], state["held"] = None, route
            return
        route.fulfill(
            json={
                "ocs": {
                    "meta": {"status": "ok"},
                    "data": planillas_answer(anio, state["writes"]),
                }
            }
        )

    pattern = re.compile(r"/apps/estadistica/api/v1/planillas(\?|$)")
    page.route(pattern, planillas)
    try:
        return planillas_walk(page, where, state)
    finally:
        page.unroute(pattern)
        if "/apps/estadistica/api/v1/planillas" in ASKED_REFUSALS:
            ASKED_REFUSALS.remove("/apps/estadistica/api/v1/planillas")


def planillas_walk(page, where, state):
    """planillas_page's steps, over the routed answer."""
    open_address(page, "#/resumen")
    failures = []
    try:
        page.locator(".estadistica-resumen__cuentas li").filter(
            has_text="planillas de marzo de 2027 leídas"
        ).wait_for(timeout=30_000)
    except PlaywrightTimeout:
        failures.append(f"{where}: the Resumen counts no planillas of the month")
    open_address(page, "#/planillas")
    grid = page.locator(".estadistica-forms__grid")
    try:
        grid.wait_for(timeout=30_000)
    except PlaywrightTimeout:
        return failures + [f"{where}: «Planillas REM» shows no grid"]
    rows = {
        serie: [
            " ".join(text.split())
            for text in grid.locator("tbody tr")
            .filter(has_text=f"Serie {serie}")
            .locator("td")
            .all_inner_texts()
        ]
        for serie in ("A", "P", "BM")
    }
    if rows != {
        "A": ["Leída, repetida", "Rechazada, repetida", "En llenado"] + [""] * 9,
        "P": [""] * 12,
        "BM": ["DEIS", "Crear"] + [""] * 10,
    }:
        failures.append(f"{where}: the grid reads {rows}")
    menu = navigation_entry(page, "Planillas REM").locator("xpath=ancestor::li[1]")
    if menu.locator(".counter-bubble__counter").all_inner_texts() != ["2"]:
        failures.append(f"{where}: the menu does not count the refused planillas")
    failures += says(
        page, where, "sin mes.xlsm: En llenado", "a file no month can be told of"
    )
    failures += says(
        page, where, "Archivos fuera de la tabla", "the heading of the files apart"
    )
    page.screenshot(path=str(SHOTS / f"{where}-planillas-estados.png"), full_page=True)

    panel = page.locator("aside.estadistica-forms__panel")
    opener = grid.get_by_role(
        "button", name="Serie A, febrero: Rechazada, repetida", exact=True
    )
    january = grid.get_by_role(
        "button", name="Serie A, enero: Leída, repetida", exact=True
    )
    border = "(button) => getComputedStyle(button).borderTopColor"
    if opener.evaluate(border) == january.evaluate(border):
        failures.append(
            f"{where}: a refused and repeated month has the border of a repeated read one"
        )
    # Focus taken while the panel slides in scrolls the page sideways by what is left of the slide.
    page.evaluate(
        "() => { window.jumped = 0; const page = document.querySelector('#content-vue'); "
        "page.addEventListener('scroll', () => { window.jumped = Math.max(window.jumped, page.scrollLeft) }) }"
    )
    opener.click()
    try:
        page.wait_for_function(SETTLED_PANEL, timeout=10_000)
    except PlaywrightTimeout:
        failures.append(f"{where}: the planilla panel never took the focus")
    if page.evaluate("window.jumped"):
        failures.append(
            f"{where}: opening the panel scrolled the page sideways by {page.evaluate('window.jumped')} px"
        )
    for text in (
        "La planilla dice febrero, pero está guardada como enero.",
        "2027-01 Serie A.xlsm",
        "REM / 2027 / Serie A",
        "Oficial del DEIS, versión 1.0",
        "Datos públicos del DEIS",
    ):
        failures += says(panel, where, text, "a refused planilla's panel")
    icon = opener.locator("svg path").get_attribute("d")
    if icon != panel.locator(".estadistica-forms__state svg path").get_attribute(
        "d"
    ) or icon == january.locator("svg path").get_attribute("d"):
        failures.append(f"{where}: a refused and repeated month loses its refusal icon")
    link = panel.get_by_role("link", name="Ver en Euro-Office", exact=True)
    if not link.count() or not link.get_attribute("href").endswith(
        "/f/12?openfile=true"
    ):
        failures.append(
            f"{where}: a planilla the person only reads has no link «Ver en Euro-Office»"
        )
    page.screenshot(path=str(SHOTS / f"{where}-planillas-panel.png"))
    page.keyboard.press("Escape")
    try:
        panel.wait_for(state="detached", timeout=10_000)
    except PlaywrightTimeout:
        failures.append(f"{where}: Escape did not close the planilla panel")
    failures += (
        []
        if opener.evaluate("(b) => b === document.activeElement")
        else [f"{where}: closing the panel lost the focus"]
    )

    grid.get_by_role(
        "button", name="Serie A, enero: Leída, repetida", exact=True
    ).click()
    try:
        page.wait_for_function(SETTLED_PANEL, timeout=10_000)
    except PlaywrightTimeout:
        failures.append(f"{where}: a repeated month's panel never took the focus")
    for text in (
        "2 planillas leídas dicen esta serie y este mes",
        "enero anterior.xlsm",
    ):
        failures += says(panel, where, text, "a repeated month's panel", exact=False)
    repeated = panel.locator(".estadistica-forms__repetidas")
    hrefs = [a.get_attribute("href") for a in repeated.locator("a").all()]
    if (
        repeated.locator("li").count() != 2
        or len(hrefs) != 1
        or not hrefs[0].endswith("/f/11?openfile=true")
    ):
        failures.append(
            f"{where}: a repeated month does not name both and link only the reachable one: {hrefs}"
        )
    page.screenshot(path=str(SHOTS / f"{where}-planillas-repetida.png"))
    link = panel.get_by_role("link", name="Abrir en Euro-Office", exact=True)
    try:
        link.wait_for(timeout=10_000)
    except PlaywrightTimeout:
        failures.append(
            f"{where}: a planilla the person edits has no link «Abrir en Euro-Office»"
        )
    grid.get_by_role("button", name="Serie A, marzo: En llenado", exact=True).click()
    failures += says(panel, where, "marzo.xlsm", "a blank form's panel")
    if panel.get_by_role("link", name=re.compile("Euro-Office")).count():
        failures.append(f"{where}: a file the person cannot reach has a link")
    page.locator(".estadistica-forms__otros").get_by_role(
        "button", name="2027-05 Serie A.xlsm: Rechazada", exact=True
    ).click()
    failures += says(
        panel,
        where,
        "La planilla dice enero, pero está guardada como mayo.",
        "the panel of a refused file beside a read one",
    )
    page.keyboard.press("Escape")
    failures += crear(page, where, grid, panel, state)

    # The year before is held until the current one is asked for again: its late answer must change nothing.
    state["hold"] = 2026
    page.get_by_role("button", name="2026", exact=True).click()
    with page.expect_response(re.compile(r"planillas\?anio=2027")):
        page.get_by_role("button", name="2027", exact=True).click()
    with page.expect_response(re.compile(r"planillas\?anio=2026")) as late:
        state["held"].fulfill(
            json={"ocs": {"meta": {"status": "ok"}, "data": planillas_answer(2026)}}
        )
    late.value.finished()
    if (
        not page.locator(".estadistica-forms__grid caption")
        .inner_text()
        .startswith("Planillas REM 2027")
    ):
        failures.append(
            f"{where}: a late answer of another year replaced the one asked last"
        )

    size = page.viewport_size
    page.set_viewport_size({"width": 390, "height": 800})
    # The menu closes by itself at this width, or else is closed to see the page.
    closed = "() => document.querySelector('.app-navigation').getBoundingClientRect().right <= 1"
    try:
        page.wait_for_function(closed, timeout=5_000)
    except PlaywrightTimeout:
        page.locator("button.app-navigation-toggle").click()
        page.wait_for_function(closed)
    failures += letters(page, f"{where}, Planillas REM at 390 px")
    page.screenshot(path=str(SHOTS / f"{where}-planillas-telefono.png"), full_page=True)
    page.set_viewport_size(size)

    # Whoever may not write is offered no «Crear», and keeps each month's state.
    state["writes"] = False
    page.reload()
    falta = grid.get_by_role("button", name="Serie BM, febrero: Falta", exact=True)
    try:
        falta.wait_for(timeout=30_000)
    except PlaywrightTimeout:
        failures.append(f"{where}: whoever may not write sees no «Falta»")
    if page.get_by_role("button", name=re.compile("^Crear")).count():
        failures.append(f"{where}: whoever may not write is offered «Crear»")
    page.screenshot(
        path=str(SHOTS / f"{where}-planillas-sin-permiso.png"), full_page=True
    )

    state["refuse"] = True
    ASKED_REFUSALS.append("/apps/estadistica/api/v1/planillas")
    page.reload()
    failures += says(
        page, where, "Rechazado por la prueba.", "a refused read", exact=False
    )
    state["refuse"] = False
    return failures


# The panel has slid in and taken the focus itself.
SETTLED_PANEL = (
    "() => document.querySelector('aside.estadistica-forms__panel')?.contains(document.activeElement)"
    " && !document.querySelector('aside.estadistica-forms__panel').className.includes('slide-right')"
)


def crear(page, where, grid, panel, state):
    """«Crear» (#203) over the routed POST planillas: a «Falta» month's button and a «DEIS» month's panel send the
    year, serie and month; a refusal says why; an answer that arrives after another year was asked goes nowhere, and
    one that arrives in time leaves for the file."""
    failures = []
    ASKED_REFUSALS.append("/apps/estadistica/api/v1/planillas")
    grid.get_by_role("button", name="Serie BM, enero: DEIS", exact=True).click()
    panel.get_by_role("button", name="Crear", exact=True).click()
    failures += says(
        page, where, "Rechazado por la prueba.", "a refused «Crear»", exact=False
    )
    if state["crear"] != [{"anio": 2027, "serie": "BM", "mes": 1}]:
        failures.append(f"{where}: «Crear» in the panel sent {state['crear']}")

    febrero = grid.get_by_role(
        "button", name="Crear planilla Serie BM, febrero", exact=True
    )
    answer = {"ocs": {"meta": {"status": "ok"}, "data": {"enlace": "/f/99"}}}

    def press():
        """February's «Crear», once its POST is held."""
        state["held_crear"] = None
        febrero.click()
        deadline = time.monotonic() + 30
        while state["held_crear"] is None and time.monotonic() < deadline:
            page.wait_for_timeout(100)
        return state["held_crear"]

    held = press()
    if held.request.post_data_json != {"anio": 2027, "serie": "BM", "mes": 2}:
        failures.append(
            f"{where}: «Crear» of February sent {held.request.post_data_json}"
        )
    with page.expect_response(re.compile(r"planillas\?anio=2026")):
        page.get_by_role("button", name="2026", exact=True).click()
    here = page.url
    with page.expect_response(lambda r: r.request.method == "POST") as late:
        held.fulfill(json=answer)
    late.value.finished()
    page.evaluate("() => new Promise(requestAnimationFrame)")
    if page.url != here:
        failures.append(f"{where}: a late «Crear» of another year left the screen")

    page.reload()
    # /f/99 is no file of this instance: the request for it is the check, and about:blank stops the load.
    try:
        held = press()
        with page.expect_request(re.compile(r"/f/99$"), timeout=30_000):
            held.fulfill(json=answer)
    except PlaywrightTimeout:
        failures.append(f"{where}: «Crear» did not leave for the file, at {page.url}")
    open_address(page, "#/planillas")
    return failures


def configuracion_page(page, where):
    """«Configuración» → «Metas Sanitarias» (#206): a figure the REM gives is locked, a missing one is a field; a typed
    projection moves the meta mínima, a commitment under it says «Bajo el mínimo» and is kept, a refused write says why;
    wide and at 390 px."""
    # Meta III's numerador as the REM gives it, in the year the metas are counted over.
    psql(
        "INSERT INTO oc_estadistica_rem (serie, anio, mes, estab, codigo, col04) VALUES "
        f"('A', {METAS_YEAR}, 2, {LOCAL}, '09220100', 3)"
    )
    try:
        return configuracion_walk(page, where)
    finally:
        page.unroute("**/apps/estadistica/admin/goals")
        if "/apps/estadistica/admin/goals" in ASKED_REFUSALS:
            ASKED_REFUSALS.remove("/apps/estadistica/admin/goals")
        psql(f"DELETE FROM oc_estadistica_commitment WHERE estab = {LOCAL}")
        psql(
            f"DELETE FROM oc_estadistica_rem WHERE estab = {LOCAL} AND codigo = '09220100'"
        )


def configuracion_walk(page, where):
    """configuracion_page's steps, over the rows it seeded and removes."""
    open_address(page, "#/configuracion")
    table = page.locator(".estadistica-settings__table")
    meta = table.locator("tr[data-meta='III']")
    try:
        meta.wait_for(timeout=30_000)
    except PlaywrightTimeout:
        return [f"{where}: Configuración shows no row for Meta III"]
    failures = []
    projection = page.get_by_label("Proyección de la Meta III", exact=True)
    committed = page.get_by_label("Meta comprometida de la Meta III", exact=True)
    for field, value, said in (
        (projection, "45", "55 %"),
        (committed, "50", "Bajo el mínimo"),
    ):
        field.fill(value)
        field.press("Tab")
        try:
            meta.get_by_text(said, exact=True).wait_for(timeout=30_000)
        except PlaywrightTimeout:
            failures.append(
                f"{where}: typing {value} in Configuración never showed «{said}»"
            )
    page.reload()
    try:
        meta.wait_for(timeout=30_000)
    except PlaywrightTimeout:
        return failures + [f"{where}: Configuración did not come back after a reload"]
    if committed.input_value() != "50":
        failures.append(f"{where}: a commitment under the minimum was not kept")
    if not meta.get_by_text("del REM", exact=True).count():
        failures.append(f"{where}: no figure of the REM is shown locked")
    if not meta.get_by_text(re.compile(r"^por llenar, \d{4}$")).count():
        failures.append(f"{where}: Meta III asks for no missing figure")
    denominator = page.get_by_label("Denominador de la Meta III", exact=True)
    denominator.fill("2")
    denominator.press("Tab")
    failures += says(meta, where, "Mayor que el denominador", "a numerador of 3 over 2")
    second = table.locator("tr[data-meta='II']")
    projected = page.get_by_label("Proyección de la Meta II", exact=True)
    projected.fill("60")
    projected.press("Tab")
    failures += says(second, where, "68 %", "Meta II's minimum from 60 %")
    second.get_by_text(f"Cumple la de {METAS_YEAR}", exact=True).click()
    failures += says(second, where, "66 %", "Meta II's minimum once it is met")

    def refused(route):
        if route.request.method == "PUT":
            route.fulfill(status=422, json={"message": "Rechazado por la prueba."})
        else:
            route.continue_()

    page.route("**/apps/estadistica/admin/goals", refused)
    ASKED_REFUSALS.append("/apps/estadistica/admin/goals")
    committed.fill("60")
    committed.press("Tab")
    says(page, where, "Rechazado por la prueba.", "a refused write", exact=False)
    page.unroute("**/apps/estadistica/admin/goals", refused)
    ASKED_REFUSALS.remove("/apps/estadistica/admin/goals")
    page.reload()
    meta.wait_for(timeout=30_000)
    page.screenshot(path=str(SHOTS / f"{where}-configuracion.png"), full_page=True)
    size = page.viewport_size
    page.set_viewport_size({"width": 390, "height": 800})
    try:
        table.locator("thead").wait_for(state="hidden", timeout=10_000)
    except PlaywrightTimeout:
        failures.append(f"{where}: at 390 px Configuración keeps its header row")
    if page.evaluate(
        "() => { const c = document.querySelector('.app-content'); return c.scrollWidth > c.clientWidth }"
    ):
        failures.append(f"{where}: at 390 px Configuración scrolls sideways")
    page.screenshot(
        path=str(SHOTS / f"{where}-configuracion-telefono.png"), full_page=True
    )
    meta.scroll_into_view_if_needed()
    page.screenshot(path=str(SHOTS / f"{where}-configuracion-telefono-meta.png"))
    failures += letters(page, f"{where}, Configuración at 390 px")
    page.set_viewport_size(size)
    return failures


def formularios_page(page, where, token):
    """«Configuración» → «Formularios del DEIS» (#209) on an install without internet that holds no version: DEIS's own
    2027 Serie D pair, picked in Files, comes into use at once; the form with Serie P's diccionario is refused with the
    reason and stores nothing; loading it again replaces nothing; each request and the picker say why when they fail;
    wide and at 390 px."""
    previous = occ(
        "config:system:get", "has_internet_connection", check=False
    ).returncode
    occ(
        "config:system:set",
        "has_internet_connection",
        "--value=false",
        "--type=boolean",
    )
    forget_form_versions()
    fixtures = Path(__file__).parent.parent / "tests" / "fixtures"
    files = {
        "SD_27_V1.0.xlsm": "deis-2027",
        "DICCIONARIO CODIGOS SD_27_V1.0.xlsm": "dicc27",
        "DICCIONARIO CODIGOS SP_27_V1.0.xlsm": "dicc27",
    }
    try:
        for name, folder in files.items():
            in_files("PUT", name, token, (fixtures / folder / name).read_bytes())
        return formularios_walk(page, where)
    finally:
        page.unroute("**/apps/estadistica/admin/forms")
        if "/apps/estadistica/admin/forms" in ASKED_REFUSALS:
            ASKED_REFUSALS.remove("/apps/estadistica/admin/forms")
        for name in files:
            in_files("DELETE", name, token)
        forget_form_versions()
        if previous != 0:
            occ("config:system:delete", "has_internet_connection")


def permisos_page(page, where, token):
    """«Planillas y permisos» (#207): without a team folder «REM», the folder is chosen with the picker; with one, a
    group ticked is read back from the folder after a reload, «Jefe/a de SOME» is always on and the folder is linked.
    A refused or aborted save, a missing picker and an aborted read are said. The team folder is removed after."""
    ASKED_REFUSALS.append("/apps/estadistica/admin/planillas")
    in_files("MKCOL", "planillas-navegador", token)
    made = []
    try:
        return permisos_walk(page, where, made)
    finally:
        page.unroute("**/apps/estadistica/admin/planillas**")
        ASKED_REFUSALS.remove("/apps/estadistica/admin/planillas")
        for folder in made:
            occ("groupfolders:delete", folder, "--force")
        in_files("DELETE", "planillas-navegador", token)
        occ("config:app:delete", "estadistica", "planilla_owner")
        occ("config:app:delete", "estadistica", "planilla_folder")


def permisos_walk(page, where, made):
    """permisos_page's steps, over the folders it makes."""
    open_address(page, "#/configuracion")
    section = page.locator(".estadistica-permisos")
    failures = says(
        section,
        where,
        "Todavía no hay una carpeta de planillas elegida.",
        "no team folder and no chosen one",
    )
    pick_in_files(page, "/planillas-navegador")
    choose = section.get_by_role("button", name="Elegir la carpeta en Archivos…")
    choose.click()
    failures += says(
        section,
        where,
        "Carpeta guardada. Sus planillas se leen en la próxima hora.",
        "a folder picked in Files",
    )
    page.evaluate("() => { delete window.OC.dialogs.filepicker }")
    choose.click()
    failures += says(
        section,
        where,
        "Esta versión de Nextcloud no ofrece el selector de archivos.",
        "a missing picker",
    )

    made.append(occ("groupfolders:create", "REM").stdout.strip())
    page.reload()
    some = section.get_by_role("checkbox", name="Jefe/a de SOME")
    admins = section.get_by_role("checkbox", name="admin", exact=True)
    try:
        admins.wait_for(state="attached", timeout=30_000)
    except PlaywrightTimeout:
        return failures + [f"{where}: «Planillas y permisos» lists no group"]
    failures += says(
        section,
        where,
        "También se lee la carpeta «/planillas-navegador»",
        "the folder chosen before, beside the team folder",
        exact=False,
    )
    if not (some.is_checked() and some.is_disabled()) or admins.is_checked():
        failures.append(f"{where}: the groups do not start with SOME alone, always on")
    section.get_by_text("admin", exact=True).click()
    failures += says(section, where, "Guardado. Rige desde ahora.", "a group ticked")
    page.reload()
    failures += says(section, where, "REM", "the team folder, linked")
    if not admins.is_checked():
        failures.append(f"{where}: the group ticked is not read back from the folder")
    if section.get_by_role("link", name="REM").count() != 1:
        failures.append(f"{where}: a member of the folder gets no link to it")
    section.screenshot(path=str(SHOTS / f"{where}-permisos.png"))

    failures += series_walk(page, where, section)

    pattern = "**/apps/estadistica/admin/planillas**"
    refusal = "No existe el grupo «admin»: recarga la página y elige de nuevo."
    for said, answer, what in (
        (
            refusal,
            lambda route: route.fulfill(status=422, json={"message": refusal}),
            "a refused save",
        ),
        (
            "No se pudo guardar. Revisa la conexión e inténtalo de nuevo.",
            lambda route: route.abort(),
            "a save that never arrives",
        ),
    ):
        page.route(pattern, answer)
        section.get_by_text("admin", exact=True).click()
        failures += says(section, where, said, what)
        if not admins.is_checked():
            failures.append(f"{where}: {what} unticks the group")
        page.unroute(pattern)
    page.route(pattern, lambda route: route.abort())
    page.reload()
    failures += says(
        section,
        where,
        "No se pudo leer quién llena las planillas. Revisa la conexión e inténtalo de nuevo.",
        "a read that never arrives",
    )
    return failures


def month_line(page):
    """The Resumen's «… de N planillas … leídas»."""
    return page.locator(".estadistica-resumen__cuentas li").filter(has_text="leídas")


def month_count(page):
    """The planillas of the month the Resumen says there are."""
    open_address(page, "#/resumen")
    said = month_line(page)
    said.wait_for(timeout=30_000)
    return int(re.search(r"de (\d+)", said.inner_text()).group(1))


def series_walk(page, where, section):
    """The series the centre reports (#208): «Serie D» unticked leaves the Resumen's count without a reload and reads
    «Este centro no la informa» in «Planillas REM»; ticked again, its months are back. Ends on «Configuración»."""
    before = month_count(page)
    failures = []
    for informa, count in ((False, before - 1), (True, before)):
        open_address(page, "#/configuracion")
        section.get_by_text("Serie D (mensual)", exact=True).click()
        failures += says(
            section, where, "Guardado. Rige desde ahora.", "a serie ticked"
        )
        # A change of the hash, not a load: the count must follow the tick without one.
        change_hash(page, "#/resumen")
        try:
            expect(month_line(page)).to_contain_text(
                re.compile(rf"de {count}\b"), timeout=30_000
            )
        except AssertionError:
            found = month_line(page).all_inner_texts()
            failures.append(
                f"{where}: the Resumen counts {found}, not {count} planillas"
            )
        open_address(page, "#/planillas")
        row = page.locator(".estadistica-forms__grid tbody tr").filter(
            has_text="Serie D"
        )
        row.wait_for(timeout=30_000)
        said = "Este centro no la informa" in row.inner_text()
        if said is informa or row.locator("td").count() != (12 if informa else 1):
            failures.append(f"{where}: «Serie D» reads wrong with its tick {informa}")
    open_address(page, "#/configuracion")
    pattern = "**/apps/estadistica/admin/planillas/series"
    refusal = "Rechazado por la prueba."
    page.route(
        pattern, lambda route: route.fulfill(status=422, json={"message": refusal})
    )
    section.get_by_text("Serie D (mensual)", exact=True).click()
    failures += says(section, where, refusal, "a refused series save")
    if not section.get_by_role("checkbox", name="Serie D (mensual)").is_checked():
        failures.append(f"{where}: a refused series save unticks the serie")
    page.unroute(pattern)
    return failures


def forget_form_versions():
    """App data emptied of every versión de formulario."""
    subprocess.run(
        [
            "docker",
            "exec",
            "-u",
            "www-data",
            CONTAINER,
            "sh",
            "-c",
            "rm -rf data/appdata_*/estadistica/form-*",
        ],
        check=True,
        timeout=60,
    )
    occ("files:scan-app-data", "estadistica")


def formularios_walk(page, where):
    """formularios_page's steps, over the files it puts in Files."""
    open_address(page, "#/configuracion")
    section = page.locator(".estadistica-forms-config")
    serie = section.locator("tr[data-serie='D']")
    button = section.get_by_role("button", name="Cargar una versión a mano")
    try:
        button.wait_for(timeout=30_000)
    except PlaywrightTimeout:
        return [f"{where}: Configuración shows no «Formularios del DEIS»"]
    failures = says(serie, where, "ninguna", "an install with no version held")
    form, dictionary = "/SD_27_V1.0.xlsm", "/DICCIONARIO CODIGOS SD_27_V1.0.xlsm"

    ASKED_REFUSALS.append("/apps/estadistica/admin/forms")
    pick_in_files(page, form, "/DICCIONARIO CODIGOS SP_27_V1.0.xlsm")
    button.click()
    failures += says(
        section,
        where,
        "El diccionario publicado como SD_27_V1.0 dice ser SP_27_V1.0 (hoja NOMBRE).",
        "Serie P's diccionario with Serie D's form",
    )
    failures += says(serie, where, "ninguna", "a refused pair")
    section.screenshot(path=str(SHOTS / f"{where}-formularios-rechazo.png"))

    for said, what in (
        ("SD_27_V1.0 quedó en uso.", "a good pair"),
        ("SD_27_V1.0 ya estaba guardada: no se reemplaza.", "the same version again"),
    ):
        pick_in_files(page, form, dictionary)
        button.click()
        failures += says(section, where, said, what)
        failures += says(serie, where, "SD_27_V1.0", what)
    section.screenshot(path=str(SHOTS / f"{where}-formularios.png"))

    pattern = "**/apps/estadistica/admin/forms"
    with unanswered(page, pattern):
        pick_in_files(page, form, dictionary)
        button.click()
        failures += busy(button, where, "Cargar una versión a mano")
    failures += says(
        section,
        where,
        "No se pudo cargar la versión. Revisa la conexión e inténtalo de nuevo.",
        "a load that never arrives",
    )
    page.evaluate("() => { delete window.OC.dialogs.filepicker }")
    button.click()
    failures += says(
        section,
        where,
        "Esta versión de Nextcloud no ofrece el selector de archivos.",
        "a missing picker",
    )
    page.reload()
    failures += says(
        section,
        where,
        "No se pudieron leer los formularios. Revisa la conexión e inténtalo de nuevo.",
        "a read that never arrives",
    )
    page.unroute(pattern)
    ASKED_REFUSALS.remove("/apps/estadistica/admin/forms")
    page.reload()

    # A load kept behind a newer version, and a look that failed: neither is a state this instance reaches.
    def answered(method, body):
        page.route(
            pattern,
            lambda route: (
                route.fulfill(json=body)
                if route.request.method == method
                else route.continue_()
            ),
        )

    def forms(in_use, **rest):
        return {
            "inUse": [
                {
                    "serie": s,
                    "name": in_use.get(s),
                    "since": 1800000000 if s in in_use else None,
                }
                for s in ("A", "BM", "BS", "D", "P")
            ],
            "failures": [],
            "error": None,
            "checked": None,
            **rest,
        }

    button.wait_for(timeout=30_000)
    answered("POST", forms({"D": "SD_27_V1.1"}, name="SD_27_V1.0", added=True))
    pick_in_files(page, form, dictionary)
    button.click()
    what = "a version older than the one in use"
    failures += says(
        section,
        where,
        "SD_27_V1.0 quedó guardada; sigue en uso una versión más nueva de esa serie.",
        what,
    )
    failures += says(serie, where, "SD_27_V1.1", what)
    page.unroute(pattern)

    error = "No se pudo leer la página del REM del DEIS. Se volverá a intentar."
    reason = (
        "El diccionario publicado como SD_27_V1.1 dice ser SD_27_V1.0 (hoja NOMBRE)."
    )
    answered(
        "GET",
        forms(
            {"D": "SD_27_V1.0"},
            checked=1800014400,
            error=error,
            failures=[{"name": "SD_27_V1.1", "reason": reason}],
        ),
    )
    page.reload()
    what = "a look that failed"
    # The date alone: the browser's time zone sets the hour.
    failures += says(
        section,
        where,
        "Última revisión del DEIS: 15-01-2027",
        what,
        exact=False,
    )
    failures += says(section, where, error, what)
    failures += says(section, where, f"SD_27_V1.1 no está en uso. {reason}", what)
    page.unroute(pattern)
    page.reload()

    size = page.viewport_size
    page.set_viewport_size({"width": 390, "height": 800})
    try:
        serie.wait_for(timeout=30_000)
        if page.evaluate(
            "() => { const c = document.querySelector('.app-content'); return c.scrollWidth > c.clientWidth }"
        ):
            failures.append(f"{where}: at 390 px Formularios del DEIS scrolls sideways")
        button.scroll_into_view_if_needed()
        page.screenshot(path=str(SHOTS / f"{where}-formularios-telefono.png"))
    finally:
        page.set_viewport_size(size)
    return failures


def metas_typed_denominador(page, where):
    """Meta II of 2027, counted over the figure the centre types, says that figure lacks and no FONASA age bands (#188)."""
    open_address(page, "#/metas")
    row = page.locator(".estadistica-goals__meta").filter(
        has=page.get_by_role("button", name=re.compile(r"^II\. "))
    )
    said = row.inner_text()
    row.locator("button").click()
    sidebar = page.locator("aside.app-sidebar")
    sidebar.wait_for(timeout=30_000)
    sidebar.get_by_role("tab", name="Cálculo").click()
    calculo = sidebar.locator("[role=tabpanel]:not([aria-hidden=true])").inner_text()
    page.keyboard.press("Escape")
    if (
        "Falta el denominador oficial" not in said
        or "Es la cifra que escribe el centro" not in calculo
        or "tramos de FONASA" in calculo
    ):
        return [
            f"{where}: Meta II's missing denominador reads {said!r} and {calculo[:200]!r}"
        ]
    return []


# A Carta page inside App.vue's 12 mm margins, in CSS px.
PAPER = {"width": 725, "height": 965}


def with_a_full_page(answer):
    """with_metas_figures at its longest on paper: every meta comprometida; Metas I, V and VI below it, with wide
    figures, from each origin, VI's typed; the rest waiting with their reasons and a counted numerador."""
    answer, year = with_metas_figures(answer)
    # código: numerador, denominador, porcentaje, datos_al, origen, fecha_corte
    day, planilla = f"{year + 1}-09-28", "planilla del establecimiento"
    figures = {
        "I": (1806, 3187, 56.67, f"{year}-09", planilla, day),
        "V": (1806, 3187, 56.67, f"{year}-06", planilla, day),
        "VI": (4200, 12420, 33.82, f"{year}-06", "escrito en Configuración", None),
    }
    keys = (
        "numerador",
        "denominador",
        "porcentaje",
        "datos_al",
        "origen",
        "fecha_corte",
    )
    for meta in answer["metas"]:
        codigo = meta["codigo"]
        meta["meta_comprometida"] = 72.5
        ruta = meta["historico"][0]["ruta"] if meta["historico"] else None
        if codigo in ("V", "VI"):
            ruta["numerador"].update(fuente="rem-p", nombre="REM Serie P")
        if codigo in ("I", "V"):
            ruta["denominador"] = dict(ruta["numerador"])
        if codigo in figures:
            meta.update(zip(keys, figures[codigo]), estado=None, cumple=False)
            continue
        if codigo in ("II", "III", "IV"):
            meta["estado"] = f"falta el denominador oficial de {answer['anio']}"
        if not meta["manual"]:
            meta["historico"][0]["meses"][-1].update(numerador=4200)
        if codigo == "VII":
            meta["estado"] = None
            for month in meta["historico"][0]["meses"]:
                month.update(denominador=None, porcentaje=None)
    return answer, year


def printed(page):
    """The report's page under the browser's print: what still shows of the app around it, how far the report reaches
    down the paper, and what overflows it sideways."""
    shown = [
        selector
        for selector in (
            "#header",
            ".app-navigation",
            "button.app-navigation-toggle",
            "aside.app-sidebar",
            ".estadistica-heading",
            ".estadistica-report__actions",
        )
        if page.locator(selector).first.is_visible()
    ]
    bottom, over = page.locator(".estadistica-report").evaluate(
        "(report) => [report.getBoundingClientRect().bottom,"
        " [...report.querySelectorAll('*')].filter((n) => n.getBoundingClientRect().right > window.innerWidth + 1).length]"
    )
    return shown, bottom, over


def report_page(page, where, token):
    """«Informe del mes» (#210), from the Resumen and from Metas Sanitarias, over the routed figures: the establecimiento,
    the month, the eight metas by their whole names with Metas Sanitarias' figures, the earlier year, the month's
    planillas as GET planillas answers them, the sources with their dates; «Imprimir» opens the browser's print; and
    printed it is one Carta page, black on white, with no menu, bar or panel (in Chromium by the PDF's page count, in
    both by the report's height at the paper's width)."""
    planillas = ocs("GET", "planillas", token)
    labels = {
        "leida": "Leída",
        "rechazada": "Rechazada",
        "en_llenado": "En llenado",
        "falta": "Falta",
        "deis": "DEIS",
    }
    states = " ".join(
        f"Serie {series['serie']}: {labels[cell['estado']]}."
        for series in planillas["series"]
        for cell in series["meses"]
        if cell["mes"] == planillas["mes"] and cell["estado"]
    )
    month = month_name(f"{planillas['anio']}-{planillas['mes']:02d}")
    failures = []
    with routed_figures(page) as shown:
        for view in ("metas", "resumen"):
            open_address(page, f"#/{view}")
            link = page.get_by_role("link", name="Informe del mes", exact=True)
            try:
                link.click(timeout=30_000)
                page.locator(".estadistica-report tbody tr").first.wait_for(
                    timeout=30_000
                )
            except PlaywrightTimeout:
                return failures + [
                    f"{where}: «Informe del mes» does not open from #/{view}"
                ]
    report = page.locator(".estadistica-report")
    metas, year = shown["answer"]["metas"], shown["year"]
    rows = [
        [" ".join(c.split()) for c in row.locator("th, td").all_inner_texts()]
        for row in report.locator("tbody tr").all()
    ]
    names = [f"{meta['codigo']}. {meta['nombre']}" for meta in metas]
    if len(rows) != 8 or not all(
        row[0] == name or row[0].startswith(f"{name} ")
        for row, name in zip(rows, names)
    ):
        failures.append(
            f"{where}: the report's rows are not the eight metas: {[r[0] for r in rows]}"
        )
    figures = {row[0].split(". ")[0]: row[1:] for row in rows}
    if figures.get("I") != ["58,1 %", "18 de 31", "90 % nacional", "10"]:
        failures.append(f"{where}: the report writes Meta I as {figures.get('I')!r}")
    waiting = next(row for row in rows if row[0].startswith("II. "))
    if (
        waiting[1] != "Espera un dato"
        or "Falta el denominador oficial" not in waiting[0]
    ):
        failures.append(f"{where}: the report writes Meta II as {figures.get('II')!r}")
    said = " ".join(report.inner_text().split())
    for text in (
        f"{LOCAL}. {month[0].upper()}{month[1:]}.",
        f"se calculan con las cifras de {year}",
        f"Planillas de {month} {states}",
        f"REM Serie A: datos a junio de {year} (datos públicos DEIS, con cifras hasta julio de {year}).",
        "Fórmulas: MINSAL",
    ):
        if text not in said:
            failures.append(
                f"{where}: the report does not say «{text}»: {said[:900]!r}"
            )
    page.screenshot(path=str(SHOTS / f"{where}-informe.png"), full_page=True)
    failures += letters(page, f"{where}, Informe del mes")
    page.evaluate("() => { window.print = () => { window.asked = true } }")
    page.get_by_role("button", name="Imprimir", exact=True).click()
    if not page.evaluate("() => window.asked === true"):
        failures.append(f"{where}: «Imprimir» does not open the browser's print")

    size = page.viewport_size
    page.set_viewport_size({"width": 390, "height": 800})
    if page.evaluate(
        "() => { const c = document.querySelector('.app-content'); return c.scrollWidth > c.clientWidth }"
    ):
        failures.append(f"{where}: at 390 px Informe del mes scrolls sideways")

    # Paper, on the longest page: GET planillas is read once, at load, so both routes come before it.
    pattern = re.compile(r"/apps/estadistica/api/v1/planillas(\?|$)")
    resumen = "**/apps/estadistica/api/v1/resumen*"
    year = None

    def full_resumen(route):
        nonlocal year
        response = route.fetch()
        body = response.json()
        body["ocs"]["data"], year = with_a_full_page(body["ocs"]["data"])
        route.fulfill(response=response, json=body)

    def full_planillas(route):
        answer = planillas_answer(2027)
        answer["mes"] = 12
        answer["series"] = [
            {
                "serie": serie,
                "meses": [
                    {
                        "mes": 12,
                        "estado": estado,
                        "motivo": None,
                        "cifras": None,
                        "archivo": None,
                    }
                ],
            }
            for serie, estado in (
                ("A", "rechazada"),
                ("BM", "en_llenado"),
                ("BS", "rechazada"),
                ("D", "en_llenado"),
                ("P", "rechazada"),
            )
        ]
        route.fulfill(json={"ocs": {"meta": {"status": "ok"}, "data": answer}})

    page.route(resumen, full_resumen)
    page.route(pattern, full_planillas)
    open_address(page, "#/informe")
    page.locator(".estadistica-report tbody tr").first.wait_for(timeout=30_000)
    said = " ".join(report.inner_text().split())
    for text in (
        "Planillas de diciembre de 2027 Serie A: Rechazada. Serie BM: En llenado.",
        f"REM Serie A: datos a septiembre de {year} (planilla del establecimiento, guardada el 28 de septiembre de {year + 1}).",
        f"REM Serie P: corte de junio de {year} (planilla del establecimiento, guardada el 28 de septiembre de {year + 1}).",
        "Escrito en Configuración: Meta VI.",
    ):
        if text not in said:
            failures.append(
                f"{where}: the full report does not say «{text}»: {said[:1500]!r}"
            )
    page.set_viewport_size(PAPER)
    page.emulate_media(media="print")
    still, bottom, over = printed(page)
    if still:
        failures.append(f"{where}: printed, the page still shows {still}")
    if bottom > PAPER["height"] or over:
        failures.append(
            f"{where}: printed, the report reaches {bottom} px of {PAPER['height']} and {over} elements pass its width"
        )
    print(f"note  {where}: the printed report is {bottom} px of {PAPER['height']} high")
    page.evaluate("() => { document.documentElement.style.filter = 'grayscale(1)' }")
    page.screenshot(path=str(SHOTS / f"{where}-informe-impreso.png"), full_page=True)
    page.evaluate("() => { document.documentElement.style.filter = '' }")
    if page.context.browser.browser_type.name == "chromium":
        pdf = page.pdf(
            path=str(SHOTS / f"{where}-informe.pdf"), prefer_css_page_size=True
        )
        pages = len(re.findall(rb"/Type\s*/Page\b", pdf))
        if pages != 1:
            failures.append(f"{where}: the report prints on {pages} pages")
    page.emulate_media(media="screen")
    page.set_viewport_size(size)
    page.unroute(pattern)
    page.unroute(resumen)

    # An address naming anything after the report is unknown; a refused GET resumen says why, with nothing to print.
    open_address(page, "#/informe/1")
    try:
        page.wait_for_url("**#/resumen", timeout=30_000)
    except PlaywrightTimeout:
        failures.append(f"{where}: #/informe/1 did not open the Resumen")
    page.route(resumen, refuse)
    ASKED_REFUSALS.append("/apps/estadistica/api/v1/resumen")
    open_address(page, "#/informe")
    failures += says(
        page, where, "Rechazado por la prueba.", "a refused report", exact=False
    )
    if page.get_by_role("button", name="Imprimir").count():
        failures.append(f"{where}: a refused report still offers «Imprimir»")
    page.unroute(resumen)
    ASKED_REFUSALS.remove("/apps/estadistica/api/v1/resumen")

    # A meta's panel, open on the Resumen, stays off the paper too.
    open_address(page, "#/resumen")
    page.locator(".estadistica-resumen__meta button").first.click()
    page.locator("aside.app-sidebar").wait_for(timeout=30_000)
    page.emulate_media(media="print")
    still = [
        selector
        for selector in ("aside.app-sidebar", ".app-navigation", "#header")
        if page.locator(selector).first.is_visible()
    ]
    if still:
        failures.append(f"{where}: printed with a panel open, the page shows {still}")
    page.emulate_media(media="screen")
    page.keyboard.press("Escape")
    return failures


def report_in_dark(browser, where):
    """Printed from the dark theme, the report's text is dark: paper has no dark theme."""
    with admin_in_dark(browser, where) as (page, errors, _, failures):
        open_address(page, "#/informe")
        page.locator(".estadistica-report tbody tr").first.wait_for(timeout=30_000)
        page.emulate_media(media="print")
        # CanvasText under a light color-scheme: black, as rgb().
        light = page.locator(".estadistica-report").evaluate(
            "(report) => [report, ...report.querySelectorAll('h2, h3, p, li, th, td, small')]"
            ".map((node) => getComputedStyle(node).color).filter((color) => color !== 'rgb(0, 0, 0)')"
        )
        if light:
            failures.append(
                f"{where}: printed from the dark theme, text is {sorted(set(light))}"
            )
    return failures + [f"console error in the {where} dark report: {e}" for e in errors]


def resumen_rows(page, where):
    """The Resumen (#196) over the same routed figures: the counts, as the metas table groups them; the metas below the
    goal with the furthest first; each waiting one with the figure it lacks and its people, never a percentage; every
    name whole, with the panel open too and on a phone; a press on a row opening the panel; and each evolution."""
    with routed_figures(page) as shown:
        open_address(page, "#/resumen")
        try:
            page.locator(".estadistica-resumen__meta").first.wait_for(timeout=30_000)
        except PlaywrightTimeout:
            return [
                f"{where}: the Resumen shows no meta row (.estadistica-resumen__meta)"
            ]
    metas = shown["answer"]["metas"]
    failures = []
    if resumen_counts(page) != counts_of(metas):
        failures.append(
            f"{where}: the Resumen counts {resumen_counts(page)}, not {counts_of(metas)}"
        )
    sections = [
        (
            section.locator("h3").inner_text().strip(),
            [
                name.split(". ")[0]
                for name in section.locator("li button").all_inner_texts()
            ],
        )
        for section in page.locator(".estadistica-resumen__grupo").all()
    ]
    waiting = [meta["codigo"] for meta in metas if meta["cumple"] is None]
    wanted = [
        ("Bajo la meta", ["VI", "I"]),
        ("Sobre la meta", ["V"]),
        ("Esperan un dato", waiting),
    ]
    if sections != wanted:
        failures.append(f"{where}: the Resumen lists {sections}, not {wanted}")
    rows = {
        row.locator("button").inner_text().strip().split(". ")[0]: " ".join(
            row.inner_text().split()
        )
        for row in page.locator(".estadistica-resumen__meta").all()
    }
    said = {
        "I": "Faltan 10 personas para llegar a la meta nacional (90 %).",
        "VI": "Faltan 13 personas para llegar a la meta nacional (72 %).",
        "V": "Alcanzada",
        "II": "Falta el denominador oficial de",
        "VII": "El denominador es 0.",
    }
    failures += [
        f"{where}: Meta {codigo}'s row reads {rows.get(codigo)!r}, without {text!r}"
        for codigo, text in said.items()
        if text not in rows.get(codigo, "")
    ]
    if "6 personas ya contadas." not in rows.get("II", ""):
        failures.append(f"{where}: Meta II's row reads {rows.get('II')!r}")
    failures += [
        f"{where}: the waiting Meta {codigo} shows a percentage: {rows[codigo]!r}"
        for codigo in waiting
        if "%" in rows.get(codigo, "%")
    ]
    bars = page.locator(".estadistica-resumen__meta [role=meter]").count()
    if bars != 3:
        failures.append(f"{where}: {bars} rows carry a bar, not 3")
    charts = page.locator(".estadistica-resumen__evolucion figure").count()
    if charts != sum(not meta["manual"] for meta in metas):
        failures.append(f"{where}: the Resumen draws {charts} evolutions")
    names = ".estadistica-resumen__meta .estadistica-resumen__abrir"
    failures += names_whole(page, names, metas, where)
    page.screenshot(path=str(SHOTS / f"{where}-resumen-cifras.png"), full_page=True)
    failures += letters(page, f"{where}, the Resumen with figures", ["small"])
    row = page.locator(".estadistica-resumen__meta").filter(
        has=page.get_by_role("button", name=re.compile(r"^V\. "))
    )
    # The row itself, not its name.
    row.locator(".estadistica-resumen__porcentaje").click()
    sidebar = page.locator("aside.app-sidebar")
    try:
        sidebar.wait_for(timeout=30_000)
        slid_in(page)
    except PlaywrightTimeout:
        return failures + [f"{where}: a press on Meta V's row did not open its panel"]
    if (
        not sidebar.locator(".app-sidebar-header__mainname")
        .inner_text()
        .startswith("Meta V ")
    ):
        failures.append(f"{where}: a press on Meta V's row opened another panel")
    failures += names_whole(page, names, metas, f"{where}, beside the panel")
    page.screenshot(path=str(SHOTS / f"{where}-resumen-panel.png"), full_page=True)
    failures += escape_gives_focus_back(
        page, row.locator("button"), f"{where}, Meta V's name on the Resumen"
    )
    size = page.viewport_size
    page.set_viewport_size({"width": 390, "height": 800})
    failures += letters(page, f"{where}, the Resumen at 390 px")
    failures += names_whole(page, names, metas, f"{where}, the Resumen at 390 px")
    page.screenshot(
        path=str(SHOTS / f"{where}-resumen-telefono.png"),
        full_page=True,
        animations="disabled",
    )
    page.set_viewport_size(size)
    return failures


def dark_resumen(browser, name):
    """The Resumen and Metas Sanitarias in the dark theme, which Nextcloud's default theme follows from the system."""
    page = browser.new_context(
        viewport={"width": 1400, "height": 900}, color_scheme="dark"
    ).new_page()
    errors = console_errors(page)
    log_in(page, ADMIN, ADMIN_PASSWORD)
    resumen_figures(page)
    page.screenshot(path=str(SHOTS / f"{name}-resumen-oscuro.png"), full_page=True)
    failures = resumen_rows(page, f"{name}-oscuro")
    failures += metas_rows(page, f"{name}-oscuro")
    return failures + [f"console error in the {name} dark theme: {e}" for e in errors]


@contextmanager
def admin_in_dark(browser, where):
    """The admin logged in under the dark theme, a theming user setting set through occ (#92) and cleared however it
    ends: the page, its console errors, the chunks it fetched, and the failure when the theme did not reach it."""
    occ("user:setting", ADMIN, "theming", "enabled-themes", '["dark"]')
    try:
        page = browser.new_context(viewport={"width": 1400, "height": 900}).new_page()
        errors = console_errors(page)
        fetched = chunks_fetched(page)
        log_in(page, ADMIN, ADMIN_PASSWORD)
        failures = (
            []
            if "dark" in page.evaluate("() => document.body.dataset.themes ?? ''")
            else [f"{where}: the admin's dark theme did not reach the page"]
        )
        yield page, errors, fetched, failures
        page.context.close()
    finally:
        occ("user:setting", ADMIN, "theming", "enabled-themes", "--delete", check=False)


def dark_views(browser, name):
    """Every view from the navigation in the admin's dark theme (#92)."""
    with admin_in_dark(browser, name) as (page, errors, fetched, failures):
        failures += walk_the_navigation(page, fetched, f"{name}-oscuro")
    return failures + [
        f"console error in the {name} dark theme's views: {e}" for e in errors
    ]


def historico_months(year, count):
    """The first months of a year, month m as m of 12."""
    return [
        {
            "mes": f"{year}-{m:02d}",
            "numerador": m,
            "denominador": 12,
            "porcentaje": round(100 * m / 12, 2),
        }
        for m in range(1, count + 1)
    ]


def historico_ruta(year):
    """A ruta over one synthetic código of the REM's sheet A02."""
    codigo = {
        "codigo": "A0200002",
        "hoja": "A02",
        "seccion": "SECCIÓN A: NAVEGADOR",
        "prestacion": "Prueba del navegador",
        "columnas": {"col06": "Total"},
        "nota": None,
    }
    return {
        "numerador": {
            "fuente": "rem-a",
            "nombre": "REM Serie A",
            "desde": f"{year}-01",
            "hasta": f"{year}-12",
            "sumar": [[codigo]],
            "restar": [],
        },
        "denominador": None,
    }


def with_a_historico(answer):
    """GET resumen with its first REM meta given a figure for March and two comparable years, for the detail alone."""
    anio = answer["anio"]
    meta = next(meta for meta in answer["metas"] if not meta["manual"])
    meta.update(
        estado=None,
        mes=f"{anio}-03",
        numerador=3,
        denominador=12,
        porcentaje=25.0,
        cumple=False,
        origen="datos públicos DEIS",
        fecha_corte=f"{anio}-04",
        historico=[
            {
                "anio": anio - 1,
                "estado": None,
                "cierre": 100.0,
                "meses": historico_months(anio - 1, 12),
                "ruta": historico_ruta(anio - 1),
            },
            {
                "anio": anio,
                "estado": None,
                "cierre": None,
                "meses": historico_months(anio, 3),
                "ruta": historico_ruta(anio),
            },
        ],
    )
    return answer, meta


def slid_in(page):
    """Waits out NcAppSidebar's slide-in, whose end moves the focus to its header."""
    page.wait_for_function(
        "() => { const aside = document.querySelector('aside.app-sidebar');"
        " return aside !== null && !/slide-right-enter/.test(aside.className) }",
        timeout=10_000,
    )


def resumen_detail(browser, name, scheme):
    """A meta's detail beside the Resumen (#86), both tabs, in this browser and colour scheme."""
    where = f"{name} {scheme}"
    page = browser.new_context(
        viewport={"width": 1400, "height": 900}, color_scheme=scheme
    ).new_page()
    errors = console_errors(page)
    fetched = chunks_fetched(page)
    shown = {}

    def synthetic(route):
        response = route.fetch()
        body = response.json()
        body["ocs"]["data"], shown["meta"] = with_a_historico(body["ocs"]["data"])
        route.fulfill(response=response, json=body)

    page.route("**/apps/estadistica/api/v1/resumen*", synthetic)
    log_in(page, ADMIN, ADMIN_PASSWORD)
    page.locator(".estadistica-resumen__meta").first.wait_for(timeout=30_000)
    failures = letters(page, f"{where}, the Resumen", ["small"])
    sidebar = page.locator("aside.app-sidebar")
    selected = lambda: (
        sidebar.locator("[role=tab][aria-selected=true]").inner_text().strip()
    )
    name_of = f"{shown['meta']['codigo']}. {shown['meta']['nombre']}"
    title = page.locator(".estadistica-resumen__meta").get_by_role(
        "button", name=name_of, exact=True
    )
    title.click()
    plot = sidebar.locator(".estadistica-chart__plot svg")
    try:
        plot.wait_for(timeout=30_000)
        slid_in(page)
        page.wait_for_function(
            "(svg) => Math.abs(svg.getAttribute('width') - svg.parentElement.getBoundingClientRect().width) <= 1",
            arg=plot.element_handle(),
            timeout=10_000,
        )
    except PlaywrightTimeout:
        failures.append(
            f"{where}: the detail's chart never drew at its container's width"
        )
    if selected() != "Avance":
        failures.append(
            f"{where}: a row's name opened the detail on {selected()!r}, not Avance"
        )
    failures += resumen_theme(page, where)
    failures += letters(
        page,
        f"{where}, the Avance tab",
        [".estadistica-detail__cuenta"],
    )
    drawn = plot.evaluate(
        "(svg) => { const probe = document.createElement('span'); probe.style.color = 'var(--color-primary-element)';"
        " probe.style.fontSize = '13px'; svg.parentElement.append(probe);"
        " const primary = getComputedStyle(probe).color, small = getComputedStyle(probe).fontSize; probe.remove();"
        " return { font: getComputedStyle(svg.querySelector('text')).fontSize, small, primary,"
        " newest: getComputedStyle(svg.querySelector('.estadistica-chart__line--emphasis path')).stroke } }"
    )
    if drawn["font"] != drawn["small"] or drawn["newest"] != drawn["primary"]:
        failures.append(
            f"{where}: the chart's text is {drawn['font']} and its newest year {drawn['newest']},"
            f" not {drawn['small']} in the primary {drawn['primary']}"
        )
    plot.focus()
    page.keyboard.press("ArrowLeft")
    said = sidebar.locator(".estadistica-chart__readout").inner_text().strip()
    if not said.startswith("noviembre:"):
        failures.append(
            f"{where}: focus and ArrowLeft on the chart say {said!r}, not noviembre"
        )
    page.screenshot(path=str(SHOTS / f"{name}-detalle-avance-{scheme}.png"))

    sidebar.get_by_role("tab", name="Por mes").click()
    meses = sidebar.locator("[role=tabpanel]:not([aria-hidden=true])").inner_text()
    if (
        selected() != "Por mes"
        or "diciembre de" not in meses
        or "marzo de" not in meses
    ):
        failures.append(f"{where}: the Por mes tab shows {meses[:200]!r}")
    failures += letters(
        page, f"{where}, the Por mes tab", [".estadistica-month-table__count"]
    )
    page.screenshot(path=str(SHOTS / f"{name}-detalle-mes-{scheme}.png"))
    sidebar.get_by_role("tab", name="Cálculo").click()
    calculo = sidebar.locator("[role=tabpanel]:not([aria-hidden=true])").inner_text()
    if "Se cuenta en el REM A02." not in calculo or "A0200002" in calculo:
        failures.append(f"{where}: the Cálculo tab shows {calculo[:200]!r}")
    failures += letters(page, f"{where}, the Cálculo tab")

    chart = page.locator(".estadistica-resumen__evolucion").get_by_role(
        "button", name=name_of, exact=True
    )
    for opener, what in ((title, "name"), (chart, "evolution")):
        if opener is chart:
            opener.click()
            sidebar.wait_for(timeout=30_000)
            slid_in(page)
            if selected() != "Avance":
                failures.append(
                    f"{where}: an evolution's name opened the detail on {selected()!r}"
                )
        failures += escape_gives_focus_back(
            page, opener, f"{where}, the detail opened by {what}"
        )
    if "estadistica-detalle.js" not in fetched:
        failures.append(
            f"{where}: the detail opened without fetching its chunk estadistica-detalle.js"
        )
    page.context.close()
    return failures + [f"console error in the {where} detail: {e}" for e in errors]


# The app's four letter sizes (#187): text, page title, section title and secondary text.
SIZES = {"15px", "22px", "17px", "13px"}
# The selectors of App.vue's section-title and secondary rules, by the size each one sets.
ROLES = {
    "17px": (
        ":is(h2, h3, h4):not(.estadistica-heading h2)",
        ".app-sidebar-header__mainname",
        ".app-content .empty-content__name",
        ".estadistica-builder__step > legend",
    ),
    "13px": (
        "[class*='__hint']",
        "[class*='__about']",
        "caption",
        "small",
        ".estadistica-detail__cuenta",
        ".estadistica-month-table__count",
        ".estadistica-answer__who",
    ),
}


def letters(page, where, expected=()):
    """Every text the open view shows is one of the four sizes, each role its own, and nothing is wider than the screen."""
    found = page.evaluate(
        """(selectors) => {
        const root = document.querySelector('.app-estadistica')
        const shown = [...root.querySelectorAll('*')].filter((n) => n.getClientRects().length
            && !n.closest('svg, .hidden-visually')
            && [...n.childNodes].some((c) => c.nodeType === 3 && c.textContent.trim()))
        const page = root.querySelector('.app-content')
        const sizes = (selector) => [...root.querySelectorAll(selector)]
            .filter((n) => n.getClientRects().length && !n.closest('svg, .hidden-visually'))
            .map((n) => getComputedStyle(n).fontSize)
        return {
            roles: Object.fromEntries(selectors.map((selector) => [selector, sizes(selector)])),
            texts: shown.map((n) => [getComputedStyle(n).fontSize, n.tagName.toLowerCase() + '.' + n.classList[0]]),
            title: getComputedStyle(root.querySelector('.estadistica-heading h2')).fontSize,
            wide: page.scrollWidth - page.clientWidth,
            screen: document.documentElement.scrollWidth - window.innerWidth,
        }
    }""",
        [selector for selectors in ROLES.values() for selector in selectors],
    )
    other = sorted(
        {f"{size} {what}" for size, what in found["texts"] if size not in SIZES}
    )
    failures = [f"{where}: letters of other sizes: {other}"] if other else []
    for size, selectors in ROLES.items():
        for selector in selectors:
            got = found["roles"][selector]
            if wrong := sorted(set(got) - {size}):
                failures.append(
                    f"{where}: {selector} is {', '.join(wrong)}, not {size}"
                )
            elif not got and selector in expected:
                failures.append(f"{where}: no visible {selector}")
    if found["title"] != "22px":
        failures.append(f"{where}: the page title is {found['title']}, not 22px")
    if found["wide"] > 0 or found["screen"] > 0:
        failures.append(
            f"{where}: overflows sideways by {max(found['wide'], found['screen'])} px"
        )
    return failures


def menu_and_sizes(browser, name):
    """Every view at 1440, 900 and 390 px, light and dark: its letters, its width, and the menu by keyboard (#193)."""
    failures = []
    for scheme in ("light", "dark"):
        for width in (1440, 900, 390):
            page = browser.new_context(
                viewport={"width": width, "height": 800}, color_scheme=scheme
            ).new_page()
            errors = console_errors(page)
            log_in(page, ADMIN, ADMIN_PASSWORD)
            where = f"{name} {scheme} at {width} px"
            for label, chunk, shown in VIEWS:
                open_address(page, f"#/{chunk}")
                page.locator(shown).first.wait_for(timeout=30_000)
                failures += letters(page, f"{where}, {label}")
            page.screenshot(path=str(SHOTS / f"{name}-{scheme}-{width}.png"))
            menu = page.locator(".app-navigation")
            toggle = page.locator("button.app-navigation-toggle")
            for _ in range(2):
                closed = "app-navigation--closed" in menu.get_attribute("class")
                toggle.press("Enter")
                try:
                    page.wait_for_function(
                        "(was) => document.querySelector('.app-navigation').classList.contains('app-navigation--closed') !== was",
                        arg=closed,
                        timeout=5_000,
                    )
                except PlaywrightTimeout:
                    failures.append(
                        f"{where}: Enter on the toggle did not {'open' if closed else 'close'} the menu"
                    )
            if [
                c.strip()
                for c in page.locator(".app-navigation-caption").all_text_contents()
            ] != ["Análisis"]:
                failures.append(f"{where}: the menu has no «Análisis» caption")
            failures += [f"console error {where}: {e}" for e in errors]
            page.context.close()
    return failures


ADMIN_SECTION = f"{BASE}/index.php/settings/admin/estadistica"
# The app's scripts, as page.route matches them: its bundles and their chunks.
APP_SCRIPTS = "**/estadistica/js/**"
# The app's own requests: its OCS API and its admin routes, never its page or its scripts.
APP_REQUESTS = re.compile(r"/apps/estadistica/(api|admin)/")
# aps-common's StartupScreen: the line it reveals after STARTUP_FAILURE_S when the app has not started.
STARTUP_FAILURE = "«Estadística» no se pudo cargar. Recarga la página y, si sigue igual, avisa al administrador."
STARTUP_FAILURE_S = 20
# Each view's waits while the app's requests are held: its address and its spinners' labels.
WAITS = [
    ("#/resumen", ["Cargando el resumen…"]),
    ("#/metas", ["Cargando las Metas Sanitarias…"]),
    ("#/planillas", ["Cargando las planillas…"]),
    ("#/consultar", ["Cargando las fuentes…"]),
    ("#/preguntas", ["Cargando las preguntas…"]),
    ("#/tableros", ["Cargando los tableros…"]),
    (
        "#/configuracion",
        [
            "Cargando las metas…",
            "Cargando los permisos de las planillas…",
            "Cargando los formularios del DEIS…",
        ],
    ),
    ("#/informe", ["Cargando el informe del mes…"]),
]


def startup_screen(browser, where):
    """The app page and the admin section start on aps-common's startup screen (#255): with the app's scripts
    blocked, core's spinner shows at once, the failure line only after STARTUP_FAILURE_S, and the admin section's
    establishment block stands; with them, the app replaces the screen and the line never shows."""
    failures = []
    page = browser.new_page(viewport={"width": 1400, "height": 900})
    log_in(page, ADMIN, ADMIN_PASSWORD)
    for address, mount, started_on in (
        (APP, "#estadistica", ".app-navigation"),
        (ADMIN_SECTION, "#estadistica-admin", ".settings-section"),
    ):
        screen = page.locator(f"{mount} > .aps-startup")
        line = screen.get_by_role("alert")
        page.route(APP_SCRIPTS, lambda route: route.abort())
        opened = time.monotonic()
        page.goto(address, wait_until="domcontentloaded")
        try:
            screen.get_by_role("status").wait_for(timeout=5_000)
        except PlaywrightTimeout:
            failures.append(f"{where}: {address} shows no startup spinner at once")
            page.unroute(APP_SCRIPTS)
            continue
        if line.is_visible():
            failures.append(f"{where}: {address} shows the failure line at once")
        if line.text_content().strip() != STARTUP_FAILURE:
            failures.append(
                f"{where}: {address}'s failure line reads «{line.text_content().strip()}»"
            )
        try:
            line.wait_for(state="visible", timeout=(STARTUP_FAILURE_S + 10) * 1000)
            if (shown_after := time.monotonic() - opened) < STARTUP_FAILURE_S:
                failures.append(
                    f"{where}: {address}'s failure line shows after {shown_after:.1f} s"
                )
        except PlaywrightTimeout:
            failures.append(
                f"{where}: {address}'s failure line never shows with the scripts blocked"
            )
        if (
            mount == "#estadistica-admin"
            and not page.locator("#estadistica-establishment h2").is_visible()
        ):
            failures.append(
                f"{where}: the establishment block is gone with the scripts blocked"
            )
        page.screenshot(path=str(SHOTS / f"{where}-startup-{mount[1:]}.png"))
        page.unroute(APP_SCRIPTS)

        page.goto(address, wait_until="domcontentloaded")
        page.locator(f"{mount} {started_on}").first.wait_for(timeout=30_000)
        if screen.count() or page.get_by_text(STARTUP_FAILURE).count():
            failures.append(
                f"{where}: {address} keeps the startup screen once the app started"
            )
    page.context.close()
    return failures


def waits_show_the_spinner(browser, where, tablero):
    """Every wait of the app shows the shared spinner, named by what it waits for, with no wait's text on screen (#255):
    each view's first read, in the middle of the view, and the admin section's, held; Consultar's hojas;
    a tablero card's consulta, given the tablero; and «Consultar» and the admin section's file button are busy buttons
    while they work."""
    failures = []
    page = browser.new_page(viewport={"width": 1400, "height": 900})
    log_in(page, ADMIN, ADMIN_PASSWORD)

    with unanswered(page, APP_REQUESTS):
        for address, labels in WAITS:
            open_address(page, address)
            for label in labels:
                failures += spinner_shows(page, f"{where} {address}", label)
            if len(labels) == 1:
                failures += centred(page, f"{where} {address}", labels[0])
        page.goto(ADMIN_SECTION)
        failures += spinner_shows(page, f"{where} admin", "Cargando las cifras REM…")
    page.unroute(APP_REQUESTS)

    with unanswered(page, "**/api/v1/fuentes/**"):
        open_address(page, "#/consultar")
        failures += spinner_shows(
            page, f"{where} #/consultar", "Cargando las hojas del REM…"
        )
    page.unroute("**/api/v1/fuentes/**")

    with unanswered(page, "**/api/v1/consultas*"):
        open_address(page, f"#/tableros/{tablero['id']}")
        failures += spinner_shows(page, f"{where} tablero", "Consultando…")
        open_address(page, "#/consultar")
        search_the_prestacion(page)
        choose(page, "Columnas que se suman", "Total (col01)")
        ask = page.locator(".estadistica-builder__ask button")
        ask.click()
        failures += busy(ask, f"{where} #/consultar", "Consultar")

    with unanswered(page, "**/apps/estadistica/admin/drop"):
        page.goto(ADMIN_SECTION)
        pick_in_files(page, "/REM-navegador.zip")
        drop = page.get_by_role("button", name="Elegir un archivo en Archivos…")
        drop.click()
        failures += busy(drop, f"{where} admin", "Elegir un archivo en Archivos…")
    page.context.close()
    return failures


def main():
    SHOTS.mkdir(exist_ok=True)
    failures = []
    made = {}
    previous_code = occ("config:app:get", "estadistica", "deis_code", check=False)
    previous_mode = occ("config:app:get", "core", "backgroundjobs_mode", check=False)

    try:
        occ("background:cron")
        dismiss_first_run_wizard()
        psql(
            "INSERT INTO oc_estadistica_rem (serie, anio, mes, estab, codigo, col01) VALUES "
            + ", ".join(
                f"('A', {YEAR}, {mes}, {estab}, '{CODE}', {valor})"
                for estab, mes, valor in ROWS
            )
            + ";"
        )
        made["rows"] = True
        occ("config:app:set", "estadistica", "deis_code", f"--value={LOCAL}")

        token = (
            occ("user:add-app-password", ADMIN, f"--name=browser-{RUN}", "-n")
            .stdout.strip()
            .splitlines()[-1]
        )
        made["token"] = True

        psql(
            "INSERT INTO oc_estadistica_rem (serie, anio, mes, estab, codigo, col06) VALUES "
            + ", ".join(
                f"('A', {METAS_YEAR}, {mes}, {LOCAL}, '{codigo}', {valor})"
                for codigo, mes, valor in METAS_ROWS
            )
            + ";"
        )
        made["metas"] = True

        psql(
            f"INSERT INTO oc_estadistica_ingest (anio, serie, origin, row_count, fecha_corte) VALUES ({YEAR}, 'A', 'deis', {len(ROWS)}, '{YEAR}-02');"
            f"INSERT INTO oc_estadistica_dictionary (anio, serie, name, sheets, codes, checked_at) VALUES ({YEAR}, 'A', 'DICCIONARIO navegador', '{{\"{HOJA}\": \"REM-{HOJA}\"}}', 1, 0);"
            f"INSERT INTO oc_estadistica_code (anio, serie, codigo, orden, hoja, seccion, prestacion, columnas) VALUES ({YEAR}, 'A', '{CODE}', 1, '{HOJA}', '{SECCION}', '{PRESTACION}', '{{\"1\": \"Total\"}}');"
        )
        made["catalogo"] = True

        # App config values reach the web workers within seconds, not at once:
        # ask until the local series is the one just configured. A worker that
        # still sees no code refuses with 422.
        deadline = time.monotonic() + 30
        while True:
            try:
                answer = ocs("POST", "consultas", token, {"consulta": SPEC})
            except urllib.error.HTTPError as error:
                if error.code != 422 or time.monotonic() >= deadline:
                    raise
            else:
                if (
                    answer["etiquetas"]["local"] == LOCAL
                    or time.monotonic() >= deadline
                ):
                    break
            time.sleep(1)
        if answer["etiquetas"]["local"] != LOCAL:
            failures.append(
                f"the web workers never saw deis_code {LOCAL}: the local series is {answer['etiquetas']['local']!r}"
            )

        pregunta = ocs(
            "POST",
            "preguntas",
            token,
            {"titulo": f"Navegador {RUN}", "consulta": SPEC, "tipo": "barra"},
        )
        made["pregunta"] = pregunta["id"]
        tablero = ocs(
            "POST",
            "tableros",
            token,
            {
                "titulo": f"Tablero navegador {RUN}",
                "tarjetas": [{"pregunta": pregunta["id"], "ancho": 3}],
            },
        )
        made["tablero"] = tablero["id"]

        occ("user:add", "--password-from-env", READER, env={"OC_PASS": READER_PASSWORD})
        made["reader"] = True

        expected = api_figures(answer)
        if (answer["series"]["nacional"], len(expected)) != (None, 2):
            failures.append(
                f"the comparing consulta was not answered with our two months alone: {answer['series']}"
            )
        meta_vi = next(
            meta
            for meta in ocs("GET", f"indicadores?anio={METAS_YEAR}&pares=", token)[
                "indicadores"
            ]
            if meta["codigo"] == "VI"
        )
        february = next(
            mes for mes in meta_vi["meses"] if mes["mes"] == f"{METAS_YEAR}-02"
        )
        if (february["numerador"], february["denominador"], february["porcentaje"]) != (
            5,
            8,
            62.5,
        ):
            failures.append(
                f"GET indicadores did not answer the seeded {METAS_YEAR} figures for Meta VI: {february}"
            )
        resumen_answer = ocs("GET", "resumen", token)
        resumen = resumen_api_figures(resumen_answer)
        failures += resumen_against_indicadores(
            resumen_answer,
            ocs("GET", f"indicadores?anio={resumen_answer['anio']}&pares=", token),
        )
        if expected != {"enero de 2009": ("4",), "febrero de 2009": ("6",)}:
            failures.append(f"the API did not answer the seeded figures: {expected}")

        with sync_playwright() as p:
            browser = p.chromium.launch()

            # a15: the creator's card shows the API's figures.
            page = browser.new_page(viewport={"width": 1400, "height": 900})
            errors = console_errors(page)
            fetched = chunks_fetched(page)
            log_in(page, ADMIN, ADMIN_PASSWORD)

            # docs/adr/0009: the app opens on the Resumen, whose cards show GET resumen's figures.
            shown_resumen = resumen_figures(page)
            page.screenshot(path=str(SHOTS / "resumen.png"), full_page=True)
            if shown_resumen != resumen:
                failures.append(
                    f"the Resumen's rows show {shown_resumen}, the API answers {resumen}"
                )
            if resumen_counts(page) != counts_of(resumen_answer["metas"]):
                failures.append(
                    f"the Resumen counts {resumen_counts(page)}, the API answers {counts_of(resumen_answer['metas'])}"
                )
            controls = sorted(resumen)
            reached = keyboard_reaches(page, len(controls))
            if sorted(reached) != controls:
                failures.append(
                    f"a keyboard reaches the buttons of only these Resumen rows: {reached}, not {controls}"
                )
            failures += resumen_rows(page, "chromium")
            failures += metas_rows(page, "chromium")
            failures += metas_typed_denominador(page, "chromium")
            failures += configuracion_page(page, "chromium")
            failures += formularios_page(page, "chromium", token)
            failures += permisos_page(page, "chromium", token)
            failures += planillas_page(page, "chromium")
            failures += report_page(page, "chromium", token)
            failures += report_in_dark(browser, "chromium")

            rows = open_the_tablero(page, f"Tablero navegador {RUN}")
            shown = card_figures(rows)
            page.screenshot(path=str(SHOTS / "tablero.png"), full_page=True)
            if shown != expected:
                failures.append(
                    f"a15: the card shows {shown}, the API answers {expected}"
                )
            if page.locator(".estadistica-card .estadistica-chart").count() != 1:
                failures.append("the card drew no chart above its table")
            failures += answer_chart(page, ".estadistica-card", "chromium tablero")
            failures += arrange_the_card(page, f"Navegador {RUN}")
            failures += open_the_pregunta(page, f"Navegador {RUN}", "chromium pregunta")
            failures += walk_the_navigation(page, fetched, "chromium")
            failures += addresses(page, "chromium", pregunta)
            page.context.grant_permissions(["clipboard-read", "clipboard-write"])
            failures += tablero_links(page, "chromium", tablero, token)
            failures += reopen(page, "chromium", token, pregunta)
            failures += replace(page, "chromium", token)
            failures += unit_files(page, "chromium", token)
            failures += unit_workbook(page, "chromium", token)

            # #88: a consulta from the search to the answer, then the layout at the narrowest desktop.
            log_in(page, ADMIN, ADMIN_PASSWORD)
            if (asked := ask_in_consultar(page, "chromium")) != expected:
                failures.append(f"Consultar shows {asked}, the API answers {expected}")
            failures += letters(page, "chromium consultar", ANSWERED)
            failures += answer_chart(
                page, ".estadistica-builder__answer", "chromium consultar barras"
            )
            page.get_by_text("Líneas", exact=True).click()
            failures += answer_chart(
                page, ".estadistica-builder__answer", "chromium consultar lineas"
            )
            page.set_viewport_size(NARROWEST_DESKTOP)
            failures += steps_beside_the_answer(
                page, "chromium at 1024 px", beside=True
            )
            failures += [f"console error for the creator: {e}" for e in errors]

            # a8: a second user who administers nothing reads the same tablero.
            reader = browser.new_context(
                viewport={"width": 1400, "height": 900}
            ).new_page()
            reader_errors = console_errors(reader)
            log_in(reader, READER, READER_PASSWORD)
            rows = open_the_tablero(reader, f"Tablero navegador {RUN}")
            if card_figures(rows) != expected:
                failures.append(
                    f"a8: the second user's card shows {card_figures(rows)}, the API answers {expected}"
                )
            if (
                reader.get_by_role(
                    "button", name=f"Acciones de la tarjeta «Navegador {RUN}»"
                ).count()
                != 0
            ):
                failures.append(
                    "a8: the second user sees controls to change someone else's tablero"
                )
            if (
                reader.get_by_role(
                    "button", name=f"Acciones del tablero «Tablero navegador {RUN}»"
                ).count()
                != 1
            ):
                failures.append(
                    "#128: the second user is offered no tablero actions, where «Copiar enlace» is"
                )
            navigation_entry(reader, "Preguntas").click()
            try:
                reader.get_by_role(
                    "button", name=f"Editar la consulta de «Navegador {RUN}»"
                ).wait_for(timeout=30_000)
            except PlaywrightTimeout:
                failures.append(
                    "#129: the second user is offered no «Editar consulta» on someone else's pregunta"
                )
            if navigation_entry(reader, SETTINGS).count() != 0:
                failures.append(f"the second user, no admin, is offered «{SETTINGS}»")
            if navigation_entry(reader, "Configuración").count() != 0:
                failures.append("the second user, no admin, is offered «Configuración»")
            reader.screenshot(path=str(SHOTS / "tablero-lector.png"), full_page=True)
            # #130: «Reemplazar» is offered to the pregunta's creator and whoever administers Estadística only.
            shown = next(
                p
                for p in ocs("GET", "preguntas", token)
                if p["titulo"] == f"Reabierta chromium {RUN} 2"
            )
            open_address(reader, f"#/preguntas/{shown['id']}/editar")
            reader.get_by_role("button", name="Guardar como nueva").wait_for(
                timeout=30_000
            )
            if reader.get_by_role("button", name="Reemplazar").count() != 0:
                failures.append(
                    "#130: the second user is offered «Reemplazar» on someone else's pregunta"
                )
            failures += [
                f"console error for the second user: {e}" for e in reader_errors
            ]

            # A phone: the rows stack, and nothing is wider than the screen.
            phone = browser.new_context(
                viewport={"width": 375, "height": 800}
            ).new_page()
            phone_errors = console_errors(phone)
            log_in(phone, ADMIN, ADMIN_PASSWORD)
            resumen_figures(phone)
            phone.screenshot(path=str(SHOTS / "resumen-telefono.png"), full_page=True)
            if phone.evaluate(
                "() => { const r = document.querySelector('.estadistica-resumen'); return r.scrollWidth > r.clientWidth }"
            ):
                failures.append("the Resumen is wider than a 375 px screen")
            if not phone.locator(".app-navigation").evaluate(
                "(n) => n.classList.contains('app-navigation--closed')"
            ):
                failures.append("on a phone the navigation stays open over the Resumen")
            failures += title_clears_the_toggle(phone, "a phone")
            phone.locator("button.app-navigation-toggle").click()
            navigation_entry(phone, "Consultar").click()
            phone.locator(".estadistica-builder__steps").wait_for(timeout=30_000)
            failures += steps_beside_the_answer(phone, "a phone", beside=False)
            failures += admin_fits_a_phone(phone)
            failures += [f"console error on a phone: {e}" for e in phone_errors]
            failures += dark_resumen(browser, "chromium")
            failures += dark_views(browser, "chromium")
            failures += menu_and_sizes(browser, "chromium")
            failures += startup_screen(browser, "chromium")
            failures += waits_show_the_spinner(browser, "chromium", tablero)
            failures += resumen_detail(browser, "chromium", "light") + resumen_detail(
                browser, "chromium", "dark"
            )

            # The dark theme: a consulta still runs, with no violation or console error.
            with admin_in_dark(browser, "chromium consultar") as (
                dark,
                dark_errors,
                _,
                dark_failures,
            ):
                failures += dark_failures
                if (asked := ask_in_consultar(dark, "chromium-oscuro")) != expected:
                    failures.append(
                        f"Consultar in the dark theme shows {asked}, the API answers {expected}"
                    )
                failures += answer_chart(
                    dark, ".estadistica-builder__answer", "chromium oscuro consultar"
                )
                failures += open_the_pregunta(
                    dark, f"Navegador {RUN}", "chromium oscuro pregunta"
                )
                open_the_tablero(dark, f"Tablero navegador {RUN}")
                failures += answer_chart(
                    dark, ".estadistica-card", "chromium oscuro tablero"
                )
            failures += [f"console error in the dark theme: {e}" for e in dark_errors]

            browser.close()

            # The shell again in Firefox, whose CSP enforcement and module loading are its own.
            # Firefox reads the clipboard back only with its testing preference.
            firefox = p.firefox.launch(
                firefox_user_prefs={"dom.events.testing.asyncClipboard": True}
            )
            page = firefox.new_page(viewport={"width": 1400, "height": 900})
            firefox_errors = console_errors(page)
            fetched = chunks_fetched(page)
            log_in(page, ADMIN, ADMIN_PASSWORD)
            failures += walk_the_navigation(page, fetched, "firefox")
            failures += planillas_page(page, "firefox")
            failures += formularios_page(page, "firefox", token)
            failures += permisos_page(page, "firefox", token)
            failures += report_page(page, "firefox", token)
            failures += report_in_dark(firefox, "firefox")
            failures += addresses(page, "firefox", pregunta)
            failures += tablero_links(page, "firefox", tablero, token)
            failures += reopen(page, "firefox", token, pregunta)
            failures += replace(page, "firefox", token)
            failures += unit_files(page, "firefox", token)
            failures += unit_workbook(page, "firefox", token)
            log_in(page, ADMIN, ADMIN_PASSWORD)
            if (asked := ask_in_consultar(page, "firefox")) != expected:
                failures.append(
                    f"Consultar in Firefox shows {asked}, the API answers {expected}"
                )
            failures += letters(page, "firefox consultar", ANSWERED)
            failures += answer_chart(
                page, ".estadistica-builder__answer", "firefox consultar"
            )
            failures += open_the_pregunta(page, f"Navegador {RUN}", "firefox pregunta")
            open_the_tablero(page, f"Tablero navegador {RUN}")
            failures += answer_chart(page, ".estadistica-card", "firefox tablero")
            failures += [f"console error in Firefox: {e}" for e in firefox_errors]
            failures += dark_resumen(firefox, "firefox")
            failures += dark_views(firefox, "firefox")
            failures += menu_and_sizes(firefox, "firefox")
            failures += startup_screen(firefox, "firefox")
            failures += waits_show_the_spinner(firefox, "firefox", tablero)
            failures += resumen_detail(firefox, "firefox", "light") + resumen_detail(
                firefox, "firefox", "dark"
            )
            firefox.close()
    finally:
        if "tablero" in made:
            ocs("DELETE", f"tableros/{made['tablero']}", token)
        if "pregunta" in made:
            for saved in ocs("GET", "preguntas", token):
                if RUN in saved["titulo"]:
                    ocs("DELETE", f"preguntas/{saved['id']}", token)
        if made.get("token"):
            listed = occ("user:auth-tokens:list", ADMIN, check=False).stdout
            for line in listed.splitlines():
                if f"| browser-{RUN} " in line:
                    occ(
                        "user:auth-tokens:delete",
                        ADMIN,
                        line.split("|")[1].strip(),
                        check=False,
                    )
        if made.get("reader"):
            occ("user:delete", READER, check=False)
        if made.get("rows"):
            psql(f"DELETE FROM oc_estadistica_rem WHERE codigo = '{CODE}';")
        if made.get("catalogo"):
            psql(
                f"DELETE FROM oc_estadistica_code WHERE anio = {YEAR} AND codigo = '{CODE}';"
                f"DELETE FROM oc_estadistica_dictionary WHERE anio = {YEAR} AND serie = 'A';"
                f"DELETE FROM oc_estadistica_ingest WHERE anio = {YEAR} AND serie = 'A';"
            )
        if made.get("metas"):
            psql(
                f"DELETE FROM oc_estadistica_rem WHERE estab = {LOCAL} AND anio = {METAS_YEAR} AND codigo IN ('A0200002', 'A0200001');"
            )
        if previous_code.returncode == 0:
            occ(
                "config:app:set",
                "estadistica",
                "deis_code",
                f"--value={previous_code.stdout.strip()}",
                check=False,
            )
        else:
            occ("config:app:delete", "estadistica", "deis_code", check=False)
        if previous_mode.returncode == 0:
            occ(f"background:{previous_mode.stdout.strip()}", check=False)
        else:
            occ("config:app:delete", "core", "backgroundjobs_mode", check=False)

    if IGNORED:
        print(
            f"note  ignored {len(IGNORED)} console error(s) of Nextcloud's own user status or a refusal asked for on purpose: {IGNORED}"
        )
    for failure in failures:
        print(f"FAIL  {failure}")
    if failures:
        print(f"\n{len(failures)} check(s) failed")
        return 1
    print("ok    a15: the tablero card's local and national figures are the API's")
    print(
        "ok    a8: a second user reads the tablero, with no control to change it but the tablero's actions"
    )
    print(
        "ok    the Resumen opens first, its counts and rows show GET resumen's figures, which are GET indicadores' local months, the furthest from its goal first, every name whole, a keyboard reaches each row's button, and it fits a phone"
    )
    print(
        "ok    «Informe del mes» opens from the Resumen and Metas Sanitarias with the eight metas' whole names and figures, the month's planillas and the sources, and prints black on white on one Carta page with no menu or panel, in Chromium and Firefox"
    )
    print(
        "ok    a panel's status badges take the light and the dark theme's own colours, and Metas Sanitarias is one grouped table whose rows open a three-tab panel by keyboard and read as cards on a phone, in Chromium and Firefox"
    )
    print(
        "ok    a meta's detail opens on Avance from its row's name and its evolution's, its chart at its container's width in the theme's primary, read by keyboard, Escape giving the focus back, light and dark, in Chromium and Firefox"
    )
    print(
        f"ok    Chromium and Firefox open every view from the navigation, each with its chunk, light and dark, and «{SETTINGS}» opens the admin section for an admin only"
    )
    print(
        "ok    every view opens from its address and a reload keeps it, Back and Forward step between views, an unknown address opens #/resumen, and a half-built consulta stays out of the address, in Chromium and Firefox"
    )
    print(
        "ok    #/tableros/<id> opens its tablero, after a reload and for a tablero created after the view opened, Back from a tablero chosen returns to the list, «Copiar enlace» copies the absolute address with a toast and a refused copy says so, and a deleted or wrong tablero says «Este tablero ya no existe» above the list at #/tableros, with Back returning to the address before it, in Chromium and Firefox"
    )
    print(
        "ok    a pregunta the builder saved reopens at #/preguntas/<id>/editar in the four steps it was built from, every control as it was, after a reload too; «Guardar como nueva» adds a pregunta and leaves the original; a second user is offered «Editar consulta» on the admin's pregunta; and a pregunta the steps can't show has «Editar consulta» disabled with the reason, which its address shows over a fresh builder, in Chromium and Firefox"
    )
    print(
        "ok    «Reemplazar» says when no tablero shows the pregunta and names those made since it was reopened, then the pregunta and every card of it ask the new consulta under the new title; a pregunta deleted meanwhile says «La pregunta ya no existe.», keeps the steps, and «Guardar como nueva» saves them; a second user is offered no «Reemplazar», in Chromium and Firefox"
    )
    print(
        "ok    Consultar finds a prestación by its código and shows the API's figures in Chromium, light and dark, and Firefox; at 1024 px its controls stay in their steps beside the answer, which follows them on a phone"
    )
    print(
        "ok    «Archivos de la unidad» registers the sample it offers under a name, which GET fuentes lists with its columns, and «Quitar» names the preguntas that ask it, or none, before removing it, and a tablero card and the pregunta in Preguntas then say «La fuente ya no existe.» in a warning note, or a card whose GET fuentes never arrives in its error note; a file of the wrong shape, one holding a RUT, a POST or DELETE or GET of its preguntas that never arrives, a missing picker and a refused archivo whose file is gone each say why, in Chromium and Firefox"
    )
    print(
        "ok    Consultar offers an Archivo de la unidad under its name and shows the API's figures for a number column summed for one sector, grouped by month and by its dimension «sector» offered in Resumir, and saved as a pregunta its tablero card shows them too; its columns that never arrive, a number column the file lacks and a pregunta that never saves each say so, in Chromium and Firefox"
    )
    print(
        "ok    on a phone every table of Administración → Estadística fits its section or scrolls inside it, and the page does not scroll sideways"
    )
    print(
        "ok    Consultar's answer, a pregunta and a tablero card draw their SVG chart at its container's width, ours in the primary and the country muted, named in the legend and read by keyboard, light and dark, in Chromium and Firefox"
    )
    print(
        "ok    the title sits beside the navigation toggle, which folds the navigation away on a phone; no page logged a CSP violation or console error"
    )
    print(
        "ok    «Formularios del DEIS» takes a pair from Files on an install without internet, refuses a mismatched one with the reason, replaces nothing, says why a request or the picker fails and fits a phone, in Chromium and Firefox"
    )
    print(
        "ok    «Planillas y permisos» picks a folder without a team folder «REM», reads the groups ticked back from it with one, and says a refused or aborted save and read and a missing picker, in Chromium and Firefox"
    )
    print(
        "ok    the app page and the admin section start on the shared startup screen, whose failure line shows after 20 s only with the scripts blocked; every wait shows the shared spinner named by what it waits for, with no wait's text on screen and in the middle of a view that only waits, and «Consultar», «Cargar una versión a mano» and «Elegir un archivo en Archivos…» are disabled under their label with the small spinner while they work, in Chromium and Firefox"
    )
    print("\nAll good.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
