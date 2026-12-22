<template>
	<div>
		<NcSettingsSection
			name="Años de historia nacional"
			description="Cuántos años de cifras REM de todo el país guarda esta instalación: todos
				los establecimientos, todos los meses, desde el año que elijas hasta el actual.">
			<NcNoteCard v-if="failed" type="error">
				{{ failed }}
			</NcNoteCard>

			<NcNoteCard v-else-if="saved" type="success">
				Guardado. Los años se cargan o se quitan en segundo plano.
			</NcNoteCard>

			<NcTextField
				v-model="firstYear"
				label="Primer año"
				type="number"
				:min="yearWindow.earliest"
				:max="yearWindow.currentYear"
				:disabled="saving" />

			<p class="estadistica-admin__hint">
				{{ span }} — hasta ≈ {{ gigabytes }} GB en la base de datos y en cada respaldo.
			</p>

			<NcButton
				:disabled="saving"
				variant="primary"
				class="estadistica-admin__field"
				@click="save">
				Guardar
			</NcButton>
		</NcSettingsSection>

		<NcSettingsSection
			name="Cifras REM cargadas"
			description="Cada año y serie del REM se carga completo y en segundo plano, desde el DEIS o
				desde un ZIP elegido en «Cargar un archivo a mano», junto con el diccionario de códigos de
				ese año. Si una carga falla, se sigue mostrando la anterior y aquí queda escrito por qué.">
			<p v-if="deis" class="estadistica-admin__hint">
				{{ deisText }}
			</p>

			<NcNoteCard v-if="deis && deis.errors" type="warning">
				<p>La última revisión del DEIS no pudo revisar todos los años. Lo ya cargado se sigue mostrando.</p>
				<p class="estadistica-admin__detail">
					{{ deis.errors }}
				</p>
			</NcNoteCard>

			<template v-if="forms">
				<p class="estadistica-admin__hint">
					Formularios del DEIS en uso: {{ formsText }}.
				</p>
				<NcNoteCard v-if="forms.error || forms.failures.length" type="warning">
					<p v-if="forms.error">
						{{ forms.error }}
					</p>
					<p v-for="failure in forms.failures" :key="failure.name" class="estadistica-admin__detail">
						{{ failure.name }} no está en uso. {{ failure.reason }}
					</p>
				</NcNoteCard>
			</template>

			<NcNoteCard v-if="ingestsFailed" type="error">
				{{ ingestsFailed }}
			</NcNoteCard>

			<p v-else-if="ingestsLoading" class="estadistica-admin__hint">
				Cargando…
			</p>

			<p v-else-if="ingests.length === 0" class="estadistica-admin__hint">
				Todavía no hay cifras REM cargadas.
			</p>

			<div v-else class="estadistica-admin__scroll">
				<table class="estadistica-admin__table">
					<thead>
						<tr>
							<th>Año</th>
							<th>Serie</th>
							<th>Origen</th>
							<th>Estado</th>
							<th>Fecha de corte</th>
							<th>Filas</th>
							<th>Sin descripción</th>
							<th>Último intento</th>
						</tr>
					</thead>
					<tbody>
						<template v-for="ingest in ingests" :key="`${ingest.anio}-${ingest.serie}`">
							<tr>
								<td>{{ ingest.anio }}</td>
								<td>{{ ingest.serie }}</td>
								<td>{{ origin(ingest) }}</td>
								<td>{{ status(ingest) }}</td>
								<td>{{ ingest.fechaCorte ?? '—' }}</td>
								<td>{{ count(ingest.rowCount) }}</td>
								<td>{{ unmapped(ingest) }}</td>
								<td>{{ when(ingest.lastAttempt) }}</td>
							</tr>
							<tr v-if="ingest.lastError || ingest.detail || labelsNote(ingest)">
								<td colspan="8" class="estadistica-admin__detail">
									<p v-if="ingest.lastError" class="estadistica-admin__error">
										{{ ingest.lastError }}
									</p>
									<p v-if="ingest.detail">
										{{ ingest.detail }}
									</p>
									<p v-if="labelsNote(ingest)">
										{{ labelsNote(ingest) }}
									</p>
								</td>
							</tr>
						</template>
					</tbody>
				</table>
			</div>

			<h3>Base de Establecimientos</h3>
			<p class="estadistica-admin__hint">
				{{ registerText }}
			</p>
		</NcSettingsSection>

		<NcSettingsSection
			name="Planillas del establecimiento"
			description="El formulario REM del DEIS que tu establecimiento llena cada mes (.xlsm o .xlsx),
				guardado en una carpeta de Archivos. La carpeta se revisa cada hora, y por cada serie y mes
				cuenta la planilla guardada más reciente: sus cifras reemplazan las del DEIS en la serie del
				establecimiento, y una celda en blanco queda sin informar. Los meses sin planilla, el país y
				los pares siguen siendo del DEIS.">
			<p class="estadistica-admin__hint">
				{{ planillas.folder === null
					? 'Todavía no hay una carpeta de planillas elegida.'
					: `Carpeta: «${planillas.folder}», en los archivos de ${planillas.owner}.` }}
			</p>

			<NcNoteCard v-if="planillas.error" type="warning">
				{{ planillas.error }}
			</NcNoteCard>

			<NcNoteCard v-if="planillaFailed" type="error">
				{{ planillaFailed }}
			</NcNoteCard>

			<NcNoteCard v-else-if="planillaChosen" type="success">
				Carpeta guardada. Sus planillas se leen en la próxima hora.
			</NcNoteCard>

			<div v-if="planillas.files.length > 0" class="estadistica-admin__scroll">
				<table class="estadistica-admin__table estadistica-admin__planillas">
					<thead>
						<tr>
							<th>Archivo</th>
							<th>Guardado</th>
							<th>Estado</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="file in planillas.files" :key="`${file.name}-${file.mtime}`">
							<td class="estadistica-admin__label">
								{{ file.name }}
							</td>
							<td>{{ when(file.mtime) }}</td>
							<td :class="{ 'estadistica-admin__error': file.state === 'rechazado' }">
								{{ planillaState(file) }}
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<NcButton
				:disabled="planillaChoosing"
				class="estadistica-admin__field"
				@click="pickPlanillaFolder">
				Elegir la carpeta en Archivos…
			</NcButton>
		</NcSettingsSection>

		<NcSettingsSection
			name="Archivos de la unidad"
			description="Una tabla que una unidad lleva en Archivos (CSV, o una hoja de un XLSX), con nombre propio, se
				vuelve una fuente que el equipo consulta. La primera fila es el encabezado, con una columna «mes», «periodo» o «fecha»; una
				columna con solo números o celdas en blanco se suma, y una celda en blanco queda sin informar. Un archivo
				que no tiene esa forma, o pasa de 50 MB, 1.000.000 filas o 50 columnas, se rechaza entero.">
			<NcNoteCard v-if="archivoFailed" type="error">
				{{ archivoFailed }}
			</NcNoteCard>

			<div v-if="archivos.length > 0" class="estadistica-admin__scroll">
				<table class="estadistica-admin__table estadistica-admin__archivos">
					<thead>
						<tr>
							<th>Fuente</th>
							<th>Archivo</th>
							<th>Guardado</th>
							<th>Cifras hasta</th>
							<th>Columnas</th>
							<th><span class="hidden-visually">Acciones</span></th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="archivo in archivos" :key="archivo.id">
							<td class="estadistica-admin__label">
								{{ archivo.nombre }}
							</td>
							<td>{{ archivo.path ?? 'El archivo ya no está.' }}</td>
							<td>{{ when(archivo.mtime) }}</td>
							<td>{{ archivo.fecha_corte ? monthName(archivo.fecha_corte) : 'Sin cifras' }}</td>
							<td :class="{ 'estadistica-admin__error': archivo.rechazo }">
								{{ archivo.rechazo ? refusalText(archivo) : columnsText(archivo) }}
							</td>
							<td>
								<NcButton
									:disabled="archivoSaving"
									:aria-label="`Leer ahora la fuente «${archivo.nombre}»`"
									@click="readArchivo(archivo)">
									Leer ahora
								</NcButton>
								<NcButton
									:disabled="archivoSaving"
									:aria-label="`Quitar la fuente «${archivo.nombre}»`"
									@click="confirmRemoveArchivo(archivo)">
									Quitar
								</NcButton>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<NcDialog
				v-if="archivoRemoving"
				open
				name="Quitar la fuente"
				:message="removeArchivoMessage"
				:buttons="[{ label: 'Cancelar' }, { label: 'Quitar la fuente', variant: 'error', callback: () => removeArchivo(archivoRemoving.archivo) }]"
				@update:open="archivoRemoving = null" />

			<NcTextField
				v-model="archivoNombre"
				class="estadistica-admin__field"
				label="Nombre de la fuente"
				:maxlength="100"
				:disabled="archivoSaving" />
			<NcButton
				:disabled="archivoSaving || archivoNombre.trim() === ''"
				class="estadistica-admin__field"
				@click="pickArchivo">
				Elegir el CSV o XLSX en Archivos…
			</NcButton>
			<template v-if="archivoHojas.length > 0">
				<NcSelect
					v-model="archivoHoja"
					class="estadistica-admin__field"
					inputLabel="Hoja"
					:options="archivoHojas"
					:clearable="false"
					:disabled="archivoSaving" />
				<NcButton
					:disabled="archivoSaving || archivoNombre.trim() === ''"
					class="estadistica-admin__field"
					@click="registerArchivo(archivoPath)">
					Registrar la hoja
				</NcButton>
			</template>
			<p class="estadistica-admin__hint">
				<a :href="sampleHref" download="ejemplo-archivo-de-la-unidad.csv">Descargar un archivo de ejemplo</a>
			</p>
		</NcSettingsSection>

		<NcSettingsSection
			name="Población inscrita validada (FONASA)"
			description="La población que FONASA valida cada año por establecimiento, edad y sexo: el
				denominador de varias Metas Sanitarias. FONASA no la publica en un archivo que se pueda
				descargar solo, así que se carga a mano: el CSV «Inscritos APS» que exporta su reporte, o
				las cifras de tu establecimiento escritas aquí.">
			<p v-if="piv.cortes.length === 0" class="estadistica-admin__hint">
				Todavía no hay ningún corte de FONASA cargado. Elige el CSV en «Cargar un archivo a mano»,
				más abajo.
			</p>

			<ul v-else class="estadistica-admin__hint">
				<li v-for="corte in piv.cortes" :key="corte.corte">
					Corte al {{ corteText(corte.corte) }}: {{ count(corte.establishments) }} establecimientos,
					{{ count(corte.inscritos) }} inscritos con tramo de edad, cargado el {{ when(corte.loadedAt) }}.
				</li>
			</ul>

			<h3>Población de tu establecimiento</h3>
			<p v-if="!piv.local" class="estadistica-admin__hint">
				Sin un establecimiento configurado no hay población propia que escribir.
			</p>

			<template v-else>
				<p class="estadistica-admin__hint">
					Escribe la población inscrita de tu establecimiento (código DEIS {{ piv.local.deisCode }})
					cuando FONASA todavía no la entrega, o para corregirla. Una casilla en blanco usa la cifra
					de FONASA, la que se ve en gris. Lo escrito reemplaza a FONASA solo para tu establecimiento:
					el país y los pares siguen con las cifras de FONASA.
				</p>

				<NcNoteCard v-if="pivFailed" type="error">
					{{ pivFailed }}
				</NcNoteCard>

				<NcNoteCard v-else-if="pivSaved" type="success">
					Guardado.
				</NcNoteCard>

				<label class="estadistica-admin__field estadistica-admin__year">
					Corte al 31 de diciembre de
					<input
						v-model="pivYear"
						type="number"
						:min="yearWindow.earliest"
						:max="yearWindow.currentYear"
						:disabled="pivSaving">
				</label>

				<div class="estadistica-admin__scroll">
					<table class="estadistica-admin__table">
						<thead>
							<tr>
								<th>Tramo de edad</th>
								<th v-for="sex in sexes" :key="sex.id">
									{{ sex.label }}
								</th>
							</tr>
						</thead>
						<tbody>
							<tr v-for="band in bands" :key="band.edad">
								<th scope="row" class="estadistica-admin__label">
									{{ band.label }}
								</th>
								<td v-for="sex in sexes" :key="sex.id">
									<input
										v-model="pivCells[cellKey(band.edad, sex.id)]"
										type="number"
										min="0"
										step="1"
										class="estadistica-admin__cell"
										:aria-label="`${sex.label} de ${band.label}`"
										:placeholder="fonasaOf(band.edad, sex.id)"
										:disabled="pivSaving">
								</td>
							</tr>
						</tbody>
					</table>
				</div>

				<NcButton
					:disabled="pivSaving"
					variant="primary"
					class="estadistica-admin__field"
					@click="savePiv">
					Guardar
				</NcButton>
			</template>
		</NcSettingsSection>

		<NcSettingsSection
			name="Metas Sanitarias"
			description="Las metas de cada año, con sus rutas en el REM: la aplicación trae las de 2026, y
				las de un año nuevo se cargan como un archivo en «Cargar un archivo a mano». Aquí se escribe lo
				que tu establecimiento comprometió.">
			<p v-if="resumen && resumen.builtAt" class="estadistica-admin__hint">
				El Resumen en uso se calculó el {{ when(resumen.builtAt) }}. Se calcula de nuevo en segundo plano
				después de cada carga de cifras REM o de metas, y de cada cambio en lo comprometido o en la
				población de tu establecimiento.
			</p>
			<NcNoteCard v-if="resumen && resumen.error" type="error">
				No se pudo volver a calcular el Resumen: {{ resumen.error }}
				{{ resumen.builtAt ? 'Sigue en uso el anterior.' : '' }}
			</NcNoteCard>
			<p v-if="!metasOfYear" class="estadistica-admin__hint">
				Todavía no hay metas cargadas.
			</p>

			<template v-else>
				<label class="estadistica-admin__field estadistica-admin__year">
					Metas de
					<select v-model="metasYear" :disabled="metasSaving">
						<option v-for="year in metas.years" :key="year.anio" :value="year.anio">
							{{ year.anio }}
						</option>
					</select>
				</label>
				<p class="estadistica-admin__hint">
					{{ metasOfYear.nombre }}, versión {{ metasOfYear.version }}, cargadas el {{ when(metasOfYear.loadedAt) }}
				</p>

				<p v-if="!metas.local" class="estadistica-admin__hint">
					Sin un establecimiento configurado no hay metas propias que comprometer.
				</p>

				<template v-else>
					<p class="estadistica-admin__hint">
						Lo que comprometió tu establecimiento (código DEIS {{ metas.local.deisCode }}) para
						{{ metasYear }}: la meta comprometida de cada una, en porcentaje; el denominador de las que
						cuentan personas: en las que lo escribe el centro (Metas II, III y IV de 2027) y en las de
						rango de edad que corta los tramos de FONASA, solo así tienen denominador; en las demás, cuando
						se comprometió otro que la población inscrita de FONASA; y el
						cumplimiento de las que se informan a mano. Una casilla en blanco no compromete nada.
					</p>

					<NcNoteCard v-if="metasFailed" type="error">
						{{ metasFailed }}
					</NcNoteCard>

					<NcNoteCard v-else-if="metasSaved" type="success">
						Guardado.
					</NcNoteCard>

					<div class="estadistica-admin__scroll">
						<table class="estadistica-admin__table">
							<thead>
								<tr>
									<th>Meta</th>
									<th>Meta nacional</th>
									<th>Meta comprometida (%)</th>
									<th>Denominador comprometido</th>
									<th>Cumplimiento (%)</th>
								</tr>
							</thead>
							<tbody>
								<tr v-for="meta in metasOfYear.indicadores" :key="meta.codigo">
									<th scope="row" class="estadistica-admin__label estadistica-admin__goal">
										Meta {{ meta.codigo }}: {{ meta.nombre }}
									</th>
									<td>{{ count(meta.metaNacional) }} %</td>
									<td v-for="field in COMMITTED" :key="field.id">
										<input
											v-if="field.applies(meta)"
											v-model="commitments[meta.codigo][field.id]"
											type="number"
											min="0"
											:max="field.max"
											step="any"
											class="estadistica-admin__cell"
											:aria-label="`${field.label} de la Meta ${meta.codigo}`"
											:disabled="metasSaving">
									</td>
								</tr>
							</tbody>
						</table>
					</div>

					<NcButton
						:disabled="metasSaving"
						variant="primary"
						class="estadistica-admin__field"
						@click="saveGoals">
						Guardar
					</NcButton>
				</template>
			</template>
		</NcSettingsSection>

		<NcSettingsSection
			name="Cargar un archivo a mano"
			description="Para lo que esta instalación no descarga sola: sube el archivo a Archivos y
				elígelo aquí. Se revisa al momento, y un archivo que no sea uno de estos cuatro se rechaza sin
				guardar nada.">
			<ul class="estadistica-admin__hint">
				<li>
					El ZIP de cifras REM que publica el DEIS (por ejemplo «SERIE_REM_2024.zip»): se carga en
					segundo plano, igual que una descarga automática.
				</li>
				<li>La «Base de Establecimientos» del DEIS (.xlsx): queda en uso de inmediato.</li>
				<li>El CSV «Inscritos APS» que exporta el reporte de FONASA: queda en uso de inmediato.</li>
				<li>
					Un archivo de Metas Sanitarias (.json), como el que la aplicación trae para 2026: crea o
					reemplaza las metas de su año, y lo comprometido para ese año se mantiene.
				</li>
			</ul>

			<NcNoteCard v-if="dropFailed" type="error">
				{{ dropFailed }}
			</NcNoteCard>

			<NcNoteCard v-else-if="dropped && dropped.piv" type="success">
				{{ pivDroppedText }}
			</NcNoteCard>

			<NcNoteCard v-else-if="dropped && dropped.metas" type="success">
				{{ metasDroppedText }}
			</NcNoteCard>

			<NcNoteCard v-else-if="dropped && dropped.establecimientos !== undefined" type="success">
				Recibida la Base de Establecimientos: {{ count(dropped.establecimientos) }} establecimientos,
				ya en uso.
			</NcNoteCard>

			<NcNoteCard v-else-if="dropped" type="success">
				Recibido: cifras de {{ dropped.anio }} ({{ seriesText(dropped.series) }}). Se cargan en
				segundo plano, una serie por hora.
			</NcNoteCard>

			<NcButton
				:disabled="dropping"
				class="estadistica-admin__field"
				@click="pickZip">
				{{ dropping ? 'Revisando el archivo…' : 'Elegir un archivo en Archivos…' }}
			</NcButton>
		</NcSettingsSection>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { messageFrom, warnError } from './api.js'
