# Estadística

The context of reading a center's own REM figures and following its Metas Sanitarias. Everything here
is an aggregate count that DEIS, FONASA or MINSAL publishes, or that the establishment's own planilla
holds; no patient data enters this context. Every figure shown is a publisher's or the
establishment's own as written, and nothing is estimated. The terms are Spanish because staff, the publishers and the
public API say them in Spanish. The code around them is English, and its ADRs cite them as written here.

## What is published

**REM** — the Resúmenes Estadísticos Mensuales every establishment reports to DEIS, and DEIS publishes for the whole
country, one zip per year. This app reads its five series whole and keeps the establishment's rows alone
(docs/adr/0014).
_Avoid_: planilla, when the published figures are meant. The planilla is what a center fills in; this app reads the
establishment's own, and fills nothing in.

**Serie** — **A**, **BM**, **BS** and **D** are monthly. **P** is a corte: its rows carry only months 6 and 12, and
count people in control on that date, not during the month. DEIS's published figures and the planillas of all five are
read. A zip of an earlier year may lack a serie, which then has no figure of DEIS's that year.

**Hoja, sección, prestación, columna** — how a REM figure is addressed: a hoja (`A03`), a sección of it, a prestación
by its código (six to sixteen characters; REM's have at least eight, `02010420`), and a columna (`col01`…`col50`). A
figure is the sum of the chosen
prestaciones × columnas.

**Estructura de una hoja** — the hoja as its year's form draws it: its official title, its secciones with letter and
title, every fila in order with its text by levels, and each column's heading by levels (docs/adr/0015). A **fila
cerrada** is one DEIS shaded and gave no código: it keeps its place and names nothing. A **total del formulario** is a
fila DEIS computes and gives no código: the códigos and columnas its formula adds and subtracts. Those are the only
totals of filas the app shows without a figure published for them, and each says which filas it adds when they are not
all of its table's (docs/adr/0010). One that cannot be resolved is blank, and says so.
_Avoid_: etiqueta, when the structure is meant. A label names one código for the metas, and a year may borrow it; a
structure is never borrowed.

**Diccionario** — DEIS's DICCIONARIO CODIGOS for one year and serie: the yearly zip's and, while that has given none,
the one of the newest versión de formulario held for that year and serie. It labels each (año, código, columna) with its
hoja, sección, fila and column header. A código the year's own dictionary lacks (every código, for a year with no
readable dictionary) borrows the nearest later year's label, else the nearest earlier year's, and says so. A código no
dictionary names shows as «sin descripción», and is counted.

**Versión de formulario** — a serie, a year and DEIS's version (`SA_27_V1.0`): DEIS's blank form and its
diccionario, kept as published once they agree (docs/adr/0012). The newest one held of a serie is the one in use.
The daily look takes it from DEIS; whoever administers Estadística also loads one by hand, in «Configuración» →
«Formularios del DEIS».

**Base de Establecimientos** — DEIS's register of establishments. It gives each code its name, tipo, dependencia,
nivel de atención, servicio de salud, región and comuna.

**Planilla** — the REM form the establishment fills in for one serie and month, as kept in Nextcloud: in the team folder
«REM», or in the folder whoever administers Estadística chose (docs/adr/0013). Who fills them is chosen in
«Planillas y permisos» and written as the team folder's groups, its only record. It is read with
the diccionario of the versión de formulario it says it is. For each serie and month it covers, the newest saved
planilla is the local series, and DEIS's figures for that month are not. Its origen is «planilla del establecimiento».
**Planillas REM** shows every account each serie and month of a year as «Leída», «Rechazada» (with the reason), «En
llenado» (DEIS's blank form, or saved and not read yet), «Falta», «DEIS» (no planilla, and DEIS published the month's
figures) or empty (the month has not begun): the newest saved file of that serie and month says which. A refused file
never takes the month of a planilla whose figures count: it is listed under «Archivos fuera de la tabla», with its
reason. «Crear», on a month with no planilla, is offered to whoever may write in the planilla folder: it copies DEIS's
blank form, unchanged, to «<año>/Serie <serie>/<año>-<mes> Serie <serie>.xlsm» there and opens it; a file already there
opens as it is. Whoever saves a planilla that is refused is notified, with the reason.
The centre marks in «Planillas y permisos» the series it reports, all five until one is unticked. A serie without its
tick reads «Este centro no la informa» in «Planillas REM»: none of its months is pending or counted and it has no
«Crear». Its files are still read and counted in the figures.
Two or more read planillas of one serie and month warn in that month and are all named; the newest counts. A file whose
name starts with a month («2027-01 …») and whose NOMBRE sheet says another is refused.

