#!/usr/bin/env python3
"""Drive the running app the way a person would, and say what actually happened.

    make instance-up && npm run build && make test-browser

territorio's browser check, the org's pattern: what only a browser can answer.

The Resumen (docs/adr/0009) is the view the app opens on: it counts the metas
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
Estadística» takes an admin to the admin section; a second user, who is no
admin and in no delegated group, sees the same figures and is offered neither
it nor «Configuración», which they are once a group of theirs is delegated the
section; and on a phone the navigation folds away. No page logs a
console error or a CSP violation. Every view opens so again in the dark
theme (#92), set as the admin's theming user setting through occ.

And every view's address (#127), in Chromium and Firefox: each opens its view, and a reload keeps it; Back
and Forward step between the views opened; and an address the app does not know opens the Resumen as #/resumen.

And «Consultar el REM» (#287), in Chromium and Firefox, over DEIS's own 2026 form of Serie P: a hoja and a sección opened
from the list show the seeded figures under the form's headings, on its first heading group, another group or every
column on request; the list and the table scroll on their own with the headings and the row names in view; a closed row
is blank; the address keeps the sección over a reload, Back and Forward; and what the form does not have is said.
And its slider (#289), over the forms of 2017 and 2026: dragged with the mouse, by its arrows and by Home, End and the
arrows of the keyboard, it passes through every date, each in its year's own form; a drag is one step of the history;
the table stays scrolled where it was, and dimmed while a year is on its way; and «Solo filas con datos» leaves the rows
with a figure. The form's own «Total» has the sum of the rows its formula names, and says which, in each form (#290).
And its search (#296): a question gives a list, whose rows the keyboard reaches and Back returns to, or opens the row
clearly better than the rest or the sección it names; no match and a failure say so; and no address has the question.
And «Qué dice el manual» (#298): asked for when it is opened, by the keyboard, in a sección and in its rows' pages.
And its print (#301): a sección and a row, at a date and by years, each on paper with its centre, dates and source and what
its controls chose in words, every row and column of the screen whole in the PDF's own text, and dark on white.
And its «Excel» (#300): a sección and a row, at a date, by years and since January, each saved under its own name with the
rows of the screen in its order, its figures as numbers; and a download that fails is said.
And its fit (#302): from 1920 to 768 px nothing scrolls sideways in a sección or a row, at a date or by five years; on a
phone only its tables do, with their headings and names in view, every control is 44 px high and the keyboard follows the
order of the page; and it folds the app's menu up to 1400 px, for this view alone.

And «Planillas y permisos» (#207), in Chromium and Firefox: without a team folder «REM» a folder is picked in
Files; with one, a group ticked is read back from it, and a refused or aborted save and read are said.

And «Informe del mes» (#210), in Chromium and Firefox: it opens from the Resumen and from Metas Sanitarias with the
eight metas, the month's planillas and the sources, «Imprimir» opens the browser's print, and printed it is one Carta
page, black on white from the dark theme too, with no menu, bar or panel.

And the waits (#255), in Chromium and Firefox: with the app's scripts blocked, the app page and the admin section show
aps-common's startup screen at once and its failure line only after 20 s; with them, the app replaces it. Every wait
shows the shared spinner, named by what it waits for, with no wait's text on screen, in the middle of a view that only
waits, and a busy button keeps its label, disabled, with the small spinner as its icon.

And Administración → Estadística on a phone (#22): every table fits its
section or scrolls inside it, and the page does not scroll sideways.

It makes everything it needs and removes it all however it ends:
- for the metas, rows in 2026 under códigos of the 2026 and 2027 seeds, for the fabricated establishment and for another
  whose figures neither GET indicadores nor «Configuración» may count. The REM job would replace that year's rows on
  its next tick, so the run sets Nextcloud's background jobs to cron mode, where no page load runs a job, and puts back
  the mode it found;
- for «Consultar el REM», Serie P of 2017 and 2026 loaded as the job loads them, from zips of DEIS's diccionarios and rows
  made here, and of 2025 too while the years are compared;
- the establishment code, set to a fabricated one and put back after, and for a moment its name in the DEIS register;
- an app password, a throwaway user and a group delegated the section;
- the admin's dark theme, for each browser's walk through the views.

Screenshots land in tools/.browser-check/ for a person to look at afterwards.

ponytail: one script, no framework, no page objects. It grows a function per
slice that has a screen; when that stops fitting, it wants a real suite.
"""

import base64
import itertools
import json
import math
import os
import re
import secrets
import subprocess
import sys
import time
import unicodedata
import urllib.error
import urllib.parse
import urllib.request
import uuid
import zipfile
import zlib
from contextlib import contextmanager
from pathlib import Path
from xml.etree import ElementTree

from playwright.sync_api import TimeoutError as PlaywrightTimeout
from playwright.sync_api import expect, sync_playwright

BASE = os.environ.get("ESTADISTICA_URL", "http://localhost:8092")
APP = f"{BASE}/index.php/apps/estadistica/"
CONTAINER = os.environ.get("ESTADISTICA_CONTAINER", "estadistica-dev-nextcloud-1")
DB_CONTAINER = os.environ.get("ESTADISTICA_DB_CONTAINER", "estadistica-dev-db-1")
ADMIN, ADMIN_PASSWORD = "admin", "admin"
SHOTS = Path(__file__).parent / ".browser-check"

RUN = uuid.uuid4().hex[:6]
READER = f"lector-{RUN}"
DELEGATED = f"estadistica-{RUN}"
ADMIN_SETTINGS = "OCA\\Estadistica\\Settings\\AdminSettings"
READER_PASSWORD = secrets.token_urlsafe(18) + "Aa1!"

# The local establishment and another, both fabricated (acceptance a2).
LOCAL, OTHER = "900001", "900002"

# The metas rows sit in 2026, the year whose shipped seed names their códigos:
METAS_YEAR = 2026  # the shipped 2026 seed's Meta VI: A0200002 over A0200001, col06
# (código, mes, col06): 5 de 8 by February.
METAS_ROWS = [
    ("A0200002", 1, 3),
    ("A0200001", 1, 4),
    ("A0200002", 2, 2),
    ("A0200001", 2, 4),
]