import { monthName } from './aps/dates.js'
import { refusalText } from './query.js'

/**
 * Upper bound per year of national Serie A + P in the lean typed table
 * (research, 2025 A+P = 6.83M rows ≈ 1.08 GB with its indexes). Older years
 * are smaller, so the estimate errs on the side of the disk.
 */
const GB_PER_YEAR = 1.1

/** FONASA's age bands by their first year (PivReader::BANDS). */
const BANDS = [
	{ edad: 0, label: '0 a 9 años' },
	{ edad: 10, label: '10 a 19 años' },
	{ edad: 20, label: '20 a 29 años' },
	{ edad: 30, label: '30 a 39 años' },
	{ edad: 40, label: '40 a 49 años' },
	{ edad: 50, label: '50 a 59 años' },
	{ edad: 60, label: '60 a 69 años' },
	{ edad: 70, label: '70 a 79 años' },
	{ edad: 80, label: '80 a más años' },
]

/** The sexes a figure can be typed for (PivImporter::TYPED_SEXES). */
const SEXES = [
	{ id: 'M', label: 'Mujeres' },
	{ id: 'H', label: 'Hombres' },
]

const cellKey = (edad, sexo) => `${edad}-${sexo}`

/** An Archivo de la unidad as Excel in es-CL saves it: a month column, a dimension, two columns of números. */
const SAMPLE = [
	'mes;sector;controles;inasistencias',
	'2026-01;Norte;120;8',
	'2026-01;Sur;95;',
	'2026-02;Norte;131;5',
	'2026-02;Sur;102;4',
].join('\r\n') + '\r\n'

