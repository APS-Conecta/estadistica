# SPDX-FileCopyrightText: 2026 APS Conecta
# SPDX-License-Identifier: AGPL-3.0-or-later
"""Writes seeds/manual-rem.json: what DEIS's manuals say of each sección of the REM (docs/adr/0016).

    python3 -I tools/manual-rem.py <folder with the PDFs>

The folder holds the PDFs of DOCUMENTS, downloaded by a person and under any name: each is known by its
checksum, and one with another is never opened. They are read as untrusted files: for their text alone,
by a reader in pure Python, with a ceiling of memory and of time, and with `-I`, so that nothing beside
them is imported. The reader is a developer's tool and no dependency of the app: `pip install pypdf` at
the version of PYPDF.

A text is the sección's «Definiciones operacionales», what DEIS asks to register in it; where the manual
has none, its «Definiciones conceptuales», and else what is under its title. It is whole, in DEIS's words,
but for a table, which is no text: it stops before one, at the end of a sentence, and says where the
manual goes on. The same PDFs give the same bytes. What a person should look at is printed.
"""

import hashlib
import importlib.metadata
import io
import itertools
import json
import math
import re
import resource
import sys
from pathlib import Path

PYPDF = "6.21.2"
MAX_MEMORY = 4 * 1024**3
MAX_SECONDS = 600
SEEDS = Path(__file__).resolve().parent.parent / "seeds"
SITE = "https://repositoriodeis.minsal.cl/ContenidoSitioWeb2020/REM"
# year, the series it is of, its address and its sha256
DOCUMENTS = [
    (
        "2026",
        ["A", "BM", "BS", "D"],
        f"{SITE}/2026/SERIE/Manual Series REM 2026 SERIE A BS BM DV1.2.pdf",
        "284daf7ce8b7071e91331c5fd258df39320b3604ae0d8fb4b7d36d1b9022d899",
    ),
    (
        "2026",
        ["P"],
        f"{SITE}/2026/SERIE/MANUALREMP2026Version1.1.pdf",
        "87a78ec78b07d11cc92571f2d9129d58dbd79fd5009a23f0c2bdd50e519e4f3c",
    ),
    (
        "2027",
        ["A", "BM", "BS", "D"],
        f"{SITE}/2027/SERIE/Manual_REM_2027_SERIE_A_BS_BM_D_1.0.pdf",
        "e539fd924a300f548c4465f1ec5587ccea3e9e0f0d9dada9f58ef3cc97055f98",
    ),
    (
        "2027",
        ["P"],
        f"{SITE}/2027/SERIE/Manual_REM_P_2027_1.0.pdf",
        "36d2ae503dd2ab79acb9a498760b41de260ccdf349f51a912f089365614d5bdd",
    ),
]
# The manual's own slips: the letter it writes over the sección the form calls by another.
SLIPS = {("2026", "B17", "O"): "S"}

# The size of a title, a hoja's or a sección's; a few secciones have theirs in the smaller one. The list of
# secciones each hoja begins with is smaller still, and a mark of a note smaller than any text.
TITLE = 14
SMALL_TITLE = 12
NOTE_MARK = 9.5
# Under this height a page has only its number.
FOOT = 72
# Two lines further apart than this many times their size are of two paragraphs.
GAP = 1.6

# Two pieces of a line this many points apart are of two columns of a table, with a letter no wider than
# this part of its size.
COLUMN = 25
WIDE = 0.62

HEADER = re.compile(r"MANUAL REM 20\d\d", re.IGNORECASE)
HOJA = re.compile(
    r"(?:SECCIONES (?:DEL )?)?REM\s*-?\s*([ABDP]M?[-.\s]*\d*\s*(?:AR|[AB])?)\b",
    re.IGNORECASE,
)
SECCION = re.compile(
    r"Secci[oó]n\b\s*([A-Z]{1,2}(?:\s*(?:[.:]\s*)?\d)*)\s*[:.\-–]*\s+(.*)",
    re.IGNORECASE,
)
OPERATIONAL = re.compile(
    r"Definici[oó]n(es)? (conceptuales y )?operacional(es)?\W*", re.IGNORECASE
)
CONCEPTUAL = re.compile(r"Definici[oó]n(es)? conceptual(es)?\W*", re.IGNORECASE)
# A21 H and I have it without «de», and A33 E of 2027 in two lines: «Reglas de | consistencia».
RULES = re.compile(r"Reglas? (de$|(de )?consistencia\b.*)", re.IGNORECASE)
# A08 O has it with no bold, at the end of a line of its text.
PLAIN_RULES = "Reglas de consistencia"
PARTS = (OPERATIONAL, CONCEPTUAL, RULES)
TABLE = re.compile(r"Tabla\b")
ITEM = re.compile(r"[•▪\-–*]\s|o\s(?=[A-ZÁÉÍÓÚ])|[A-Za-z]?\.?\d{1,2}[.):]\s|[a-z]\)\s")
SENTENCE_END = re.compile(r"[.!?][)”\"»]*$")