**Fuente** — one body of figures the app keeps and can say the age of: `rem-a`, `rem-bm`, `rem-bs`, `rem-d`, `rem-p`
and `piv`. Each names its **origen** (the publisher, «datos públicos DEIS» or «FONASA») and its **fecha de corte**, the
date its data was cut. A REM year's is the last month of DEIS's with a written number of the establishment's. A figure of
a month a planilla covers has «planilla del establecimiento» as its origen, with the day it was saved. A Serie A meta's
local series ends at its last month with a written number in that serie, planillas included (`fecha_corte_local` in the
API). The Base de Establecimientos is no fuente: the app reads the establishment's name from it.
_Avoid_: dataset, and the publisher as a synonym: one publisher has five fuentes here.

**Incompleto** — a year and serie that loaded, but whose member failed a completeness or plausibility check. It is
kept and shown with its reason. It never replaces a complete load of the same year and serie.

**Primer año** — the first year of REM history this install keeps (`first_year`), 2017 while none is chosen.
Everything from it to the current year is the **ventana**. The **años de las metas** are those the Resumen, the metas
and Configuración count over: from the chosen first year or, without one, from three years before the current.
«Consultar el REM» reads the whole ventana.

## Asking

**Establecimiento** — the one this install serves, from config. Its figures are the **local** series. Nothing in
the app chooses it or offers another as «ours».

**Nacional, pares** — fields the public API publishes and answers null: the app shows the local series alone and
compares it with no other establishment. «Meta nacional» is the resolución's own figure for a meta.

**Sin informar** — a cell with no written number, or a planilla's total of cells with none. It is never 0: a month, or a
meta, with no written number in any of its cells has no figure.

**Consulta** — one term of a meta's ruta as the database is asked it: a fuente, a periodo, códigos and columns. It
answers the local series, month by month. No route takes one.

**Consultar el REM** — the page where any figure the centre reported is read in its place in the form, counted by a meta
or not: a sección of a hoja, with the local series cell by cell and the totales del formulario over it. A blank
cell is **sin informar** («–»), never 0; a fila cerrada has no figure (docs/adr/0006). A date of another year is read in
that year's own form, in the sección with most of the same códigos (docs/adr/0015). Under each table and fila it says the
place in the form, the dates and the origen of each. «Planilla» opens the planilla whose figures are on screen, when they
are of one alone and the person asking holds it in their own Files. «Excel» saves what is on screen as a workbook of values
alone, in the same order: figures as numbers, sin informar in blank, and in words whatever has no figure for another reason.

**Comparable**, of a fila and a columna in «Consultar el REM» — the same in the form of another year: same código and same
text, same heading, with every year between them the same too (docs/adr/0015). It is not the **comparable** of the
metas' Histórico, which is of a whole year and a ruta's labels. **Evolución** is a row's first column shown over every
date, drawn only where it is comparable. **Comparar años** sets a column of a sección side by side in the years a person
chooses, at one corte or month, by the form of the newest of them; a year where the fila is not comparable is in grey.
The **página de una fila** shows all its columnas at one date and its total at every date: its ages as a pyramid or bars,
with the same date of the year before, and the rest under «En esta misma fila». It compares the years and the cut of its
sección too: its totals, its ages and the rest by year, the ages shaded from light to dark up to the highest. What each
columna is, its heading alone says (docs/adr/0015).

**Pregunta**, in «Consultar el REM» — what a person writes to find a fila, in their own words, or a hoja, a sección or a
código. Fixed rules look for its words in the forms, never an AI: the fila clearly better than the rest opens, with
«Otras filas que calzan»; else there is a list. A fila only an earlier form had is found with its last year. Another name
of what the form says («embarazadas», gestantes) is a **palabra equivalente**, in a data file (docs/adr/0016). One
that names a programme («salud mental») opens its **fila principal**, of another data file. The ages, the sex and the years
it has are said back on the page and mark the fila's own columns: what the form does not cross is not estimated. No pregunta
is stored.