/**
 * What a commitment holds (Goals::commit): a percent for every meta, people for
 * a meta counted over people or only against a commitment, a percent typed for
 * a manual one.
 */
const COMMITTED = [
	{ id: 'meta', label: 'Meta comprometida', max: 100, applies: () => true },
	{ id: 'denominador', label: 'Denominador comprometido', max: null, applies: (meta) => meta.base === 'poblacion' || meta.base === 'comprometido' },
	{ id: 'cumplimiento', label: 'Cumplimiento', max: 100, applies: (meta) => meta.manual },
]

/** Every typed cell of the grid, empty. */
function emptyCells() {
	return Object.fromEntries(BANDS.flatMap((band) => SEXES.map((sex) => [cellKey(band.edad, sex.id), ''])))
}

export default {
	name: 'AdminSettings',

	components: { NcButton, NcDialog, NcNoteCard, NcSelect, NcSettingsSection, NcTextField },

	data() {
		const yearWindow = loadState('estadistica', 'window')
		return {
			yearWindow,
			firstYear: String(yearWindow.firstYear),
			saving: false,
			saved: false,
			failed: '',
			ingests: [],
			dictionaries: [],
			register: null,
			deis: null,
			forms: null,
			ingestsLoading: true,
			ingestsFailed: '',
			dropping: false,
			dropped: null,
			dropFailed: '',
			planillas: { folder: null, owner: null, error: null, files: [] },
			planillaChoosing: false,
			planillaChosen: false,
			planillaFailed: '',
			archivos: [],
			archivoNombre: '',
			// The XLSX picked and its sheets, until one is registered; empty for a CSV.
			archivoPath: '',
			archivoHojas: [],
			archivoHoja: '',
			archivoSaving: false,
			archivoFailed: '',
			/** The Archivo de la unidad «Quitar» asks about and the preguntas that ask it, or null when its dialog is closed. */
			archivoRemoving: null,
			piv: { cortes: [], local: null },
			pivYear: String(yearWindow.currentYear - 1),
			pivCells: emptyCells(),
			pivSaving: false,
			pivSaved: false,
			pivFailed: '',
			bands: BANDS,
			sexes: SEXES,
			metas: { years: [], local: null },
			metasYear: null,
			commitments: {},
			metasSaving: false,
			metasSaved: false,
			metasFailed: '',
			resumen: null,
			COMMITTED,
		}
	},

	computed: {
		removeArchivoMessage() {
			const { archivo, preguntas } = this.archivoRemoving
			return preguntas.length === 0
				? `¿Quitar la fuente «${archivo.nombre}» y sus cifras? Ninguna pregunta la consulta.`
				: `¿Quitar la fuente «${archivo.nombre}» y sus cifras? Estas preguntas la consultan, y dirán «La fuente ya no existe.»: ${preguntas.map((p) => `«${p.titulo}»`).join(', ')}.`
		},

		/** A file of the shape ArchivoReader reads, for a unit to copy. */
		sampleHref() {
			return `data:text/csv;charset=utf-8,${encodeURIComponent(SAMPLE)}`
		},

		years() {
			const first = Number.parseInt(this.firstYear, 10)
			return Number.isNaN(first) ? 0 : Math.max(0, this.yearWindow.currentYear - first + 1)
		},

		span() {
			return this.years === 1 ? '1 año' : `${this.years} años`
		},

		gigabytes() {
			return (this.years * GB_PER_YEAR).toLocaleString('es-CL', { maximumFractionDigits: 1 })
		},

		registerText() {
			if (!this.register || this.register.rows === 0) {
				return 'Todavía no se ha cargado: sin ella las cifras no se pueden comparar con establecimientos parecidos. Se descarga del DEIS en la revisión diaria, o puedes elegirla aquí abajo.'
			}
			const source = this.register.origin === 'deis'
				? `la ${this.register.year} del DEIS`
				: 'la elegida a mano'
			return `En uso ${source}: ${this.count(this.register.rows)} establecimientos, cargada el ${this.when(this.register.loadedAt)}.`
		},

		deisText() {
			if (!this.deis.online) {
				return 'Esta instalación está configurada sin acceso a internet, así que no consulta el DEIS: las cifras se cargan solo desde un ZIP elegido aquí.'
			}
			const cadence = 'El DEIS se revisa una vez al día, y cada año nuevo o modificado se carga en segundo plano.'
			return this.deis.checkedAt
				? `Última revisión del DEIS: ${this.when(this.deis.checkedAt)}. ${cadence}`
				: `El DEIS se revisará dentro de la próxima hora. ${cadence}`
		},

		formsText() {
			return this.forms.inUse
				.map(({ serie, name }) => `Serie ${serie}, ${name ?? 'ninguno'}`)
				.join('; ')
		},

		/** The metas the commitments grid shows. */
		metasOfYear() {
			return this.metas.years.find((year) => year.anio === this.metasYear) ?? null
		},

		/** The corte the grid shows: 31 December of the chosen year. */
		pivCorte() {
			return `${Number.parseInt(this.pivYear, 10) || 0}-12-31`
		},

		metasDroppedText() {
			const { anio, version, indicadores } = this.dropped.metas
			return `Recibidas las metas de ${anio} (versión ${version}): ${indicadores === 1 ? '1 meta' : `${indicadores} metas`}, ya en uso.`
		},

		pivDroppedText() {
			const piv = this.dropped.piv
			const unaged = piv.unknownAge > 0
				? ` ${this.count(piv.unknownAge)} inscritos sin tramo de edad no entran en ningún denominador.`
				: ''
			return `Recibida la población inscrita de FONASA, corte al ${piv.cortes.map(this.corteText).join(', ')}: `
				+ `${this.count(piv.establishments)} establecimientos, ${this.count(piv.inscritos)} inscritos, ya en uso.${unaged}`
		},
	},

	watch: {
		pivCorte() {
			this.pivSaved = false
			this.fillPivCells()
		},

		metasYear() {
			this.metasSaved = false
			this.fillCommitments()
		},
	},

	mounted() {
		this.loadIngests()
	},

	methods: {
		async save() {
			const warning = this.narrowingText(Number.parseInt(this.firstYear, 10) || 0)
			if (warning && !window.confirm(warning)) {
				return
			}
			this.saving = true
			this.saved = false
			this.failed = ''
			try {
				const { data } = await axios.put(
					generateUrl('/apps/estadistica/admin/window'),
					{ firstYear: Number.parseInt(this.firstYear, 10) || 0 },
				)
				this.yearWindow = data
				this.firstYear = String(data.firstYear)
				this.saved = true
				// The save moved the next DEIS check up to the coming hour.
				await this.loadIngests()
			} catch (error) {
				warnError('could not save the year window', error)
				this.failed = await messageFrom(error, 'No se pudo guardar. Revisa la conexión e inténtalo de nuevo.')
			} finally {
				this.saving = false
			}
		},

		/**
		 * What a later first year lets go of, once the job acts on it: the years
		 * before it already loaded, and what of them still waits to load (a ZIP
		 * picked by hand included). Empty when nothing is let go.
		 *
		 * @param first
		 */
		narrowingText(first) {
			const leaving = this.ingests.filter((ingest) => ingest.anio < first)
			if (leaving.length === 0) {
				return ''
			}
			const years = [...new Set(leaving.map((ingest) => ingest.anio))].sort((a, b) => a - b)
			const listed = years.length === 1 ? String(years[0]) : `${years.slice(0, -1).join(', ')} y ${years.at(-1)}`
			const waiting = leaving.some((ingest) => ingest.pending) ? ', y lo que espera cargarse de esos años' : ''
			return `Al empezar en ${first} se quitarán las cifras REM de ${listed}${waiting}. ¿Guardar igual?`
		},

		origin(ingest) {
			return { deis: 'DEIS', archivo: 'Archivo cargado a mano' }[ingest.origin] ?? '—'
		},

		async loadIngests() {
			this.ingestsFailed = ''
			try {
				const { data } = await axios.get(generateUrl('/apps/estadistica/admin/ingests'))
				this.ingests = data.ingests
				this.dictionaries = data.dictionaries
				this.register = data.register
				this.deis = data.deis
				this.forms = data.forms
				this.planillas = data.planillas
				this.archivos = data.archivos
				this.piv = data.piv
				this.fillPivCells()
				this.metas = data.metas
				this.pickMetasYear()
				this.fillCommitments()
				this.resumen = data.resumen
			} catch (error) {
				warnError('could not read the ingest state', error)
				this.ingestsFailed = await messageFrom(error, 'No se pudo leer el estado de las cargas. Recarga la página.')
			} finally {
				this.ingestsLoading = false
			}
		},

		/**
		 * The platform's own file picker, which hands back a PATH: nothing is
		 * read in the browser and nothing is uploaded again (territorio #104).
		 *
		 * ponytail: `OC.dialogs.filepicker`, which Nextcloud 34 still ships, so
		 * no new dependency. The upgrade path, if core drops `OC.dialogs`, is
		 * `@nextcloud/dialogs`. No mimetype filter: the server tells a zip from
		 * FONASA's CSV by their bytes, and says in Spanish what is wrong with
		 * anything else.
		 */
		pickZip() {
			if (!window.OC?.dialogs?.filepicker) {
				this.dropFailed = 'Esta versión de Nextcloud no ofrece el selector de archivos.'
				return
			}

			window.OC.dialogs.filepicker(
				'Elegir un archivo del DEIS, de FONASA o de metas',
				(path) => this.drop(path),
				false,
				[],
				true,
			)
		},

		async drop(path) {
			this.dropping = true
			this.dropped = null
			this.dropFailed = ''
			try {
				const { data } = await axios.post(generateUrl('/apps/estadistica/admin/drop'), { path })
				this.dropped = data
				await this.loadIngests()
				if (data.metas) {
					this.metasYear = data.metas.anio
				}
			} catch (error) {
				warnError('could not hand over the file', error)
				this.dropFailed = await messageFrom(error, 'No se pudo recibir el archivo. Revisa la conexión e inténtalo de nuevo.')
			} finally {
				this.dropping = false
			}
		},

		/** The platform's picker, folders only: like pickZip, it hands back a path. */
		pickPlanillaFolder() {
			if (!window.OC?.dialogs?.filepicker) {
				this.planillaFailed = 'Esta versión de Nextcloud no ofrece el selector de archivos.'
				return
			}

			window.OC.dialogs.filepicker(
				'Elegir la carpeta de las planillas',
				(path) => this.choosePlanillaFolder(path),
				false,
				['httpd/unix-directory'],
				true,
				window.OC.dialogs.FILEPICKER_TYPE_CHOOSE,
			)
		},

		async choosePlanillaFolder(path) {
			this.planillaChoosing = true
			this.planillaChosen = false
			this.planillaFailed = ''
			try {
				const { data } = await axios.put(generateUrl('/apps/estadistica/admin/planillas'), { path })
				this.planillas = data
				this.planillaChosen = true
			} catch (error) {
				warnError('could not choose the planilla folder', error)
				this.planillaFailed = await messageFrom(error, 'No se pudo guardar la carpeta. Revisa la conexión e inténtalo de nuevo.')
			} finally {
				this.planillaChoosing = false
			}
		},

		/** The platform's picker, files only: like pickZip, it hands back a path. */
		pickArchivo() {
			if (!window.OC?.dialogs?.filepicker) {
				this.archivoFailed = 'Esta versión de Nextcloud no ofrece el selector de archivos.'
				return
			}

			window.OC.dialogs.filepicker(
				'Elegir el CSV o XLSX de la unidad',
				(path) => (path.toLowerCase().endsWith('.xlsx') ? this.listHojas(path) : this.registerArchivo(path)),
				false,
				[],
				true,
			)
		},

		/**
		 * The picked XLSX's sheets (Archivos::sheets), its first chosen.
		 *
		 * @param path
		 */
		async listHojas(path) {
			this.archivoFailed = ''
			this.archivoHojas = []
			try {
				const { data } = await axios.get(generateUrl('/apps/estadistica/admin/archivos/hojas'), { params: { path } })
				this.archivoPath = path
				this.archivoHojas = data
				this.archivoHoja = data[0] ?? ''
			} catch (error) {
				warnError('could not list the sheets', error)
				this.archivoFailed = await messageFrom(error, 'No se pudieron leer las hojas del archivo. Revisa la conexión e inténtalo de nuevo.')
			}
		},

		async registerArchivo(path) {
			await this.changeArchivos(
				() => axios.post(generateUrl('/apps/estadistica/admin/archivos'), { path, nombre: this.archivoNombre, hoja: this.archivoHoja }),
				'could not register the archivo',
				'No se pudo registrar el archivo. Revisa la conexión e inténtalo de nuevo.',
			)
			if (!this.archivoFailed) {
				this.archivoNombre = ''
				this.archivoHojas = []
			}
		},

		async readArchivo(archivo) {
			await this.changeArchivos(
				() => axios.post(generateUrl('/apps/estadistica/admin/archivos/{id}/leer', { id: archivo.id })),
				'could not read the archivo',
				'No se pudo leer el archivo. Revisa la conexión e inténtalo de nuevo.',
			)
		},

		/**
		 * The preguntas asking `archivo` read afresh, so the dialog names every one that asks it now.
		 *
		 * @param archivo
		 */
		async confirmRemoveArchivo(archivo) {
			this.archivoFailed = ''
			try {
				const preguntas = (await axios.get(generateUrl('/apps/estadistica/admin/archivos/{id}/preguntas', { id: archivo.id }))).data
				this.archivoRemoving = { archivo, preguntas }
			} catch (error) {
				warnError('could not read the preguntas of an archivo', error)
				this.archivoFailed = await messageFrom(error, 'No se pudieron leer las preguntas de la fuente. Revisa la conexión e inténtalo de nuevo.')
			}
		},

		async removeArchivo(archivo) {
			await this.changeArchivos(
				() => axios.delete(generateUrl('/apps/estadistica/admin/archivos/{id}', { id: archivo.id })),
				'could not remove the archivo',
				'No se pudo quitar la fuente. Revisa la conexión e inténtalo de nuevo.',
			)
		},

		/**
		 * One write to the Archivos de la unidad, which answers their list (Archivos::status).
		 *
		 * @param request
		 * @param what
		 * @param fallback
		 */
		async changeArchivos(request, what, fallback) {
			this.archivoSaving = true
			this.archivoFailed = ''
			try {
				this.archivos = (await request()).data
			} catch (error) {
				warnError(what, error)
				this.archivoFailed = await messageFrom(error, fallback)
			} finally {
				this.archivoSaving = false
			}
		},

		monthName,
		refusalText,

		columnsText(archivo) {
			const sums = archivo.numericas.length === 0 ? 'ninguna columna de números' : `suma ${archivo.numericas.join(', ')}`
			return archivo.dimensiones.length === 0 ? `${sums}.` : `${sums}; por ${archivo.dimensiones.join(', ')}.`
		},

		planillaState(file) {
			if (file.state === 'rechazado') {
				return `Rechazada: ${file.error}`
			}
			const month = `Serie ${file.serie}, ${monthName(`${file.anio}-${String(file.mes).padStart(2, '0')}`)}`
			return file.state === 'leido' ? `Leída: ${month}` : `Reemplazada por una más reciente de la ${month}`
		},

		status(ingest) {
			if (ingest.pending) {
				return 'En cola'
			}
			if (ingest.rowCount === 0) {
				return ingest.lastError ? 'Con error' : 'Sin datos'
			}
			return ingest.incomplete ? 'Incompleto' : 'Cargado'
		},

		dictionaryOf(ingest) {
			return this.dictionaries.find((dictionary) => dictionary.anio === ingest.anio && dictionary.serie === ingest.serie) ?? null
		},

		unmapped(ingest) {
			const dictionary = this.dictionaryOf(ingest)
			return dictionary && ingest.rowCount > 0 ? this.count(dictionary.unmapped) : '—'
		},

		/**
		 * Whose labels the figures read, when they are not the year's own, and why.
		 *
		 * @param ingest
		 */
		labelsNote(ingest) {
			const dictionary = this.dictionaryOf(ingest)
			if (!dictionary) {
				return ''
			}
			if (dictionary.error) {
				return `Diccionario: ${dictionary.error}`
			}
			if (dictionary.labelsFrom === null) {
				return 'No hay diccionario de este año ni de uno posterior: sus códigos usan las etiquetas de un año anterior o se muestran «sin descripción».'
			}
			if (dictionary.labelsFrom !== ingest.anio) {
				return `Este año no trae un diccionario que se pueda leer: sus códigos usan las etiquetas del diccionario de ${dictionary.labelsFrom}.`
			}
			return ''
		},

		cellKey,

		/** This install's establishment's figures for the corte the grid shows. */
		cellsOfCorte() {
			return (this.piv.local?.cells ?? []).filter((cell) => cell.corte === this.pivCorte)
		},

		/**
		 * FONASA's figure for a cell, shown in gray where nothing is typed.
		 *
		 * @param edad
		 * @param sexo
		 */
		fonasaOf(edad, sexo) {
			const cell = this.cellsOfCorte().find((c) => c.edad === edad && c.sexo === sexo)
			return cell && cell.fonasa !== null ? this.count(cell.fonasa) : '—'
		},

		/** The grid, from what is typed for the corte it shows. */
		fillPivCells() {
			const cells = emptyCells()
			for (const cell of this.cellsOfCorte()) {
				const key = cellKey(cell.edad, cell.sexo)
				if (cell.manual !== null && key in cells) {
					cells[key] = String(cell.manual)
				}
			}
			this.pivCells = cells
		},

		/**
		 * Sends the typed cells, and only those: a blank one is FONASA's.
		 * The server replaces what was typed for the corte with exactly this.
		 */
		async savePiv() {
			this.pivSaved = false
			this.pivFailed = ''
			const cells = []
			for (const band of BANDS) {
				for (const sex of SEXES) {
					const typed = String(this.pivCells[cellKey(band.edad, sex.id)] ?? '').trim()
					if (typed === '') {
						continue
					}
					if (!/^\d+$/.test(typed)) {
						this.pivFailed = `${sex.label} de ${band.label}: escribe un número entero, o deja la casilla en blanco.`
						return
					}
					cells.push({ edad: band.edad, sexo: sex.id, inscritos: Number.parseInt(typed, 10) })
				}
			}

			this.pivSaving = true
			try {
				const { data } = await axios.put(
					generateUrl('/apps/estadistica/admin/piv'),
					{ year: Number.parseInt(this.pivYear, 10) || 0, cells },
				)
				this.piv = data
				this.fillPivCells()
				this.pivSaved = true
			} catch (error) {
				warnError('could not save the PIV figures', error)
				this.pivFailed = await messageFrom(error, 'No se pudo guardar. Revisa la conexión e inténtalo de nuevo.')
			} finally {
				this.pivSaving = false
			}
		},

		/**
		 * The year the grid opens on: the one shown, while it is still loaded;
		 * else the newest up to this year, as GET indicadores picks it.
		 */
		pickMetasYear() {
			const years = this.metas.years.map((year) => year.anio)
			if (!years.includes(this.metasYear)) {
				this.metasYear = years.find((year) => year <= this.yearWindow.currentYear) ?? years[0] ?? null
			}
		},

		/** The grid, from what was committed for the year it shows. */
		fillCommitments() {
			const saved = (this.metas.local?.commitments ?? []).filter((commitment) => commitment.anio === this.metasYear)
			this.commitments = Object.fromEntries((this.metasOfYear?.indicadores ?? []).map((meta) => {
				const commitment = saved.find((c) => c.codigo === meta.codigo)
				return [meta.codigo, Object.fromEntries(COMMITTED.map((field) => [field.id, commitment?.[field.id] ?? '']))]
			}))
		},

		/**
		 * Sends the metas with something typed, and only those: the server
		 * replaces the year's commitments with exactly this.
		 */
		async saveGoals() {
			this.metasSaved = false
			this.metasFailed = ''
			const commitments = []
			for (const meta of this.metasOfYear.indicadores) {
				const commitment = { codigo: meta.codigo }
				for (const field of COMMITTED) {
					const typed = String(this.commitments[meta.codigo]?.[field.id] ?? '').trim()
					if (typed === '' || !field.applies(meta)) {
						continue
					}
					const value = Number(typed)
					if (!Number.isFinite(value) || value < 0 || (field.max !== null && value > field.max)) {
						this.metasFailed = `${field.label} de la Meta ${meta.codigo}: escribe un número de 0${field.max === null ? ' para arriba' : ` a ${field.max}`}, o deja la casilla en blanco.`
						return
					}
					commitment[field.id] = value
				}
				if (Object.keys(commitment).length > 1) {
					commitments.push(commitment)
				}
			}

			this.metasSaving = true
			try {
				const { data } = await axios.put(generateUrl('/apps/estadistica/admin/goals'), { year: this.metasYear, commitments })
				this.metas = data
				this.fillCommitments()
				this.metasSaved = true
			} catch (error) {
				warnError('could not save the commitments', error)
				this.metasFailed = await messageFrom(error, 'No se pudo guardar. Revisa la conexión e inténtalo de nuevo.')
			} finally {
				this.metasSaving = false
			}
		},

		/**
		 * 2025-12-31 as FONASA writes it: 31-12-2025.
		 *
		 * @param corte
		 */
		corteText(corte) {
			return corte.split('-').reverse().join('-')
		},

		seriesText(series) {
			return series.map((serie) => `Serie ${serie}`).join(' y ')
		},

		count(n) {
			return n.toLocaleString('es-CL')
		},

		when(seconds) {
			return seconds ? new Date(seconds * 1000).toLocaleString('es-CL') : '—'
		},
	},
}
</script>

<style scoped>
.estadistica-admin__field {
	margin-top: 12px;
}

.estadistica-admin__hint {
	margin-top: 8px;
	color: var(--color-text-maxcontrast);
}

.estadistica-admin__table {
	margin-top: 8px;
	border-collapse: collapse;
}

.estadistica-admin__table th,
.estadistica-admin__table td {
	padding: 4px 12px 4px 0;
	text-align: start;
}

.estadistica-admin__detail {
	white-space: pre-line;
	color: var(--color-text-maxcontrast);
}

.estadistica-admin__error {
	color: var(--color-error-text);
}

.estadistica-admin__year input {
	width: 7em;
	margin-inline-start: 8px;
}

.estadistica-admin__cell {
	width: 8em;
}

/* The settings page keeps a table's text on one line: a table's labels wrap,
   and on a phone what is left scrolls inside its section, never the page. */
.estadistica-admin__scroll {
	overflow-x: auto;
}

.estadistica-admin__label {
	white-space: normal;
}

.estadistica-admin__goal {
	min-width: 12em;
}
</style>