def squeezed(text):
    """The text with one space between its words, and without what nobody sees, as a word joiner."""
    return " ".join("".join(c for c in text if c.isprintable() or c.isspace()).split())


def folded(name):
    """A hoja's or a sección's name as both write it: «A.11a» and «A11a», «A.1» and «A1»."""
    return re.sub(r"[\W_]", "", name).upper()


class Line:
    def __init__(self, page, chunks):
        first = next(chunk for chunk in chunks if chunk[0].strip())
        self.page = page
        self.text = squeezed("".join(chunk[0] for chunk in chunks))
        self.y = first[1]
        self.is_row = any(
            b[4] - a[4] - len(a[0].strip()) * a[3] * WIDE > COLUMN
            for a, b in itertools.pairwise(c for c in chunks if c[0].strip())
        )
        self.size = first[3]
        self.starts_bold = "Bold" in first[2]
        self.is_bold = all(
            "Bold" in chunk[2]
            for chunk in chunks
            if chunk[0].strip() and chunk[3] > NOTE_MARK
        )

    def is_part(self, *kinds):
        """Whether it is the heading of one of these parts of a sección."""
        return (self.is_bold or self.text == PLAIN_RULES) and any(
            kind.fullmatch(self.text) for kind in kinds
        )


def split(chunks):
    """A drawn line, in two when a part's heading is written at its end."""
    for n in range(1, len(chunks)):
        if chunks[n][0].strip() and Line(0, chunks[n:]).is_part(*PARTS):
            return [chunks[:n], chunks[n:]]
    return [chunks]


def lines(pdf):
    """The lines of every page, with the number printed on it, and without its header and its number."""
    import pypdf
    from pypdf._text_extraction import _text_extractor as extractor

    # DEIS's pages write every space. The reader adds one wherever it thinks two pieces of a line are apart,
    # inside a word too («perso nas»): with a space as wide as can be, it adds none.
    check = extractor.crlf_space_check
    extractor.crlf_space_check = lambda *args: check(*args[:10], math.inf, *args[11:])
    for page in pypdf.PdfReader(io.BytesIO(pdf)).pages:
        drawn = [[]]

        def visit(text, cm, tm, font, size, drawn=drawn):
            x = tm[4] * cm[0] + tm[5] * cm[2] + cm[4]
            y = tm[4] * cm[1] + tm[5] * cm[3] + cm[5]
            name = str((font or {}).get("/BaseFont", ""))
            first, *rest = text.split("\n")
            drawn[-1].append((first, y, name, abs(size * tm[3] * cm[3]), x))
            for part in rest:
                drawn.append([(part, y, name, abs(size * tm[3] * cm[3]), x)])

        page.extract_text(visitor_text=visit)
        found = [
            Line(0, chunks)
            for whole in drawn
            for chunks in split(whole)
            if any(c[0].strip() for c in chunks)
        ]
        number = next(
            (
                line.text
                for line in found
                if line.y < FOOT and re.fullmatch(r"\d{1,3}", line.text)
            ),
            None,
        )
        for line in found:
            if line.y >= FOOT and not HEADER.match(line.text):
                line.page = int(number or 0)
                yield line


def secciones(pdf):
    """The manual's secciones in its order, each with its hoja, its letter, its title and its lines."""
    hoja = ""
    seccion = None
    for line in lines(pdf):
        # «… (Incluida en la | Sección A y A.1)» is one title in two lines.
        title = seccion["titulo"] if seccion and not seccion["lines"] else ""
        is_open = title.count("(") > title.count(")")
        is_title = line.is_bold and line.size >= TITLE
        named = (
            SECCION.match(line.text)
            if line.is_bold and line.size >= SMALL_TITLE and not is_open
            else None
        )
        if not named and (not is_title or line.is_part(*PARTS)):
            if seccion:
                seccion["lines"].append(line)
        elif named:
            seccion = {
                "hoja": hoja,
                "letra": folded(named[1]),
                "titulo": named[2],
                "lines": [],
            }
            yield seccion
        elif named := HOJA.match(line.text):
            hoja, seccion = folded(named[1]), None
        elif seccion and not seccion["lines"]:
            seccion["titulo"] += " " + line.text
        else:
            seccion = None


def part(found):
    """The lines that say what the sección registers, their heading the first."""
    starts = [n for n, line in enumerate(found) if line.is_part(*PARTS)]
    parts = [found[a:b] for a, b in zip(starts, [*starts[1:], None])]
    for kind in (OPERATIONAL, CONCEPTUAL):
        for lines_of in parts:
            if lines_of[0].is_part(kind) and len(lines_of) > 1:
                return lines_of
    return found[: starts[0]] if starts else found


