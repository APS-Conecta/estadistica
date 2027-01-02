# Changelog

All notable changes to `APS-Conecta/estadistica` are recorded here.

Format: [Keep a Changelog 1.1.0](https://keepachangelog.com/en/1.1.0/).
Versioning: [Semantic Versioning 2.0.0](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.8.0] - 2027-01-02

### Added

- La aplicación guarda cada hoja del REM como la dibuja el formulario de su año: su título, sus secciones, todas sus
  filas en orden, las que el DEIS cerró y qué suma cada total. Las metas no cambian (#285).
- «Consultar el REM», en el menú de Estadística: abre cualquier hoja y sección del REM como la dibuja el formulario del
  DEIS y mira las cifras que informó el centro, aunque ninguna meta las cuente. Las secciones sin informar van en gris,
  un guion significa «sin informar» y cada sección tiene su propia dirección para guardarla o compartirla (#287).
- «Consultar el REM» tiene un deslizador con todas las fechas en que el centro informó: arrástralo, usa sus flechas o el
  teclado. Una fecha de otro año se ve en el formulario de ese año, con sus propias hojas, secciones y filas, aunque
  los formularios de hoy no las tengan (#289).
- «Solo filas con datos», sobre la tabla de «Consultar el REM», deja las filas que tienen cifra en la fecha que miras
  (#289).
- Si el archivo del DEIS no dice en qué columna va una cifra, «Consultar el REM» marca la fila con † y explica por qué
  esa cifra queda en blanco (#289).
- «Consultar el REM» muestra la cifra de los totales del formulario, los que el DEIS publica sin cifra: cada uno se
  calcula con la fórmula del propio formulario y las cifras del centro en esa fecha. Si un total no suma todas las filas
  de su tabla, bajo la tabla dice cuáles suma, y en qué columnas suma menos. Si el archivo del DEIS no permite
  calcularlo, lleva ‡ y queda en blanco (#290).
- «Consultar el REM» tiene una columna «Evolución»: una línea pequeña con la primera columna de la tabla en todas las
  fechas que informó el centro, y un punto en la fecha que miras. Parte en 0 y se corta donde no hay cifra (#291).
- La línea solo une años en que la fila y la columna son las mismas en el formulario del DEIS. Si un año dice otra cosa
  con el mismo código, la línea llega hasta ahí; deja el cursor sobre ella para ver el año y qué decía ese formulario
  (#291).
- «Consultar el REM» compara años: «Comparar años», sobre la tabla, pone los años que elijas uno al lado del otro, en el
  corte de junio o de diciembre de la Serie P, o en el mes que quieras de las otras series. Eliges la columna del
  formulario, y «Cambio» dice cuánto va del primer año al último (#292).
- Las filas son las del formulario del año más nuevo que elijas. Un año en que la fila o la columna no era la misma
  queda en gris; deja el cursor sobre la casilla para ver por qué (#292).
- En «Consultar el REM», cada fila abre su propia página: elige su nombre en la tabla. Muestra el total de la fecha y el
  de un año antes, las edades por sexo como una pirámide con la cifra junto a cada barra, y las demás columnas del
  formulario en «En esta misma fila» (#293).
- En la página de una fila, cada fecha es una columna: elige una para ver la fila en esa fecha. Debajo dice cuál es la
  más alta, desde qué año se compara y qué decía la fila antes, si su texto cambió (#293).
- Donde la fila tiene un total, «% del total» muestra cada edad como porcentaje de él, o del total de su sexo si el
  formulario lo trae (#293).
- En «Consultar el REM», la página de una fila también compara años: muestra sus totales año por año con «Cambio», sus
  edades por sexo y las demás columnas del formulario. En las edades, mientras más intenso es el color, más alta es la
  cifra (#294).
- Los años y el corte son los de la sección: se mantienen al abrir una fila y al volver. En las columnas de cada fecha,
  una marca señala los años que comparas; elige una del mismo corte para agregar o quitar su año (#294).
- Si el formulario de un año tenía otras edades, la página lo dice (#294).
- En «Consultar el REM» puedes ver las cifras de «Solo el mes» o «Desde enero», que suma los meses del año hasta la fecha
  elegida. Está en la sección, en la página de una fila y al comparar años, y se mantiene al pasar de una a otra (#295).
- Solo se suma lo que se hizo en el mes. Las personas, lo que hay en una fecha y la capacidad no se suman, según el manual
  del REM de cada sección; ante la duda, tampoco. Donde no se suma, la casilla dice por qué (#295).
- Un mes sin cifra no suma nada, y la página dice cuál es (#295).
- Una fila que un formulario más nuevo trae por primera vez, o con otro texto, aparece como «Nueva» y va mes a mes (#295).
- En «Consultar el REM» puedes preguntar con tus palabras, como «personas mayores en control» o «embarazadas en control».
  Si una fila calza claramente mejor que las demás, se abre de inmediato, y más abajo están las otras que calzan. Si no,
  ves una lista de hasta diez filas, cada una con su última cifra y su evolución (#296).
- También puedes escribir una hoja, una sección o un código, como «P6» o «A05 sección N», y vas directo (#296).
- La búsqueda encuentra también las filas que solo tenían los formularios anteriores, y dice hasta qué año (#296).
- Tu pregunta no se guarda ni queda en ningún registro (#296).
- En «Consultar el REM», preguntar por un programa abre su fila principal: «salud mental», «embarazadas en control»,
  «ingresos de personas mayores» o «consultas médicas» (#297).
- Lo que escribas de edad y sexo queda destacado en la fila, con sus cifras arriba. Si el formulario no tiene esa edad, la
  página te dice cuáles tiene (#297).
- Con un año o un mes, la fila se abre en esa fecha. Con varios años, «entre 2019 y 2026», «compara» o «evolución», se abre
  «Comparar años» (#297).
- Si preguntas por dos cosas que el REM cuenta por separado, como migrantes de 15 a 19 años, ves las dos cifras y el aviso de
  que el REM no las cruza. La app no estima nada (#297).
- Bajo el buscador ves qué se leyó en tu pregunta, y los años de los que el centro no tiene cifras (#297).
- En «Consultar el REM», el botón «Qué dice el manual» muestra lo que el manual del DEIS pide registrar en esa sección, con
  sus mismas palabras, el nombre del documento y la página impresa donde está. También aparece en la página de cada fila
  (#298).
- El texto es del manual del año que estás viendo, 2026 o 2027. Si el manual no describe una sección, el botón no aparece
  (#298).
- En «Consultar el REM», bajo cada tabla y cada fila dice de dónde sale la cifra: el formulario y su serie, hoja, sección,
  fila y código, la fecha, y si viene de la planilla del establecimiento, con el día en que se guardó, o de los datos
  públicos DEIS. Con varias fechas a la vista, dice cuáles son de una planilla (#299).
- El botón «Planilla» abre la planilla del centro de ese mes, si puedes verla en Archivos. En un mes que viene del DEIS, o
  cuando «Desde enero» suma varias planillas, el botón no aparece (#299).
- La página de una fila que es un total del formulario lo dice y nombra las filas que suma (#299).
- En «Consultar el REM», el botón «Excel» descarga lo que tienes en pantalla: la tabla o la fila, con la fecha o los años,
  las columnas y las filas que elegiste, en el mismo orden. Las cifras llegan como números, lo que está sin informar queda
  en blanco, y arriba dice el centro, la fecha y de dónde salen (#300).
- «Imprimir» en «Consultar el REM»: la sección o la fila que tienes abierta sale en papel con su título, el centro, la
  fecha o los años que comparas, todas sus filas y columnas y de dónde vienen las cifras, sin menú ni buscador. Una tabla
  ancha sale con la hoja horizontal, los encabezados se repiten en cada página y con el tema oscuro también sale en negro
  sobre blanco. El «Informe del mes» se imprime igual que antes (#301).

### Changed

- Si no has elegido un primer año, la aplicación guarda el REM desde 2017. Los años que faltan se cargan solos, del más
  nuevo al más antiguo, una serie por hora. El Resumen, las metas y Configuración muestran los mismos años que antes, y
  un primer año ya elegido se queda como está (#288).
- «Consultar el REM» cabe en un computador portátil y en el teléfono. En una pantalla angosta el menú de Estadística
  parte plegado solo en esa página, y ahí la tabla muestra cinco años sin moverse hacia el lado. En el teléfono eliges la
  hoja y la sección en dos listas, los botones son más altos, y al mover una tabla quedan a la vista sus encabezados y los
  nombres de las filas (#302).

### Fixed

- Cuando el diccionario de un año se contradice, la aplicación deja sin nombre solo la columna que está mal y conserva la
  fila: ya no muestra una cifra con el nombre de otra columna. También lee el de la Serie BS de 2018, que antes fallaba.
  Las metas de 2026 y 2027 no cambian (#286).
- En «Consultar el REM», si el archivo del DEIS no permite leer la cifra de algunos años, la página de una fila dice cuál es
  la más alta de las fechas que se pueden leer y nombra los años que faltan (#322).
- La explicación de un año que no se compara, en la página y en el Excel, incluye que la aplicación puede no tener el
  formulario de un año (#322).
- Un formulario nuevo del DEIS se puede buscar apenas la aplicación lo recibe: ya no hace falta que alguien abra antes ese
  año (#322).

## [0.7.0] - 2026-12-30

### Changed

- The jefaturas, «Encargado/a de Estadística (REM)» and the administrators always fill the planillas. «Jefe/a de SOME»
  becomes one of the groups to choose in «Planillas y permisos» (#272).
- «Informe del mes» carries the centre's name as the DEIS register writes it. With a code the register lacks it shows the
  type and the code (#271).

### Fixed

- The administration section names, each day, a serie that an earlier zip of a year held and DEIS's zip of that year no
  longer does. Its loaded figures stay (#262).
- The help link of the administration page opens «Problemas frecuentes» of the guide (#262).

### Removed

- «Consultar», «Preguntas» and «Tableros» leave the menu and the app. An address of any of them opens «Resumen» (#267).
- «Archivos de la unidad», with the figures it kept and `tipo` and `archivo` in the public API's fuentes. The files
  stay in Files (#268).
- The saved preguntas and tableros, with their tables and their routes in the public API (#269).
- The public API's routes `fuentes`, `fuentes/{id}` and `consultas`. It keeps `indicadores`, `resumen` and `planillas`
  (#270).

## [0.6.1] - 2026-12-26

### Changed

- «Estadística» and its administration section start on Nextcloud's spinner; if «Estadística» has not started after 20
  seconds, a grey line under it says that it could not load and what to do (#255).
- Every wait inside the app shows the same spinner, with no text on the screen, and a screen reader says what is
  loading. «Consultar», «Cargar una versión a mano» and «Elegir un archivo en Archivos…» keep their label while they
  work, are disabled and show a small spinner (#255).
- CI runs the org's shared loading check: a loading text or a spinner of the app's own fails the pull request (#256).

### Fixed

- A workbook whose part inflates past the size its zip declares is refused as a file that is not a workbook, on every
  way in, so the 256 MB limit bounds what is read (#250).
- «Planillas REM»: a month whose planilla was read shows that planilla, not a refused file of the same serie and month.
  The refused file is listed under «Archivos fuera de la tabla», with its reason, and counted in the menu (#253).

## [0.6.0] - 2026-12-24

### Added

- **The series the centre reports** (#208): «Planillas y permisos» lists the five with a tick each, all on at first. A
  serie without its tick reads «Este centro no la informa» in «Planillas REM», is left out of the Resumen's count, the
  menu's refused count and «Informe del mes», and has no «Crear»; its files are still read. `PUT
  /admin/planillas/series` saves them, and `GET /api/v1/planillas` says `informa` for each serie.
- **«Configuración» → «Planillas y permisos»** (#207): whoever administers Estadística chooses the Nextcloud groups that
  fill the planillas; they are written as the groups of the team folder «REM» and read back from it. «Jefe/a de SOME»
  always fills, all staff always read, nobody who fills can share, and a group added to the folder by hand stays in it.
  Each change applies at the person's next request. Without the team folder the section offers the choice of a folder.
  That choice and its list of files leave the administration page; «Planillas REM» shows each file's state.
- **Two planillas of one month, or one saved under the wrong month, are pointed out** (#205): a month of «Planillas
  REM» that two or more read files say warns «repetida» and names them; the newest still counts. A file whose name
  starts with a month («2027-01 …») and whose NOMBRE sheet says another is refused: «La planilla dice febrero, pero
  está guardada como enero.» The next hourly reading judges again a file renamed to start with another month. A refused planilla's notification
  opens it in Euro-Office when the person has it on.
- **«Configuración» → «Formularios del DEIS»** (#209): per serie, the version in use and since when, the last look at
  DEIS and what failed; «Cargar una versión a mano» takes the form and its diccionario from the person's Files and
  checks them as the daily look does, so an install without internet can start.
- **«Crear»** (#203): on a month without a planilla, whoever may write in the planilla folder puts DEIS's blank form,
  unchanged, at «<año>/Serie <serie>/<año>-<mes> Serie <serie>.xlsm» of the team folder «REM», without one of the chosen
  folder, and it opens in Euro-Office. A file already there opens and nothing is written, also when two people press at
  once. `POST /api/v1/planillas` serves it. With Euro-Office on for the person, «Crear» and the planilla panel's link
  open its editor (Files opens no `.xlsm` in it by default).
- **Whoever saves a refused planilla is told why** (#204): saving a spreadsheet in a planilla folder queues its
  reading, and a refusal notifies the person who saved it, with the reason and a link to the file. Each saved version
  is told once; the notification goes away once the file is read. A file saved by no known person, and the reading of
  every file again after an upgrade, send nothing.
- **«Informe del mes»** (#210): a button on the Resumen and on Metas Sanitarias opens one page with the
  establecimiento, the month, the eight metas with result, people, goal and people missing, the month's planillas and
  the sources with their dates; «Imprimir» opens the browser's print, one Carta page without the menu or a panel.
- **«Planillas REM»** (#202): every account sees the five series by the twelve months of a year, each month «Leída»,
  «Rechazada» with its reason, «En llenado», «Falta», «DEIS» or empty, and opens a planilla it can reach in
  Euro-Office, read-only or to edit by its own permission. The menu counts the refused ones, the Resumen counts the
  month's read ones, and `GET /api/v1/planillas` serves it. A blank form reads «En llenado», never «Rechazada».
- **«Configuración» → «Metas Sanitarias»** (#206): whoever administers Estadística completes, in the app, the
  numerador and denominador the REM does not give, the projection to December, Meta II's «Cumple la de 2026» and each
  meta comprometida; a figure from the REM is locked. The meta mínima follows the projection by Res. Exenta 732's
  rules, no longer the last cierre. Meta VIII is its numerador over its denominador once both are typed. The section
  «Metas Sanitarias» leaves the administration page; what was typed there is kept.
- **DEIS's figures of BM, BS and D** (#198): the three are loaded from the yearly zip like A and P, each a fuente of its
  own, and an install that had already loaded a year reads them at the next daily check. Consultar offers every year and
  month that has a figure of the establishment's, from DEIS or from a planilla, and names both origins.
- **The suite's team folder «REM» is read** (#201): planillas are read at any depth from it, also when whoever chose a
  folder is disabled, and from the folder an administrator chose, its subfolders included.
- **Each planilla is read with its own version's diccionario** (#200): the five series are read, each with the
  diccionario of the version it says it is, else the yearly zip's when that is the same one. A file of a version the
  install does not hold is refused, naming it, and read by itself once it arrives; a new version makes no read month be
  judged again. A total whose cells are empty reads «sin informar». After the upgrade every planilla is read once more.
- **A «Metas sanitarias» dashboard widget** (#171): the newest metas, furthest from cumple first, each with its
  percentage and its meta comprometida, or the meta nacional when none is typed. It links to the Resumen.
- **DEIS's new form versions arrive by themselves** (#199): the daily check reads DEIS's REM page and keeps each blank
  form of the five series with its diccionario, once the two agree. The administration section lists the version in
  use per serie and why a newer one is not.

### Removed

- **Consultar's «Agrupar por» leaves out the six traits of the Base de Establecimientos** (#230): tipo, dependencia,
  nivel de atención, servicio de salud, región and comuna give our centre a single group. The API accepts them, and a
  pregunta saved with one opens, in Preguntas, in a tablero and in the four steps.
- **DEIS loads keep only our centre's rows** (#197): a member is still read and judged whole, and only the configured
  establishment's rows are stored; what was stored of other establishments is removed by the hourly job after the
  upgrade. A serie's fecha de corte is the establishment's own last month with a figure. A changed establishment code
  loads the years again, and without one nothing is loaded and the administration page says why.
- **Metas Sanitarias shows only our centre** (#195): the nacional and pares columns and the choice of pares leave the
  view, with its year selector and its `#/metas/<año>` address. `GET /api/v1/indicadores` accepts `pares` and ignores
  it; its `nacional`, `pares` and `aviso` fields stay published and are null. It and `GET /api/v1/resumen` refuse
  another `establecimiento`.
- **Consultar, Preguntas and Tableros show only our centre** (#194): the country, the pares and the choice of
  métrica leave Consultar. `POST /api/v1/consultas` accepts `comparar` and ignores it, so saved preguntas and
  tableros keep opening; its `nacional` and `pares` fields stay published and are null. It refuses another
  `establecimiento`, and a REM consulta while none is configured.
- **The Resumen has no note written by a model** (#190): the app asks Nextcloud TaskProcessing for no text, and the
  `nota` field of `GET /api/v1/resumen` stays published and is always null.

### Changed

- **The Resumen says what is below, above and missing** (#196): it opens with how many metas are below their goal,
  above it and waiting for a figure; then one row per meta, the furthest from its goal first, with a bar and the
  people missing; the ones waiting, each saying which figure; then each meta's evolution. A name is never cut, there
  or in the table of Metas Sanitarias. The cards and their filter tiles are gone.
- **Metas Sanitarias is one table** (#195): the eight metas, grouped below, above and waiting for a figure, each with
  its result, people, how many are missing, its meta and the date of its data. A meta opens a panel with «Avance»,
  «Por mes» and «Cálculo», the last in Res. Exenta 732's words; the Resumen's panel is the same. The 2027 seed is
  version 4.
- **A new left menu and letters of a normal size** (#193): Consultar, Preguntas and Tableros sit under «Análisis»;
  every view writes 15 px text, 22 px page titles, 17 px section titles and 13 px secondary text. The page is told
  whether the viewer administers Estadística.
- **A serie code takes two letters** (#192): the six tables that store a serie hold two, so BM and BS fit. An
  upgrade keeps every row and rewrites no table.
- **The 2027 metas are calculated by Res. 732's own formulas** (#188): the 2027 seed reads the
  `SA_27_V1.0` and `SP_27_V1.0` diccionarios. Meta I's denominador subtracts no derivados nor traslados, Meta II
  counts «Mujeres» alone, and Metas II, III and IV take the denominador the center types, showing their numerador
  until it is typed. No meta waits for a ruta of the Orientaciones Técnicas.

### Fixed

- **An upgrade reads the stored diccionarios again** (#214): each year and serie with a stored diccionario is queued
  once, so the labels shown are the ones this release reads (A09's index rows with their number).
- **The centre's own planillas move the metas to their year** (#215): the Resumen's current year is the latest with a
  figure of the establishment, from a planilla or from DEIS, so a saved 2027 planilla counts 2027 before DEIS
  publishes it. A meta whose serie has no figure of that year yet reads «sin informar».
- **The minimums of Metas II and VII follow the resolution** (#189): a Meta II base of 40 % or less gives a meta
  mínima of 50 %, and Meta VII gives 80 % from any base.
- **The diccionarios of the five series are read, and numbered rows keep their label** (#191): the reader takes the
  hojas B, B17, BM18, BM18A, D15 and D16, with B's block titles as its sections; a number that labels a row stays in
  its label (A09's index rows «0», «1», «2»; the FONASA code of BS and BM), except under a «TOTAL» heading; and a group
  ends with its own merged cell (A09, B17), so it does not carry into the next one.

## [0.5.2] - 2026-12-19

### Changed

- **The aps-common copies follow aps-common** (#180): in `vendor/aps/common/src/`, `RefusesOcs`, the shared 422
  refusal for OCS controllers, comes in and nothing uses it yet, and the docblocks of `Refusal` and `Refuses` follow it.

## [0.5.1] - 2026-12-19

### Changed

- **`AGENTS.md` carries the org's shared agent rules, and CI checks them** (#159, #160): the block rendered from
  APS-Conecta/.github opens the file above this repo's own rules, `docs/agents/` is rendered with it, and
  `.github/workflows/aps-agent-rules.yml` runs the org's agent rules check on every pull request and push to `main`.
- **Docs, CI and shared copies** (#163, #165, #166, #168, #170, #174): `AGENTS.md` and the agent rules workflow are
  rendered again at APS-Conecta/.github@1aad5d0 and then @f55540f, the voice check is pinned to
  APS-Conecta/.github@5e646ea, and `src/aps/` and `vendor/aps/common/src/` are synced with aps-common: the shared JS
  `fold` drops only the combining marks, as the PHP `Text::fold` does, and `monthName`, `MONTHS` and `compareText` come
  in unused.

### Fixed

- **Every text a person reads speaks in «tú», and CI checks it** (#161, #162, #164): the views, the administration section and
  the server's refusals say «Elige…», «Revisa la conexión e inténtalo de nuevo.», «Recarga la página» and «Lo que
  guardes queda visible…», the series of the establishment is «Tu establecimiento», and
  `.github/workflows/aps-voice-check.yml` runs the org's voice check over the paths it names on every pull request
  and push to `main`.

## [0.5.0] - 2026-12-08

### Added

- **Every view has an address that a reload keeps, and Back steps between views** (#127): `#/resumen`,
  `#/metas/<año>`, `#/consultar`, `#/preguntas` and `#/tableros` open their view; a change of the Metas Sanitarias
  year replaces its history entry. A year with no Metas opens the newest year with «No hay Metas Sanitarias
  de <año>», and an address the app doesn't know opens the Resumen as `#/resumen`. The server is unchanged.
- **A tablero has a link** (#128): `#/tableros/<id>` opens that tablero, and a reload keeps it. A tablero's actions
  offer «Copiar enlace», which copies its absolute address and confirms with a toast, or says «No se pudo copiar el
  enlace.» when the browser refuses the copy. A link to a tablero the server doesn't have shows «Este tablero ya no
  existe» above the list of tableros, and the address becomes `#/tableros`.
- **A pregunta reopens in the four steps of Consultar** (#129): «Editar consulta», on any pregunta, opens Consultar at
  `#/preguntas/<id>/editar` with the pregunta's consulta, title and chart type, and asks it; a reload reopens it.
  «Guardar como nueva» saves the result as another pregunta and leaves the original. A consulta the steps can't show
  whole is never reopened half-shown: one with a part no control holds, such as one made through the API, has «Editar
  consulta» disabled with «Esta pregunta pide algo que Consultar no puede mostrar.», and one naming what the catálogo
  of its periodo, the Base de Establecimientos or the fuente's months lack shows that notice in Consultar instead of its
  steps.
- **«Reemplazar» changes what a pregunta asks in every tablero that shows it** (#130): on a reopened pregunta, its
  author or whoever administers Estadística also gets «Reemplazar», which sends `PUT preguntas/{id}` with the new
  consulta, title and chart type once its confirmation names the tableros that show the pregunta, or says no tablero
  shows it. `GET preguntas/{id}` serves `tableros: [{id, titulo}]`, every tablero with a card for the pregunta. A
  pregunta deleted meanwhile shows «La pregunta ya no existe.», and the four steps keep the work for «Guardar como
  nueva».
- **An admin registers a unit's CSV as an «Archivo de la unidad»** (#136): Administración → Estadística gains
  «Archivos de la unidad», which takes a CSV picked in Files and a name, lists each with its file, months and
  columns, removes one with its cifras, and offers a sample file. The file becomes the fuente `archivo-<id>`, keyed on
  its Nextcloud file id, and its cifras a long table. `GET fuentes` and `GET fuentes/{id}` serve every fuente's `tipo`
  (`sistema` or `archivo`) and `archivo` (the last refusal, the dimensions and the number columns; null for the
  others), and `GET fuentes/{id}` serves an archivo's dimension values as its catálogo. A file with no month column,
  a row with no readable month, text in a number column or a number there of more than 14 integer digits, a number
  column's name over 255 characters, or over 50 MB, 1,000,000 rows or 50 columns is refused whole with its Spanish
  reason (docs/adr/0011).
- **The identifier guard refuses an «Archivo de la unidad» that holds a person's data** (#137): before anything is
  stored, a file with a valid RUT in any cell (with or without dots and dash, its check digit verified), a header
  that is a person field (RUT, nombre, apellido, ficha, fecha de nacimiento, dirección, teléfono, correo, in any case
  and with or without accents) or a dimension distinct on every row of a file of 10 rows or more is refused whole,
  naming the column, with a Spanish reason that quotes no cell.
- **An «Archivo de la unidad» is asked in Consultar, saved as a pregunta and shown on a tablero** (#138): a consulta's
  `fuente` takes `archivo-<id>`, its filtros name the file's number columns (`columnas`) and the values kept of any of
  its dimensions (`dimensiones`), and `agrupar` takes `anio`, `mes` and its dimensions, at most two. Its number
  columns are summed; `comparar`, `promedio_establecimiento`, a column or dimension the file lacks and a third
  grouping are refused with a Spanish reason. Consultar's Datos lists each Archivo de la unidad under its name, and
  Filtrar and Resumir offer its number columns, dimension values and dimensions. A meta's ruta naming an Archivo de
  la unidad is refused (docs/adr/0006, docs/adr/0011).
- **An «Archivo de la unidad» can be an XLSX, and the admin picks its sheet** (#139): «Archivos de la unidad» takes a
  CSV or an XLSX; for an XLSX it lists the workbook's sheets (`GET /admin/archivos/hojas`) with the first chosen, and
  «Registrar la hoja» registers the one picked. The sheet is read by its saved cell values, so a formula cell is the
  value Excel saved and a date its day count, with the CSV's shape checks, limits and identifier guard. A sheet the
  workbook lacks is refused with its name (docs/adr/0011).
- **An «Archivo de la unidad» is read again when it is saved** (#140): a save through Nextcloud's Files queues one
  read of the file, and a burst of saves gives one read of the latest version; the hourly job reads again a file
  whose etag changed without the event, and «Leer ahora» in «Archivos de la unidad» reads it at once. A version that
  is refused, or a file that is gone («El archivo ya no está.»), keeps the last good read's cifras, and GET fuentes'
  `archivo.rechazado_el`, the admin section and Consultar's Datos show the reason and when (docs/adr/0011).
- **Removing an «Archivo de la unidad» names its preguntas first** (#141): «Quitar» reads the preguntas whose consulta
  asks the fuente (`GET /admin/archivos/{id}/preguntas`) and its confirmation names them, or says no pregunta asks it.
  Each stays, and it and its tablero cards say «La fuente ya no existe.» in a warning note with no figures, as a card
  over a deleted pregunta says it is gone (docs/adr/0011).

### Changed

- **One code style per language, checked in the static gates** (#150): `make style`, the first step of `make test`,
  runs Nextcloud's ESLint config, Nextcloud's coding standard through php-cs-fixer, ruff and shellcheck;
  `make format` writes what they fix, and `.git-blame-ignore-revs` lists the one reformat. The org's shared style
  check is the only theme check, and ESLint runs no theme rule.
- **CI runs the org's shared style check, and the app keeps to Nextcloud's components and variables** (#108): the
  Resumen's filter tiles, a card's title and figure and a Metas Sanitarias row are `NcButton`s, and the chart's
  text, the Resumen's counts and the titles size in rem. The app icon is the Material Design Icons `chart-box`
  glyph, white and black, in its 24-unit viewBox.
- **Docs and CI** (#106, #110, #152): CI's `browser` job runs the browser check in Chromium and Firefox on every pull
  request and push to `main`; `AGENTS.md` links «Estándares de código» and names the seam each kind of test lives at;
  the README is the app's Spanish landing, in eight sections from «Qué hace» to «Licencia».
- **`openapi.json` marks no operation for the suite AI** (#109): the `x-aps-ai` extension, `read` on 9 operations
  and `write` on 4 in 0.4.0, is gone, with the `#[AiOperation]` attribute that `scripts/openapi.sh` read it from.

### Fixed

- **The build runs on `@nextcloud/webpack-vue-config` 7.1** (#104): its development server no longer pulls uuid 8.3.2,
  so `npm audit` drops GHSA-w5hq-g745-h8pq. `sass-loader` 17 and `minimizer-webpack-plugin` replace `sass-loader` 16
  and `terser-webpack-plugin`, as 7.x requires. GHSA-848j-6mx2-7j84 (elliptic, no fix) stays: 7.x still requires
  `node-polyfill-webpack-plugin` 4.0.0, whose crypto polyfill brings elliptic. Neither advisory's package reaches
  `js/`; the two entry bundles shrink by about 2 KB with unchanged behaviour.
- **A national consulta of a whole hoja answers within the 10 s limit** (#27): every chosen cell was unpivoted
  before counting distinct establishments, so all 50 columns of a hoja over the default window were cancelled. Each
  establishment is now summed first and its sums then summed and counted, which PostgreSQL does in parallel; columns
  are unpivoted only to group by columna; a trait joins the establishments' sums; the códigos are bound as one
  `text[]`; and JIT is off for consultas. A05's 50 columns by month, nacional, answer in 7.7–9.5 s on the default
  window (30.1 M rows, PostgreSQL defaults), and the local and peer series are faster. The limit stays 10 s.
- **Early in a year, completeness compares the same months of the neighbour year** (#24): a servicio's reporting
  establishments are counted up to the member's last month in both years, so a year's first extracts are no longer
  «incompleto» against a whole year, and a republish no longer stays frozen at the first load. A real gap is still
  named. No migration: a year loaded before this holds totals only, so it is a baseline for whole years until it
  loads again.
- **The nacional and the pares end at the last month most establishments reported** (#25): a REM year's fecha de
  corte was the latest month any establishment reported, so one early report moved «cifras hasta», Consultar's
  default end month and the metas view's nacional and pares a month ahead. It is now the last month whose rows reach
  three quarters of the month before's, the completeness check's ratio. The local series is unchanged. No
  migration: a year loaded before this keeps its fecha de corte until it loads again.
- **A código its year's dictionary lacks takes its label from the nearest other year** (#26): a year's own label
  wins, else the nearest later year's, else the nearest earlier year's, marked «etiqueta de <año>». A código no
  dictionary labels stays «sin descripción». No migration: a year loaded before this keeps its unmapped («sin
  descripción») count until that year loads again.
- **The bundles no longer carry each `<style>` block's source** (#23): css-loader followed the production build's
  source maps and inlined each component's whole `.vue` file, base64, in its bundle. The main bundle falls from
  603,268 to 519,819 bytes and all bundles from 1,465,062 to 1,078,395, and `make bundles` now fails when a bundle
  embeds a CSS source map or the main bundle is over its 720,000-byte budget. A development build never carried them.
- **On a phone, Administración → Estadística's tables scroll inside their section** (#22): the ingest table, the
  planilla table and the population grid were wider than their sections, so the page scrolled sideways. Like the
  metas grid, each now scrolls inside its section, and a planilla's file name and an age band wrap.
- **`scripts/openapi.sh` runs only the pinned Composer and extractor** (#105): it downloaded whatever
  `composer-stable.phar` was that day and ran it unchecked, inside CI's smoke too. It now fetches Composer 2.11.3,
  checks `tools/composer.phar` against its published sha256 on every run and stops on a mismatch, and requires
  `nextcloud/openapi-extractor` v1.9.1. `openapi.json` regenerates unchanged.
- **`make test` and `make deps` refuse an `APS` path without aps-common's sources** (#107): in a checkout where
  `../aps-common` does not exist, Docker created the path empty and composer wiped the committed
  `vendor/aps/common/src`. Both now stop before Docker runs and name the path, the check `make aps-sync` makes.
- **The browser check lets through an asked-for refusal the browser logs late** (#146): the GET fuentes/<id>,
  POST consultas and POST preguntas that the «Archivo de la unidad» step in Consultar refuses stay let through until
  that step ends, so Chromium's «Failed to load resource» for one, logged after the page's message shows, is not a
  console error, while the same failure in a later step still is.

## [0.4.0] - 2026-11-12

The redesign (spec #83): Estadística becomes an idiomatic Nextcloud app. Its five views sit in Nextcloud's side
navigation, every screen uses Nextcloud's own components, and the app reads only Nextcloud's CSS variables, so the
suite's theme gives it the APS Conecta look, light or dark. No database change.

### Added

- `GET indicadores` takes an optional `establecimiento`, the six-digit DEIS code of the local series, as `GET resumen`
  and `POST consultas` do. Another establishment's metas read only its own commitments (#76).
- `npm run lint-js` fails when a file under `src/` writes a colour (a hex, `rgb()`, `hsl()` or a colour's name in
  CSS or an SVG paint attribute) or a font: the app reads only Nextcloud's CSS variables, and the suite's theme
  gives the brand. `make test-browser` opens every view in the dark theme too, set as the admin's theming user
  setting (#92).

### Changed

- Estadística opens in Nextcloud's app layout: its five views sit in the side navigation, which folds behind its
  toggle on a phone, and an administrator finds «Ajustes de Estadística» at its foot (#84).
- The Resumen says once how fresh its figures are, and counts the metas of each status in tiles that filter the
  cards. Each card shows its figure against its target as a meter, its status as an icon and a word in Nextcloud's
  status colours, and the gap in points or why it has no percentage. The card border colour and the per-card «Datos
  al…» line are gone (#85).
- A meta's detail opens beside the Resumen, in the app sidebar. Its title opens «Evolución»: its figure and status, a
  chart of one line per comparable year against the target, drawn in the theme's colours at the sidebar's width and
  read month by month with the arrow keys, and its table twin. Its figure opens «Origen»: the ruta, as that year's
  diccionario labels it, and the referencia. The Chart.js histórico inside each card and the source panel of each
  figure are gone (#86).
- Metas Sanitarias lists each meta as one row: its code, name, target and weight, a small line of its year, its last
  figure and its status in the Resumen's words. A row opens to the indicator's text and its month table, one at a
  time. The year and the peers' traits are Nextcloud's select and checkboxes (#87).
- Consultar puts its four steps beside the answer, which stays in view as they scroll and follows them on a narrow
  screen. «Buscar una prestación» finds one in the catálogo by its código or part of its name, and choosing it picks
  its hoja and sección (#88).
- Preguntas shows each pregunta's title, author and date; «Editar» and «Eliminar» sit in its actions menu, and
  deleting asks in a dialog instead of the browser's confirm box (#89).
- Tableros use Nextcloud's controls: a tablero is chosen in «Tablero», its author beside it; each card's «Subir»,
  «Bajar», width and «Quitar» sit in its actions menu; deleting a tablero asks in a dialog (#90).
- Consultar's answer, a pregunta and a tablero card draw their bars and lines as the app's own SVG charts, at their
  container's width and in the theme's colours: the establishment in the primary colour, the country and the peers
  in muted tones told apart by their dash, with a legend always shown. A line chart is read point by point with the
  arrow keys, and each column is a keyboard stop that says its value; the table under the chart is unchanged.
  Chart.js and its fixed palette are gone (#91).

### Upgrade notes

- Nothing to do on upgrade: no migration, no new setting, and the API only gains an optional parameter.
- `make test-browser` needs Playwright for Python on the host with both Chromium and Firefox
  (`python3 -m playwright install chromium firefox`).

## [0.3.0] - 2026-11-10

The Resumen (spec #41): Estadística opens on the establishment's Metas Sanitarias of the newest resolución de metas — 2027's, Res. Exenta 732 — counted from official figures only, over every comparable year, with its own planilla as the local series wherever one exists.

### Added

- **The Resumen** (#61): the view Estadística opens on, where Consultar was first before. One card per meta of
  the newest resolución de metas, for the establishment alone: its percentage, «N de D», «Datos al» its own last
  month in the meta's serie, and «Cumple» or «No cumple» in colour and in words; a meta with no figure says why
  («esperando ruta oficial», «falta el denominador oficial de <año>»). Its current year is the latest with
  figures, so the 2027 metas count over 2026's until 2027 has some. Each card equals `GET indicadores`' local
  month, and the new `GET /api/v1/resumen` serves the cards
  ([ADR-0009](docs/adr/0009-the-resumen-asks-the-newest-metas-over-every-comparable-year.md)).
- **The Resumen is stored once per change** (#62, #67, #69): `estadistica_resumen` keeps the configured
  establishment's Resumen with its sha256 fingerprint and build time, and `GET /api/v1/resumen` serves it. A
  committed REM load, a commitments write, a FONASA file or a typed population, a metas seed, and a planilla read
  or forgotten each queue one `ResumenJob` inside their own transaction, so a rolled-back write queues none. A
  failed rebuild keeps the stored Resumen, and the admin section shows when the one in use was computed and the
  failure's Spanish reason. Any other `establecimiento` is built on request and never stored.
- **Histórico** (#63): each card's meta asked over every year of the ventana, its periodos moved by whole years. A
  year is comparable when every código × columna of the ruta carries the same label in that year's own
  diccionario (case, accents and plurals folded) and its periodos lie whole in the ventana; otherwise it shows
  «sin datos comparables». Serie P is read at its own June and December cortes: a corte not reported is sin
  informar and leaves no cierre. A chart with a line per year (the most recent emphasised), the meta line and the
  gaps, and a table under it.
- **A source panel for every figure** (#65): each figure of a card and of its histórico table, each year's
  «Cierre» included, opens the app sidebar for its month: origen and fecha de corte, that year's ruta (fuente,
  periodo, and the códigos × columnas added and subtracted, with hoja, sección and labels from that year's
  diccionario) and the metas' referencia. Escape closes it, and focus returns to the figure.
- **Metas Sanitarias 2027** (#64): `seeds/metas-2027.json` ships Res. Exenta 732's Metas I–VIII as written, metas
  nacionales 90/80/65/26/50/72/80/100 (VIII informed by hand) and no pesos. Every REM ruta is prepared from the
  2026 diccionarios and marked `"oficial": false`, and each meta's `nota` cites the labels it reads and every
  reading choice. A seed's REM ruta may carry `oficial` (#61), `peso` is optional, and a meta's `nota` may run to
  1000 characters.
- **Meta mínima** (#68): each card of the newest metas shows the lowest meta comprometida Res. Exenta 732 allows,
  from the cierre of the last year whose December is published, computed exactly and rounded half up to one
  decimal, with its base year («Desde el cierre 2025.»). The rules ride the seed as data (`meta_minima`: `brecha`,
  `brecha_si_cumplio`, `piso`, `fija`). Meta II reads the base year's stored meta comprometida, and without one
  takes 40 % and says so. A meta with no figure shows no minimum and says why. It is a reference: the Servicio de
  Salud fixes the meta comprometida.
- **Planillas del establecimiento** (#59, #67): an admin or a delegate chooses a folder in their own Files
  (`PUT /admin/planillas`). Each hourly `RemJob` tick first reads its new and changed REM forms (`.xlsm` or
  `.xlsx`, macros never run) as that person, and the admin section lists each file as «Leída», «Reemplazada» or
  «Rechazada» with its Spanish reason; a failing folder never stops the REM work. For each serie and month the
  newest leída planilla of the establishment is its local series, and a blank cell is sin informar: one overlay
  (`QueryCompiler::local()`) carries it into the consultas, the metas view, «Datos al» and the Resumen, whose
  month then says «planilla del establecimiento» with the file's day. The nacional, the pares and their
  informantes stay DEIS's ([ADR-0010](docs/adr/0010-the-planilla-is-the-local-series.md)).
- **The nota** (#70, #72): after a rebuild that changes the Resumen's figures, and only when a Nextcloud
  TaskProcessing provider offers `core:text2text`, one task asks for a short Spanish nota on what changed, from
  the card figures alone. The answer is kept only when every number in it, as es-CL writes it, is a figure the
  stored Resumen shows, a year it names or a month with its year; when it writes no number in words («cinco»,
  «el doble», «la mitad»); and while the Resumen it was asked for is still the stored one. It shows at the top of
  the Resumen as plain text, labelled «Escrita por un modelo de IA a partir de las cifras», and
  `docs/threat-model.md` records how it is bounded.

### Changed

- **Each tab loads its code the first time it opens** (#57, #61): Resumen, Consultar, Preguntas, Tableros and
  Metas Sanitarias are chunks of their own (the main bundle went from 713,705 to 327,875 bytes at #57), loaded
  from where Nextcloud serves the app (`custom_apps/`). A chunk that cannot load leaves «No se pudo cargar esta
  sección…» in its tab's place. `make bundles` asserts every tab's chunk, CI, the release build and the smoke run
  it, and the smoke checks that the instance serves every `js/*.js`.
- **No prorrateo** (#60): a FONASA figure counts only for whole age bands (ADR-0007's amendment). A meta whose age
  range cuts a band has no percentage, local, nacional or pares, and says «Sin porcentaje: falta el denominador
  oficial de <año>»; its denominador comprometido, typed in the admin section, gives the local series one. Whole
  bands and the ×1.03 of a year without its own corte are unchanged. In the API, `poblacion.prorrateado` gives way
  to `poblacion.falta_oficial`.
- **Docs** (#39, #40, #56): the gestion-era citations point at the suite (gestion ADR-0013 → suite ADR-0009, the
  documentation site's contracts page, the suite's provisioner). `CONTEXT.md` gains the Resumen's vocabulary,
  ADR-0009 and ADR-0010 are new, and ADR-0007 is amended: no prorrateo.

### Fixed

- **A meta's local series ends at the establishment's own last month** (#58): a Serie A meta repeated the
  establishment's last month into the months after it, up to the fuente's fecha de corte. Those months now have
  no figure, the metas view names the establishment's own last month, and `GET indicadores` gains
  `fecha_corte_local` per serie. The nacional, the pares and the fuente's fecha de corte are unchanged.
- **Dependency advisories** (#75): every critical and high npm advisory is patched: dompurify, follow-redirects
  and source-map-js in the served bundle; shell-quote, undici, vite and launch-editor in the build tools.

**Upgrade notes.**

- **Four migrations.** `Version000011` (#59) gives `estadistica_code` each código's `fila` and `celdas` in its
  diccionario's sheet, and adds `estadistica_planilla` (each file in the folder and what reading it found) and
  `estadistica_planilla_rem` (a leída planilla's figures, kept apart from DEIS's). `Version000012` (#62) adds
  `estadistica_resumen`, the stored Resumen. `Version000013` (#67) adds `estadistica_planilla.estab`, the
  establishment a planilla names. `Version000014` (#70) adds `estadistica_resumen.nota`.
- **One-off background work.** Diccionarios stored before 0.3.0 have no layout, so `Version000011` queues every
  loaded (año, serie) once (#59): `RemJob` loads each again from the admin's drop or from DEIS, one per hourly
  tick, newest year first — about two ticks per year of the ventana. Until its year is loaded again, a planilla
  shows «Rechazada: No hay diccionario…», and it is read again by itself once it is. The upgrade's repair step
  loads the 2027 seed, which queues the first Resumen build for the next cron run (each reload queues another);
  until one succeeds, `GET /api/v1/resumen` computes the Resumen on every request and stores nothing.
- **Metas II–IV of 2027** count FONASA inscritos over ages that cut its bands (mujeres 25–64, 0–2, 6), so with no
  prorrateo (#60) they show no percentage until an admin types each one's «Denominador comprometido» in
  Administración → Estadística → Metas Sanitarias. The same holds for every 2026 meta whose ages cut a band.
- **The 2027 metas wait for the OOTT 2027.** Until their Anexo 3 confirms the prepared rutas (#52) and a seed
  marks them oficial, Metas I–VII show «Sin porcentaje: esperando ruta oficial.» and no meta mínima; Meta VIII is
  informed by hand.
- **The planilla folder** is read only once an admin or a delegate chooses it in Administración → Estadística →
  «Planillas del establecimiento». It is read as that person, so it must stay in their Files.
- **The nota** appears only once the suite offers a text-generation provider (gestion-aio#75), and then from the
  next rebuild that changes a figure; until then `nota` is null and nothing shows.

## [0.2.0] - 2026-10-25

The first signed release: the suite installs the app from this repository's own GitHub Release (instalador #40), and only when the establishment chooses it in the wizard's «Aplicaciones opcionales» — its DEIS figures arrive when the app does, downloaded by the app itself after install.

### Added

- **Docs alignment**: the README pins its OCS citation to server 34 and `appinfo/info.xml` gains a
  `<documentation>` element with user, admin and developer links.
- **Saving without a session answers 403**: `POST /api/v1/preguntas` and `POST /api/v1/tableros`
  return 403 with a message, not a server error, when no user is signed in.
- **Dashboard card buttons name their card**: «Subir», «Bajar» and «Quitar» carry an aria-label
  with the card's question title.

### Changed

- **First signed release (0.2.0).** Releases are built and signed by the org's shared
  workflow (instalador #31), called from `.github/workflows/release.yml` pinned by commit
  SHA: a pull request builds the frontend and packs the tarball; a `v*` tag — which must
  equal `v` + the `appinfo/info.xml` version — signs `SHA256SUMS` with the app key inside
  the repo's `release` environment and publishes exactly four assets (`estadistica.tar.gz`,
  `info.xml`, `SHA256SUMS`, `SHA256SUMS.minisig`), proven against the suite's `apps.pub`.
  The tarball's contents come from `.nextcloudignore`, added with this change: the
  development tree (`src/`, `tests/`, `docs/`, `scripts/`, `tools/`, the agent files, the
  configs) stays out; `appinfo/`, `lib/`, `templates/`, `img/`, `seeds/` (the Metas
  Sanitarias the migrations load at enable), the built `js/`, the vendored
  `vendor/aps/common/src` and the licences travel.

  **`js/` is build output now, not a committed artifact.** The four tracked bundle files
  (two bundles and their terser `.LICENSE.txt` notices) leave git and `js/` is ignored:
  the release builds the bundles before packing, and `pack-app` refuses a committed one.
  CI's rebuild-no-drift arm goes with them — CI now fails a PR whose build produces no
  bundle, the same refusal the packer makes — and installing from a clone needs
  `npm ci && npm run build` first (README says so).

  **The vendored docs checker and canon are gone** (instalador #40, S2a — aps-common#10's
  shape): the checker, its profiles, the `docs-es` marker and the documentation workflow
  under `.github/`, the issue forms, the pull-request template and the code-owners file —
  the org defaults in `APS-Conecta/.github` serve the community files now. No `guard.yml`:
  the repo is public, so secret scanning and push protection are GitHub's, not a
  workflow's. Every mention fixed; the history above keeps its own words.
- **Docs in Spanish**: `README.md` is rewritten in Spanish to the five-section contract and points to the
  documentation site; the repo opts into the Spanish-docs regime (`.github/docs-es`), with the checker and
  profiles refreshed to the current canon (repo-docs ADR 0006). `appinfo/info.xml`'s `<documentation>`
  links now point to the documentation site.

## [0.1.0] - 2026-09-29

The first version: M1, the REM pillar. The 0.0.x versions before it were its slices, and none was released.

### Added

- **REM ingest** from DEIS over HTTP Range, or from a zip an admin drops: Serie A and P for every establishment and
  month in a window of years, one transaction per (año, serie), a last good load kept through any failure, and its
  state in the admin section ([ADR-0004](docs/adr/0004-rem-is-a-lean-typed-table-over-a-window.md),
  [ADR-0005](docs/adr/0005-the-app-calls-deis-at-run-time.md)).
- **One hourly `TimedJob`**: DEIS checked at most once a day, one pending member loaded per tick.
- **The catalogue and the register**: each year's DICCIONARIO CODIGOS, with «sin descripción» counted, and DEIS's
  Base de Establecimientos for the peer groups.
- **The consulta engine**: one spec, parameter-only SQL, `READ ONLY` under a 10 s `statement_timeout`, a Spanish 422
  for anything else ([ADR-0006](docs/adr/0006-one-consulta-spec-compiled-to-bound-sql.md)).
- **The builder** (Consultar): Datos → Filtrar → Resumir → Visualizar, the center beside the country and a peer group.
- **Preguntas and tableros**, readable by all staff, changed by their author or by whoever administers Estadística.
- **FONASA's Población Inscrita Validada**: the «Inscritos APS» CSV, header-locked, or the center's own figures typed
  by hand ([ADR-0007](docs/adr/0007-piv-is-uploaded-and-pro-rated.md)).
- **Metas Sanitarias 2026**, I–VIII, shipped as `seeds/metas-2026.json` and loaded by a repair step; month by month,
  with the gaps to the meta comprometida and the meta nacional, and the national and peer %. A later year loads as a
  file ([ADR-0008](docs/adr/0008-metas-are-a-yearly-seed.md)).
- **The admin section**, delegable to any group, every write declared with `#[AuthorizedAdminSetting]`
  ([ADR-0003](docs/adr/0003-every-admin-write-declares-its-delegation.md)). It shows where each REM year came from,
  and asks before a later first year lets loaded or waiting years go.
- **The OCS API**: `fuentes`, `consultas`, `preguntas`, `tableros` and `indicadores`, with a generated
  `openapi.json`.
- The establishment is read from config (`deis_code`, `establishment_type`, `comuna_cut`), which gestion's phase 16
  writes. Without it the app shows the country and the peers, and the admin section says what is missing.