# The navigation's views, in its order: the chunk each fetches when it first
# opens, and what it shows once it has its figures.
VIEWS = [
    ("Resumen", "resumen", ".estadistica-resumen__meta"),
    ("Metas Sanitarias", "metas", ".estadistica-goals h2"),
    ("Consultar el REM", "rem", ".estadistica-consult__start li"),
    ("Planillas REM", "planillas", ".estadistica-forms__grid"),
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

# The refusals a step asks for on purpose, by URL, which the browser logs as a failed resource:
# configuracion_page's refused PUT admin/goals (#206), formularios_page's refused, aborted and already-held loads of
# admin/forms (#209), rem_page's hoja the form does not have (#287), and permisos_page's refused and aborted admin/planillas (#207). Let through as IGNORED is, and
# said at the end with it.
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


def menu_opens(page, is_open):
    """Waits until the app's menu is open or folded, its movement over: a picture half way shows neither."""
    page.wait_for_function(
        """(isOpen) => {
        const menu = document.querySelector('.app-navigation')
        return !menu.classList.contains('app-navigation--closed') === isOpen && !menu.getAnimations().length
    }""",
        arg=is_open,
        timeout=10_000,
    )


def unfold_menu(page):
    """The app's menu, opened by hand where it is folded."""
    toggle = page.locator("button.app-navigation-toggle")
    if toggle.get_attribute("aria-expanded") == "false":
        toggle.click()
        menu_opens(page, True)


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
    failure naming `what`."""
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


def pick_in_files(page, *paths):
    """The platform's file picker replaced to hand over `paths`, one per opening, as a person's picks in Files do; the
    last one again on every later opening."""
    page.evaluate(
        "(paths) => { window.OC.dialogs.filepicker = (title, callback) => callback(paths.length > 1 ? paths.shift() : paths[0]) }",
        list(paths),
    )


ADMIN_SECTIONS = [
    "Años de historia",
    "Cifras REM cargadas",
    "Población inscrita validada (FONASA)",
    "Cargar un archivo a mano",
]


def admin_fits_a_phone(page):
    """Administración → Estadística on a phone (#22): it has ADMIN_SECTIONS alone, every table fits its section or scrolls inside it, and the
    page, which Nextcloud scrolls in its .app-content, never scrolls sideways."""
    page.goto(f"{BASE}/index.php/settings/admin/estadistica")
    grid = page.locator("input[aria-label='Mujeres de 0 a 9 años']").first
    grid.wait_for(timeout=30_000)
    # Nextcloud scrolls the page in its .app-content, which a full-page screenshot does not reach.
    grid.scroll_into_view_if_needed()
    page.screenshot(path=str(SHOTS / "ajustes-telefono.png"))
    names = [
        name.strip() for name in page.locator(".settings-section h2").all_inner_texts()
    ]
    failures = (
        [] if names == ADMIN_SECTIONS else [f"the admin page's sections: {names}"]
    )
    return (
        failures
        + page.evaluate("""() => [...document.querySelectorAll('.settings-section')]
        .filter((section) => section.querySelector('table') && section.scrollWidth > section.clientWidth)
        .map((section) => `on a phone a table in «${section.querySelector('h2').textContent.trim()}» is wider than its section (${section.scrollWidth} px against ${section.clientWidth} px)`)
        .concat([document.querySelector('.app-content')].filter((page) => page.scrollWidth > page.clientWidth)
            .map((page) => `on a phone Administración → Estadística scrolls sideways (${page.scrollWidth} px against ${page.clientWidth} px)`))""")
    )


def walk_the_navigation(page, fetched, browser):
    """Every view from the navigation, as a person clicks through, then «Ajustes de Estadística»."""
    failures = []
    # «Consultar el REM», where the steps before may leave the page, keeps it folded.
    unfold_menu(page)
    for name, chunk, shown in VIEWS:
        navigation_entry(page, name).click()
        try:
            page.locator(shown).first.wait_for(timeout=30_000)
        except PlaywrightTimeout:
            failures.append(
                f"{browser}: {name} opened from the navigation never showed {shown}"
            )
        page.screenshot(path=str(SHOTS / f"{browser}-{chunk}.png"))
        # «Consultar el REM» folds it.
        unfold_menu(page)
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


def addresses(page, where):
    """Every view's address (#127): each opens its view, and a reload keeps it; Back and Forward step between the views
    opened; and an address the app does not know opens the Resumen as #/resumen."""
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
    for name in ("Planillas REM", "Metas Sanitarias"):
        navigation_entry(page, name).click()
    shows(
        "Metas Sanitarias",
        "#/metas",
        shown["metas"],
        "Metas Sanitarias from the navigation",
    )
    for step, name, view in (
        (page.go_back, "Planillas REM", "planillas"),
        (page.go_back, "Resumen", "resumen"),
        (page.go_forward, "Planillas REM", "planillas"),
        (page.go_forward, "Metas Sanitarias", "metas"),
    ):
        step()
        shows(name, f"#/{view}", shown[view], f"{step.__name__} to {name}")

    for unknown in (
        "#/no-existe",
        "#/metas/2027",
        "#/consultar",
        "#/preguntas/7/editar",
        "#/tableros/7",
    ):
        open_address(page, unknown)
        shows("Resumen", "#/resumen", shown["resumen"], f"opening {unknown}")

    page.screenshot(path=str(SHOTS / f"{where}-direcciones.png"))
    return failures


def choose(page, label, option):
    """One choice in the NcSelect labelled `label`, by the option's text."""
    page.get_by_label(label, exact=True).click()
    # By text, not accessible name: NcSelect draws an option's label in two flex items, and a browser
    # joins those with a space ("Total ( col01)").
    page.get_by_role("option").filter(has_text=option).first.click()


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


# Serie P of two years: DEIS's name for the diccionario, and (mes, código, its first figures). P6 A.1's main row has COL01
# to COL03 and its COL04 blank; P1010100 has its COL01 and an age, as the «Total» of P1 A adds the ages; P1060020 is «Mujeres
# con Retiro de Implante Anticipado…», a row the form of 2026 does not have.
SERIE_P = {
    2017: (
        "DICCIONARIO CODIGOS SP_17_V1.0.xlsm",
        [
            (6, "P1060020", ["12"]),
            (6, "P1010100", ["150", "150"]),
            (12, "P1010100", ["160", "160"]),
        ],
    ),
    METAS_YEAR: (
        "DICCIONARIO CODIGOS SP_26_V1.2.xlsm",
        [(6, "P6221000", ["1004", "301", "703"]), (6, "P1010100", ["200", "200"])],
    ),
}


# The year rem_years adds while it runs: the form beside 2026's, with fewer figures.
SERIE_P_BESIDE = {
    METAS_YEAR - 1: (
        "DICCIONARIO CODIGOS SP_25_V1.0.xlsm",
        [(6, "P6221000", ["1440"])],
    )
}


# The ages of P6 A.1's main row, COL04 on: hombres and mujeres of each, in turns. In 2026 they add up to its totals.
AGES = [6, 4, 41, 23, 52, 61, 30, 72, 18, 49, 15, 50, 14, 47, 13, 52, 17]
AGES += [55, 16, 50, 15, 54, 14, 52, 15, 49, 13, 35, 10, 24, 7, 15, 5, 11]
# What rem_row puts in the place of the two newest years while it runs: that row with its ages, and in 2025 twice as many.
SERIE_P_ROW = {
    METAS_YEAR - 1: (
        "DICCIONARIO CODIGOS SP_25_V1.0.xlsm",
        [(6, "P6221000", ["1440", "", "", *[str(2 * age) for age in AGES]])],
    ),
    METAS_YEAR: (
        "DICCIONARIO CODIGOS SP_26_V1.2.xlsm",
        [(6, "P6221000", ["1004", "301", "703", *map(str, AGES), "9"])],
    ),
}


# The Junes rem_row_years adds, but for the 2026 it has as SERIE_P_ROW does: P6 A.1's main row, which nobody filled in
# 2020, and a row of P1 A, whose form of 2020 has other ages than 2026's.
SERIE_P_YEARS = {
    anio: (
        f"DICCIONARIO CODIGOS SP_{anio % 100}_V1.0.xlsm",
        [(6, "P6221000", [total])] if total else [(6, "P1010100", ["150", "150"])],
    )
    for anio, total in (
        (2019, "1127"),
        (2020, None),
        (2021, "1872"),
        (2022, "2263"),
        (2023, "2146"),
        (2024, "1777"),
    )
} | {
    METAS_YEAR - 1: SERIE_P_ROW[METAS_YEAR - 1],
    METAS_YEAR: (
        SERIE_P_ROW[METAS_YEAR][0],
        SERIE_P_ROW[METAS_YEAR][1] + [(6, "P1010100", ["200", "200"])],
    ),
}


# What rem_since adds while it runs: months of Serie A, in DEIS's form of 2026. A06 A.1's «TOTAL» adds the ages of its rows
# and is 101, 102… in 2025; in 2024 it is ten times the month, with no March. A19b A has «Reclamos Pendientes» in COL07, and A07 G people.
SERIE_A_MONTHS = {
    METAS_YEAR - 2: (
        "DICCIONARIO CODIGOS SA_24_V1.0.xlsm",
        [(mes, "06020201", ["", "", "", str(10 * mes)]) for mes in (1, 2, 4)],
    ),
    METAS_YEAR - 1: (
        "DICCIONARIO CODIGOS SA_25_V1.0.xlsm",
        [
            (mes, codigo, figures)
            for mes in range(1, 11)
            for codigo, figures in (
                ("06020201", ["", "", "", str(mes)]),
                ("06020202", ["", "", "", "100"]),
                ("19201036", ["2", "", "", "", "", "", "9"]),
                ("07032147", ["3"]),
            )
        ],
    ),
    # Its form is the one the reviewed list reads; main's own rows of this year wait aside.
    METAS_YEAR: ("DICCIONARIO CODIGOS SA_26_V1.2.xlsm", []),
}

# The months rem_fits adds of A05 N, which has as many columns as P6 A.1: its first row in five years, in DEIS's form of 2026.
SERIE_A_N = {
    anio: (
        "DICCIONARIO CODIGOS SA_26_V1.2.xlsm",
        [(mes, "05227400", ["1130", "376", "754", *map(str, AGES)]) for mes in (6, 10)],
    )
    for anio in range(METAS_YEAR - 4, METAS_YEAR + 1)
}

# What rem_search adds for its last step: a figure of any row in the form of 2026, and the form of 2027 with none.
SERIE_A_FORMS = {
    METAS_YEAR: (
        "DICCIONARIO CODIGOS SA_26_V1.2.xlsm",
        [(3, "06020201", ["", "", "", "5"])],
    ),
    METAS_YEAR + 1: ("DICCIONARIO CODIGOS SA_27_V1.0.xlsm", []),
}


def load_serie_p(years, serie="P", form=None):
    """Serie P of `years`, SERIE_P or the like, each loaded as the job loads it, from a zip of DEIS's own diccionario and the
    rows; or another serie, with the diccionario of the year `form`."""
    fixtures = Path(__file__).parent.parent / "tests" / "fixtures"
    columns = [f"Col{n:02d}" for n in range(1, 51)]
    head = "Mes;IdServicio;Ano;IdEstablecimiento;CodigoPrestacion;IdRegion;IdComuna"
    run = ["docker", "exec", "-i", "-u", "www-data", CONTAINER]
    for anio, (dictionary, rows) in years.items():
        lines = [
            ";".join([head, *columns]),
            *(
                ";".join(
                    [
                        f"{mes};91;{anio};{LOCAL};{codigo};99;99001",
                        *figures,
                        *[""] * (50 - len(figures)),
                    ]
                )
                for mes, codigo, figures in rows
            ),
        ]
        zipped = SHOTS / "serie-p.zip"
        with zipfile.ZipFile(zipped, "w", zipfile.ZIP_DEFLATED) as out:
            out.writestr(f"Datos/Serie{serie}{anio}.csv", "\r\n".join([*lines, ""]))
            # The ones of 2027 are kept under DEIS's own names.
            out.write(
                fixtures / "dicc27" / dictionary
                if (form or anio) == 2027
                else fixtures / "diccionarios" / f"{serie}_{form or anio}.xlsm",
                f"Diccionarios/{dictionary}",
            )
        code = (
            'require "/var/www/html/lib/base.php"; OC_App::loadApp("estadistica");'
            "OCP\\Server::get(OCA\\Estadistica\\Rem\\RemImporter::class)->import("
            f'new OCA\\Estadistica\\Rem\\LocalRange("/tmp/serie-p.zip"), {anio}, "{serie}", "archivo");'
        )
        subprocess.run(
            [*run, "sh", "-c", "cat > /tmp/serie-p.zip"],
            input=zipped.read_bytes(),
            check=True,
            timeout=60,
        )
        subprocess.run([*run, "php", "-r", code], check=True, timeout=120)
    subprocess.run([*run, "rm", "/tmp/serie-p.zip"], check=True, timeout=60)


def forget_serie_p(years, serie="P"):
    """What load_serie_p left of `years`, removed."""
    years = ", ".join(map(str, years))
    for table in ("rem", "ingest", "code", "hoja", "dictionary"):
        psql(
            f"DELETE FROM oc_estadistica_{table} WHERE anio IN ({years}) AND serie = '{serie}';"
        )


@contextmanager
def serie_a(years, form=None):
    """load_serie_p of Serie A inside the block, with main's own rows of METAS_YEAR aside."""
    aside = (
        "UPDATE oc_estadistica_rem SET serie = '{}' WHERE serie = '{}' AND anio = {};"
    )
    psql(aside.format("~", "A", METAS_YEAR))
    try:
        load_serie_p(years, "A", form)
        yield
    finally:
        forget_serie_p(years, "A")
        psql(aside.format("A", "~", METAS_YEAR))


# A row's cells but for «Evolución», whose text is the title of its line.
FIGURES = "td:not(.estadistica-seccion__evolucion)"


def rem_page(page, where):
    """«Consultar el REM» (#287) over load_serie_p's figures: from the menu to P6 A.1 by the list, its columns, its two
    scrolls, its address, and an address the form does not have; at 1280 and 390 px."""
    failures = []
    size = page.viewport_size
    page.set_viewport_size({"width": 1280, "height": 800})
    title = page.get_by_role(
        "heading", name="Sección A.1: Población en control en APS al corte"
    )
    region = page.locator(".estadistica-consult__scroll")
    main = region.get_by_role(
        "row", name="Número de personas en control en el programa"
    )

    def cells():
        return [cell.strip() for cell in main.locator(FIGURES).all_text_contents()]

    def expect_that(is_so, what):
        if not is_so:
            failures.append(f"{where}: {what}")

    open_address(page, "#/resumen")
    navigation_entry(page, "Consultar el REM").click()
    page.get_by_role("button", name="Serie P", exact=True).click()
    page.get_by_role(
        "button", name=re.compile("^P6 ?Población en control programa")
    ).click()
    empty = page.get_by_role("button", name=re.compile("^A.2.*, sin informar$"))
    expect_that(empty.count() == 1, "the sección A.2, with no figure, does not say so")
    page.get_by_role(
        "button", name=re.compile("^A.1 ?Población en control en APS")
    ).click()
    title.wait_for(timeout=30_000)
    at = page.evaluate("() => location.hash")
    expect_that(at == "#/rem/P/P6/A.1", f"P6 A.1 is at {at}")
    expect_that(
        cells() == ["1.004", "301", "703"], f"P6 A.1's main row shows {cells()}"
    )
    failures += says(
        page,
        where,
        "Formulario de 2026: Serie P, hoja P6, sección A.1. 30 de junio de 2026. Datos públicos DEIS, con cifras hasta junio de 2026.",
        "P6 A.1's place, date and source",
    )
    failures += says(
        page,
        where,
        "El guion (–) significa «sin informar».",
        "the note under the table",
        exact=False,
    )
    closed = region.locator("tr").filter(has_text="Abuso sexual").first.locator(FIGURES)
    expect_that(
        closed.count() == 3 and not "".join(closed.all_text_contents()).strip(),
        f"the closed row «Abuso sexual» shows {closed.all_text_contents()}",
    )
    cut = page.locator(".estadistica-consult__series .button-vue__text").evaluate_all(
        "(all) => all.filter((n) => n.scrollWidth > n.clientWidth).map((n) => n.textContent.trim())"
    )
    expect_that(not cut, f"at 1280 px the names of these series are cut: {cut}")
    expect_that(
        region.evaluate("(n) => n.scrollWidth <= n.clientWidth"),
        "at 1280 px the first group scrolls sideways",
    )
    page.screenshot(path=str(SHOTS / f"{where}-rem-seccion.png"))
    failures += letters(page, f"{where} P6 A.1 at 1280 px")

    columns = "Columnas"
    choose(page, columns, "Todas las columnas (48)")
    expect_that(
        len(cells()) == 48 and cells()[:4] == ["1.004", "301", "703", "–"],
        f"every column of the main row shows {cells()}",
    )
    moved = page.evaluate(
        """() => {
        const box = (selector) => document.querySelector(selector).getBoundingClientRect()
        const list = document.querySelector('.estadistica-consult__hojas')
        const table = document.querySelector('.estadistica-consult__scroll')
        table.scrollTo(table.scrollWidth, table.scrollHeight)
        const lists = list.scrollTop
        const area = table.getBoundingClientRect()
        const row = [...table.querySelectorAll('tbody tr')].at(-1).querySelector('th').getBoundingClientRect()
        const kept = table.scrollTop
        list.scrollTo(0, list.scrollHeight)
        const content = document.querySelector('.app-content')
        return {
            down: table.scrollTop, right: table.scrollLeft, head: Math.abs(box('.estadistica-seccion thead').top - area.top),
            name: Math.abs(row.left - area.left), alone: lists === 0 && list.scrollTop > 0 && table.scrollTop === kept,
            page: content.scrollHeight - content.clientHeight,
        }
    }"""
    )
    expect_that(
        moved["down"] > 0
        and moved["right"] > 0
        and moved["head"] < 2
        and moved["name"] < 2,
        f"scrolled to its end, the table loses its headings or its row names: {moved}",
    )
    expect_that(
        moved["alone"], f"the list and the table do not scroll each on its own: {moved}"
    )
    expect_that(moved["page"] <= 0, f"the page itself scrolls {moved['page']} px")

    page.go_back()
    failures += says(
        page,
        where,
        "Escribe tu pregunta arriba, o elige una hoja por su número y título.",
        "Back from P6 A.1",
    )
    page.go_forward()
    title.wait_for(timeout=30_000)
    page.reload()
    title.wait_for(timeout=30_000)
    marked = page.locator(".estadistica-consult__seccion[aria-current=true]")
    expect_that(
        marked.count() == 1
        and marked.is_visible()
        and cells() == ["1.004", "301", "703"],
        "a reload does not keep P6 A.1 open in the list and beside it",
    )

    # Five columns, as many as are shown with no choice of group, and «Evolución» beside them.
    open_address(page, "#/rem/P/P2/B")
    page.get_by_role("heading", name=re.compile("^Sección B:")).wait_for(timeout=30_000)
    wide = region.evaluate(
        """(n) => Math.max(...[...n.querySelectorAll('thead th')]
            .map((th) => th.getBoundingClientRect().right)) - n.getBoundingClientRect().right"""
    )
    expect_that(
        wide <= 0 and page.get_by_label(columns, exact=True).count() == 0,
        f"at 1280 px P2 B's five columns and their line scroll {wide} px sideways, or are offered by group",
    )
    page.screenshot(path=str(SHOTS / f"{where}-rem-cinco.png"))
    open_address(page, "#/rem/P/P6/A.1")
    title.wait_for(timeout=30_000)

    page.set_viewport_size({"width": 390, "height": 800})
    failures += letters(page, f"{where} P6 A.1 at 390 px")
    page.screenshot(path=str(SHOTS / f"{where}-rem-telefono.png"))
    # On a phone two selects take the place of the list: a hoja opens on its first sección with a figure.
    for label, option, address, name in (
        ("Hoja", "P1 · Población", "P1/A", "^Sección A: "),
        ("Sección", "B · Gestantes", "P1/B", "^Sección B: "),
        ("Hoja", "P6 · Población", "P6/A.1", "^Sección A.1: "),
    ):
        choose(page, label, option)
        page.get_by_role("heading", name=re.compile(name)).wait_for(timeout=30_000)
        at = page.evaluate("() => location.hash")
        expect_that(
            at == f"#/rem/P/{address}",
            f"at 390 px «{label}» goes to {at}, not {address}",
        )
    page.get_by_label("Sección", exact=True).click()
    empty = page.get_by_role("option").filter(has_text=", sin informar")
    page.screenshot(path=str(SHOTS / f"{where}-rem-telefono-seccion.png"))
    expect_that(empty.count() > 0, "«Sección» does not say which have no figure")
    page.keyboard.press("Escape")
    page.set_viewport_size(size)

    ASKED_REFUSALS.append("/apps/estadistica/api/v1/rem/seccion")
    open_address(page, "#/rem/P/P66/A.1")
    failures += says(
        page,
        where,
        "La Serie P de 2026 no tiene esa hoja.",
        "an address the form does not have",
    )
    ASKED_REFUSALS.remove("/apps/estadistica/api/v1/rem/seccion")
    return failures


def rem_dates(page, where):
    """The slider of «Consultar el REM» (#289) over SERIE_P: P1 A at its three dates, by the mouse, its arrows and the
    keyboard, with the address, the history, the scroll and the waits it leaves; at 1280 and 390 px."""
    failures = []
    size = page.viewport_size
    page.set_viewport_size({"width": 1280, "height": 720})
    slider = page.get_by_role("slider", name="Fecha")
    region = page.locator(".estadistica-consult__scroll")
    method = region.get_by_role("row", name=re.compile("^D . I . U T (con|de) Cobre"))
    # In 2026 the same text only heads two rows.
    removed = region.locator("tr:has(td)").filter(
        has_text="Mujeres con Retiro de Implante Anticipado en el semestre (antes de los 3 años)"
    )
    here = "#/rem/P/P1/A"
    june, december, latest = (
        "30 de junio de 2017",
        "31 de diciembre de 2017",
        "30 de junio de 2026",
    )

    def expect_that(is_so, what):
        if not is_so:
            failures.append(f"{where}: {what}")

    def is_at(date, address, first, how):
        """The slider says `date`, the address is `address`, and the first row's first figure is `first`."""
        try:
            expect(slider).to_have_attribute("aria-valuetext", date, timeout=30_000)
            expect(method.get_by_role("cell").first).to_have_text(first, timeout=30_000)
            expect(region).to_have_attribute("aria-busy", "false", timeout=30_000)
        except AssertionError as error:
            failures.append(
                f"{where}: {how}, the slider is not at {date} with {first}: {str(error).splitlines()[0]}"
            )
        at = page.evaluate("() => location.hash")
        expect_that(at == address, f"{how}, the address is {at}, not {address}")

    def totals(figure, sentence, when):
        """The form's own «Total», which DEIS publishes no figure for, and under its table the rows it adds (#290)."""
        cells = region.get_by_role("row", name=re.compile("^Total")).locator(FIGURES)
        expect_that(
            [cell.strip() for cell in cells.all_text_contents()] == [figure],
            f"{when}, P1 A's «Total» shows {cells.all_text_contents()}, not {figure}",
        )
        notes = region.locator("table + .estadistica-seccion__suma").all_text_contents()
        expect_that(
            [note.strip() for note in notes] == [sentence],
            f"{when}, under P1 A's table there is {notes}",
        )

    def line(words, dot, path, when):
        """The first row's «Evolución» (#291): its line says `words` and is `path`, with the dot of the date shown at `dot`."""
        image = method.get_by_role("img", name=words, exact=True)
        try:
            expect(image.locator("circle")).to_have_attribute("cx", dot, timeout=30_000)
            expect(image.locator("path")).to_have_attribute("d", path, timeout=30_000)
        except AssertionError as error:
            failures.append(
                f"{where}: {when}, the line of P1 A's first row is not «{words}»: {str(error).splitlines()[0]}"
            )

    # The answers for 2017 wait until they are let go, to look at the page meanwhile.
    held = []
    pattern = re.compile(r"/rem/(hojas|seccion)\?.*anio=2017")
    page.route(pattern, lambda route: held.append(route))
    open_address(page, here)
    is_at(latest, here, "200", "opened")
    expect_that(removed.count() == 0, "the form of 2026 shows a row it does not have")
    totals(
        "200",
        "«Total» suma solo estas filas: de «D . I . U T con Cobre» a «Otro».",
        "in June of 2026",
    )
    line(
        "Una sola cifra: 200 (30 de junio de 2026). Con cifra comparable en 1 de 3 fechas. "
        "No se compara con 2025 ni antes: la app no tiene el formulario de 2025.",
        re.compile(r"^96\."),
        "M184 4h.01",
        "in June of 2026",
    )
    failures += says(
        page,
        where,
        "La evolución sigue la primera columna de la tabla en todas las fechas: 30 de junio de 2017 a 30 de junio de 2026.",
        "the note under the table",
        exact=False,
    )
    ticks = page.locator(".estadistica-fecha__ticks span").count()
    years = page.locator(".estadistica-fecha__years span").all_text_contents()
    expect_that(
        ticks == 3 and years == ["2017", "2026"],
        f"the slider has {ticks} ticks over {years}",
    )
    region.evaluate("(n) => n.scrollTo(0, 60)")
    slider.press("Home")
    waiting = region.evaluate(
        "(n) => [n.getAttribute('aria-busy'), n.classList.contains('estadistica-consult__scroll--waiting')]"
    )
    expect_that(
        waiting == ["true", True]
        and slider.get_attribute("aria-valuetext") == june
        and method.get_by_role("cell").first.text_content().strip() == "200",
        f"while 2017 is on its way the figures shown do not stay, dimmed: {waiting}",
    )
    expect_that(
        len(held) == 2, f"2017 was asked for {len(held)} times, not once by route"
    )
    for route in held:
        route.continue_()
    is_at(june, f"{here}/2017-06/2026", "150", "with Home")
    cell = removed.get_by_role("cell").first
    expect_that(
        removed.count() == 1 and cell.text_content().strip() == "12",
        "June of 2017 does not show the row 2026 does not have, with its 12",
    )
    totals(
        "150",
        "«Total» suma solo estas filas: de «D . I . U T de Cobre» a «Sólo preservativo › Hombres».",
        "in June of 2017",
    )
    of_2017 = (
        "De 150 (30 de junio de 2017) a 160 (31 de diciembre de 2017). La menor es 150 (30 de junio de 2017) y la mayor, "
        "160 (31 de diciembre de 2017). Con cifra comparable en 2 de 3 fechas. "
        "No se compara con 2018 ni después: la app no tiene el formulario de 2018."
    )
    joined = re.compile(r"^M6 [\d.]+L95 [\d.]+$")
    line(of_2017, re.compile(r"^3\."), joined, "in June of 2017")
    failures += says(
        page,
        where,
        "Serie P de 2017. En gris, secciones sin informar.",
        "the list at a date of 2017",
    )
    top = region.evaluate("(n) => n.scrollTop")
    expect_that(top == 60, f"moving to 2017 scrolled the table from 60 to {top} px")
    page.unroute(pattern)
    page.screenshot(path=str(SHOTS / f"{where}-rem-2017.png"))
    slider.press("ArrowRight")
    is_at(december, f"{here}/2017-12/2026", "160", "with the right arrow")
    line(of_2017, "50%", joined, "in December of 2017")
    slider.press("End")
    is_at(latest, f"{here}/2026-06", "200", "with End")
    page.get_by_role("button", name="Fecha anterior", exact=True).click()
    is_at(december, f"{here}/2017-12/2026", "160", "with «Fecha anterior»")
    page.go_back()
    is_at(latest, f"{here}/2026-06", "200", "Back from «Fecha anterior»")

    # A drag of the mouse, from the last date to the first and through the one between.
    page.evaluate(
        """() => {
        window.passed = []
        document.querySelector('.estadistica-fecha input').addEventListener('input', () => setTimeout(() => window.passed.push(location.hash)))
    }"""
    )
    box = slider.bounding_box()
    y = box["y"] + box["height"] / 2
    left, right = box["x"] + 12, box["x"] + box["width"] - 12
    page.mouse.move(right, y)
    page.mouse.down()
    page.mouse.move(left, y, steps=24)
    page.mouse.up()
    is_at(june, f"{here}/2017-06/2026", "150", "dragged to its start")
    passed = page.evaluate("() => window.passed")
    expect_that(
        passed == [f"{here}/2017-12/2026", f"{here}/2017-06/2026"],
        f"the drag passed through {passed}",
    )
    page.go_back()
    is_at(latest, f"{here}/2026-06", "200", "Back from the drag")
    page.go_forward()
    page.reload()
    is_at(june, f"{here}/2017-06/2026", "150", "reloaded")

    # «Solo filas con datos», which stays on at another date.
    page.get_by_text("Solo filas con datos", exact=True).click()
    names = region.locator("tbody th")
    # The «Total» has a figure too.
    expect(names).to_have_count(3, timeout=30_000)
    slider.press("End")
    is_at(latest, f"{here}/2026-06", "200", "with only the rows with a figure")
    expect(names).to_have_count(2, timeout=30_000)
    page.get_by_text("Solo filas con datos", exact=True).click()

    # A figure DEIS's file gives no column, and a total that needs one: the answer says so, and the page why.
    def unnamed(route):
        answer = route.fetch()
        body = answer.json()
        filas = body["ocs"]["data"]["tablas"][0]["filas"]
        filas[0]["sin_columna"] = True
        total = next(fila for fila in filas if fila["total"])
        total.update(ilegibles=total["celdas"], celdas=[], cifras=[[]])
        route.fulfill(response=answer, json=body)

    page.route("**/rem/seccion?anio=2026&*", unnamed)
    page.reload()
    failures += says(
        page,
        where,
        "En las filas con †, el archivo del DEIS de 2026 no dice en qué columna va una cifra, y esa cifra queda en blanco.",
        "a row with a figure of no column",
    )
    failures += says(
        page,
        where,
        "En los totales con ‡, el archivo del DEIS de 2026 no dice qué cifras se suman, y esa casilla queda en blanco.",
        "a total that cannot be read",
    )
    blank = region.get_by_role("row", name="Total ‡").locator(FIGURES)
    expect_that(
        [cell.strip() for cell in blank.all_text_contents()] == [""],
        f"the total that cannot be read shows {blank.all_text_contents()}",
    )
    page.unroute("**/rem/seccion?anio=2026&*")

    glides = "(n) => getComputedStyle(n).transitionDuration"
    dot = region.locator(".estadistica-evolucion circle").first
    dot.wait_for(timeout=30_000)
    moving = (region.evaluate(glides), dot.evaluate(glides))
    page.emulate_media(reduced_motion="reduce")
    still = (region.evaluate(glides), dot.evaluate(glides))
    page.emulate_media(reduced_motion="null")
    expect_that(
        (moving, still) == (("0.2s", "0.3s, 0.3s"), ("0s", "0s")),
        f"the table fades and the dot moves in {moving}, and in {still} with less motion asked for",
    )

    # P1 H of 2026 shares no código with any sección of the P1 of 2017, which has an H too.
    ASKED_REFUSALS.append("/apps/estadistica/api/v1/rem/seccion")
    open_address(page, "#/rem/P/P1/H/2026-06")
    page.get_by_role("heading", name=re.compile("^Sección H:")).wait_for(timeout=30_000)
    slider.press("Home")
    failures += says(
        page,
        where,
        "La hoja P1 de 2017 no tiene esa sección.",
        "a year whose form did not have the sección",
    )
    opened = page.locator(".estadistica-consult__hoja[aria-expanded=true]")
    expect_that(
        opened.count() == 1 and opened.text_content().strip().startswith("P1"),
        "the hoja does not stay open where its year has no such sección",
    )
    expect(region).to_be_hidden()
    slider.press("End")
    expect(region).to_be_visible(timeout=30_000)
    ASKED_REFUSALS.remove("/apps/estadistica/api/v1/rem/seccion")

    page.set_viewport_size({"width": 390, "height": 800})
    open_address(page, f"{here}/2017-06/2026")
    is_at(june, f"{here}/2017-06/2026", "150", "on a phone")
    failures += letters(page, f"{where} P1 A at 390 px")
    page.screenshot(path=str(SHOTS / f"{where}-rem-fechas-telefono.png"))
    page.set_viewport_size(size)
    return failures


def rem_years(page, where):
    """«Comparar años» of «Consultar el REM» (#292) over SERIE_P and SERIE_P_BESIDE: P6 A.1 in the years and the cut a
    person chooses, one column at a time, with the address and the history it leaves; at 1280 and 390 px."""
    load_serie_p(SERIE_P_BESIDE)
    try:
        return rem_years_walk(page, where)
    finally:
        forget_serie_p(SERIE_P_BESIDE)


def rem_years_walk(page, where):
    failures = []
    size = page.viewport_size
    page.set_viewport_size({"width": 1280, "height": 720})
    region = page.locator(".estadistica-consult__scroll")
    # The form of 2017 writes it with no accent.
    main = region.get_by_role(
        "row",
        name=re.compile(
            "^N[uú]mero de personas en control en el programa", re.IGNORECASE
        ),
    )
    strip = page.get_by_role("group", name="Años que se comparan")
    here = "#/rem/P/P6/A.1"

    def expect_that(is_so, what):
        if not is_so:
            failures.append(f"{where}: {what}")

    def shows(heads, figures, address, how):
        """The headings of the years, the main row's figures in them and the address."""
        try:
            expect(region).to_have_attribute("aria-busy", "false", timeout=30_000)
            expect(
                region.locator("thead th:not(.estadistica-seccion__evolucion)")
            ).to_have_text(["Fila", *heads], timeout=30_000)
            expect(main.locator(FIGURES)).to_have_text(figures, timeout=30_000)
        except AssertionError as error:
            failures.append(
                f"{where}: {how}, P6 A.1 does not show {heads} with {figures}: {str(error).splitlines()[0]}"
            )
        at = page.evaluate("() => location.hash")
        expect_that(at == address, f"{how}, the address is {at}, not {address}")

    def year(name):
        return strip.get_by_role("button", name=name, exact=True)

    # As the list does not know of a year loaded since, the page starts again.
    open_address(page, here)
    page.reload()
    page.get_by_role("button", name="Comparar años", exact=True).click()
    every = ["2017", "2025", "2026", "Cambio 2017 a 2026"]
    of_every = ["no comparable", "1.440", "1.004", ""]
    shows(every, of_every, f"{here}/comparar/2017,2025,2026/06/2026", "compared")
    grey = main.locator(FIGURES).first
    looks = "(n) => [n.title, getComputedStyle(n).backgroundColor, getComputedStyle(n.nextElementSibling).backgroundColor]"
    title, own, beside = grey.evaluate(looks)
    expect_that(
        title
        == "No se compara con 2024 ni antes: la app no tiene el formulario de 2024."
        and own != beside,
        f"the year that does not compare says «{title}», in {own} beside {beside}",
    )
    failures += says(
        page,
        where,
        "Formulario de 2026: Serie P, hoja P6, sección A.1. 30 de junio de cada año. Datos públicos DEIS.",
        "the years' date and source",
    )
    failures += says(
        page,
        where,
        "En gris, un año que no se compara: en él, o en uno entre ese y 2026, la fila o la columna no existía o tenía otro texto, o la app no tiene el formulario.",
        "the note under the table",
        exact=False,
    )

    # A year off, with the keyboard.
    year("2017").press("Enter")
    two = ["2025", "2026", "Cambio 2025 a 2026"]
    of_two = f"{here}/comparar/2025,2026/06/2026"
    shows(two, ["1.440", "1.004", "−436"], of_two, "without 2017")
    expect_that(
        region.evaluate("(n) => n.scrollWidth <= n.clientWidth"),
        "at 1280 px two years scroll sideways",
    )
    page.screenshot(path=str(SHOTS / f"{where}-rem-anios.png"))
    failures += letters(page, f"{where} P6 A.1 by years at 1280 px")

    choose(page, "Columna", "Total, Hombres")
    shows(two, ["–", "301", ""], f"{of_two}/5", "in the men's column")
    page.reload()
    shows(two, ["–", "301", ""], f"{of_two}/5", "reloaded")
    page.go_back()
    shows(two, ["1.440", "1.004", "−436"], of_two, "Back from the column")
    page.go_back()
    shows(
        every,
        of_every,
        f"{here}/comparar/2017,2025,2026/06/2026",
        "Back from the year",
    )

    # The December of 2017 alone: its own form, and no change.
    choose(page, "Corte", "31 de diciembre")
    shows(
        ["2017"],
        ["–"],
        f"{here}/comparar/2017,2025,2026/12/2026",
        "at the cut of December",
    )
    failures += says(
        page,
        where,
        "Serie P de 2017. En gris, secciones sin informar.",
        "the list with 2017 alone",
    )
    off = [
        name
        for name in ("2025 (sin cifras)", "2026 (sin publicar)")
        if year(name).is_enabled()
    ]
    expect_that(not off, f"{off} can be chosen with no figure at that cut")
    page.go_back()

    # Another sección keeps the view and the years.
    page.get_by_role("button", name=re.compile("^A.2.*, sin informar$")).click()
    page.get_by_role("heading", name=re.compile("^Sección A.2:")).wait_for(
        timeout=30_000
    )
    at = page.evaluate("() => location.hash")
    expect_that(
        at == "#/rem/P/P6/A.2/comparar/2017,2025,2026/06/2026",
        f"another sección is at {at}",
    )
    page.go_back()
    shows(every, of_every, f"{here}/comparar/2017,2025,2026/06/2026", "Back from A.2")
    page.get_by_role("button", name="Una fecha", exact=True).click()
    page.get_by_role("slider", name="Fecha").wait_for(timeout=30_000)
    at = page.evaluate("() => location.hash")
    expect_that(at == f"{here}/2026-06", f"back to one date, the address is {at}")

    ASKED_REFUSALS.append("/apps/estadistica/api/v1/rem/comparacion")
    open_address(page, f"{of_two}/999")
    failures += says(
        page, where, "Esa sección no tiene esa columna.", "a column there is not"
    )
    choose(page, "Columna", "Total, Ambos sexos")
    shows(two, ["1.440", "1.004", "−436"], f"{of_two}/4", "after a column there is not")
    ASKED_REFUSALS.remove("/apps/estadistica/api/v1/rem/comparacion")

    page.set_viewport_size({"width": 390, "height": 800})
    open_address(page, f"{here}/comparar/2017,2025,2026/06/2026")
    shows(every, of_every, f"{here}/comparar/2017,2025,2026/06/2026", "on a phone")
    fixed = region.evaluate(
        """(n) => {
        const page = n.closest('.estadistica-app--window')
        page.scrollTo(page.scrollWidth, 0)
        const name = n.querySelector('tbody tr:has(td) th').getBoundingClientRect()
        return [page.scrollLeft > 0, Math.abs(name.left - page.getBoundingClientRect().left) < 2]
    }"""
    )
    expect_that(
        fixed == [True, True],
        f"on a phone the years do not scroll with the row names fixed: {fixed}",
    )
    failures += letters(page, f"{where} P6 A.1 by years at 390 px")
    region.scroll_into_view_if_needed()
    page.screenshot(path=str(SHOTS / f"{where}-rem-anios-telefono.png"))
    page.set_viewport_size(size)
    return failures


def rem_row(page, where):
    """A row's page in «Consultar el REM» (#293) over SERIE_P_ROW: P6 A.1's main row from its sección and back, its
    numbers, its bars, its dates and what it leaves in the history; at 1440 and 390 px."""
    load_serie_p(SERIE_P_ROW)
    try:
        return rem_row_walk(page, where)
    finally:
        forget_serie_p(SERIE_P_ROW)
        load_serie_p({METAS_YEAR: SERIE_P[METAS_YEAR]})


def rem_row_walk(page, where):
    failures = []
    size = page.viewport_size
    page.set_viewport_size({"width": 1440, "height": 900})
    name = "Número de personas en control en el programa"
    here = "#/rem/P/P6/A.1"
    row = f"{here}/fila/P6221000"
    ages = page.get_by_role("table", name="Rango etario y sexo")
    bars = page.locator(".estadistica-edades__barra")

    def expect_that(is_so, what):
        if not is_so:
            failures.append(f"{where}: {what}")

    def shows(totals, address, how):
        """The row's totals, each with its name and the year before, and the address."""
        try:
            expect(page.locator(".estadistica-fila__total")).to_have_text(
                totals, timeout=30_000
            )
        except AssertionError as error:
            failures.append(
                f"{where}: {how}, the row does not show {totals}: {str(error).splitlines()[0]}"
            )
        at = page.evaluate("() => location.hash")
        expect_that(at == address, f"{how}, the address is {at}, not {address}")

    # As the list does not know of a year loaded since, the page starts again.
    open_address(page, here)
    page.reload()
    page.get_by_role("button", name=name, exact=True).press("Enter")
    page.get_by_role("heading", name=name, exact=True).wait_for(timeout=30_000)
    newest = [
        re.compile(r"1\.004\s*Ambos sexos\s*1\.440 en junio de 2025"),
        re.compile(r"301\s*Hombres\s*sin informar en junio de 2025"),
        re.compile(r"703\s*Mujeres\s*sin informar en junio de 2025"),
    ]
    shows(newest, f"{row}/2026-06", "opened from its sección")
    back = page.get_by_role("button", name=re.compile("^P6, Sección A.1: "))
    expect_that(
        back.evaluate("(n) => n === document.activeElement"),
        "a row opened with the keyboard does not give the focus to the way back",
    )
    expect_that(
        not page.get_by_role("group", name="Hojas del REM").is_visible(),
        "the list stays beside the row",
    )
    numbers = [
        int(re.match(r"[\d.]+", text).group().replace(".", ""))
        for text in ages.get_by_role("cell").all_inner_texts()
    ]
    expect_that(numbers == AGES, f"the pyramid's numbers are {numbers}")
    expect_that(
        ages.get_by_role(
            "row",
            name=re.compile("^6 ?; un año antes, 12 0 a 4 años 4 ?; un año antes, 8$"),
        ).count()
        == 1,
        "the first ages are not read with their sexes' numbers and the year before",
    )

    # One scale for every date: of 144 in 2025, the longest, 72 is the half.
    widths = "(all) => all.map((n) => n.getBoundingClientRect().width)"
    longest = page.locator(".estadistica-edades__antes").evaluate_all(widths)[7]
    half = bars.evaluate_all(widths)[7]
    expect_that(
        longest > 50 and abs(half / longest - 0.5) < 0.01,
        f"72 is drawn {half} px long beside 144 at {longest} px",
    )
    motion = "(n) => [getComputedStyle(n).transitionProperty, getComputedStyle(n).transitionDuration]"
    moves = bars.first.evaluate(motion)
    page.emulate_media(reduced_motion="reduce")
    still = bars.first.evaluate(motion)
    page.emulate_media(reduced_motion="no-preference")
    expect_that(
        "width" in moves[0]
        and "0.4s" in moves[1]
        and set(still[1].split(", ")) == {"0s"},
        f"the bars glide as {moves}, and as {still} with less motion asked for",
    )
    expect_that(
        page.evaluate(
            "() => { const n = document.querySelector('.estadistica-consult__scroll'); return n.scrollWidth <= n.clientWidth }"
        ),
        "at 1440 px the row scrolls sideways",
    )
    failures += letters(page, f"{where} a row at 1440 px")
    page.screenshot(path=str(SHOTS / f"{where}-rem-fila.png"))

    page.get_by_role("button", name="% del total", exact=True).click()
    try:
        expect(ages.get_by_role("cell").first).to_have_text(
            re.compile("^2,0 %"), timeout=30_000
        )
    except AssertionError as error:
        failures.append(
            f"{where}: 6 of 301 hombres is no «2,0 %»: {str(error).splitlines()[0]}"
        )

    # A press on a date: the row in the form of its year, which has no total of hombres to divide by.
    page.get_by_role("button", name="30 de junio de 2025: 1.440", exact=True).click()
    shows(
        [
            re.compile(r"^\s*1\.440\s*Ambos sexos\s*$"),
            re.compile(r"^\s*Sin informar\s*Hombres\s*$"),
            re.compile(r"^\s*Sin informar\s*Mujeres\s*$"),
        ],
        f"{row}/2025-06/2026",
        "at a date pressed",
    )
    expect_that(
        page.get_by_role("group", name="Ver como").count() == 0,
        "a percentage is offered of a total nobody filled",
    )
    failures += says(
        page,
        where,
        "El más alto: 1.440, al 30 de junio de 2025.",
        "the sentence of the dates",
        exact=False,
    )
    expect_that(
        page.get_by_role(
            "button", name="30 de junio de 2017: no comparable", exact=True
        )
        .locator("i")
        .count()
        == 0,
        "a date that does not compare is drawn",
    )
    page.reload()
    shows(
        [re.compile(r"1\.440"), re.compile("Hombres"), re.compile("Mujeres")],
        f"{row}/2025-06/2026",
        "reloaded",
    )

    # 2017 as a year whose figure DEIS's file does not let the app know.
    def unreadable(route):
        answer = route.fetch()
        body = answer.json()
        for columna in body["ocs"]["data"]["columnas"]:
            columna["estados"][0] = "ilegible"
        route.fulfill(response=answer, json=body)

    page.route("**/rem/fila?*", unreadable)
    page.reload()
    failures += says(
        page,
        where,
        "El más alto de las fechas que se pueden leer: 1.440, al 30 de junio de 2025. El archivo del DEIS no permite saber la cifra de 2017.",
        "the sentence of the dates with one that cannot be read",
        exact=False,
    )
    page.screenshot(path=str(SHOTS / f"{where}-rem-ilegible.png"))
    page.unroute("**/rem/fila?*")
    page.go_back()
    shows(newest, f"{row}/2026-06", "Back from the date")
    back.click()
    try:
        expect(page.get_by_role("button", name=name, exact=True)).to_be_focused(
            timeout=30_000
        )
    except AssertionError:
        failures.append(f"{where}: back in the sección, the row has no focus")
    at = page.evaluate("() => location.hash")
    expect_that(at == f"{here}/2026-06", f"back in the sección, the address is {at}")

    ASKED_REFUSALS.append("/apps/estadistica/api/v1/rem/fila")
    open_address(page, "#/rem/P/P1/A/fila/P1060020/2026-06/2017")
    failures += says(
        page,
        where,
        "Esa fila no está en la sección del formulario de 2026.",
        "a row the year shown does not have",
    )
    expect_that(
        page.get_by_role("button", name=re.compile("^P1, Sección A: ")).is_visible(),
        "a row the year shown does not have loses its sección",
    )

    page.set_viewport_size({"width": 390, "height": 800})
    open_address(page, f"{row}/2026-06")
    shows(newest, f"{row}/2026-06", "on a phone")
    failures += letters(page, f"{where} a row at 390 px")
    page.screenshot(path=str(SHOTS / f"{where}-rem-fila-telefono.png"))
    page.set_viewport_size(size)
    # Not before: the page asks for the year beside on its own, and that form has no such row either.
    ASKED_REFUSALS.remove("/apps/estadistica/api/v1/rem/fila")
    return failures


# A colour's luminance, for a script that compares two.
LUMINANCE = """
    const canvas = document.createElement('canvas').getContext('2d', { willReadFrequently: true })
    const luminance = (colour) => {
        canvas.fillStyle = colour
        canvas.fillRect(0, 0, 1, 1)
        const [r, g, b] = [...canvas.getImageData(0, 0, 1, 1).data].map((n) => n / 255)
            .map((n) => n <= 0.04045 ? n / 12.92 : ((n + 0.055) / 1.055) ** 2.4)
        return 0.2126 * r + 0.7152 * g + 0.0722 * b
    }
"""

# The lowest contrast of a shaded cell's number over each step of its shade, by the colour of the theme's it is a shade of:
# the theme's own, the org's, and the two no other is darker or lighter than. And whether the darkest step is a shade at all.
SHADE_CONTRAST = (
    "(cell) => {"
    + LUMINANCE
    + """    const own = cell.style.cssText
    const lowest = ['', '#7f21fe', '#000', '#fff'].map((colour) => {
        if (colour) {
            cell.style.setProperty('--color-primary-element', colour)
        }
        return Math.min(...Array.from({ length: 21 }, (_, step) => {
            cell.style.setProperty('--tono', step / 20)
            const style = getComputedStyle(cell)
            const [a, b] = [style.color, style.backgroundColor].map(luminance)
            return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)
        }))
    })
    cell.style.cssText = own
    cell.style.setProperty('--tono', 0)
    const light = getComputedStyle(cell).backgroundColor
    cell.style.setProperty('--tono', 1)
    const dark = getComputedStyle(cell).backgroundColor
    cell.style.cssText = own
    return [lowest, light !== dark]
}"""
)


def rem_row_years(page, where):
    """«Comparar años» on a row's page (#294) over SERIE_P_YEARS: P6 A.1's main row from its sección and back, in every
    table a year that does not compare, its shades in light and dark; at 1440, 1280 and 390 px."""
    load_serie_p(SERIE_P_YEARS)
    try:
        failures = rem_row_years_walk(page, where)
        with serie_a(SERIE_A_N, METAS_YEAR):
            return failures + rem_fits(page, where) + rem_year_names(page, where)
    finally:
        forget_serie_p(SERIE_P_YEARS)
        load_serie_p({METAS_YEAR: SERIE_P[METAS_YEAR]})


def rem_row_years_walk(page, where):
    failures = []
    size = page.viewport_size
    page.set_viewport_size({"width": 1440, "height": 900})
    name = "Número de personas en control en el programa"
    here = "#/rem/P/P6/A.1"
    row = f"{here}/fila/P6221000"
    junes = list(range(2019, METAS_YEAR + 1))
    compared = f"comparar/{','.join(map(str, junes))}/06/{METAS_YEAR}"
    every = compared.replace("/2019", "/2017,2019")
    totals = page.get_by_role("table", name="Total por año")
    men = page.get_by_role("table", name="Rango etario y sexo, hombres, por año")
    rest = page.get_by_role("table", name="En esta misma fila")
    strip = page.get_by_role("group", name="Años que se comparan")
    figures = ["1.127", "–", "1.872", "2.263", "2.146", "1.777", "1.440", "1.004"]

    def expect_that(is_so, what):
        if not is_so:
            failures.append(f"{where}: {what}")

    def shows(table, line, texts, address, how):
        """A line of a table, its cells, and the address."""
        try:
            expect(
                table.get_by_role("row", name=re.compile(f"^{line}")).first.locator(
                    "td"
                )
            ).to_have_text(texts, timeout=30_000)
        except AssertionError as error:
            failures.append(
                f"{where}: {how}, «{line}» does not show {texts}: {str(error).splitlines()[0]}"
            )
        at = page.evaluate("() => location.hash")
        expect_that(at == address, f"{how}, the address is {at}, not {address}")

    # As the list does not know of a year loaded since, the page starts again.
    open_address(page, here)
    page.reload()
    page.get_by_role("button", name="Comparar años", exact=True).click()
    page.get_by_role("columnheader", name="Cambio 2017 a 2026").wait_for(timeout=30_000)
    page.get_by_role("button", name=name, exact=True).click()
    shows(
        totals,
        "Ambos sexos",
        ["no comparable", *figures, ""],
        f"{row}/{every}",
        "from the years of its sección",
    )
    # 2017, which nobody can compare without the form of 2018, in the totals, the ages of each sex and the rest.
    plain = page.locator(".estadistica-celdas").evaluate_all(
        """(all) => all.map((one) => {
        const look = (n) => getComputedStyle(n).backgroundColor
        return [...one.querySelectorAll('tbody tr')].filter((tr) => look(tr.cells[1]) === look(tr.cells[0]) || !tr.cells[1].title).length
    })"""
    )
    expect_that(
        plain == [0, 0, 0, 0],
        f"the lines whose year that does not compare is not grey, or does not say why, in each of the four tables: {plain}",
    )
    title = totals.get_by_role("cell").first.get_attribute("title")
    expect_that(
        title
        == "No se compara con 2018 ni antes: la app no tiene el formulario de 2018.",
        f"the year that does not compare says «{title}»",
    )

    strip.get_by_role("button", name="2017", exact=True).press("Enter")
    shows(
        totals, "Ambos sexos", [*figures, "−123"], f"{row}/{compared}", "without 2017"
    )
    shows(
        men,
        "15 a 19 años",
        ["–"] * 6 + ["60", "30"],
        f"{row}/{compared}",
        "in the ages of hombres",
    )
    shows(
        rest,
        "Gestantes",
        ["–"] * 7 + ["9"],
        f"{row}/{compared}",
        "in the other columns",
    )
    marks = page.locator(".estadistica-fechas__fecha:has(.estadistica-fechas__marca)")
    expect_that(
        marks.count() == len(junes)
        and all(
            one.get_attribute("aria-pressed") == "true"
            and one.locator(".estadistica-fechas__marca").is_visible()
            for one in marks.all()
        ),
        f"{marks.count()} dates have a mark, not the {len(junes)} compared",
    )
    page.screenshot(path=str(SHOTS / f"{where}-rem-fila-anios.png"))
    cut = page.locator(".estadistica-celdas").evaluate_all(
        "(all) => all.filter((n) => n.scrollWidth > n.clientWidth).map((n) => n.querySelector('table').ariaLabel)"
    )
    expect_that(not cut, f"at 1440 px eight years do not fit in {cut}")
    failures += letters(page, f"{where} a row by years at 1440 px")

    shaded = men.locator(".estadistica-celdas__tono").first
    for scheme in ("light", "dark"):
        page.emulate_media(color_scheme=scheme)
        lowest, is_shade = shaded.evaluate(SHADE_CONTRAST)
        expect_that(
            is_shade and min(lowest) >= 4.5,
            f"in {scheme}, the numbers over the shades have a contrast of {lowest}, or there is no shade",
        )
    page.emulate_media(color_scheme="light")

    # A press on a column of the same cut takes its year away, and Back gives it again.
    page.get_by_role("button", name="30 de junio de 2019: 1.127", exact=True).click()
    shows(
        totals,
        "Ambos sexos",
        [*figures[1:], ""],
        f"{row}/{compared.replace('2019,', '')}",
        "after a press on 2019",
    )
    page.go_back()
    shows(totals, "Ambos sexos", [*figures, "−123"], f"{row}/{compared}", "Back")
    page.reload()
    shows(totals, "Ambos sexos", [*figures, "−123"], f"{row}/{compared}", "reloaded")

    page.set_viewport_size({"width": 1280, "height": 800})
    overflow, fixed = men.locator("xpath=..").evaluate(
        """(n) => {
        n.scrollTo(n.scrollWidth, 0)
        const name = n.querySelector('tbody th').getBoundingClientRect()
        const page = n.closest('.estadistica-consult__scroll')
        return [page.scrollWidth - page.clientWidth, Math.abs(name.left - n.getBoundingClientRect().left) < 3 && (n.scrollLeft > 0 || n.scrollWidth === n.clientWidth)]
    }"""
    )
    expect_that(
        overflow <= 0 and fixed,
        f"at 1280 px the page is {overflow} px wider than its place, or the ages do not stay in view: {fixed}",
    )
    page.set_viewport_size({"width": 390, "height": 800})
    failures += letters(page, f"{where} a row by years at 390 px")
    men.scroll_into_view_if_needed()
    page.screenshot(path=str(SHOTS / f"{where}-rem-fila-anios-telefono.png"))
    page.set_viewport_size({"width": 1440, "height": 900})

    page.get_by_role("button", name=re.compile("^P6, Sección A.1: ")).click()
    try:
        expect(page.get_by_role("button", name=name, exact=True)).to_be_focused(
            timeout=30_000
        )
        page.get_by_role("columnheader", name="Cambio 2019 a 2026").wait_for(
            timeout=30_000
        )
    except (AssertionError, PlaywrightTimeout):
        failures.append(
            f"{where}: back in the sección, the row has no focus or the years are not side by side"
        )
    at = page.evaluate("() => location.hash")
    expect_that(at == f"{here}/{compared}", f"back in the sección, the address is {at}")

    open_address(page, f"#/rem/P/P1/A/fila/P1010100/comparar/2020,2026/06/{METAS_YEAR}")
    failures += says(
        page,
        where,
        "El formulario de 2020 tenía otras edades, que aquí no se muestran: las filas son las del formulario de 2026.",
        "that the ages of 2020 were others",
    )
    expect_that(
        page.get_by_role("rowheader", name="55 y más años").count() == 0,
        "an age only the form of 2020 has is a line of its own",
    )

    ASKED_REFUSALS.append("/apps/estadistica/api/v1/rem/fila")
    open_address(page, "#/rem/P/P1/A/fila/P1060020/comparar/2017,2026/06/2017")
    failures += says(
        page,
        where,
        "Esa fila no está en la sección del formulario de 2026.",
        "a row the newest year does not have",
    )
    strip.get_by_role("button", name="2026", exact=True).click()
    shows(
        totals,
        "Total",
        ["12"],
        "#/rem/P/P1/A/fila/P1060020/comparar/2017/06/2017",
        "without the year that does not have the row",
    )
    ASKED_REFUSALS.remove("/apps/estadistica/api/v1/rem/fila")
    page.set_viewport_size(size)
    return failures


# The windows «Consultar el REM» is measured in, by width. The first two find the menu folded by the page; out of a phone's
# width, NcAppNavigation opens it in the last two.
WINDOWS = {1366: 768, 1280: 800, 768: 1024, 390: 800, 1440: 900, 1920: 1080}

# What of the open view scrolls sideways, and what is not as high as a finger needs.
SIDEWAYS = """() => [...document.querySelectorAll('.app-content, .app-content *')]
    .filter((n) => n.scrollWidth > n.clientWidth && /auto|scroll/.test(getComputedStyle(n).overflowX))
    .map((n) => `.${n.classList[0]} by ${n.scrollWidth - n.clientWidth} px`)"""
LOW_CONTROLS = """() => {
    const all = [...document.querySelectorAll('button.app-navigation-toggle, .app-content :is(a[href], button, input)')]
        .map((n) => n.closest('.vs__dropdown-toggle, .checkbox-radio-switch') ?? n).filter((n) => n.getClientRects().length)
    return [all.length, all.filter((n) => n.getBoundingClientRect().height < 44).map((n) => `${n.className} ${n.getBoundingClientRect().height}`)]
}"""

# A phone scrolled to the right end, each table to its last row: whether it moved, what around the tables left the screen,
# and the tables whose headings or whose names did.
SCROLLED = """() => {
    const scrollerOf = (n) => n.scrollHeight > n.clientHeight && /auto|scroll/.test(getComputedStyle(n).overflowY) ? n : scrollerOf(n.parentElement)
    // The texts under a node that are not wholly in the window; one cut short with an ellipsis takes the width of its box.
    const lostIn = (node) => {
        const walker = document.createTreeWalker(node, NodeFilter.SHOW_TEXT), range = document.createRange(), lost = []
        while (walker.nextNode()) {
            const text = walker.currentNode, box = text.parentElement
            range.selectNodeContents(text)
            const { left, right, width } = (getComputedStyle(box).textOverflow === 'ellipsis' ? box : range).getBoundingClientRect()
            if (width && text.data.trim() && !box.closest('svg, .hidden-visually') && (left < -1 || right > innerWidth + 1)) lost.push(text)
        }
        return lost
    }
    const tables = [...document.querySelectorAll('.estadistica-seccion, .estadistica-celdas table')]
    const page = scrollerOf(tables[0])
    page.scrollTo(page.scrollWidth, 0)
    const lost = lostIn(page).filter((text) => !text.parentElement.closest('table')).map((text) => text.data.trim().slice(0, 40))
    const loose = tables.flatMap((table) => {
        const head = table.querySelector('thead')
        const names = [...table.querySelectorAll('tbody tr')].map((row) => row.querySelector('th'))
        page.scrollTop += names.at(-1).getBoundingClientRect().top - head.getBoundingClientRect().height - page.getBoundingClientRect().top - 2
        const top = Math.max(table.getBoundingClientRect().top, page.getBoundingClientRect().top)
        return [
            Math.abs(head.querySelector('th').getBoundingClientRect().top - top) < 2 ? '' : 'headings',
            names.every((name) => !lostIn(name).length) ? '' : 'names',
        ].filter(Boolean).map((what) => `${what} of ${table.ariaLabel ?? table.caption.textContent.trim()}`)
    })
    const moved = page.scrollLeft
    page.scrollTo(0, 0)
    return { moved, lost, loose }
}"""


def evolucion_shows(page, where, shown):
    """The heading «Evolución» of the open table is visible, or not, in a window of each width of `shown` (#302)."""
    failures = []
    heading = page.get_by_role("columnheader", name="Evolución", include_hidden=True)
    for width, is_shown in shown.items():
        page.set_viewport_size({"width": width, "height": 800})
        try:
            expect(heading).to_have_count(1)
            expect(heading).to_be_visible(visible=is_shown)
        except AssertionError:
            failures.append(
                f"{where} at {width} px: «Evolución» is not {'visible' if is_shown else 'hidden'}"
            )
    return failures


def rem_fits(page, where):
    """«Consultar el REM» at every width (#302), over SERIE_P_YEARS and SERIE_A_N: P6 A.1, A05 N and the page of a row, at a
    date and by five years, at each of WINDOWS in light, and at 1280 and 390 px in dark too. Nothing scrolls sideways but, on a
    phone, the tables, with their headings and their names in view; there every control is 44 px high and is reached by
    the keyboard in the order it is read. Up to 1180 px «Evolución» leaves the years and not a date. And what the app's
    menu does (rem_menu)."""
    failures = rem_menu(page, where)
    size = page.viewport_size
    five = ",".join(map(str, range(METAS_YEAR - 4, METAS_YEAR + 1)))
    years = f"comparar/{five}/06/{METAS_YEAR}"
    p6, row = "#/rem/P/P6/A.1", "#/rem/P/P6/A.1/fila/P6221000"
    sections = ".estadistica-seccion tbody .estadistica-evolucion"
    for place, address, shown in (
        ("p6", f"{p6}/{METAS_YEAR}-06", sections),
        ("p6-anios", f"{p6}/{years}", ".estadistica-seccion--anios tbody .estadistica-evolucion"),
        ("a05", f"#/rem/A/A05/N/{METAS_YEAR}-06", sections),
        ("a05-anios", f"#/rem/A/A05/N/{years}", ".estadistica-seccion--anios tbody .estadistica-evolucion"),
        ("fila", f"{row}/{METAS_YEAR}-06", ".estadistica-edades__barra"),
        ("fila-anios", f"{row}/{years}", ".estadistica-celdas__tono"),
        ("a05-fila-anios", f"#/rem/A/A05/N/fila/05227400/comparar/{five}/10/{METAS_YEAR}", ".estadistica-fechas__marca"),
    ):  # fmt: skip
        page.set_viewport_size({"width": 1366, "height": WINDOWS[1366]})
        open_address(page, address)
        page.locator(shown).first.wait_for(timeout=30_000)
        for width, height in WINDOWS.items():
            at = f"{where} {place} at {width} px"
            page.set_viewport_size({"width": width, "height": height})
            menu_opens(page, width > 1400)
            failures += letters(page, at)
            sideways = page.evaluate(SIDEWAYS)
            if width > 390 and sideways:
                failures.append(f"{at}: scrolls sideways: {sideways}")
            if width < 1021:
                controls, low = page.evaluate(LOW_CONTROLS)
                if low or controls < 10:
                    failures.append(
                        f"{at}: of {controls} controls, lower than 44 px: {low}"
                    )
            if width == 390:
                scrolled = page.evaluate(SCROLLED) if place != "fila" else {}
                if any(scrolled.get(what) for what in ("lost", "loose")) or (
                    scrolled and not scrolled["moved"]
                ):
                    failures.append(f"{at}, scrolled to its end: {scrolled}")
            for theme in ("light", "dark") if width in (1280, 390) else ("light",):
                page.emulate_media(color_scheme=theme)
                name = f"{where}-rem-ancho-{place}-{width}"
                name += "-oscuro" if theme == "dark" else ""
                page.screenshot(path=str(SHOTS / f"{name}.png"), animations="disabled")
            page.emulate_media(color_scheme="light")
        if place == "p6":
            failures += evolucion_shows(page, f"{where} {place}", {1180: True})
        if place == "p6-anios":
            failures += evolucion_shows(
                page, f"{where} {place}", {1181: True, 1180: False}
            )

    asked = ["Pregunta al REM", "Buscar"]
    seen = ["Excel", "Imprimir", "Una fecha", "Comparar años", "Fecha anterior", "Fecha"]  # fmt: skip
    for address, shown, expected in (
        (
            f"{p6}/{METAS_YEAR}-06",
            sections,
            [*asked, "Hoja", "Sección", *seen, "Columnas", "Solo filas con datos", "Qué dice el manual",
             "Sección A.1: Población en control en APS al corte", "Número de personas en control en el programa"],
        ),
        (
            f"{row}/{METAS_YEAR}-06",
            ".estadistica-edades__barra",
            [*asked, "P6, Sección A.1: Población en control en APS al corte", *seen, "Qué dice el manual",
             "Número de personas en control en el programa", "Cantidad", "% del total", "30 de junio de 2017: no comparable"],
        ),
    ):  # fmt: skip
        page.set_viewport_size({"width": 390, "height": WINDOWS[390]})
        open_address(page, address)
        page.locator(shown).first.wait_for(timeout=30_000)
        page.locator("button.app-navigation-toggle").focus()
        reached = []
        while len(reached) < len(expected):
            page.keyboard.press("Tab")
            # Firefox stops at what scrolls too, which has no name.
            name = page.evaluate(
                """() => {
                const n = document.activeElement
                const label = n.ariaLabel || n.labels?.[0]?.textContent || document.getElementById(n.getAttribute('aria-labelledby'))?.textContent || (n.matches('a, button') ? n.textContent : '')
                return n === document.body ? null : label.trim()
            }"""
            )
            if name is None:
                break
            if name:
                reached.append(name)
        if reached != expected:
            failures.append(
                f"{where}: at 390 px the keyboard reaches {reached}, not {expected}"
            )
    page.set_viewport_size(size)
    return failures


# The names of the years under the dates: what each says, where its letters start and end, whether they show, and whether whole.
YEAR_NAMES = """(names) => names.map((name) => {
    const letters = document.createRange()
    letters.selectNodeContents(name.lastChild)
    const { left, right, top, bottom } = letters.getBoundingClientRect()
    let isShown = name.checkVisibility({ visibilityProperty: true }), isWhole = true
    for (let box = name; !box.matches('section, .estadistica-consult__header'); box = box.parentElement) {
        if (getComputedStyle(box).overflowX === 'visible') continue
        const clip = box.getBoundingClientRect(), middle = (top + bottom) / 2
        isShown &&= middle > clip.top && middle < clip.bottom && right > clip.left && left < clip.right
        isWhole &&= left > clip.left - 0.5 && right < clip.right + 0.5
    }
    return { year: name.textContent, left, right, isShown, isWhole }
})"""


def rem_year_names(page, where):
    """The years under the dates of «Consultar el REM» (#325), in a sección and on a row's page, when the newest has one
    date: Serie P's cuts from June of 2017 to June of 2027, and the months from January of 2017 to January of 2027, the two
    served over SERIE_P_YEARS and SERIE_A_N. Under the slider and under the columns each name written is whole and apart from
    the next, the newest is there, and no fewer than five are, at 1440 px with the menu open and folded, 1280, 768 and
    390 px, and a row's columns on paper."""
    failures = []
    size = page.viewport_size
    newest = METAS_YEAR + 1
    months = [
        f"{anio}-{mes:02d}" for anio in range(2017, newest + 1) for mes in range(1, 13)
    ]
    dates = {
        "P": [mes for mes in months if mes[5:] in ("06", "12")][:-1],
        "A": months[:-11],
    }

    def served(route):
        """GET rem/hojas and rem/fila with every one of the dates; a row's figures at each are those of METAS_YEAR's June.
        The newest year, which the page asks for ahead, is answered with METAS_YEAR's form: the instance has none of it."""
        response = route.fetch(
            url=route.request.url.replace(f"anio={newest}", f"anio={METAS_YEAR}")
        )
        body = response.json()
        data = body["ocs"]["data"]
        for serie in data.get("series", []):
            serie["fechas"] = dates.get(serie["serie"], serie["fechas"])
        if "columnas" in data:
            june = [one["mes"] for one in data["fechas"]].index(f"{METAS_YEAR}-06")
            every = dates[data["serie"]]
            data["fechas"] = [{**data["fechas"][june], "mes": mes} for mes in every]
            for columna in data["columnas"]:
                for what in ("cifras", "estados", "no_suman"):
                    columna[what] = [columna[what][june]] * len(every)
        route.fulfill(response=response, json=body)

    slider, columns = ".estadistica-fecha__years", ".estadistica-fechas__anios"

    def look(selectors, at):
        for selector in selectors:
            names = page.locator(f"{selector} span").evaluate_all(YEAR_NAMES)
            shown = [name for name in names if name["isShown"]]
            written = [name["year"] for name in shown]
            cut = [name["year"] for name in shown if not name["isWhole"]]
            touching = [
                f"{one['year']}{after['year']}"
                for one, after in itertools.pairwise(shown)
                if after["left"] - one["right"] < 1
            ]
            if cut or touching or written[-1:] != [str(newest)] or len(written) < 5:
                failures.append(
                    f"{where} {at}, {selector}: of the years {written}, cut: {cut}, touching: {touching}"
                )

    pattern = re.compile(r"/rem/(hojas|seccion|fila)\b")
    page.route(pattern, served)
    for place, address, selectors in (
        ("seccion", "P/P6/A.1", [slider]),
        ("a05-seccion", "A/A05/N", [slider]),
        ("fila", "P/P6/A.1/fila/P6221000", [slider, columns]),
        ("a05-fila", "A/A05/N/fila/05227400", [slider, columns]),
    ):
        page.set_viewport_size({"width": 1440, "height": WINDOWS[1440]})
        open_address(page, f"#/rem/{address}/{METAS_YEAR}-06")
        page.locator(f"{selectors[-1]} span").first.wait_for(timeout=30_000)
        unfold_menu(page)
        menu_opens(page, True)
        look(selectors, f"{place} at 1440 px, the menu open")
        page.screenshot(path=str(SHOTS / f"{where}-rem-anios-{place}.png"))
        page.locator("button.app-navigation-toggle").click()
        menu_opens(page, False)
        for width in (1440, 1280, 768, 390):
            page.set_viewport_size({"width": width, "height": WINDOWS[width]})
            look(selectors, f"{place} at {width} px")
        if columns in selectors:
            page.set_viewport_size(PAPER)
            page.emulate_media(media="print")
            look([columns], f"{place} on paper")
            page.emulate_media(media="null")
    page.unroute(pattern, served)
    page.set_viewport_size(size)
    return failures


def rem_menu(page, where):
    """The app's menu in «Consultar el REM» (#302): up to 1400 px it starts folded, and it opens again for the other views; not when the
    person had it folded, nor when they fold or open it by hand; a wider window changes nothing; and a phone keeps it folded."""
    failures = []
    size = page.viewport_size
    toggle = page.locator("button.app-navigation-toggle")
    title = page.locator(".estadistica-heading h2")

    def is_at(name, is_open, how):
        try:
            expect(title).to_have_text(name, timeout=30_000)
            menu_opens(page, is_open)
        except (AssertionError, PlaywrightTimeout):
            failures.append(
                f"{where}: {how}, the menu of {name} is not {'open' if is_open else 'folded'}"
            )

    def press():
        """The toggle, until NcAppNavigation says what it did."""
        page.evaluate(
            """() => {
            window.toggled = new Promise((resolve) => window._nc_event_bus.subscribe('navigation-toggled', resolve))
        }"""
        )
        toggle.click()
        page.evaluate("() => window.toggled.then(() => null)")

    def resize(width):
        page.set_viewport_size({"width": width, "height": 800})

    def leave():
        change_hash(page, "#/metas")

    def come():
        change_hash(page, "#/rem")

    rem, metas = "Consultar el REM", "Metas Sanitarias"
    resize(1401)
    open_address(page, "#/metas")
    come()
    is_at(rem, True, "at 1401 px")
    resize(1400)
    is_at(rem, True, "narrowed to 1400 px")
    leave()
    is_at(metas, True, "at 1400 px")
    come()
    is_at(rem, False, "at 1400 px")
    resize(1920)
    is_at(rem, False, "widened to 1920 px")
    leave()
    is_at(metas, True, "after the page folded it")
    resize(1280)
    come()
    is_at(rem, False, "at 1280 px")
    press()
    is_at(rem, True, "opened by hand")
    leave()
    is_at(metas, True, "opened by hand")
    come()
    press()
    press()
    leave()
    is_at(metas, False, "opened and folded by hand")
    come()
    is_at(rem, False, "folded before")
    leave()
    is_at(metas, False, "folded before")
    open_address(page, "#/rem")
    is_at(rem, False, "opened from its address")
    resize(390)
    leave()
    is_at(metas, False, "on a phone")
    come()
    resize(1280)
    is_at(rem, False, "turned from a phone's width")
    leave()
    is_at(metas, True, "turned from a phone's width")
    page.set_viewport_size(size)
    return failures


def rem_since(page, where):
    """«Desde enero» in the four views of «Consultar el REM» (#295) over SERIE_A_MONTHS: A06 A.1's «TOTAL» at a date and by
    years, in its sección and on its page; a column and a sección whose months are not added, and Serie P, which has none; at
    1280 and 390 px."""
    with serie_a(SERIE_A_MONTHS, METAS_YEAR):
        return rem_since_walk(page, where)


def rem_search(page, where):
    """The search of «Consultar el REM» (#296) over SERIE_P: a list, by the keyboard alone, and a row of it and Back; a row
    that opens at once, with the others that fit; a hoja; no match; and a failure. At 1280 and 390 px; the list without
    «Evolución» up to 1180 px, and on paper as wide in any window. And over SERIE_A_FORMS, a row only the form of 2027 has,
    when the figures end in 2026."""
    failures = []
    size = page.viewport_size
    page.set_viewport_size({"width": 1280, "height": 800})
    box = page.get_by_role("searchbox", name="Pregunta al REM")
    titles = page.locator(".estadistica-halladas h3")
    route = "/apps/estadistica/api/v1/rem/buscar"

    def ask(question):
        """Asks with Enter; the question is in the body of a POST and not in its address."""
        box.fill(question)
        with page.expect_request(f"**{route}*") as sent:
            box.press("Enter")
        request = sent.value
        asked = (request.method, request.url.endswith(route), request.post_data_json)
        if asked != ("POST", True, {"pregunta": question}):
            failures.append(f"{where}: «{question}» is asked as {asked}")

    def is_at(address, how):
        try:
            page.wait_for_function(
                "(address) => location.hash === address", arg=address, timeout=30_000
            )
        except PlaywrightTimeout:
            at = page.evaluate("() => location.hash")
            failures.append(f"{where}: {how}, the address is {at}, not {address}")

    def shows(what, text, how):
        try:
            expect(what).to_contain_text(text, timeout=30_000)
        except AssertionError as error:
            failures.append(f"{where}: {how}: {' '.join(str(error).split())[:300]}")

    open_address(page, "#/rem")
    start = page.locator(".estadistica-consult__start")
    shows(start, "¿Qué quieres saber del REM?", "the first screen")
    if start.get_by_role("button").count() != 6:
        failures.append(f"{where}: the first screen has no six questions to try")
    failures += letters(page, f"{where} the search's first screen")
    page.screenshot(path=str(SHOTS / f"{where}-rem-buscar-inicio.png"))

    question = "personas en control en el programa"
    ask(question)
    shows(titles, f"con «{question}»", "the list")
    is_at("#/rem/buscar", "with a list")
    row = page.locator(".estadistica-halladas tbody tr").filter(has_text="1.004")
    shows(row, "Número de personas en control en el programa", "the main row of P6 A.1")
    shows(row, "30 de junio de 2026", "the date of its newest figure")
    failures += letters(page, f"{where} the list at 1280 px")
    page.screenshot(path=str(SHOTS / f"{where}-rem-buscar-lista.png"))
    # From the title, which has the focus, the next stop is the first row.
    first = page.locator(".estadistica-halladas tbody button").first
    try:
        expect(titles).to_be_focused(timeout=30_000)
        page.keyboard.press("Tab")
        expect(first).to_be_focused(timeout=30_000)
    except AssertionError as error:
        failures.append(f"{where}: the list by keyboard: {str(error)[:300]}")
    row.get_by_role("button").focus()
    page.keyboard.press("Enter")
    is_at("#/rem/P/P6/A.1/fila/P6221000/2026-06", "a row of the list")
    shows(page.locator(".estadistica-fila__total").first, "1.004", "that row's page")
    if box.input_value() != question:
        failures.append(f"{where}: the box of a row's page has {box.input_value()!r}")
    page.go_back()
    is_at("#/rem/buscar", "Back from a row")
    shows(titles, f"con «{question}»", "Back from a row")
    failures += evolucion_shows(page, f"{where} the list", {1181: True, 1180: False})
    page.emulate_media(media="print")
    figures = page.get_by_role("columnheader", name="Última cifra")
    widths = {}
    for width in (1281, 1000):
        page.set_viewport_size({"width": width, "height": 800})
        widths[width] = figures.bounding_box()["width"]
    if widths[1000] != widths[1281]:
        failures.append(
            f"{where}: on paper the figures of the list are as wide, by the window, as {widths}"
        )
    page.emulate_media(media="null")
    page.set_viewport_size({"width": 1280, "height": 800})

    ask("depresión en control")
    shows(titles, "depresión en control", "a second question")
    ask("dislipidemia en control")
    is_at("#/rem/P/P4/A/fila/P4150603/2026", "a row clearly better than the rest")
    shows(
        page.locator(".estadistica-consult__header h3"), "Dislipidemia", "the row open"
    )
    page.screenshot(path=str(SHOTS / f"{where}-rem-buscar-fila.png"))

    ask("P6 sección A.1")
    is_at("#/rem/P/P6/A.1", "a sección by its name")

    ask("xqzt")
    shows(titles, "No encontré esas palabras en el REM", "a question of no row")
    page.get_by_role("button", name="Serie P", exact=True).click()
    if not page.get_by_role("button", name=re.compile("^P6 ?Población")).is_visible():
        failures.append(f"{where}: with no row found, no hoja is offered by its title")

    ASKED_REFUSALS.append(route)
    page.route(f"**{route}*", lambda one: one.abort())
    ask("asma")
    failures += says(
        page,
        where,
        "No se pudo buscar. Revisa la conexión e inténtalo de nuevo.",
        "a question with no connection",
    )
    page.unroute(f"**{route}*")
    ASKED_REFUSALS.remove(route)

    page.set_viewport_size({"width": 390, "height": 800})
    ask(question)
    shows(titles, f"con «{question}»", "the list at 390 px")
    failures += letters(page, f"{where} the list at 390 px")
    page.screenshot(path=str(SHOTS / f"{where}-rem-buscar-telefono.png"))
    page.set_viewport_size({"width": 1280, "height": 800})

    # The page asks for the year beside on its own, and that form has no such sección or row.
    beside = [f"/apps/estadistica/api/v1/rem/{one}" for one in ("seccion", "fila")]
    ASKED_REFUSALS.extend(beside)
    with serie_a(SERIE_A_FORMS):
        # As the list does not know of a year loaded since, the page starts again.
        page.reload()
        new = METAS_YEAR + 1
        with page.expect_response(
            lambda one: f"{beside[1]}?anio={METAS_YEAR}&" in one.url, timeout=30_000
        ):
            ask("ingresos a cesación tabáquica")
        is_at(f"#/rem/A/A05/Y/fila/05992016/{new}/{new}", "a row new in its form")
        header = page.locator(".estadistica-consult__header")
        shows(header.locator("h3"), "Total Ingresos", "a row new in its form")
        content = page.locator(".estadistica-consult__content")
        shows(
            content,
            f"El centro no tiene cifras de la Serie A en {new}.",
            "a row new in its form",
        )
        if "Esa fila no está" in content.inner_text():
            failures.append(f"{where}: a row new in its form is refused")
        if page.locator(".estadistica-fila__total").count():
            failures.append(f"{where}: a row with no figure yet shows one")
        page.screenshot(path=str(SHOTS / f"{where}-rem-buscar-fila-nueva.png"))
        page.locator(".estadistica-consult__volver").click()
        is_at(f"#/rem/A/A05/Y/{new}/{new}", "back in its sección")
        shows(content, "Total Ingresos", "back in its sección")
    page.set_viewport_size(size)
    for one in beside:
        ASKED_REFUSALS.remove(one)
    return failures


def rem_manual(page, where):
    """«Qué dice el manual» (#298) over SERIE_P: P6 A.1's text and its page, asked for when it is opened, by the keyboard
    alone; in a row's page too; no button where the manual says nothing; and a failure. At 1280 and 390 px, in light and dark."""
    failures = []
    size = page.viewport_size
    page.set_viewport_size({"width": 1280, "height": 800})
    button = page.get_by_role(
        "button", name=re.compile("^(Qué dice|Ocultar) el manual$")
    )
    text = page.get_by_role("region", name="Qué dice el manual")
    route = "/apps/estadistica/api/v1/rem/manual"
    sent = []

    def note(request):
        if route in request.url:
            sent.append(request.url)

    def expect_that(is_so, what):
        if not is_so:
            failures.append(f"{where}: {what}")

    def shows(words, how):
        try:
            expect(text).to_contain_text(words, timeout=30_000)
        except AssertionError as error:
            failures.append(f"{where}: {how}: {' '.join(str(error).split())[:300]}")

    page.on("request", note)
    open_address(page, "#/rem/P/P6/A.1")
    button.wait_for(timeout=30_000)
    expect_that(
        not sent and button.get_attribute("aria-expanded") == "false",
        f"before it is opened, the manual is asked for: {sent}",
    )
    button.focus()
    page.keyboard.press("Enter")
    shows("Manual Serie REM P 2026, versión 1.1, página 114.", "P6 A.1's manual")
    shows(
        "En esta sección corresponde registrar el número de población en control",
        "P6 A.1's manual",
    )
    expect_that(
        button.get_attribute("aria-expanded") == "true" and len(sent) == 1,
        f"opened, it is asked for {len(sent)} times",
    )
    page.keyboard.press("Tab")
    try:
        expect(text).to_be_focused(timeout=30_000)
        page.keyboard.press("PageDown")
        page.wait_for_function(
            "() => document.querySelector('.estadistica-manual').scrollTop > 0",
            timeout=30_000,
        )
    except (AssertionError, PlaywrightTimeout) as error:
        failures.append(f"{where}: the text by keyboard: {str(error)[:300]}")
    for width in (1280, 390):
        for theme in ("light", "dark"):
            page.set_viewport_size({"width": width, "height": 800})
            page.emulate_media(color_scheme=theme)
            failures += letters(page, f"{where} the manual at {width} px, {theme}")
            left = page.locator(".estadistica-consult__scroll").bounding_box()["height"]
            expect_that(
                left >= 200,
                f"at {width} px the manual leaves the table {left} px of height",
            )
            text.scroll_into_view_if_needed()
            page.screenshot(path=str(SHOTS / f"{where}-rem-manual-{width}-{theme}.png"))
    page.emulate_media(color_scheme="light")
    page.set_viewport_size({"width": 1280, "height": 800})

    page.locator('[data-fila="P6221000"]').click()
    page.locator(".estadistica-fila__total").first.wait_for(timeout=30_000)
    shows("página 114.", "the manual in a row's page")
    page.screenshot(path=str(SHOTS / f"{where}-rem-manual-fila.png"))
    button.click()
    expect_that(text.count() == 0, "pressed again, it does not close the manual")

    # P12 A of 2026 shares no código with any sección of the P12 of 2017, the year the page asks for ahead.
    ASKED_REFUSALS.append("/apps/estadistica/api/v1/rem/seccion")
    for address in ("P12/A", "P1/A/2017-06"):
        with page.expect_response(
            lambda one: "/rem/seccion?" in one.url and "&de=" in one.url
        ):
            open_address(page, f"#/rem/P/{address}")
            page.get_by_role("heading", name="Sección A:").wait_for(timeout=30_000)
        expect_that(
            button.count() == 0, f"{address} has no text of a manual, but a button"
        )
    ASKED_REFUSALS.remove("/apps/estadistica/api/v1/rem/seccion")

    ASKED_REFUSALS.append(route)
    page.route(f"**{route}*", lambda one: one.abort())
    open_address(page, "#/rem/P/P6/A.2")
    button.click()
    shows(
        "No se pudo leer el manual. Revisa la conexión e inténtalo de nuevo.",
        "with no connection",
    )
    page.unroute(f"**{route}*")
    ASKED_REFUSALS.remove(route)
    button.click()
    button.click()
    shows("Manual Serie REM P 2026", "opened again with a connection")
    page.remove_listener("request", note)
    page.set_viewport_size(size)
    return failures


@contextmanager
def planillas_read(token, serie, codigo, months):
    """A file in ADMIN's Files, and a planilla read of `serie` for each of `months`, inside the block: its file (None for the
    one in ADMIN's Files), date, day saved and figures of `codigo` by column. A file holds one month."""
    name = "planilla-de-prueba.xlsm"
    form = Path(__file__).parent.parent / "tests/fixtures/deis-2027/SP_27_V1.0.xlsm"
    own = f"(SELECT max(fileid) FROM oc_filecache WHERE path = 'files/{name}')"
    files = [file_id or own for file_id, *_ in months]
    in_files("PUT", name, token, form.read_bytes())
    try:
        for file_id, (_, date, day, figures) in zip(files, months, strict=True):
            month = f"{file_id}, '{serie}', {date.replace('-', ', ')}, {LOCAL}"
            psql(
                "INSERT INTO oc_estadistica_planilla (file_id, serie, anio, mes, estab, name, mtime, context, checked_at)"
                f" VALUES ({month}, '{name}', extract(epoch FROM timestamp '{day} 12:00')::bigint, 'test', 0);"
                f"INSERT INTO oc_estadistica_planilla_rem (file_id, serie, anio, mes, estab, codigo, {', '.join(figures)})"
                f" VALUES ({month}, '{codigo}', {', '.join(map(str, figures.values()))});"
            )
        yield
    finally:
        for table in ("planilla_rem", "planilla"):
            psql(
                f"DELETE FROM oc_estadistica_{table} WHERE file_id IN ({', '.join(files)});"
            )
        in_files("DELETE", name, token)


def rem_source_since(page, where, token):
    """Where a sum «Desde enero» comes from (#299), over SERIE_A_MONTHS with March of the year before from a planilla: that month
    alone opens its file; the sum to October names its months and offers no file; and the page of a row by years calls
    no month inside its sums another date."""
    failures = []
    foot = page.locator(".estadistica-consult__fuente")
    button = page.get_by_role("link", name="Planilla", exact=True)
    year = METAS_YEAR - 1
    here = "#/rem/A/A06/A.1"
    march = [(None, f"{year}-03", f"{year}-04-03", {"col04": 7})]
    with (
        serie_a(SERIE_A_MONTHS, METAS_YEAR),
        planillas_read(token, "A", "06020201", march),
    ):
        # A fresh load, as the page keeps its answers.
        open_address(page, f"{here}/{year}-03")
        for address, text, links in (
            (
                f"{here}/{year}-03",
                f"Marzo de {year}. Planilla del establecimiento, guardada el 3 de abril de {year}.",
                1,
            ),
            (
                f"{here}/{year}-10/desde-enero",
                f"Enero a octubre de {year}. Datos públicos DEIS en enero, febrero, abril, mayo, junio, julio, agosto, septiembre y octubre. Planilla del establecimiento en marzo.",
                0,
            ),
            (
                f"{here}/fila/22/comparar/{year - 1},{year}/04/{year}/desde-enero",
                "fila 22. Enero a abril de cada año.",
                0,
            ),
        ):
            change_hash(page, address)
            try:
                expect(foot).to_contain_text(text, timeout=30_000)
                expect(button).to_have_count(links)
                expect(foot).not_to_contain_text("Otras fechas con planilla")
            except AssertionError as error:
                failures.append(
                    f"{where}: {address}: {' '.join(str(error).split())[:600]}"
                )
        page.screenshot(path=str(SHOTS / f"{where}-rem-fuente-desde-enero.png"))
    return failures


def rem_source(page, where, token):
    """Where each figure comes from (#299), over SERIE_P: P1 A in June of 2026 from a file in ADMIN's Files and in December from
    one that nobody reaches, and 2017 from DEIS. «Planilla» opens the first alone; at 1280 and 390 px, in light and dark."""
    failures = []
    size = page.viewport_size
    page.set_viewport_size({"width": 1280, "height": 800})
    foot = page.locator(".estadistica-consult__fuente")
    button = page.get_by_role("link", name="Planilla", exact=True)

    def shows(what, text, how):
        try:
            expect(what).to_have_text(text, timeout=30_000)
        except AssertionError as error:
            failures.append(f"{where}: {how}: {' '.join(str(error).split())[:400]}")

    def expect_that(is_so, what):
        if not is_so:
            failures.append(f"{where}: {what}")

    here = f"Formulario de {METAS_YEAR}: Serie P, hoja P1, sección A"
    june = f"30 de junio de {METAS_YEAR}. Planilla del establecimiento, guardada el 3 de julio de {METAS_YEAR}."
    months = [
        (None, f"{METAS_YEAR}-06", f"{METAS_YEAR}-07-03", {"col01": 210, "col02": 210}),
        (
            "-299",
            f"{METAS_YEAR}-12",
            f"{METAS_YEAR + 1}-01-04",
            {"col01": 220, "col02": 220},
        ),
    ]
    with planillas_read(token, "P", "P1010100", months):
        open_address(page, f"#/rem/P/P1/A/{METAS_YEAR}-06")
        shows(foot, f"{here}. {june}", "a month with a planilla")
        expect_that(
            button.get_attribute("target") == "_blank",
            "«Planilla» does not open in another tab",
        )
        with page.expect_popup() as opened:
            button.click()
        opened.value.wait_for_url(re.compile(r"/apps/files/|/f/\d+"), timeout=30_000)
        opened.value.close()
        for width in (1280, 390):
            for theme in ("light", "dark"):
                page.set_viewport_size({"width": width, "height": 800})
                page.emulate_media(color_scheme=theme)
                failures += letters(page, f"{where} the source at {width} px, {theme}")
                foot.scroll_into_view_if_needed()
                box = button.bounding_box()
                expect_that(
                    box["x"] >= 0 and box["x"] + box["width"] <= width,
                    f"at {width} px «Planilla» is cut: {box}",
                )
                page.screenshot(
                    path=str(SHOTS / f"{where}-rem-fuente-{width}-{theme}.png")
                )
        page.emulate_media(color_scheme="light")
        page.set_viewport_size({"width": 1280, "height": 800})

        # The row of a total has no código, and the other dates have sources of their own.
        # The page asks for the year beside on its own, and the form of 2017 has no such row.
        ASKED_REFUSALS.append("/apps/estadistica/api/v1/rem/fila")
        page.locator(
            ".estadistica-seccion__fila", has_text=re.compile("^Total$")
        ).click()
        shows(
            page.locator(".estadistica-consult__total"),
            "Esta fila es un total del formulario y no tiene código. «Total» suma solo estas filas: de «D . I . U T con Cobre» a «Otro».",
            "the page of «Total»",
        )
        expect(foot).to_contain_text(june, timeout=30_000)
        expect(foot).to_contain_text(
            f"Otras fechas con planilla del establecimiento: 31 de diciembre de {METAS_YEAR}. Las demás, datos públicos DEIS.",
            timeout=30_000,
        )
        expect_that(button.count() == 1, "a row's page has no «Planilla»")
        foot.scroll_into_view_if_needed()
        page.screenshot(path=str(SHOTS / f"{where}-rem-fuente-fila.png"))

        open_address(page, f"#/rem/P/P1/A/{METAS_YEAR}-12")
        shows(
            foot,
            f"{here}. 31 de diciembre de {METAS_YEAR}. Planilla del establecimiento, guardada el 4 de enero de {METAS_YEAR + 1}.",
            "a planilla this person cannot open",
        )
        expect_that(button.count() == 0, "«Planilla» is there for a file out of reach")
        open_address(page, f"#/rem/P/P1/A/2017-06/{METAS_YEAR}")
        shows(
            foot,
            "Formulario de 2017: Serie P, hoja P1, sección A. 30 de junio de 2017. Datos públicos DEIS, con cifras hasta diciembre de 2017.",
            "a month of DEIS's",
        )
        expect_that(button.count() == 0, "«Planilla» is there for a month of DEIS's")
        open_address(page, f"#/rem/P/P1/A/comparar/2017,{METAS_YEAR}/06/{METAS_YEAR}")
        shows(
            foot,
            f"{here}. 30 de junio de cada año. Datos públicos DEIS en 2017. Planilla del establecimiento en {METAS_YEAR}.",
            "two years",
        )
        expect_that(button.count() == 0, "«Planilla» is there for two years")
        ASKED_REFUSALS.remove("/apps/estadistica/api/v1/rem/fila")
    page.set_viewport_size(size)
    return failures


def rem_asked(page, where):
    """What a question sets of its main row (#297) over SERIE_P_YEARS and SERIE_A_MONTHS: words that only say «by age», its ages
    marked and said, two things the form does not cross, an age it has in another row and one it has not, years side by side
    and a year from January; at 1280 and 390 px, in light and dark."""
    dictionary, rows = SERIE_P_YEARS[METAS_YEAR]
    # P2 A.1's first row: everyone by sex, and 5 to 9 years, each with its two sexes.
    ages = ["45", "20", "25", "1", "2", "3", "4", "5", "6", "7", "8", "4", "5"]
    load_serie_p(
        SERIE_P_YEARS | {METAS_YEAR: (dictionary, [*rows, (6, "P2400150", ages)])}
    )
    try:
        failures = rem_asked_walk(page, where)
        with serie_a(SERIE_A_MONTHS, METAS_YEAR):
            return failures + rem_asked_since(page, where)
    finally:
        forget_serie_p(SERIE_P_YEARS)
        load_serie_p({METAS_YEAR: SERIE_P[METAS_YEAR]})


def rem_asker(page, where, failures):
    """Asks a question, and checks the address it opens (a pattern), what the page says it read and the row's note."""

    def ask(question, address, read, *notes):
        page.get_by_role("searchbox", name="Pregunta al REM").fill(question)
        page.get_by_role("button", name="Buscar", exact=True).click()
        try:
            page.wait_for_function(
                "(address) => new RegExp(`^${address}$`).test(location.hash)",
                arg=address,
                timeout=30_000,
            )
            expect(page.locator(".estadistica-consult__leido")).to_contain_text(
                read, timeout=30_000
            )
            for note in notes:
                expect(page.locator(".estadistica-fila__pedido")).to_contain_text(
                    note, timeout=30_000
                )
        except (PlaywrightTimeout, AssertionError) as error:
            at = page.evaluate("() => location.hash")
            failures.append(
                f"{where}: «{question}» at {at}: {' '.join(str(error).split())[:300]}"
            )

    return ask


def rem_asked_walk(page, where):
    failures = []
    size = page.viewport_size
    page.set_viewport_size({"width": 1280, "height": 800})
    row = "#/rem/P/P6/A\\.1/fila/P6221000"
    ask = rem_asker(page, where, failures)
    marked = page.locator("td.estadistica-edades__pedida")
    # As the list does not know of a year loaded since, the page starts again.
    open_address(page, "#/rem")
    page.reload()

    ask(
        "¿Cómo está mi población bajo control en salud mental en todos los grupos de edad?",
        f"{row}/{METAS_YEAR}-06",
        "",
    )
    try:
        expect(page.locator(".estadistica-fila__total").first).to_contain_text(
            "1.004", timeout=30_000
        )
    except AssertionError as error:
        failures.append(f"{where}: every age: {' '.join(str(error).split())[:300]}")
    said = ".estadistica-consult__leido p, .estadistica-fila__pedido"
    if page.locator(f"{said}, .estadistica-edades__pedida").count():
        failures.append(f"{where}: «grupos de edad» is read as something asked")

    ask(
        "Migrantes de 15 a 19 años en control en salud mental",
        f"{row}/{METAS_YEAR}-06/marcar/15-a-19-anos,\\d+\\.\\d+",
        "Leí en tu pregunta: 15 a 19 años.",
        "El REM no cruza esos dos datos.",
        "la app no estima lo que falta",
        "15 a 19 años: 30 hombres y 72 mujeres.",
        "Migrantes: hombres, sin informar; mujeres, sin informar.",
    )
    if marked.count() != 2:
        failures.append(f"{where}: {marked.count()} bars are marked, not two")
    if not page.locator("th.estadistica-edades__pedida").is_visible():
        failures.append(f"{where}: the age asked is not marked")
    for width in (1280, 390):
        for theme in ("light", "dark"):
            page.set_viewport_size({"width": width, "height": 800})
            page.emulate_media(color_scheme=theme)
            failures += letters(page, f"{where} what was asked at {width} px, {theme}")
            page.screenshot(
                path=str(SHOTS / f"{where}-rem-pregunta-{width}-{theme}.png")
            )
    page.emulate_media(color_scheme="light")
    page.set_viewport_size({"width": 1280, "height": 800})
    page.reload()
    failures += says(
        page, where, "El REM no cruza esos dos datos.", "the address of what was asked"
    )

    ask(
        "mujeres de 15 a 19 años en control en salud mental",
        f"{row}/{METAS_YEAR}-06/marcar/15-a-19-anos,mujeres",
        "15 a 19 años, mujeres.",
        "Lo que preguntaste. 15 a 19 años: 72 mujeres.",
    )
    ask(
        "niños de 7 años en control",
        f"#/rem/P/P2/A\\.1/fila/P2400150/{METAS_YEAR}-06/marcar/7-anos",
        "Leí en tu pregunta: 7 años.",
        "Lo que preguntaste. 7 a 7 años 11 meses: 5 hombres y 6 mujeres.",
    )
    ask(
        "Población de 12 a 13 años en salud mental",
        f"{row}/{METAS_YEAR}-06/marcar/12-a-13-anos",
        "12 a 13 años.",
        "no tiene en esta fila la edad «12 a 13 años»",
        "0 a 4 años, 5 a 9 años",
    )
    page.screenshot(path=str(SHOTS / f"{where}-rem-pregunta-sin-edad.png"))
    years = ",".join(map(str, range(2019, METAS_YEAR + 1)))
    ask(
        f"Población en control en salud mental entre 2019 y {METAS_YEAR}",
        f"{row}/comparar/{years}/06/{METAS_YEAR}",
        f"2019 a {METAS_YEAR}.",
    )
    heads = page.get_by_role("table", name="Total por año").locator("thead th")
    try:
        expect(heads).to_have_count(METAS_YEAR - 2019 + 3, timeout=30_000)
    except AssertionError as error:
        failures.append(f"{where}: the years asked: {str(error).splitlines()[0]}")
    ask(
        "salud mental 2018",
        f"{row}/{METAS_YEAR}-06",
        "El centro no tiene cifras de la Serie P en 2018.",
    )
    page.set_viewport_size(size)
    return failures


def rem_asked_since(page, where):
    """A06 A.1's «TOTAL» is 101 to 110 in January to October of the year before METAS_YEAR."""
    failures = []
    anio = METAS_YEAR - 1
    open_address(page, "#/rem")
    page.reload()
    rem_asker(page, where, failures)(
        f"¿Cuántos controles de salud mental hicimos en {anio}?",
        f"#/rem/A/A06/A\\.1/fila/\\d+/{anio}-10/{METAS_YEAR}/desde-enero",
        f"Leí en tu pregunta: {anio}.",
    )
    try:
        expect(page.locator(".estadistica-fila__total").first).to_contain_text(
            "1.055", timeout=30_000
        )
        expect(
            page.get_by_role("button", name="Desde enero", exact=True)
        ).to_have_attribute("aria-pressed", "true")
    except AssertionError as error:
        failures.append(
            f"{where}: a year from January: {' '.join(str(error).split())[:300]}"
        )
    page.screenshot(path=str(SHOTS / f"{where}-rem-pregunta-desde-enero.png"))
    return failures


def rem_since_walk(page, where):
    failures = []
    size = page.viewport_size
    page.set_viewport_size({"width": 1280, "height": 720})
    region = page.locator(".estadistica-consult__scroll")
    foot = page.locator(".estadistica-consult__fuente")
    choice = page.get_by_role("group", name="Meses", exact=True)
    since = choice.get_by_role("button", name="Desde enero", exact=True)
    here = "#/rem/A/A06/A.1"

    def shows(what, texts, period, address, how):
        """Some cells, the dates the foot says, and the address."""
        try:
            expect(region).to_have_attribute("aria-busy", "false", timeout=30_000)
            expect(what).to_have_text(texts, timeout=30_000)
            expect(foot).to_contain_text(period, timeout=30_000)
        except AssertionError as error:
            failures.append(f"{where}: {how}: {' '.join(str(error).split())[:300]}")
        at = page.evaluate("() => location.hash")
        if at != address:
            failures.append(f"{where}: {how}, the address is {at}, not {address}")

    def title_of(cell, text, how):
        title = cell.get_attribute("title", timeout=30_000)
        if title != text:
            failures.append(f"{where}: {how}, the title is {title}, not {text}")

    total = region.get_by_role("row", name=re.compile("^Total", re.IGNORECASE))
    figures = total.first.locator(FIGURES)
    # As the list does not know of a year loaded since, the page starts again.
    open_address(page, f"{here}/{METAS_YEAR - 1}-10")
    page.reload()
    october = ["110", "110", "–"]
    shows(
        figures,
        october,
        f"Octubre de {METAS_YEAR - 1}.",
        f"{here}/{METAS_YEAR - 1}-10",
        "A06 A.1 in October",
    )
    since.click()
    at_october = f"{METAS_YEAR - 1}-10/desde-enero"
    added = ["1.055", "1.055", "–"]
    period = f"Enero a octubre de {METAS_YEAR - 1}."
    shows(figures, added, period, f"{here}/{at_october}", "A06 A.1 since January")
    page.screenshot(path=str(SHOTS / f"{where}-rem-desde-enero.png"))

    # The row's page keeps the choice, and its dates are the months.
    total.first.get_by_role("button").click()
    numbers = page.locator(".estadistica-fila__total strong")
    address = f"{here}/fila/22/{at_october}"
    shows(
        numbers,
        ["1.055", "1.055", "Sin informar"],
        period,
        address,
        "the page of its «TOTAL»",
    )
    page.screenshot(path=str(SHOTS / f"{where}-rem-desde-enero-fila.png"))

    # Both by years, to April: 2024 has no March.
    april = (
        f"comparar/{METAS_YEAR - 2},{METAS_YEAR - 1}/04/{METAS_YEAR - 1}/desde-enero"
    )
    march = f"Meses sin cifra, que no suman nada: marzo de {METAS_YEAR - 2}."
    change_hash(page, f"{here}/fila/22/{april}")
    row = page.get_by_role("table", name="Total por año").get_by_role(
        "row", name=re.compile("^Ambos sexos", re.IGNORECASE)
    )
    shows(
        row.locator("td"),
        ["70", "410", "+340"],
        "Enero a abril de cada año.",
        f"{here}/fila/22/{april}",
        "the page by years",
    )
    title_of(row.locator("td").first, march, "a sum with no March")
    page.locator(".estadistica-consult__volver").click()
    shows(
        figures,
        ["70", "410", "+340"],
        "Enero a abril de cada año.",
        f"{here}/{april}",
        "A06 A.1 by years",
    )
    title_of(figures.first, march, "a sum of the sección with no March")
    expect(region).to_contain_text(march)
    page.set_viewport_size({"width": 390, "height": 844})
    failures += letters(page, f"{where} A06 A.1 since January at 390 px")
    page.screenshot(path=str(SHOTS / f"{where}-rem-desde-enero-telefono.png"))
    page.set_viewport_size({"width": 1280, "height": 720})

    # «Reclamos Pendientes» is what there is at the end of each month.
    change_hash(page, f"#/rem/A/A19b/A/{at_october}")
    choose(page, "Columnas", "Todas las columnas")
    claims = region.locator("tr", has=page.locator('[data-fila="19201036"]'))
    shows(
        claims.locator(FIGURES).nth(0),
        "20",
        period,
        f"#/rem/A/A19b/A/{at_october}",
        "A19b A since January",
    )
    pending = claims.locator(FIGURES).nth(6)
    expect(pending).to_have_text("– no se suma", timeout=30_000)
    title_of(
        pending,
        "Sus meses no se suman: es lo que hay en una fecha, no lo que se hizo en el mes.",
        "a column not added",
    )

    # A07 G counts people, and Serie P is of one day: the address keeps the choice, and the page has the month alone.
    for address, period in (
        (f"#/rem/A/A07/G/{at_october}", f"octubre de {METAS_YEAR - 1}."),
        (
            f"#/rem/P/P6/A.1/{METAS_YEAR}-06/desde-enero",
            f"30 de junio de {METAS_YEAR}.",
        ),
    ):
        change_hash(page, address)
        expect(foot).to_contain_text(re.compile(period, re.IGNORECASE), timeout=30_000)
        if choice.count() or "enero a" in foot.inner_text().lower():
            failures.append(f"{where}: {address} offers to add its months")
    page.set_viewport_size(size)
    return failures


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
    # Meta III's numerador as the REM gives it, in the year the metas are counted over, ours and the other centre's.
    psql(
        "INSERT INTO oc_estadistica_rem (serie, anio, mes, estab, codigo, col04) VALUES "
        f"('A', {METAS_YEAR}, 2, {LOCAL}, '09220100', 3), ('A', {METAS_YEAR}, 2, {OTHER}, '09220100', 40)"
    )
    try:
        return configuracion_walk(page, where)
    finally:
        page.unroute("**/apps/estadistica/admin/goals")
        if "/apps/estadistica/admin/goals" in ASKED_REFUSALS:
            ASKED_REFUSALS.remove("/apps/estadistica/admin/goals")
        psql(f"DELETE FROM oc_estadistica_commitment WHERE estab = {LOCAL}")
        psql(
            f"DELETE FROM oc_estadistica_rem WHERE estab IN ({LOCAL}, {OTHER}) AND codigo = '09220100'"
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
    locked = meta.locator("td", has_text="del REM").all_inner_texts()
    if [" ".join(cell.split()) for cell in locked] != ["3 del REM"]:
        failures.append(
            f"{where}: Meta III's figure of the REM is not our 3, locked: {locked}"
        )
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


# The group the walk of «Planillas y permisos» chooses.
REM_GROUP = "equipo-navegador"


def permisos_page(page, where, token):
    """«Planillas y permisos» (#207): without a team folder «REM», the folder is chosen with the picker; with one, a
    group ticked is read back from the folder after a reload, the three that always fill are on and the folder is
    linked. A refused or aborted save, a missing picker and an aborted read are said. The team folder and the group
    are removed after."""
    ASKED_REFUSALS.append("/apps/estadistica/admin/planillas")
    in_files("MKCOL", "planillas-navegador", token)
    made = []
    occ("group:add", REM_GROUP)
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
        occ("group:delete", REM_GROUP)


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
    always = [
        section.get_by_role("checkbox", name=name, exact=True)
        for name in (
            "Jefaturas",
            "Encargado/a de Estadística (REM)",
            "Administradores",
        )
    ]
    team = section.get_by_role("checkbox", name=REM_GROUP, exact=True)
    try:
        team.wait_for(state="attached", timeout=30_000)
    except PlaywrightTimeout:
        return failures + [f"{where}: «Planillas y permisos» lists no group"]
    failures += says(
        section,
        where,
        "También se lee la carpeta «/planillas-navegador»",
        "the folder chosen before, beside the team folder",
        exact=False,
    )
    if (
        not all(box.is_checked() and box.is_disabled() for box in always)
        or team.is_checked()
    ):
        failures.append(f"{where}: the groups do not start with the three always on")
    if section.get_by_role("checkbox", name="admin", exact=True).count() != 0:
        failures.append(f"{where}: the administrators are listed twice")
    section.get_by_text(REM_GROUP, exact=True).click()
    failures += says(section, where, "Guardado. Rige desde ahora.", "a group ticked")
    page.reload()
    failures += says(section, where, "REM", "the team folder, linked")
    if not team.is_checked():
        failures.append(f"{where}: the group ticked is not read back from the folder")
    if section.get_by_role("link", name="REM").count() != 1:
        failures.append(f"{where}: a member of the folder gets no link to it")
    section.screenshot(path=str(SHOTS / f"{where}-permisos.png"))

    failures += series_walk(page, where, section)

    pattern = "**/apps/estadistica/admin/planillas**"
    refusal = f"No existe el grupo «{REM_GROUP}»: recarga la página y elige de nuevo."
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
        section.get_by_text(REM_GROUP, exact=True).click()
        failures += says(section, where, said, what)
        if not team.is_checked():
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


def printed(page, root=".estadistica-report"):
    """A page under the browser's print: what still shows around its `root`, how far the root reaches down the paper, and
    what overflows it sideways."""
    shown = [
        selector
        for selector in (
            "#header",
            ".app-navigation",
            "button.app-navigation-toggle",
            "aside.app-sidebar",
            ".estadistica-heading",
            ".estadistica-report__actions",
            ".estadistica-buscar",
            ".estadistica-consult__list",
            ".estadistica-consult__acciones",
            ".estadistica-consult__controls",
        )
        if page.locator(selector).first.is_visible()
    ]
    bottom, over = page.locator(root).evaluate(
        "(root) => [root.getBoundingClientRect().bottom,"
        " [...root.querySelectorAll('*')].filter((n) => n.getBoundingClientRect().right > window.innerWidth + 1).length]"
    )
    return shown, bottom, over


# The longest the register of 2025 holds, for the report to fit its page with any.
LONGEST_NAME = (
    "Actividades gestionadas por la Dirección del Servicio para apoyo de la Red "
    "(S.S Del Libertador Bernardo O'Higgins)"
)


@contextmanager
def in_the_register(name):
    """The establishment has `name` in the DEIS register inside the block (#271); outside it, the register lacks it."""
    quoted = name.replace("'", "''")
    psql(
        f"INSERT INTO oc_estadistica_establishment (estab, nombre) VALUES ({LOCAL}, '{quoted}');"
    )
    try:
        yield
    finally:
        psql(f"DELETE FROM oc_estadistica_establishment WHERE estab = {LOCAL};")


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
    with in_the_register(LONGEST_NAME):
        open_address(page, "#/informe")
        page.locator(".estadistica-report tbody tr").first.wait_for(timeout=30_000)
    said = " ".join(report.inner_text().split())
    for text in (
        f"{LONGEST_NAME}. Diciembre de 2027.",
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


# The same page on its side, inside the 8 mm margins of App.vue's estadistica-wide.
WIDE_PAPER = {"width": 995, "height": 755}

# The smallest letter this check accepts on the paper of «Consultar el REM», in points. SeccionTable.vue sets no minimum.
SMALLEST_LETTER = 5.25

# What rem_print adds while it runs: in DEIS's form of 2026, three months with three figures in every cell of A08 A.2, the
# sección of Serie A with most columns, 49, and of the row of A11 H whose months are not added, in its 37.
SERIE_A_WIDEST = {
    METAS_YEAR: (
        "DICCIONARIO CODIGOS SA_26_V1.2.xlsm",
        [
            (mes, codigo, [str(100 + column) for column in range(columns)])
            for codigo, columns in (
                ("08200001", 49),
                ("08200002", 49),
                ("08180208", 49),
                ("09600404", 49),
                ("09600405", 49),
                ("08241040", 49),
                ("11057141", 37),
            )
            for mes in (1, 2, 3)
        ],
    )
}


def pages_of(pdf):
    """Each page of a PDF Chromium made: its size as Chromium writes it, its text with no spaces, in the order it was drawn,
    and its smallest letter in points. Only what Chromium writes is read: glyphs drawn by a font with its ToUnicode."""
    objects = {
        int(found[1]): found[2]
        for found in re.finditer(rb"(?:^|\n)(\d+) 0 obj\n(.*?)\nendobj", pdf, re.DOTALL)
    }
    fonts = {}

    def stream(number):
        packed = objects[number].split(b"stream\n", 1)[1]
        return zlib.decompressobj().decompress(packed)

    def drawn(number):
        """What an object draws, with the other ones it draws in their places."""
        return re.sub(
            rb"/X(\d+) Do", lambda found: drawn(int(found[1])), stream(number)
        )

    def letters_in(font):
        if font not in fonts:
            codes = stream(int(re.search(rb"/ToUnicode (\d+)", objects[font])[1]))
            fonts[font] = known = {}
            for first, last, text in re.findall(
                rb"<(\w{4})> (?:<(\w{4})> )?<(\w+)>",
                codes.split(b"endcodespacerange")[1],
            ):
                start = bytes.fromhex(text.decode()).decode("utf-16-be")
                for step in range(int(last or first, 16) - int(first, 16) + 1):
                    known[int(first, 16) + step] = start[:-1] + chr(
                        ord(start[-1]) + step
                    )
        return fonts[font]

    number = rb"(-?[\d.]+)"
    operator = re.compile(
        rb"(?m)^(q|Q)$|^%b cm$|/F(\d+) %b Tf$|<(\w+)> Tj$"
        % (b" ".join([number] * 6), number)
    )
    pages = []
    for page in objects.values():
        if not re.search(rb"/Type\s*/Page\b", page):
            continue
        scale, outer, size, text, smallest = 1, [], 0, "", math.inf
        for found in operator.finditer(
            drawn(int(re.search(rb"/Contents (\d+)", page)[1]))
        ):
            if found[1] == b"q":
                outer.append(scale)
            elif found[1] == b"Q":
                scale = outer.pop()
            elif found[2]:
                a, b, c, d = map(float, found.group(2, 3, 4, 5))
                scale *= math.sqrt(abs(a * d - b * c))
            elif found[8]:
                known, size = letters_in(int(found[8])), float(found[9])
            else:
                glyphs = [found[10][at : at + 4] for at in range(0, len(found[10]), 4)]
                text += "".join(known[int(glyph, 16)] for glyph in glyphs)
                smallest = min(smallest, size * scale)
        box = re.search(rb"/MediaBox \[([^\]]+)\]", page)[1].decode()
        text = "".join(unicodedata.normalize("NFKC", text).split())
        pages.append((box, text, smallest))
    return pages


def on_paper(page, where, name, words, rows=0):
    """What «Consultar el REM» has open, by the browser's print: `words` under its title; no control and no menu; black on
    a light ground; nothing past the paper's width; and, in Chromium's PDF, every row whole on one page, in the order of
    the screen, with its table's headings over it. At least `rows` rows."""
    failures = []
    size = page.viewport_size
    region = page.locator(".estadistica-consult__scroll")
    # What is under a table's name alone is read by its rows; the bars of the ages are drawn apart from their names.
    tables = region.locator(
        ".estadistica-seccion, .estadistica-celdas table"
    ).evaluate_all(
        """(tables) => tables.map((table) => {
        const text = (node, left) => {
            const copy = node.cloneNode(true)
            copy.querySelectorAll(left).forEach((n) => n.remove())
            return copy.textContent.replace(/\\s/g, '')
        }
        return [text(table.tHead, '.hidden-visually'), [...table.tBodies[0].rows].map((row) => text(row, 'svg'))]
    })"""
    )
    is_wide = (
        page.locator(".estadistica-seccion--wide, .estadistica-fila--wide").count() > 0
    )
    page.set_viewport_size(WIDE_PAPER if is_wide else PAPER)
    page.emulate_media(media="print")
    still, _, over = printed(page, ".estadistica-consult")
    if still or over:
        failures.append(
            f"{where}: printed, {name} still shows {still}, and {over} elements pass its width"
        )
    said = " ".join(page.locator(".estadistica-on-paper").inner_text().split())
    if said != words:
        failures.append(f"{where}: printed, {name} says {said!r}, not {words!r}")
    if sum(len(body) for _, body in tables) < rows:
        failures.append(f"{where}: {name} has {tables}, not {rows} rows")
    page.screenshot(path=str(SHOTS / f"{where}-rem-impreso-{name}.png"), full_page=True)
    if page.context.browser.browser_type.name == "chromium":
        pages = pages_of(
            page.pdf(
                path=str(SHOTS / f"{where}-rem-impreso-{name}.pdf"),
                prefer_css_page_size=True,
            )
        )
        whole = "".join(text for _, text, _ in pages)
        for text in page.locator(
            ".estadistica-manual p, .estadistica-consult__fuente"
        ).all_text_contents():
            if "".join(text.split()) not in whole:
                failures.append(f"{where}: {name} does not print {text[:120]!r}")
        boxes = {box for box, _, _ in pages}
        if boxes != {"0 0 792 612" if is_wide else "0 0 612 792"}:
            failures.append(f"{where}: {name} prints on pages of {boxes}")
        texts = [text for _, text, _ in pages]
        for head, body in tables:
            # From its own headings on: another table may have the same row.
            sheet, at = next(
                ((i, text.index(head)) for i, text in enumerate(texts) if head in text),
                (0, 0),
            )
            for row in body:
                while sheet < len(texts) and row not in texts[sheet][at:]:
                    sheet, at = sheet + 1, 0
                if sheet == len(texts) or head not in texts[sheet]:
                    failures.append(
                        f"{where}: {name} does not print {row!r} whole, in its order and under {head[:80]!r}"
                    )
                    break
                at = texts[sheet].index(row, at) + len(row)
        smallest = min(size for _, _, size in pages)
        if smallest < SMALLEST_LETTER - 0.01:
            failures.append(f"{where}: {name} has letters of {smallest:.2f} pt")
        print(
            f"note  {where}: {name} prints on {len(pages)} pages, its smallest letter of {smallest:.2f} pt"
        )
    page.emulate_media(media="null")
    page.set_viewport_size(size)
    return failures


XLSX = "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"


def sheet_rows(path):
    """The rows of a workbook the app made: a number as a float, a text as it is, None for a blank; each up to its last cell."""
    with zipfile.ZipFile(path) as book:
        sheet = ElementTree.fromstring(book.read("xl/worksheets/sheet1.xml"))
    main = "{http://schemas.openxmlformats.org/spreadsheetml/2006/main}"
    rows = []
    for row in sheet.iter(f"{main}row"):
        cells = []
        for cell in row:
            column = 0
            for letter in cell.get("r").rstrip("0123456789"):
                column = column * 26 + ord(letter) - 64
            cells += [None] * (column - 1 - len(cells))
            number = cell.find(f"{main}v")
            cells.append(
                "".join(cell.itertext()) if number is None else float(number.text)
            )
        rows.append(cells)
    return rows


def rem_excel(page, where):
    """«Excel» of «Consultar el REM» (#300) over SERIE_P_YEARS and SERIE_A_MONTHS: P6 A.1 by its first columns, by all of
    them, with the rows with figures alone and by years; A06 A.1 since January; and the page of P6 A.1's main row at a date
    and by years. Each file has the rows of the screen in its order, and stays among the screenshots. And one that fails."""
    load_serie_p(SERIE_P_YEARS)
    try:
        with serie_a(SERIE_A_MONTHS, METAS_YEAR):
            return rem_excel_walk(page, where)
    finally:
        forget_serie_p(SERIE_P_YEARS)
        load_serie_p({METAS_YEAR: SERIE_P[METAS_YEAR]})


def rem_excel_walk(page, where):
    failures = []
    size = page.viewport_size
    page.set_viewport_size({"width": 1280, "height": 800})
    button = page.get_by_role("button", name="Excel", exact=True)
    main = "#/rem/P/P6/A.1/fila/P6221000"
    june = f"30 de junio de {METAS_YEAR}"

    def expect_that(is_so, what):
        if not is_so:
            failures.append(f"{where}: {what}")

    def saved(name, kind):
        """The rows of the file a press on «Excel» saves, kept among the screenshots as `kind`."""
        with (
            page.expect_response("**/rem/excel?*") as answer,
            page.expect_download(timeout=30_000) as download,
        ):
            button.click()
        headers = answer.value.headers
        sent = headers.get("content-type"), headers.get("x-content-type-options")
        expect_that(sent == (XLSX, "nosniff"), f"{name} comes as {sent}")
        called = download.value.suggested_filename
        expect_that(called == name, f"the file is {called}, not {name}")
        path = SHOTS / f"{where}-rem-excel-{kind}.xlsx"
        download.value.save_as(path)
        return sheet_rows(path)

    def table_of(rows, corner):
        """The rows from the one that starts with `corner` to the next blank one."""
        start = next(n for n, row in enumerate(rows) if row[:1] == [corner])
        end = next((n for n in range(start, len(rows)) if not rows[n]), len(rows))
        return rows[start:end]

    def as_shown(value):
        """A cell of the file as the page writes it, but for the sign of a change."""
        if isinstance(value, float):
            text = f"{abs(value):,.1f}".translate(str.maketrans(",.", ".,"))
            return text.removesuffix(",0")
        return value or ""

    def same_rows(name, kind):
        """The rows of the file are the ones of the table on screen, one by one."""
        shown = page.locator(".estadistica-seccion tbody").evaluate(
            "(body, figures) => [...body.rows].map((row) => [row.cells[0], ...row.querySelectorAll(figures)].map((cell) => cell.innerText))",
            FIGURES,
        )
        # A cell with no figure is «–» on screen, and blank in a closed row; in the file it is blank, and a row ends before those.
        shown = [[" ".join(cell.split()).casefold() for cell in row] for row in shown]
        shown = [[row[0], *(cell.lstrip("+−–") for cell in row[1:])] for row in shown]
        for row in shown:
            while row[-1] == "":
                row.pop()
        rows = saved(name, kind)
        filled = [
            [row[0].casefold(), *map(as_shown, row[1:])]
            for row in table_of(rows, "Fila")[1:]
            if row[0] is not None
        ]
        if filled != shown:
            at = next(
                (
                    n
                    for n, (a, b) in enumerate(zip(filled, shown, strict=False))
                    if a != b
                ),
                min(len(filled), len(shown)),
            )
            failures.append(
                f"{where}: {name} has {len(filled)} rows and the screen {len(shown)}; row {at} is {filled[at : at + 1]}, not {shown[at : at + 1]}"
            )
        return rows

    def opens(address, selector=".estadistica-seccion tbody tr"):
        open_address(page, address)
        page.locator(selector).first.wait_for(timeout=30_000)

    name = f"REM-P6-A.1-{METAS_YEAR}-06.xlsx"
    opens(f"#/rem/P/P6/A.1/{METAS_YEAR}-06")
    rows = same_rows(name, "p6")
    figures = ["Número de personas en control en el programa", 1004.0, 301.0, 703.0]
    expect_that(figures in rows, "P6 A.1's main row has not its figures as numbers")
    expect_that([june] in rows, f"P6 A.1's file does not say {june}")
    page.screenshot(path=str(SHOTS / f"{where}-rem-excel.png"))
    choose(page, "Columnas", "Todas las columnas (48)")
    rows = same_rows(name, "p6-todas")
    expect_that(len(table_of(rows, "Fila")[0]) == 49, "the file has not the 48 columns")
    page.get_by_text("Solo filas con datos", exact=True).click()
    same_rows(name, "p6-con-datos")

    years = f"{METAS_YEAR - 2},{METAS_YEAR - 1},{METAS_YEAR}"
    opens(f"#/rem/P/P6/A.1/comparar/{years}/06/{METAS_YEAR}")
    dashed = years.replace(",", "-")
    same_rows(f"REM-P6-A.1-{dashed}-mes-06.xlsx", "p6-anios")
    opens(f"#/rem/A/A06/A.1/{METAS_YEAR - 1}-10/desde-enero")
    rows = same_rows(
        f"REM-A06-A.1-{METAS_YEAR - 1}-10-desde-enero.xlsx", "a06-desde-enero"
    )
    expect_that(
        any(row[:3] == ["TOTAL", 1055.0, 1055.0] for row in rows),
        "A06 A.1 since January does not add up to 1055",
    )

    opens(f"{main}/{METAS_YEAR}-06", ".estadistica-edades")
    rows = saved(f"REM-P6-A.1-fila-13-{METAS_YEAR}-06.xlsx", "fila")
    both = ["TOTAL", "Ambos sexos", None]
    expect_that(
        table_of(rows, "Columna")[1] == [*both, 1004.0, 1440.0],
        f"the row's file has {table_of(rows, 'Columna')[1]}",
    )
    expect_that(
        [f"30 de junio de {METAS_YEAR - 1}", 1440.0]
        in [row[:2] for row in table_of(rows, "En cada corte")],
        "the row's file has not its dates",
    )
    opens(f"{main}/comparar/{years}/06/{METAS_YEAR}", ".estadistica-edades")
    rows = saved(f"REM-P6-A.1-fila-13-{dashed}-mes-06.xlsx", "fila-anios")
    expect_that(
        table_of(rows, "Columna")[1] == [*both, 1777.0, 1440.0, 1004.0, -773.0],
        f"the row's file by years has {table_of(rows, 'Columna')[1]}",
    )

    ASKED_REFUSALS.append("/apps/estadistica/api/v1/rem/excel")
    page.route("**/rem/excel?*", lambda route: route.abort())
    button.click()
    failures += says(
        page,
        where,
        "No se pudo crear el archivo de Excel. Revisa la conexión e inténtalo de nuevo.",
        "an «Excel» that fails",
    )
    expect(button).to_be_enabled()
    page.unroute("**/rem/excel?*")
    for width in (1280, 390):
        for theme in ("light", "dark"):
            page.set_viewport_size({"width": width, "height": 800})
            page.emulate_media(color_scheme=theme)
            failures += letters(page, f"{where} «Excel» at {width} px, {theme}")
            box = button.bounding_box()
            expect_that(
                box["x"] >= 0 and box["x"] + box["width"] <= width,
                f"at {width} px «Excel» is cut: {box}",
            )
            page.screenshot(path=str(SHOTS / f"{where}-rem-excel-{width}-{theme}.png"))
    page.emulate_media(color_scheme="light")
    page.set_viewport_size(size)
    return failures


def rem_print(page, where):
    """«Imprimir» of «Consultar el REM» (#301) over SERIE_P_YEARS and SERIE_A_WIDEST: P6 A.1 by its first columns, by
    all of them with the manual open, with the rows with figures alone and by years; A08 A.2, the widest of Serie A, and A11
    H, with a row that says «no se suma» in its 37 columns, since January; the page of P6 A.1's main row at a date and by
    years; by every year on offer, a column of P6 A.1 and two pages of its rows with a line of years that say «no
    comparable»; and, with the June of 2018 beside them, the page by ten years of a row of P4 A that only the form of 2026
    has. Each button opens the browser's print."""
    load_serie_p(SERIE_P_YEARS)
    try:
        with serie_a(SERIE_A_WIDEST):
            return rem_print_walk(page, where)
    finally:
        forget_serie_p(SERIE_P_YEARS)
        load_serie_p({METAS_YEAR: SERIE_P[METAS_YEAR]})


def rem_print_walk(page, where):
    failures = []
    size = page.viewport_size
    page.set_viewport_size({"width": 1280, "height": 800})
    seccion, main = "#/rem/P/P6/A.1", "#/rem/P/P6/A.1/fila/P6221000"
    junes = ", ".join(map(str, range(2019, METAS_YEAR)))
    years = f"comparar/{junes.replace(' ', '')},{METAS_YEAR}/06/{METAS_YEAR}"
    june = f"30 de junio de {METAS_YEAR}."
    centre = f"Establecimiento {LOCAL}."
    every = "Todas las columnas ({})"

    def opens(
        address,
        name,
        selector,
        words,
        rows=0,
        columns=None,
        manual=False,
        cells=None,
    ):
        """The address on paper, after a press on «Imprimir». With `cells`, a row, a text and a number, at least so many of
        the row's cells print that text."""
        open_address(page, address)
        page.locator(selector).first.wait_for(timeout=30_000)
        if columns:
            choose(page, "Columnas", columns)
        if manual:
            page.get_by_role("button", name="Qué dice el manual", exact=True).click()
            page.locator(".estadistica-manual__fuente").wait_for(timeout=30_000)
        if cells:
            row, text, least = cells
            page.emulate_media(media="print")
            said = [
                " ".join(cell.split()) for cell in row.locator("td").all_inner_texts()
            ]
            page.emulate_media(media="null")
            if said.count(text) < least:
                failures.append(
                    f"{where}: printed, {name} has a row of {said}, not {least} cells with {text!r}"
                )
        page.evaluate("() => { window.print = () => { window.asked = true } }")
        page.get_by_role("button", name="Imprimir", exact=True).click()
        if not page.evaluate("() => window.asked === true"):
            failures.append(f"{where}: «Imprimir» does not print {name}")
        failures.extend(on_paper(page, where, name, f"{centre} {words}", rows))

    def row_of(codigo):
        return page.locator("tr", has=page.locator(f'[data-fila="{codigo}"]'))

    table = ".estadistica-seccion tbody tr"
    opens(seccion, "p6", table, f"{june} Columnas: Total.", 46)
    page.get_by_text("Solo filas con datos", exact=True).click()
    failures += on_paper(
        page,
        where,
        "p6-con-datos",
        f"{centre} {june} Columnas: Total. Solo filas con datos.",
        1,
    )
    opens(
        seccion,
        "p6-todas",
        table,
        f"{june} {every.format(48)}.",
        46,
        every.format(48),
        manual=True,
    )
    opens(
        f"#/rem/A/A08/A.2/{METAS_YEAR}-03/desde-enero",
        "a08-todas",
        table,
        f"Enero a marzo de {METAS_YEAR}. {every.format(49)}.",
        7,
        every.format(49),
    )
    opens(
        f"#/rem/A/A11/H/{METAS_YEAR}-03/desde-enero",
        "a11-todas",
        table,
        f"Enero a marzo de {METAS_YEAR}. {every.format(37)}.",
        3,
        every.format(37),
        cells=(row_of("11057141"), "– no se suma", 37),
    )
    by_years = f"30 de junio de {junes} y {METAS_YEAR}."
    opens(
        f"{seccion}/{years}",
        "p6-anios",
        table,
        f"{by_years} Columna: Total, Ambos sexos.",
        46,
    )
    opens(f"{main}/{METAS_YEAR}-06", "fila", ".estadistica-edades", june, 10)
    opens(f"{main}/{years}", "fila-anios", ".estadistica-edades", by_years, 40)
    # The newest year's form is the one compared: a column or a row it has and the older ones do not says «no comparable».
    every_year = f"comparar/2017,{junes.replace(' ', '')},{METAS_YEAR}/06"
    by_years = f"30 de junio de 2017, {junes} y {METAS_YEAR}."
    opens(
        f"{seccion}/{every_year}/{METAS_YEAR}/47",
        "p6-no-comparable",
        table,
        f"{by_years} Columna: SENAME/ Servicio Nacional de Reinserción social Juvenil.",
        46,
        cells=(row_of("P6221000"), "no comparable", 8),
    )
    opens(
        f"{main}/{every_year}/2017",
        "fila-no-comparable",
        ".estadistica-edades",
        by_years,
        40,
        cells=(
            page.get_by_role("table", name="En esta misma fila").get_by_role(
                "row", name="SENAME"
            ),
            "no comparable",
            8,
        ),
    )
    both_sexes = page.get_by_role("table", name="Total por año").get_by_role(
        "row", name="Ambos sexos"
    )
    opens(
        f"{seccion}/fila/P6241200/{every_year}/{METAS_YEAR}",
        "total-no-comparable",
        ".estadistica-edades",
        by_years,
        40,
        cells=(both_sexes, "no comparable", 7),
    )
    # The one year SERIE_P_YEARS leaves out, for this step alone: with it, ten.
    june_2018 = {
        2018: ("DICCIONARIO CODIGOS SP_18_V1.0.xlsm", [(6, "P6221000", ["1000"])])
    }
    load_serie_p(june_2018)
    try:
        opens(
            f"#/rem/P/P4/A/fila/P4401030/{every_year.replace('2017,', '2017,2018,')}/{METAS_YEAR}",
            "fila-diez-anios",
            ".estadistica-edades",
            by_years.replace("2017, ", "2017, 2018, "),
            35,
            cells=(both_sexes, "no comparable", 9),
        )
    finally:
        forget_serie_p(june_2018)
    page.set_viewport_size(size)
    return failures


# The colours of the letters on screen, the lowest contrast of black over what is behind them, and that of a bar over white.
PAPER_COLOURS = (
    "(root) => {"
    + LUMINANCE
    + """
    const all = [...root.querySelectorAll('*')].filter((n) => n.getClientRects().length)
    const colour = (n, name) => getComputedStyle(n)[name]
    const bars = '.estadistica-edades__barra, .estadistica-edades__muestra, .estadistica-fechas__barra'
    const grounds = all.filter((n) => !n.matches(bars)).map((n) => colour(n, 'backgroundColor')).filter((one) => one !== 'rgba(0, 0, 0, 0)')
    return [
        [...new Set(all.filter((n) => [...n.childNodes].some((c) => c.nodeType === 3 && c.textContent.trim())).map((n) => colour(n, 'color')))],
        Math.min(21, ...grounds.map((one) => (luminance(one) + 0.05) / 0.05)),
        Math.min(21, ...[...root.querySelectorAll('.estadistica-edades__barra')].map((n) => 1.05 / (luminance(colour(n, 'backgroundColor')) + 0.05))),
    ]
}"""
)


def rem_print_in_dark(browser, where):
    """Printed from the dark theme (#301), a row's page and a sección by years have black letters over light grounds, and
    bars a white paper shows."""
    load_serie_p(SERIE_P_ROW)
    try:
        with admin_in_dark(browser, where) as (page, errors, _, failures):
            for address, selector in (
                ("fila/P6221000", ".estadistica-edades__barra"),
                (f"comparar/2017,{METAS_YEAR}/06", ".estadistica-seccion__gris"),
            ):
                open_address(page, f"#/rem/P/P6/A.1/{address}")
                page.locator(selector).first.wait_for(timeout=30_000)
                page.emulate_media(media="print")
                letters, grounds, bars = page.locator(".estadistica-consult").evaluate(
                    PAPER_COLOURS
                )
                if letters != ["rgb(0, 0, 0)"] or grounds < 10 or bars < 3:
                    failures.append(
                        f"{where}: printed from the dark theme, {address} has letters of {letters}, with a contrast of {grounds:.1f} over their ground, and bars of {bars:.1f} over the paper"
                    )
                page.emulate_media(media="null")
    finally:
        forget_serie_p(SERIE_P_ROW)
        load_serie_p({METAS_YEAR: SERIE_P[METAS_YEAR]})
    return failures + [f"console error in {where}'s dark paper: {e}" for e in errors]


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
    ),
    "13px": (
        "[class*='__hint']",
        "caption",
        "small",
        ".estadistica-detail__cuenta",
        ".estadistica-month-table__count",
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
            entries = [
                entry.strip()
                for entry in menu.locator(
                    "a, .app-navigation-caption"
                ).all_text_contents()
            ]
            if entries != [name for name, _, _ in VIEWS] + [SETTINGS]:
                failures.append(f"{where}: the menu holds {entries}")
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
    ("#/rem", ["Cargando el REM…"]),
    ("#/planillas", ["Cargando las planillas…"]),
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


def waits_show_the_spinner(browser, where):
    """Every wait of the app shows the shared spinner, named by what it waits for, with no wait's text on screen (#255):
    each view's first read, in the middle of the view, and the admin section's, held; and the admin section's file
    button is a busy button while it works."""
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
                f"('A', {METAS_YEAR}, {mes}, {estab}, '{codigo}', {valor + more})"
                for estab, more in ((LOCAL, 0), (OTHER, 40))
                for codigo, mes, valor in METAS_ROWS
            )
            + ";"
        )
        made["metas"] = True
        made["serie P"] = True
        load_serie_p(SERIE_P)

        # App config values reach the web workers within seconds, not at once:
        # ask until the local series is the one just configured. A worker that
        # still sees no code refuses with 422.
        deadline = time.monotonic() + 30
        while True:
            try:
                local = ocs("GET", "resumen", token)["establecimiento"]
            except urllib.error.HTTPError as error:
                if error.code != 422 or time.monotonic() >= deadline:
                    raise
            else:
                if local == LOCAL or time.monotonic() >= deadline:
                    break
            time.sleep(1)
        if local != LOCAL:
            failures.append(
                f"the web workers never saw deis_code {LOCAL}: the Resumen is of {local!r}"
            )

        occ("user:add", "--password-from-env", READER, env={"OC_PASS": READER_PASSWORD})
        made["reader"] = True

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
        with sync_playwright() as p:
            browser = p.chromium.launch()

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
            failures += rem_page(page, "chromium")
            failures += rem_dates(page, "chromium")
            failures += rem_years(page, "chromium")
            failures += rem_row(page, "chromium")
            failures += rem_row_years(page, "chromium")
            failures += rem_since(page, "chromium")
            failures += rem_search(page, "chromium")
            failures += rem_asked(page, "chromium")
            failures += rem_manual(page, "chromium")
            failures += rem_source(page, "chromium", token)
            failures += rem_source_since(page, "chromium", token)
            failures += planillas_page(page, "chromium")
            failures += report_page(page, "chromium", token)
            failures += report_in_dark(browser, "chromium")
            failures += rem_excel(page, "chromium")
            failures += rem_print(page, "chromium")
            failures += rem_print_in_dark(browser, "chromium")

            failures += walk_the_navigation(page, fetched, "chromium")
            failures += addresses(page, "chromium")

            failures += [f"console error for the administrator: {e}" for e in errors]

            # A second user, who administers nothing, reads the figures and is offered no control.
            reader = browser.new_context(
                viewport={"width": 1400, "height": 900}
            ).new_page()
            reader_errors = console_errors(reader)
            log_in(reader, READER, READER_PASSWORD)
            if (shown := resumen_figures(reader)) != resumen:
                failures.append(
                    f"the second user's Resumen shows {shown}, the API answers {resumen}"
                )
            if navigation_entry(reader, SETTINGS).count() != 0:
                failures.append(f"the second user, no admin, is offered «{SETTINGS}»")
            if navigation_entry(reader, "Configuración").count() != 0:
                failures.append("the second user, no admin, is offered «Configuración»")
            reader.screenshot(path=str(SHOTS / "resumen-lector.png"), full_page=True)
            occ("group:add", DELEGATED)
            made["delegated"] = True
            occ("group:adduser", DELEGATED, READER)
            occ("admin-delegation:add", ADMIN_SETTINGS, DELEGATED)
            reader.reload()
            try:
                navigation_entry(reader, "Configuración").wait_for(timeout=30_000)
            except PlaywrightTimeout:
                failures.append(
                    "a delegate of the section is not offered «Configuración»"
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
            navigation_entry(phone, "Metas Sanitarias").click()
            phone.locator(".estadistica-goals h2").first.wait_for(timeout=30_000)
            failures += admin_fits_a_phone(phone)
            failures += [f"console error on a phone: {e}" for e in phone_errors]
            failures += dark_resumen(browser, "chromium")
            failures += dark_views(browser, "chromium")
            failures += menu_and_sizes(browser, "chromium")
            failures += startup_screen(browser, "chromium")
            failures += waits_show_the_spinner(browser, "chromium")
            failures += resumen_detail(browser, "chromium", "light") + resumen_detail(
                browser, "chromium", "dark"
            )

            browser.close()

            # The shell again in Firefox, whose CSP enforcement and module loading are its own.
            firefox = p.firefox.launch()
            page = firefox.new_page(viewport={"width": 1400, "height": 900})
            firefox_errors = console_errors(page)
            fetched = chunks_fetched(page)
            log_in(page, ADMIN, ADMIN_PASSWORD)
            failures += walk_the_navigation(page, fetched, "firefox")
            failures += rem_page(page, "firefox")
            failures += rem_dates(page, "firefox")
            failures += rem_years(page, "firefox")
            failures += rem_row(page, "firefox")
            failures += rem_row_years(page, "firefox")
            failures += rem_since(page, "firefox")
            failures += rem_search(page, "firefox")
            failures += rem_asked(page, "firefox")
            failures += rem_manual(page, "firefox")
            failures += rem_source(page, "firefox", token)
            failures += rem_source_since(page, "firefox", token)
            failures += planillas_page(page, "firefox")
            failures += formularios_page(page, "firefox", token)
            failures += permisos_page(page, "firefox", token)
            failures += report_page(page, "firefox", token)
            failures += report_in_dark(firefox, "firefox")
            failures += rem_excel(page, "firefox")
            failures += rem_print(page, "firefox")
            failures += rem_print_in_dark(firefox, "firefox")
            failures += addresses(page, "firefox")
            failures += [f"console error in Firefox: {e}" for e in firefox_errors]
            failures += dark_resumen(firefox, "firefox")
            failures += dark_views(firefox, "firefox")
            failures += menu_and_sizes(firefox, "firefox")
            failures += startup_screen(firefox, "firefox")
            failures += waits_show_the_spinner(firefox, "firefox")
            failures += resumen_detail(firefox, "firefox", "light") + resumen_detail(
                firefox, "firefox", "dark"
            )
            firefox.close()
    finally:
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
        if made.get("delegated"):
            occ("admin-delegation:remove", ADMIN_SETTINGS, DELEGATED, check=False)
            occ("group:delete", DELEGATED, check=False)
        if made.get("reader"):
            occ("user:delete", READER, check=False)
        if made.get("metas"):
            psql(
                f"DELETE FROM oc_estadistica_rem WHERE estab IN ({LOCAL}, {OTHER}) AND anio = {METAS_YEAR} AND codigo IN ('A0200002', 'A0200001');"
            )
        if made.get("serie P"):
            forget_serie_p(SERIE_P)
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
        "ok    every view opens from its address and a reload keeps it, Back and Forward step between views, and an address the app does not know opens #/resumen, in Chromium and Firefox"
    )
    print(
        "ok    on a phone every table of Administración → Estadística fits its section or scrolls inside it, and the page does not scroll sideways"
    )
    print(
        "ok    the title sits beside the navigation toggle, which folds the navigation away on a phone; no page logged a CSP violation or console error"
    )
    print(
        "ok    «Consultar el REM» opens P6 A.1 from its list and from its address with the seeded figures under the form's headings, by heading group or whole, the list and the table scrolling on their own, and says what the form does not have, in Chromium and Firefox"
    )
    print(
        "ok    «Consultar el REM» answers a question with a list or with the row clearly better, by the keyboard too, says when there is none and when it could not ask, and keeps the question out of the address, in Chromium and Firefox"
    )
    print(
        "ok    «Qué dice el manual» is asked for when it is opened and shows DEIS's text with its page, by the keyboard, in P6 A.1 and its row's page, with no button where there is none, in Chromium and Firefox"
    )
    print(
        "ok    under a table and a row «Consultar el REM» says the place in the form, the dates and their sources, a total's page names the rows it adds, and «Planilla» opens the month's own file, with no button for one out of reach, for DEIS or for several years, in Chromium and Firefox"
    )
    print(
        "ok    «Imprimir» puts a sección and a row on paper at a date and by years, with their centre, dates, source and choices in words, every row whole under its headings, P6 A.1's 48 columns and A08 A.2's 49 on a page on its side, in letters that can be read, black on white from the dark theme too, in Chromium and Firefox"
    )
    print(
        "ok    «Excel» saves a sección and a row of it at a date, by years and since January, each under its own name with the rows of the screen in its order and its figures as numbers, and says when there is no file, in Chromium and Firefox"
    )
    print(
        "ok    «Consultar el REM» fits 1920, 1440, 1366, 1280 and 768 px with nothing that scrolls sideways, and 390 px with only its tables, their headings and names in view, its controls 44 px high and in the keyboard's order; every year it writes under its dates is whole and apart from the next, the newest always there; it folds the app's menu up to 1400 px for itself alone, in Chromium and Firefox"
    )
    print(
        "ok    its slider passes through every date by mouse, arrows and keyboard, each in its year's own form, one step of the history a drag, the table where it was scrolled and dimmed while a year is on its way, and P1 A's «Total» its figure and the rows it adds in each, in Chromium and Firefox"
    )
    print(
        "ok    a row of it opens its own page with its totals, its ages as a pyramid on one scale for every date, each number readable, its dates as columns that move it, and nothing gliding with less motion asked for, in Chromium and Firefox"
    )
    print(
        "ok    a row's page compares its years: the totals with their change, the ages of each sex as shades whose numbers keep 4.5:1 in light and dark, the rest, and a year that does not compare grey in each, going to its sección and back with the years and the cut, in Chromium and Firefox"
    )
    print(
        "ok    «Formularios del DEIS» takes a pair from Files on an install without internet, refuses a mismatched one with the reason, replaces nothing, says why a request or the picker fails and fits a phone, in Chromium and Firefox"
    )
    print(
        "ok    «Planillas y permisos» picks a folder without a team folder «REM», reads the groups ticked back from it with one, and says a refused or aborted save and read and a missing picker, in Chromium and Firefox"
    )
    print(
        "ok    the app page and the admin section start on the shared startup screen, whose failure line shows after 20 s only with the scripts blocked; every wait shows the shared spinner named by what it waits for, with no wait's text on screen and in the middle of a view that only waits, and «Cargar una versión a mano» and «Elegir un archivo en Archivos…» are disabled under their label with the small spinner while they work, in Chromium and Firefox"
    )
    print("\nAll good.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