def paragraphs(found):
    """The same words without the page's broken lines: (text, its page) for each paragraph."""
    joined = []
    last = None
    for line in found:
        is_new = (
            last is None
            or ITEM.match(line.text)
            or last.is_part(OPERATIONAL, CONCEPTUAL)
            or (line.starts_bold and re.search(r"[.:;]$", last.text))
            or (
                re.search(r"[.:;]$", last.text)
                if line.page != last.page
                else last.y - line.y > GAP * line.size
            )
        )
        if is_new:
            joined.append([line.text, line.page])
        else:
            # A hyphen at the end of a line is the word's own: DEIS's pages break none.
            space = "" if re.search(r"\S-$", joined[-1][0]) else " "
            joined[-1][0] += space + line.text
        last = line
    return joined


def text(found):
    """What the page shows of a sección: its paragraphs, their page and, when they stop before a table, where it goes on."""
    found = part(found)
    table = next(
        (n for n, line in enumerate(found) if line.is_row or TABLE.match(line.text)),
        len(found),
    )
    shown = paragraphs(found[:table])
    after = found[table].page if table < len(found) else None
    while after and shown and not SENTENCE_END.search(shown[-1][0]):
        after = shown.pop()[1]
    if not shown:
        return None
    entry = {"pagina": shown[0][1], "texto": [words for words, _ in shown]}
    return entry | ({"sigue": after} if after else {})


def manuals(folder):
    """Each document of DOCUMENTS, from the files of the folder with its checksum."""
    files = {}
    for path in sorted(folder.glob("*.pdf")):
        content = path.read_bytes()
        files[hashlib.sha256(content).hexdigest()] = content
    for year, series, address, checksum in DOCUMENTS:
        if checksum not in files:
            sys.exit(f"No file in {folder} has the checksum of {address}")
        yield (
            year,
            series,
            {"direccion": address, "sha256": checksum},
            files[checksum],
        )


def written(value, depth=0):
    """JSON with one sección a line."""
    if depth == 5 or not isinstance(value, dict):
        return json.dumps(value, ensure_ascii=False)
    inner = "\t" * (depth + 1)
    rows = [
        f"{inner}{json.dumps(key)}: {written(item, depth + 1)}"
        for key, item in value.items()
    ]
    return "{\n" + ",\n".join(rows) + "\n" + "\t" * depth + "}"


def main(folder):
    # What the forms of each year have, and the title of each manual, are already in the list of the months.
    listed = json.loads((SEEDS / "lectura-rem.json").read_text(encoding="utf-8"))
    documents = {}
    forms = {}
    for year, series, source, pdf in manuals(folder):
        found = {}
        for seccion in secciones(pdf):
            slip = (year, seccion["hoja"], seccion["letra"])
            found.setdefault((seccion["hoja"], SLIPS.get(slip, slip[2])), seccion)
        for serie in series:
            title = listed["documentos"][year][serie]["titulo"]
            documents.setdefault(year, {})[serie] = {"titulo": title} | source
            hojas = forms.setdefault(year, {}).setdefault(serie, {})
            missing = []
            for hoja, entries in listed["formularios"][year][serie].items():
                hojas[hoja] = {}
                for name, reading in entries.items():
                    seccion = found.get((folded(hoja), folded(name)))
                    entry = text(seccion["lines"]) if seccion else None
                    if not entry:
                        missing.append(f"{hoja} {name}")
                        continue
                    hojas[hoja][name] = {"titulo": seccion["titulo"]} | entry
                    where = f"{year} {hoja} {name}"
                    if entry["pagina"] != reading["pagina"]:
                        print(
                            f"{where}: page {entry['pagina']}, and {reading['pagina']} in lectura-rem.json"
                        )
                    if "sigue" in entry:
                        print(f"{where}: stops before a table, page {entry['sigue']}")
                    elif not SENTENCE_END.search(entry["texto"][-1]):
                        print(
                            f"{where}: DEIS ends it with no full stop: …{entry['texto'][-1][-40:]}"
                        )
            total = sum(map(len, listed["formularios"][year][serie].values()))
            print(
                f"{year} {serie}: {total - len(missing)} of {total} secciones with a text; without: {', '.join(missing)}"
            )
    target = SEEDS / "manual-rem.json"
    target.write_text(
        written({"documentos": documents, "formularios": forms}) + "\n",
        encoding="utf-8",
    )
    print(f"{target}: {target.stat().st_size} bytes")


if __name__ == "__main__":
    if not sys.flags.isolated or len(sys.argv) != 2:
        sys.exit("Usage: python3 -I tools/manual-rem.py <folder with the PDFs>")
    if importlib.metadata.version("pypdf") != PYPDF:
        sys.exit(f"The reader is pinned: pip install pypdf=={PYPDF}")
    resource.setrlimit(resource.RLIMIT_AS, (MAX_MEMORY, MAX_MEMORY))
    resource.setrlimit(resource.RLIMIT_CPU, (MAX_SECONDS, MAX_SECONDS))
    main(Path(sys.argv[1]))