**Desde enero**, in «Consultar el REM» — what the months of the year add up to the date shown, in the four views, instead of
**solo el mes**. Only what is done in the month is added: people, stock and capacity are not, nor what DEIS's manual does
not settle. Which is which is the **lista revisada**, a data file with the manual's page for each sección (docs/adr/0016).
A month with no figure adds nothing and is named. A fila **nueva** is one that a form newer than the lista has for the first
time, or with another text: it is shown month by month.
_Avoid_: acumulado, total anual

**Qué dice el manual**, in «Consultar el REM» — what DEIS's manual of the form's year says of a sección, in its own words,
with the document and its printed page (docs/adr/0016). A sección the manual does not describe has none. A form newer than
the last manual shows that one's, with its year, for a sección with the same letter and title.

## Metas

**Metas Sanitarias** — the yearly goals of Atención Primaria under the Ley 19.813, Metas I–VIII. A **resolución de
metas** in the Diario Oficial fixes each year's set: the indicators, their numeradores and denominadores, the metas
nacionales and the rule each meta comprometida follows (2027: Res. Exenta 732). MINSAL's **Orientaciones Técnicas**
(OOTT) follow; if their Anexo 3 gives a route the seed does not, it arrives as a newer seed.

**Resumen** — the view that opens first: the metas of the newest resolución de metas for the establishment, in the
current year and in each comparable year before it. Its current year is the latest with a figure of the
establishment, from a planilla or from DEIS's años de las metas, and never past the metas' own: next year's metas are
counted over this year's until their own year has some.

**Histórico** — a meta's ruta asked over an earlier year's figures. A year is **comparable** when every código ×
columna of the ruta carries the same label in that year's diccionario, and its periodos lie whole in the años de las
metas, however far back the ventana goes; otherwise it shows «sin datos comparables».

**Ruta** — how a meta's numerador or denominador is counted: a fuente, a periodo, and the códigos × columnas to add
(`sumar`) and to subtract (`restar`). Every term is a consulta.

**Meta nacional** — the percentage the resolución de metas sets for the country. **Meta comprometida** — the
percentage this establishment committed to. The metas view shows the gap to each in points. **Peso** — the meta's
weight in the SEREMI's evaluation. No global cumplimiento is computed here.

**Cumple** — a meta whose percentage reaches its meta comprometida, or the meta nacional when none is typed.

**Cierre** — a meta's value for a complete year: December's running sum for Serie A, the December corte for Serie P.

**Proyección** — the percentage a meta is projected to reach at December of the year before the metas'. It starts as
the last figure read of that year and can be typed in **Configuración**.

**Meta mínima** — the lowest meta comprometida the resolución de metas allows the establishment, from its proyección
and the meta nacional, or the figure it fixes for every center (Metas VII and VIII). It is a reference: the
Servicio de Salud fixes the meta comprometida.

**Configuración** — the part of the app's menu for whoever administers Estadística. Its page «Metas Sanitarias» types
what the REM does not give, the proyección and the meta comprometida, each under the year it belongs to.

**Informe del mes** — the Resumen's figures and the state of the month's planillas on one page made for the
browser's print. It counts nothing of its own.

**Cumplimiento informado** — a meta with no figures (Meta VIII) is its typed numerador over its typed denominador,
or the percentage typed before them.

**PIV** — FONASA's Población Inscrita Validada, the people registered at each center, by age band and sex, at a
**corte** (31 December). It is the denominador of the metas whose seed counts people from it; in 2027, Metas II, III
and IV take the figure the center types instead. A year with no corte of its own reads the latest earlier one × 1.03,
as the OOTT prescribe. A meta whose age range cuts a band has no denominador from the
PIV. A **denominador comprometido** is the official one the center typed instead; it wins over FONASA's, for the local series
only. A figure the REM gives is never typed over.
_Avoid_: prorrateado; no band is split.

## What this context has no word for

- **«Nuestro centro»** as a choice. The establishment is configuration (suite ADR-0009); a clinic selector is a
  governance decision nobody has taken.
- **COMGES** and REM validation. Other goals and other checks belong to whatever builds them.
- **Paciente**, RUT, nombre. A FONASA file that carries a person is refused whole.
