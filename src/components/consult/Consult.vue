<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	«Consultar el REM»: any hoja and sección of DEIS's form with our centre's
	figures in it. On the left, a tab per serie and its hojas; an open hoja shows
	its secciones, in grey the ones with no figure. On the right, the sección at
	its newest date with a figure, and a slider through every date. Each date is
	read in the form of its year: the list and the table change with it.

	The address says what is open: #/rem/<serie>/<hoja>/<sección>, then the date
	once the person chose one, or a year alone, and last the year of the form
	that gives the sección its name when it is not the date's own. A year alone
	is read at the serie's last date up to it; twice, in its own form, which may
	have no figure yet. A sección and a movement of the slider are a history
	entry each.

	«Comparar años» sets one column of the sección side by side in several years,
	in the form of the newest of them. In the place of the date, its address has
	comparar/<years>/<month>, always the year of the form that gives the sección
	its name, and last the column, by its number in that form. Each choice is a
	history entry.

	A row of the sección opens its own page, on the whole width, with the same
	slider. Its address has fila/<row> before the date: the row's código or, for
	one with none, its number in the form that names the sección. It compares
	years too, those of its sección: both go from one to the other with the years,
	the month and the column, which are in the address of the two.

	Where the months of some cell may be added, «Desde enero» shows in the four
	what the year's months add up to the one chosen. It is the last word of the
	address, desde-enero, which stays for the next place: one whose months are not
	added shows the month.

	Over all that, a question in plain words (POST rem/buscar). The row clearly
	better than the rest opens at once, with the others that fit under it; else
	the rows that fit take the place of the sección, at #/rem/buscar. No address
	has the question: its text and its answer last while the page is open.

	Under the table, and under a row, the foot says its place in the form, its dates and
	where their figures come from. «Planilla» opens the centre's file, when what is on
	screen is of one alone and the server gives its link. «Excel» saves what is on
	screen as a file the server makes of the same answers (GET rem/excel): the page
	sends what is open and what its controls chose, and no figure.

	«Qué dice el manual» opens what DEIS's manual says of the sección, in it and in
	its rows' pages: GET rem/manual, asked for when it is opened.

	What the question sets of the row is said under the box and is in the row's
	address as any other choice: its date, its years or desde-enero and, after
	them, marcar/<what to mark in its columns>, which stays while that row is open.
-->
<template>
	<template v-if="index">
		<SearchBox
			v-model:text="question"
			class="estadistica-pinned estadistica-off-paper"
			:isAsking="isAsking"
			@ask="ask" />
		<div class="estadistica-consult__leido estadistica-pinned estadistica-off-paper" role="status">
			<span class="hidden-visually">{{ foundWords }}</span>
			<p v-if="readWords">
				{{ readWords }}
			</p>
		</div>
		<NcNoteCard v-if="unanswered" class="estadistica-pinned estadistica-off-paper" :type="unanswered.type">
			{{ unanswered.text }}
		</NcNoteCard>
	</template>

	<NcNoteCard v-if="failed" type="error">
		{{ failed }}
	</NcNoteCard>

	<div v-else-if="!index" class="estadistica-consult__wait">
		<Spinner label="Cargando el REM…" />
	</div>

	<section v-else class="estadistica-consult estadistica-holds-table">
		<PlaceSelects
			v-show="!row"
			class="estadistica-pinned estadistica-off-paper"
			:series="index.series"
			:hoja="named.hoja"
			:isOpen="isOpen"
			@open="openSeccion" />
		<div
			v-show="!row"
			class="estadistica-consult__list estadistica-off-paper"
			role="group"
			aria-label="Hojas del REM">
			<div class="estadistica-consult__series" role="group" aria-label="Serie">
				<NcButton
					v-for="one in index.series"
					:key="one.serie"
					:aria-label="`Serie ${one.serie}`"
					:aria-pressed="one.serie === serie ? 'true' : 'false'"
					:variant="one.serie === serie ? 'primary' : 'tertiary'"
					@click="serie = one.serie">
					{{ one.serie }}
				</NcButton>
			</div>
			<p class="estadistica-consult__hint">
				Serie {{ serie }} de {{ index.anio }}. En gris, secciones sin informar.
			</p>
			<ul ref="hojas" class="estadistica-consult__hojas">
				<li v-for="one in hojas" :key="one.hoja">
					<NcButton
						class="estadistica-consult__hoja"
						alignment="start"
						variant="tertiary"
						wide
						:aria-expanded="opened === one.hoja ? 'true' : 'false'"
						@click="opened = opened === one.hoja ? '' : one.hoja">
						<strong>{{ one.hoja }}</strong>
						<span>{{ hojaTitle(one.titulo) }}</span>
					</NcButton>
					<ul v-if="opened === one.hoja">
						<li v-for="part in one.secciones" :key="part.seccion">
							<NcButton
								class="estadistica-consult__seccion"
								alignment="start"
								variant="tertiary"
								wide
								:class="{ 'estadistica-consult__seccion--vacia': !part.con_cifras }"
								:aria-current="isOpen(one.hoja, part.seccion) ? 'true' : undefined"
								@click="openSeccion(serie, one.hoja, part.seccion)">
								<strong v-if="part.letra">{{ part.letra }}</strong>
								<span>{{ normalText(part.titulo) }}<span v-if="!part.con_cifras" class="hidden-visually">, sin informar</span></span>
							</NcButton>
						</li>
					</ul>
				</li>
			</ul>
		</div>

		<div class="estadistica-consult__content estadistica-holds-table" :class="{ 'estadistica-consult__content--manual': manualAsked }">
			<FoundRows
				v-if="listed && isSearch"
				class="estadistica-pinned"
				:question="listed.question"
				:filas="listed.filas"
				@open="openFound" />
			<div v-else-if="!address.length" class="estadistica-consult__start estadistica-pinned">
				<h3>¿Qué quieres saber del REM?</h3>
				<p>Escribe tu pregunta arriba, o elige una hoja por su número y título.</p>
				<h4>Prueba con una de estas</h4>
				<ul>
					<li v-for="example in EXAMPLES" :key="example">
						<NcButton variant="tertiary" alignment="start" @click="askExample(example)">
							{{ example }}
						</NcButton>
					</li>
				</ul>
			</div>
			<div v-else-if="!seccion && !refused" class="estadistica-consult__wait estadistica-pinned">
				<Spinner label="Cargando la sección…" />
			</div>
			<template v-else>
				<header v-if="seccion" class="estadistica-consult__header estadistica-pinned">
					<div class="estadistica-consult__titulo">
						<template v-if="row">
							<NcButton
								ref="back"
								class="estadistica-consult__volver"
								variant="tertiary"
								@click="$emit('open', comparing || !dates.includes(mes) ? sectionPlace([], ...tail) : placeAt(mes, []))">
								<template #icon>
									<NcIconSvgWrapper :path="mdiArrowLeft" />
								</template>
								{{ seccion.hoja }}, {{ title }}
							</NcButton>
							<h3 v-if="fila && !refused">
								<span v-if="rowName.above" class="estadistica-consult__encima">{{ rowName.above }}: </span>{{ rowName.own }}
								<span v-if="isNew(fila.columnas.map((one) => one.no_suma))" class="estadistica-consult__nueva" :title="NEW_ROW_TITLE">Nueva</span>
							</h3>
						</template>
						<template v-else>
							<p>{{ seccion.hoja }} · {{ hojaTitle(seccion.hoja_titulo) }}</p>
							<h3>{{ title }}</h3>
						</template>
						<p v-if="!refused" class="estadistica-on-paper">
							{{ onPaper }}
						</p>
						<template v-if="!refused && sources">
							<p v-if="comparacion && !hasState('cifra')">
								El centro no informó esta sección en esos años.
							</p>
							<p v-if="hasState('ilegible')">
								Donde dice ‡, el archivo del DEIS de ese año no permite saber la cifra.
							</p>
						</template>
						<template v-else-if="!refused">
							<p v-if="!seccion.fecha || at < 0">
								El centro no informó {{ row ? 'la sección de esta fila' : 'esta sección' }} en {{ seccion.fecha ? dateName(seccion.serie, shown) : seccion.anio }}.
							</p>
							<p v-if="hasRow((one) => one.sin_columna)">
								{{ row ? 'En esta fila' : 'En las filas con †' }}, el archivo del DEIS de {{ seccion.anio }} no dice en qué columna va una cifra, y esa cifra queda en blanco.
							</p>
							<p v-if="hasRow(isUnread)">
								{{ row ? 'En este total' : 'En los totales con ‡' }}, el archivo del DEIS de {{ seccion.anio }} no dice qué cifras se suman, y esa casilla queda en blanco.
							</p>
						</template>
					</div>
					<div v-if="!refused && (!row || fila)" class="estadistica-consult__acciones estadistica-off-paper">
						<NcButton variant="tertiary" :disabled="isSaving" @click="save">
							<template #icon>
								<Spinner v-if="isSaving" inButton />
								<NcIconSvgWrapper v-else :path="mdiDownload" />
							</template>
							Excel
						</NcButton>
						<NcButton variant="tertiary" @click="print">
							<template #icon>
								<NcIconSvgWrapper :path="mdiPrinterOutline" />
							</template>
							Imprimir
						</NcButton>
						<NcButton
							v-if="enlace"
							variant="tertiary"
							:href="enlace"
							target="_blank">
							<template #icon>
								<NcIconSvgWrapper :path="mdiOpenInNew" />
							</template>
							Planilla
						</NcButton>
					</div>
				</header>
				<NcNoteCard v-if="unsaved" class="estadistica-pinned estadistica-off-paper" type="error">
					{{ unsaved }}
				</NcNoteCard>
				<div class="estadistica-consult__controls estadistica-pinned estadistica-off-paper">
					<div
						v-if="dates.length"
						class="estadistica-consult__vista"
						role="group"
						aria-label="Qué fechas ver">
						<NcButton
							:aria-pressed="comparing ? 'false' : 'true'"
							:variant="comparing ? 'tertiary' : 'primary'"
							@click="comparing && $emit('open', placeAt(mes))">
							Una fecha
						</NcButton>
						<NcButton
							:aria-pressed="comparing ? 'true' : 'false'"
							:variant="comparing ? 'primary' : 'tertiary'"
							@click="comparing || compare({ anios: yearsOf(dates), mes: mes.slice(5) })">
							Comparar años
						</NcButton>
					</div>
					<YearsControls
						v-if="comparing"
						:dates="dates"
						:serie="named.serie"
						v-bind="comparing"
						@toggle="toggleYear"
						@change="compare" />
					<DateSlider
						v-else-if="dates.length"
						class="estadistica-consult__fecha"
						:dates="dates"
						:date="mes"
						:serie="named.serie"
						@move="move"
						@settle="settle" />
					<div
						v-if="isOffered"
						class="estadistica-consult__vista"
						role="group"
						aria-label="Meses">
						<NcButton
							v-for="one in [false, true]"
							:key="one"
							:aria-pressed="isAsked === one ? 'true' : 'false'"
							:variant="isAsked === one ? 'primary' : 'tertiary'"
							@click="isAsked === one || $emit('open', [...address, ...asMarks, ...(one ? [SINCE] : [])])">
							{{ one ? 'Desde enero' : 'Solo el mes' }}
						</NcButton>
					</div>
					<NcSelect
						v-if="comparing && !row && columnas.length"
						class="estadistica-consult__columnas"
						inputLabel="Columna"
						:options="columnas"
						:clearable="false"
						:modelValue="columna"
						@update:modelValue="compareColumn($event.id)" />
					<NcSelect
						v-else-if="!comparing && !row && groups.length"
						class="estadistica-consult__columnas"
						inputLabel="Columnas"
						:options="groups"
						:clearable="false"
						:modelValue="group"
						@update:modelValue="chosen = $event.id" />
					<NcCheckboxRadioSwitch v-if="seccion && !row" v-model="onlyFilled">
						Solo filas con datos
					</NcCheckboxRadioSwitch>
					<NcButton
						v-if="seccion?.con_manual"
						class="estadistica-consult__manual"
						variant="tertiary"
						:aria-expanded="isManualOpen ? 'true' : 'false'"
						@click="isManualOpen = !isManualOpen">
						{{ isManualOpen ? 'Ocultar el manual' : 'Qué dice el manual' }}
					</NcButton>
				</div>
				<ManualText
					v-if="manualAsked"
					class="estadistica-pinned"
					:manual="manual"
					:anio="seccion.anio"
					:failed="manualFailed" />
				<NcNoteCard v-if="refused" class="estadistica-pinned" :type="refused.type">
					{{ refused.text }}
				</NcNoteCard>
				<!-- Focusable: a person without a mouse scrolls it with the arrows. Unseen while a date has no table, it keeps
				     where it was scrolled to. -->
				<div
					v-if="row && fila && !refused"
					class="estadistica-consult__scroll estadistica-holds-table"
					:class="{ 'estadistica-consult__scroll--waiting': isWaiting }"
					role="region"
					:aria-label="rowName.own"
					:aria-busy="isWaiting ? 'true' : 'false'"
					tabindex="0">
					<RowPage
						:fila="fila"
						:mes="shown"
						:anios="compared"
						:isSince="isSince"
						@go="compared.length ? toggleYear(Number($event.slice(0, 4))) : $emit('open', placeAt($event))" />
					<section v-if="others.length" class="estadistica-consult__otras estadistica-pinned estadistica-off-paper">
						<h4>Otras filas que calzan</h4>
						<ul>
							<li v-for="one in others" :key="placeOf(one).join('/')">
								<NcButton variant="tertiary" alignment="start" @click="$emit('open', placeAsked(one))">
									{{ one.hoja }} · {{ nameOf(one) }}
								</NcButton>
								<small>{{ seccionOf(one) }}<template v-if="one.hasta">. Solo en formularios anteriores, hasta el de {{ one.hasta }}</template></small>
							</li>
						</ul>
					</section>
					<p v-if="total" class="estadistica-consult__hint estadistica-consult__total estadistica-pinned">
						{{ total }}
					</p>
					<p class="estadistica-consult__hint estadistica-consult__fuente estadistica-pinned">
						{{ foot }}
					</p>
				</div>
				<div v-else-if="row && !refused" class="estadistica-consult__wait estadistica-pinned">
					<Spinner label="Cargando la fila…" />
				</div>
				<div
					v-else-if="seccion && !row"
					ref="rows"
					class="estadistica-consult__scroll estadistica-holds-table"
					:class="{ 'estadistica-consult__scroll--waiting': isWaiting, 'estadistica-consult__scroll--unseen': refused }"
					role="region"
					:aria-label="title"
					:aria-busy="isWaiting ? 'true' : 'false'"
					tabindex="0">
					<SeccionTable
						v-for="(tabla, i) in seccion.tablas"
						:key="i"
						:name="title"
						:columns="group?.columns ?? tabla.columnas"
						:tabla="tabla"
						:hoja="seccion.hoja"
						:seccion="seccion.seccion"
						:at="at"
						:fechas="isSince ? seccion.fechas.map(({ mes }) => mes) : []"
						:mes="shown"
						:serie="seccion.serie"
						:evolucion="evolucion"
						:comparacion="comparacion"
						:heading="columnas.length ? [] : tabla.columnas[0]?.niveles"
						:onlyFilled="onlyFilled"
						@open="openRow" />
					<p v-if="!seccion.tablas.length" class="estadistica-pinned">
						El formulario no tiene filas con código en esta sección.
					</p>
					<p v-else class="estadistica-consult__hint estadistica-pinned">
						<span class="estadistica-off-paper">Elige una fila para ver su detalle.</span> El guion (–) significa «sin informar».
						<template v-if="isSince && (hasState('no_se_suma') || hasRow((one) => one.no_suman.some((reason) => reason !== null)))">
							<span class="estadistica-off-paper">{{ NOT_ADDED_HINT }}</span>
						</template>
						<template v-if="hasRow((one) => one.cerrada)">
							En gris, las filas que el formulario tiene cerradas.
						</template>
						<template v-if="hasState('no_comparable')">
							{{ greyInWords(seccion.anio) }}
						</template>
						<template v-if="comparacion && hasRow((one) => one.suma.length)">
							{{ formulaInWords(seccion.anio) }}
						</template>
						<span v-if="evolucion?.fechas.length" :class="{ 'estadistica-wide-only': comparacion }">
							La evolución sigue {{ comparacion ? 'la columna que se compara' : 'la primera columna de la tabla' }} en todas las fechas: {{ span }}. Cada línea tiene su propia escala, que parte en 0, y se corta en las fechas sin cifra o cuando la fila o la columna no es la misma en el formulario de ese año.
						</span>
						<span v-else-if="isLineless" :class="{ 'estadistica-wide-only': comparacion }">
							No se pudo leer la evolución.
						</span>
					</p>
					<p class="estadistica-consult__hint estadistica-consult__fuente estadistica-pinned">
						{{ foot }}
					</p>
				</div>
			</template>
		</div>
	</section>
</template>

<script>
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import DateSlider from './DateSlider.vue'
import FoundRows from './FoundRows.vue'
import ManualText from './ManualText.vue'
import PlaceSelects from './PlaceSelects.vue'
import RowPage from './RowPage.vue'
import SearchBox from './SearchBox.vue'
import SeccionTable from './SeccionTable.vue'
import YearsControls from './YearsControls.vue'
import { ocsGet, ocsMessageFrom, ocsPost, ocsSave, warnError } from '../../api.js'
import { Spinner } from '../../aps/spinner.js'
import { hojaTitle, normalText } from '../../form-text.js'
import { mdiArrowLeft, mdiDownload, mdiOpenInNew, mdiPrinterOutline } from '../../icons.js'
import { cutName, dateName, originText } from '../../query.js'
import { capitalized, inSentences } from '../../status.js'
import { absentInWords, COMPARE, MARK, placeAsked, readInWords, SINCE } from './asked.js'
import { isAt, nameOf, placeOf, rowNameOf, seccionOf } from './found.js'
import { canAdd, datesSince, isNew, NEW_ROW_TITLE, NOT_ADDED_HINT, periodName, sourceSince } from './since.js'
import { originsInWords, othersInWords, placeInWords, PLANILLA } from './sources.js'
import { greyInWords } from './stops.js'
import { formulaInWords, isUnread, totalInWords } from './totals.js'

/** With more columns than these, a sección opens on its first group: as many fit beside the row names at 1280 px, «Evolución» aside. */
const COLUMNS_THAT_FIT = 5

/** What an address has in the place of its date when it names none: nothing, or a year alone. */
const NO_DATE = /^(\d{4})?$/

/** What an address has after its sección when it opens a row, before the row's name. */
const ROW = 'fila'

/** What an address has alone while the rows of a question are shown. */
const SEARCH = 'buscar'

/** Questions the forms of 2027 answer (tests/fixtures/preguntas-rem.json). */
const EXAMPLES = ['Población bajo control en salud mental por edad', 'Población en control en salud mental entre 2019 y 2026', '¿Cuántos controles de salud mental hicimos en 2026?', 'Depresión leve, moderada y grave en control', 'Embarazadas en control', 'Migrantes de 15 a 19 años en control en salud mental']

/** The id of the choice that shows every column. */
const ALL = 'todas'

/**
 * What `ask` answers, asked once for each key: a refusal is kept too, a failed connection is not.
 *
 * @param {Map} answers
 * @param {number|string} key
 * @param {Function} ask
 */
function once(answers, key, ask) {
	if (!answers.has(key)) {
		const asked = ask()
		asked.catch((error) => error.response?.status === 422 || answers.delete(key))
		answers.set(key, asked)
	}
	return answers.get(key)
}

export default {
	name: 'RemConsult',

	components: { DateSlider, FoundRows, ManualText, NcButton, NcCheckboxRadioSwitch, NcIconSvgWrapper, NcNoteCard, NcSelect, PlaceSelects, RowPage, SearchBox, SeccionTable, Spinner, YearsControls },

	props: {
		/** Our centre's name, for the paper. */
		centreName: { type: String, default: '' },
		/** What the address names, in its order; empty when it names no sección. */
		place: { type: Array, required: true },
	},

	/** Both carry a place: open leaves the one before a Back away, and move takes its place. */
	emits: ['open', 'move'],

	data() {
		return {
			EXAMPLES,
			mdiArrowLeft,
			mdiDownload,
			mdiOpenInNew,
			mdiPrinterOutline,
			NEW_ROW_TITLE,
			NOT_ADDED_HINT,
			SINCE,
			/** GET rem/hojas, of the year shown. */
			index: null,
			/** The newest year with a figure of ours: the list opens in it, and it names the sección of an address with no year. */
			newest: 0,
			failed: '',
			/** The text of the search box, whether its answer is on its way, and why none came: {text, type}. */
			question: '',
			isAsking: false,
			unanswered: null,
			/** The last rows listed for a question: {question, filas}; and the last that opened one of them, which is the first. Each has the pide of its answer. */
			listed: null,
			fitting: [],
			/** What a screen reader says of the last question: what it opened; nothing of a list, whose title takes the focus. */
			foundWords: '',
			/** The serie and the hoja open in the list. */
			serie: '',
			opened: '',
			/** GET rem/seccion, of the place the address names, and the date of it the table shows. */
			seccion: null,
			shown: '',
			/** GET rem/comparacion, of the years the address compares; null while the table shows one date. */
			comparacion: null,
			/** GET rem/fila, of the row the address names, in the form of the year shown; null while the sección is open. And the years its page compares; none for one date. */
			fila: null,
			compared: [],
			/** Whether those on screen are what the months add since January. */
			isSince: false,
			/** Why there is no table to show: {text, type}. */
			refused: null,
			/** Whether the year of the date asked for is still on its way: the table shows the date before. */
			isWaiting: false,
			/** Whether the Excel file is on its way, and why the last one asked for here did not come. */
			isSaving: false,
			unsaved: '',
			/** How many times a sección was asked for: an answer of an earlier asking is dropped. */
			asked: 0,
			/** The id of the one of groups the person chose, in every year that has it. */
			chosen: '',
			onlyFilled: false,
			/** GET rem/evolucion of the sección shown, in its first column shown; and whether it could not be read. */
			evolucion: null,
			isLineless: false,
			/** Whether what the manual says of the sección is open; GET rem/manual, and why it could not be read. */
			isManualOpen: false,
			manual: null,
			manualFailed: '',
		}
	},

	computed: {
		hojas() {
			return this.index.series.find(({ serie }) => serie === this.serie)?.hojas ?? []
		},

		title() {
			const text = normalText(this.seccion.titulo)
			return this.seccion.letra ? `Sección ${this.seccion.letra}: ${text}` : text
		},

		/** Whether the address asks for the months from January, and what it has before that. */
		isAsked() {
			return this.place.at(-1) === SINCE
		},

		/** Whether the address is the one of the rows a question found. */
		isSearch() {
			return this.place[0] === SEARCH
		},

		/** The other rows that fit the question, while one of those it opened is open. */
		others() {
			return this.fitting.some((one) => isAt(one, this.address)) ? this.fitting.filter((one) => !isAt(one, this.address)) : []
		},

		address() {
			if (this.isSearch) {
				return []
			}
			const place = this.isAsked ? this.place.slice(0, -1) : this.place
			return this.marks ? place.slice(0, -2) : place
		},

		/** What the address marks in the columns of its row; '' for nothing. */
		marks() {
			const place = this.isAsked ? this.place.slice(0, -1) : this.place
			return place[3] === ROW && place.at(-2) === MARK ? place.at(-1) : ''
		},

		asMarks() {
			return this.marks ? [MARK, this.marks] : []
		},

		/** What the last question set, while its list or one of its rows is open, and what of it the centre has no figure of. */
		readWords() {
			if (this.isSearch) {
				return this.listed?.filas.length ? readInWords(this.listed.filas[0].pide) : ''
			}
			const fila = this.foundAt(this.address)
			return fila ? [readInWords(fila.pide), absentInWords(fila)].filter(Boolean).join(' ') : ''
		},

		/** Whether the sección, or the row open, has months to add. */
		isOffered() {
			const answer = this.row ? this.fila : this.seccion
			return answer !== null && this.dates.length > 0 && canAdd(answer)
		},

		/**
		 * The place in words: the sección as the form of the year `de` names it, read in the form of `anio`. With no date in the
		 * address, that is the serie's last year with a date up to the one asked, or its first; the one asked when it is there twice.
		 */
		named() {
			const [serie, hoja = '', seccion = ''] = this.address
			if (this.comparing) {
				const anio = this.comparing.anios.at(-1)
				return { serie, hoja, seccion, fecha: '', anio, de: Number(this.tail[3]) || anio }
			}
			const [fecha = '', de] = this.tail[0] === COMPARE ? [] : this.tail
			const year = Number(fecha.slice(0, 4)) || this.newest
			const years = NO_DATE.test(fecha) && fecha !== de ? this.datesOf(serie).map((date) => Number(date.slice(0, 4))) : []
			const anio = years.findLast((one) => one <= year) ?? years[0] ?? year
			return { serie, hoja, seccion, fecha, anio, de: Number(de) || year }
		},

		/** The row the address opens, by its código or its number in the form of the year `de`; '' while it names none. */
		row() {
			return this.address[3] === ROW ? this.address[4] ?? '' : ''
		},

		/** What the address has after the sección, or the row open: the date, or the years compared. */
		tail() {
			return this.address.slice(this.row ? 5 : 3)
		},

		rowName() {
			return rowNameOf(this.fila)
		},

		/**
		 * What the address compares: the month, or the serie's last when none of its years has that one; the years with a figure then
		 * among the ones asked, or all when none has; and with the ones it leaves out. Null for one date, and for a serie with none.
		 */
		comparing() {
			const [view, years = '', month] = this.tail
			const dates = this.datesOf(this.address[0])
			if (view !== COMPARE || !dates.length) {
				return null
			}
			const mes = (dates.find((date) => date.endsWith(`-${month}`)) ?? dates.at(-1)).slice(5)
			const published = this.yearsOf(dates.filter((date) => date.endsWith(`-${mes}`)))
			const asked = this.yearsOf(dates).filter((anio) => years.split(',').includes(String(anio)))
			const anios = published.filter((anio) => asked.includes(anio))
			return anios.length ? { mes, anios, kept: asked } : { mes, anios: published, kept: published }
		},

		/** The years and the month of a comparison as the address asks them, for another sección or column. */
		choice() {
			const [, years, month] = this.tail
			return [COMPARE, years || this.comparing.kept.join(','), month || this.comparing.mes]
		},

		/** The choice of months, for the address of another place. */
		asSince() {
			return this.isAsked ? [SINCE] : []
		},

		/** The dates the slider stops at. */
		dates() {
			return this.datesOf(this.named.serie)
		},

		/** The date the slider is at, or the newest one compared: the address's or, when it has none, the sección's newest with a figure in the year `named` opens. */
		mes() {
			const { fecha, anio } = this.named
			if (this.comparing) {
				return `${anio}-${this.comparing.mes}`
			}
			if (!NO_DATE.test(fecha)) {
				return fecha
			}
			return (this.seccion?.anio === anio && this.seccion.fecha)
				|| (this.dates.findLast((date) => date.startsWith(anio)) ?? `${anio}-12`)
		},

		/** The place in the sección's fechas of the date the table shows; -1 when the serie has none there. */
		at() {
			return this.seccion.fechas.findIndex(({ mes }) => mes === this.shown)
		},

		/** The dates whose figures are on screen, with their sources: the one shown or, since January, those it adds; none by years. */
		dated() {
			if (this.sources || this.at < 0) {
				return []
			}
			return this.isSince ? datesSince(this.seccion.fechas, this.shown) : [this.seccion.fechas[this.at]]
		},

		/** The address of the planilla those figures are of, when it is one and the person may open it; a sum of several has no one file. */
		enlace() {
			const [one, another] = this.dated
			return one?.enlace && !another ? generateUrl(one.enlace) : ''
		},

		/**
		 * What the address of a sección of the list adds: the date chosen, or the list's year when that serie has no such date.
		 * With none chosen, nothing in the newest year's list and its year in another's. A comparison keeps what it asks, and the
		 * list's year names the sección.
		 */
		when() {
			const { fecha } = this.named
			const year = String(this.index.anio)
			if (this.comparing) {
				return [...this.choice, year, ...this.asSince]
			}
			const isKept = fecha.startsWith(year) && this.datesOf(this.serie).includes(fecha)
			return [...(fecha === '' && this.index.anio === this.newest ? [] : [isKept ? fecha : year]), ...this.asSince]
		},

		/** The choices of columns: those under each heading of the form's first level, then all; none when every column fits. */
		groups() {
			const [tabla, second] = this.seccion?.tablas ?? []
			if (!tabla || second || tabla.columnas.length <= COLUMNS_THAT_FIT) {
				return []
			}
			const groups = []
			for (const column of tabla.columnas) {
				const label = normalText(column.niveles[0] ?? '')
				if (groups.at(-1)?.label !== label) {
					// A form may write a heading twice (A30 of 2018, «MODALIDAD»).
					const nth = groups.filter((one) => one.label === label).length
					groups.push({ id: `${label} ${nth}`, label, columns: [] })
				}
				groups.at(-1).columns.push(column)
			}
			if (groups.length === 1) {
				return []
			}
			return [...groups, { id: ALL, label: `Todas las columnas (${tabla.columnas.length})`, columns: tabla.columnas }]
		},

		group() {
			return this.groups.find(({ id }) => id === this.chosen) ?? this.groups[0]
		},

		/** The columns there are to compare, one at a time; none where the form has one, or several tables: the first of each. */
		columnas() {
			const [tabla, second] = this.seccion?.tablas ?? []
			return !tabla || second || tabla.columnas.length < 2
				? []
				: tabla.columnas.map(({ columna, niveles }) => ({ id: columna, label: niveles.map(normalText).join(', ') || 'Sin título' }))
		},

		/** The one compared; none when the form has no such column. */
		columna() {
			return this.comparacion && (this.columnas.find(({ id }) => id === this.comparacion.columna) ?? this.columnas[0])
		},

		/** The years compared on screen, each with its source; null for one date. */
		sources() {
			const dates = this.compared.map((anio) => {
				const date = `${anio}${this.shown.slice(4)}`
				return { anio, ...(this.fila && this.isSince ? sourceSince(this.fila.fechas, date) : this.fila?.fechas.find(({ mes }) => mes === date)) }
			})
			return this.comparacion?.anios ?? (this.fila && dates.length ? dates : null)
		},

		/** The month compared, or January to it. */
		cut() {
			const month = this.shown.slice(5)
			return `${this.isSince && month !== '01' ? 'enero a ' : ''}${cutName(this.seccion.serie, month)}`
		},

		/** The date shown, or January to it, in words. */
		period() {
			return this.isSince ? periodName(this.shown, true) : dateName(this.seccion.serie, this.shown)
		},

		/** What the paper says over the figures: the centre, the dates, and the choices of the controls that nothing else there says. */
		onPaper() {
			const years = this.sources?.map(({ anio }) => String(anio))
			const columns = this.comparacion ? this.columna : this.group
			return inSentences([
				this.centreName,
				years ? `${capitalized(this.cut)} de ${new Intl.ListFormat('es').format(years)}` : this.dated.length > 0 && capitalized(this.period),
				...(this.row
					? []
					: [
							columns && (columns.id === ALL ? columns.label : `${this.comparacion ? 'Columna' : 'Columnas'}: ${columns.label || 'Sin título'}`),
							this.onlyFilled && 'Solo filas con datos',
						]),
			])
		},

		/** The dates on screen and where their figures come from; '' when the serie has none there. */
		origins() {
			if (this.sources) {
				return `${capitalized(this.cut)} de cada año. ${originsInWords(this.sources.map(({ anio, origen }) => ({ name: String(anio), origen })))}`
			}
			if (!this.dated.length) {
				return ''
			}
			const { serie } = this.seccion
			const { origen, fecha_corte: saved } = this.dated.at(-1)
			const areSeveral = this.dated.length > 1 && this.dated.some((one) => one.origen === PLANILLA)
			return `${capitalized(this.period)}. ${areSeveral ? originsInWords(this.dated.map((one) => ({ name: cutName(serie, one.mes.slice(5)), origen: one.origen }))) : `${capitalized(originText(origen, saved))}.`}`
		},

		/** What is said under the table or the row: its place in the form, its dates and its sources. */
		foot() {
			const { seccion, fila } = this
			const told = this.sources
				? this.sources.map(({ anio }) => `${anio}${this.shown.slice(4)}`).flatMap((mes) => fila && this.isSince ? datesSince(fila.fechas, mes) : { mes })
				: this.dated
			const others = (this.sources || told.length) && fila?.columnas.length && othersInWords(fila.fechas, told.map(({ mes }) => mes), seccion.serie)
			return [placeInWords(seccion, fila), this.origins, others].filter(Boolean).join(' ')
		},

		/** What the row open adds when it is one of the form's own totals; '' for any other. */
		total() {
			const { anio, hoja, seccion, tablas } = this.seccion
			const isIt = ({ fila, total }) => total && fila === this.fila.fila
			const tabla = tablas.find(({ filas }) => filas.some(isIt))
			return tabla ? [totalInWords(tabla.filas.find(isIt), tabla, hoja, seccion), this.sources && formulaInWords(anio)].filter(Boolean).join(' ') : ''
		},

		/** What to ask GET rem/evolucion, as text: it changes with the form or the first column shown, not with each date of a year. */
		line() {
			if (this.row || !this.seccion?.tablas.length || !this.dates.length) {
				return ''
			}
			const { anio, serie, hoja, seccion } = this.seccion
			return JSON.stringify({ anio, serie, hoja, seccion, columna: this.comparacion ? this.comparacion.columna ?? undefined : this.group?.columns[0].columna })
		},

		/** What to ask GET rem/manual, as text; '' while it is closed, and for a sección with none. */
		manualAsked() {
			if (!this.isManualOpen || !this.seccion?.con_manual) {
				return ''
			}
			const { anio, serie, hoja, seccion } = this.seccion
			return JSON.stringify({ anio, serie, hoja, seccion })
		},

		/** The first and the last date of evolucion. */
		span() {
			const { fechas } = this.evolucion
			return [...new Set([fechas[0], fechas.at(-1)])].map((mes) => dateName(this.seccion.serie, mes)).join(' a ')
		},
	},

	watch: {
		place: 'follow',
		line: 'askEvolucion',
		manualAsked: 'askManual',

		/**
		 * The focus goes where the person was pressing: to the way back in a row, and to that row in its sección.
		 *
		 * @param name
		 * @param before
		 */
		async row(name, before) {
			await this.$nextTick()
			if (name) {
				this.$refs.back?.$el.focus()
			} else {
				[...this.$refs.rows?.querySelectorAll('[data-fila]') ?? []].find(({ dataset }) => dataset.fila === before)?.focus()
			}
		},
	},

	created() {
		/** The year's answers, by year: GET rem/hojas, and GET rem/seccion of the sección open. Each is asked for once, and so is each of its columns' GET rem/evolucion, each of its GET rem/comparacion and its GET rem/manual. */
		this.indexes = new Map()
		this.secciones = new Map()
		this.evoluciones = new Map()
		this.comparaciones = new Map()
		this.manuales = new Map()
		/** GET rem/fila, by row and year. */
		this.filas = new Map()
		/** How many questions were asked: an answer of an earlier one is dropped. */
		this.questions = 0
		/** The row of the place shown before. */
		this.lastRow = ''
		/** The sección open, as its place names it, and the place a movement of the slider leaves and reaches. */
		this.opening = ''
		this.leaving = null
		this.reached = null
	},

	async mounted() {
		try {
			this.index = await ocsGet('rem/hojas')
		} catch (error) {
			warnError('could not read the REM\'s hojas', error)
			this.failed = await ocsMessageFrom(error, 'No se pudo leer el REM. Revisa la conexión e inténtalo de nuevo.')
			return
		}
		this.newest = this.index.anio
		this.indexes.set(this.newest, Promise.resolve(this.index))
		this.serie = this.index.series.find(({ hojas }) => hojas.length).serie
		await this.follow()
	},

	methods: {
		capitalized,
		dateName,
		formulaInWords,
		greyInWords,
		hojaTitle,
		isNew,
		isUnread,
		nameOf,
		normalText,
		placeAsked,
		placeOf,
		seccionOf,

		/**
		 * The row of the last question that an address opens, at whatever date.
		 *
		 * @param {string[]} place
		 */
		foundAt(place) {
			return [...this.fitting, ...this.listed?.filas ?? []].find((one) => isAt(one, place))
		},

		/** @param {string[]} place of a row of the list, which opens with what the question set */
		openFound(place) {
			this.$emit('open', placeAsked(this.listed.filas.find((one) => isAt(one, place))))
		},

		/** @param {string} example */
		askExample(example) {
			this.question = example
			return this.ask(example)
		},

		/**
		 * Opens the row or the sección a question finds, or the list of the rows that fit.
		 *
		 * @param {string} question
		 */
		async ask(question) {
			const asking = ++this.questions
			Object.assign(this, { isAsking: true, unanswered: null, foundWords: '' })
			try {
				const { lugar, abre, pide, filas: found } = await ocsPost('rem/buscar', { pregunta: question })
				if (asking !== this.questions) {
					return
				}
				const filas = found.map((fila) => ({ ...fila, pide }))
				this.fitting = abre ? filas : []
				if (lugar) {
					this.foundWords = `Se abrió la hoja ${lugar.hoja}.`
					this.$emit('open', [lugar.serie, lugar.hoja, lugar.seccion, ...(lugar.anio === this.newest ? [] : [String(lugar.anio)])])
				} else if (abre) {
					this.foundWords = `Se abrió la fila ${nameOf(filas[0])}.${filas.length > 1 ? ' Más abajo hay otras filas que calzan.' : ''}`
					this.$emit('open', placeAsked(filas[0]))
				} else {
					this.listed = { question, filas }
					this.$emit('open', [SEARCH])
				}
			} catch (error) {
				warnError('could not answer the question', error)
				const text = await ocsMessageFrom(error, 'No se pudo buscar. Revisa la conexión e inténtalo de nuevo.')
				if (asking === this.questions) {
					this.unanswered = { text, type: error.response?.status === 422 ? 'info' : 'error' }
				}
			} finally {
				if (asking === this.questions) {
					this.isAsking = false
				}
			}
		},

		/** Saves what is on screen as an Excel file; why there is none is said only of the place it was asked in. */
		async save() {
			const { seccion: { anio, serie, hoja, seccion }, fila, comparacion, group, asked } = this
			const columnas = comparacion ? comparacion.columna : group && group.id !== ALL && group.columns.map(({ columna }) => columna).join(',')
			const params = {
				anio,
				mes: Number(this.shown.slice(5)),
				serie,
				hoja,
				seccion,
				desde_enero: this.isSince,
				...(this.sources && { comparar: this.sources.map((one) => one.anio).join(',') }),
				...(fila ? { fila: fila.codigo ?? String(fila.fila) } : { con_datos: this.onlyFilled, ...(columnas && { columnas: String(columnas) }) }),
			}
			Object.assign(this, { isSaving: true, unsaved: '' })
			try {
				await ocsSave('rem/excel', params)
			} catch (error) {
				warnError('could not save the Excel file', error)
				const text = await ocsMessageFrom(error, 'No se pudo crear el archivo de Excel. Revisa la conexión e inténtalo de nuevo.')
				if (asked === this.asked) {
					this.unsaved = text
				}
			} finally {
				this.isSaving = false
			}
		},

		print() {
			window.print()
		},

		datesOf(serie) {
			return this.index.series.find((one) => one.serie === serie)?.fechas ?? []
		},

		/** @param {string[]} dates */
		yearsOf(dates) {
			return [...new Set(dates.map((date) => Number(date.slice(0, 4))))]
		},

		/**
		 * Whether some year of a row compared is so; false for one date.
		 *
		 * @param {string} estado
		 */
		hasState(estado) {
			return Boolean(this.comparacion?.filas.some(({ estados }) => estados.includes(estado)))
		},

		/**
		 * Whether some row of the sección is so; with one open, whether that one is.
		 *
		 * @param {Function} isSo of a fila
		 */
		hasRow(isSo) {
			return this.seccion.tablas.some(({ filas }) => filas.some((one) => (!this.row || one.fila === this.fila?.fila) && isSo(one)))
		},

		/**
		 * Whether a sección of the list is the one beside it. In a year other than the one that names it, the answer says which it is.
		 *
		 * @param {string} hoja
		 * @param {string} seccion
		 */
		isOpen(hoja, seccion) {
			const { index: { anio }, named } = this
			const answered = !this.refused && this.seccion?.anio === anio ? this.seccion.seccion : ''
			return this.serie === named.serie && hoja === named.hoja && seccion === (named.de === anio ? named.seccion : answered)
		},

		askIndex(anio) {
			return once(this.indexes, anio, () => ocsGet('rem/hojas', { anio }))
		},

		askSeccion(anio) {
			const { serie, hoja, seccion, de } = this.named
			return once(this.secciones, anio, () => ocsGet('rem/seccion', { anio, serie, hoja, seccion, ...(de !== anio && { de }) }))
		},

		askFila(anio) {
			const { serie, hoja, seccion, de } = this.named
			const fila = this.row
			const marcar = this.marks.replaceAll('-', ' ')
			return once(this.filas, `${fila}/${anio}/${marcar}`, () => ocsGet('rem/fila', { anio, serie, hoja, seccion, fila, ...(de !== anio && { de }), ...(marcar && { marcar }) }))
		},

		/** @param {boolean} isSince whether to add each year's months from January */
		askComparacion(isSince) {
			const { anios, mes } = this.comparing
			const { serie, hoja, seccion, anio, de } = this.named
			const columna = Number(this.tail[4]) || undefined
			const params = { anios: anios.join(','), mes: Number(mes), serie, hoja, seccion, ...(columna && { columna }), ...(de !== anio && { de }), ...(isSince && { desde_enero: true }) }
			return once(this.comparaciones, JSON.stringify(params), () => ocsGet('rem/comparacion', params))
		},

		/** @param {string} line what to ask, or '' for nothing; an answer that comes when it is another one is dropped */
		async askEvolucion(line) {
			Object.assign(this, { evolucion: null, isLineless: false })
			if (!line) {
				return
			}
			try {
				const answer = await once(this.evoluciones, line, () => ocsGet('rem/evolucion', JSON.parse(line)))
				if (line === this.line) {
					this.evolucion = answer
				}
			} catch (error) {
				warnError('could not read the evolución', error)
				if (line === this.line) {
					this.isLineless = true
				}
			}
		},

		/** @param {string} place what to ask, or '' for nothing; an answer that comes when it is another one is dropped */
		async askManual(place) {
			Object.assign(this, { manual: null, manualFailed: '' })
			if (!place) {
				return
			}
			try {
				const answer = await once(this.manuales, place, () => ocsGet('rem/manual', JSON.parse(place)))
				if (place === this.manualAsked) {
					this.manual = answer
				}
			} catch (error) {
				warnError('could not read the manual', error)
				const text = await ocsMessageFrom(error, 'No se pudo leer el manual. Revisa la conexión e inténtalo de nuevo.')
				if (place === this.manualAsked) {
					this.manualFailed = text
				}
			}
		},

		/** Shows what the address names, in the list and beside it. A date of the sección already open leaves in place all it can. */
		async follow() {
			if (!this.index) {
				return
			}
			const asking = ++this.asked
			const { serie, hoja, seccion, fecha, anio, de } = this.named
			const opening = [serie, hoja, seccion, de].join('/')
			const isMove = opening === this.opening
			this.opening = opening
			if (!isMove) {
				this.secciones = new Map()
				this.evoluciones = new Map()
				this.comparaciones = new Map()
				this.manuales = new Map()
				this.filas = new Map()
				Object.assign(this, { seccion: null, comparacion: null, fila: null, chosen: '', isManualOpen: false })
			}
			const row = this.row
			if (row !== this.lastRow) {
				this.lastRow = row
				this.fila = null
			}
			Object.assign(this, { refused: null, unsaved: '', isWaiting: true })
			try {
				const asked = this.address.length > 0 && this.askSeccion(anio)
				// The sección says whether its months are added; its refusal is told once, below.
				const asSection = this.comparing && !row && (this.isAsked ? asked.then((one) => this.askComparacion(canAdd(one)), () => null) : this.askComparacion(false))
				const opened = row && this.askFila(anio)
				const index = await this.askIndex(anio)
				if (asking !== this.asked) {
					return
				}
				this.index = index
				if (!isMove && index.series.some((one) => one.serie === serie)) {
					Object.assign(this, { serie, opened: hoja })
					await this.$nextTick()
					this.$refs.hojas.querySelector('[aria-current]')?.scrollIntoView?.({ block: 'nearest' })
				}
				const answer = await asked
				if (asking !== this.asked || !answer) {
					return
				}
				const compared = (row && this.comparing?.anios) || []
				let comparacion = null
				let fila = null
				try {
					comparacion = await asSection || null
					fila = await opened || null
				} finally {
					// A column this form does not have: the others are still there to choose.
					if (asking === this.asked) {
						Object.assign(this, { seccion: answer, comparacion, fila, compared })
						this.shown = this.mes
						this.isSince = this.isAsked && this.isOffered
					}
				}
				if (asking !== this.asked) {
					return
				}
				if (!NO_DATE.test(fecha) && !this.dates.includes(fecha)) {
					this.refused = { text: 'El centro no tiene cifras en esa fecha.', type: 'info' }
				}
			} catch (error) {
				warnError('could not read the sección', error)
				const text = await ocsMessageFrom(error, 'No se pudo leer la sección. Revisa la conexión e inténtalo de nuevo.')
				if (asking === this.asked) {
					this.refused = { text, type: error.response?.status === 422 ? 'info' : 'error' }
				}
			} finally {
				if (asking === this.asked) {
					this.isWaiting = false
					this.askAhead()
				}
			}
		},

		/** Asks for the years beside the one shown, where the slider goes next. */
		askAhead() {
			if (!this.seccion || this.comparing) {
				return
			}
			const { anio } = this.named
			const years = this.dates.map((date) => Number(date.slice(0, 4)))
			for (const year of [years.findLast((one) => one < anio), years.find((one) => one > anio)]) {
				if (year) {
					this.askIndex(year)
					this.askSeccion(year)
					if (this.row) {
						this.askFila(year)
					}
				}
			}
		},

		/**
		 * An address of the sección, or of the row open, with what it marks.
		 *
		 * @param {string[]} row what names the row; empty for the sección
		 * @param {...string} tail the date, or the years compared
		 */
		sectionPlace(row, ...tail) {
			const { serie, hoja, seccion } = this.named
			return [serie, hoja, seccion, ...row, ...tail, ...(row.length ? this.asMarks : []), ...this.asSince]
		},

		/**
		 * The address of the sección, or of the row open, at a date.
		 *
		 * @param {string} mes one of dates
		 * @param {string[]} row what names the row; empty for the sección
		 */
		placeAt(mes, row = this.row ? [ROW, this.row] : []) {
			const { de } = this.named
			return this.sectionPlace(row, mes, ...(mes.startsWith(de) ? [] : [String(de)]))
		},

		/**
		 * Opens a sección of the year's form, at the date or the years shown.
		 *
		 * @param {string} serie
		 * @param {string} hoja
		 * @param {string} seccion
		 */
		openSeccion(serie, hoja, seccion) {
			this.serie = serie
			this.$emit('open', [serie, hoja, seccion, ...this.when])
		},

		/**
		 * Opens a row at the date shown, or in the years compared, named by the form shown: a number is of no other. A serie with no
		 * date has its year alone, and a year with none of its serie's dates, twice.
		 *
		 * @param {string} name its código, or its number
		 */
		openRow(name) {
			const { serie, hoja, seccion, anio } = this.seccion
			const columna = this.comparacion?.columna
			const when = this.comparing
				? [...this.choice, String(anio), ...(columna ? [String(columna)] : [])]
				: this.at < 0 ? Array(this.dates.length ? 2 : 1).fill(String(anio)) : [this.shown]
			this.$emit('open', [serie, hoja, seccion, ROW, name, ...when, ...this.asSince])
		},

		/**
		 * Opens the sección, or the row open, with these years side by side, in the column compared already.
		 *
		 * @param {{anios: number[], mes: string}} choice
		 */
		compare({ anios, mes }) {
			const row = this.row ? [ROW, this.row] : []
			this.$emit('open', this.sectionPlace(row, COMPARE, anios.join(','), mes, String(this.named.de), ...(this.comparing ? this.tail.slice(4) : [])))
		},

		/**
		 * Adds a year to the ones compared, or takes it away; the last one stays.
		 *
		 * @param {number} anio one with a figure at the month compared
		 */
		toggleYear(anio) {
			const { anios, kept, mes } = this.comparing
			if (!anios.includes(anio)) {
				this.compare({ anios: [...kept, anio].sort(), mes })
			} else if (anios.length > 1) {
				this.compare({ anios: kept.filter((one) => one !== anio), mes })
			}
		},

		/** @param {number} columna of the form shown, which names the sección too */
		compareColumn(columna) {
			const { serie, hoja, seccion, anio } = this.seccion
			this.$emit('open', [serie, hoja, seccion, ...this.choice, String(anio), String(columna), ...this.asSince])
		},

		/**
		 * The address follows the slider, in the place of the one before.
		 *
		 * @param {string} mes one of dates
		 */
		move(mes) {
			this.leaving ??= this.place
			this.reached = this.placeAt(mes)
			this.$emit('move', this.reached)
		},

		/** The movement ends: one entry of the history, a Back away from where it began. */
		settle() {
			if (this.leaving) {
				this.$emit('move', this.leaving)
				this.$emit('open', this.reached)
				this.leaving = null
			}
		},
	},
}
</script>

<style scoped>
.estadistica-consult__leido {
	flex: none;
}

.estadistica-consult__leido p {
	padding-top: 8px;
	color: var(--color-text-maxcontrast);
}

/* The page fills the window: the list and the table scroll, each on its own. */
.estadistica-consult {
	display: flex;
	gap: 16px;
	flex: 1;
	min-height: 0;
}

.estadistica-consult p,
.estadistica-consult h3,
.estadistica-consult ul {
	margin: 0;
	padding: 0;
	list-style: none;
}

.estadistica-consult__wait {
	display: grid;
	flex: 1;
	place-items: center;
}

.estadistica-consult__list {
	display: flex;
	flex: 0 0 284px;
	flex-direction: column;
	gap: 8px;
	min-height: 0;
	padding-inline-end: 8px;
	border-inline-end: 1px solid var(--color-border);
}

.estadistica-consult__series {
	display: flex;
	gap: var(--default-grid-baseline);
}

.estadistica-consult__series > * {
	flex: 1;
}

.estadistica-consult__vista {
	display: flex;
	gap: var(--default-grid-baseline);
}

/* Five to a row of 276 px: a button's own padding would cut «BM». */
.estadistica-consult__series .button-vue {
	padding-inline: 0;
}

.estadistica-consult__hint {
	color: var(--color-text-maxcontrast);
}

.estadistica-consult .estadistica-consult__fuente,
.estadistica-consult .estadistica-consult__total {
	padding-top: 8px;
}

/* In a low window the headings keep their place only while the notes under the table leave them room. */
.estadistica-consult .estadistica-seccion ~ .estadistica-consult__fuente {
	padding-top: 0;
}

.estadistica-consult__hojas {
	flex: 1;
	min-height: 0;
	/* Room for the focus ring of the first row. */
	padding: 4px !important;
	overflow-y: auto;
}

.estadistica-consult__start {
	display: flex;
	flex-direction: column;
	gap: 12px;
	overflow-y: auto;
}

.estadistica-consult__start h4,
.estadistica-consult__otras h4 {
	margin: 0;
}

.estadistica-consult__otras {
	padding-top: 16px;
}

.estadistica-consult__otras small {
	display: block;
	padding-inline-start: 12px;
	color: var(--color-text-maxcontrast);
}

/* A question and a row's name take the lines they need: NcButton keeps its text in one and cuts it. */
.estadistica-consult__start .button-vue,
.estadistica-consult__otras .button-vue {
	height: auto;
	padding-inline: 12px;
}

.estadistica-consult__start :deep(.button-vue__text),
.estadistica-consult__otras :deep(.button-vue__text) {
	text-align: start;
	white-space: normal;
}

/* A title takes the lines it needs: NcButton keeps its text in one and cuts it. */
.estadistica-consult__list .estadistica-consult__hoja,
.estadistica-consult__list .estadistica-consult__seccion {
	--font-weight-element: normal;
	padding-inline: 4px;
}

.estadistica-consult__list .estadistica-consult__seccion {
	padding-inline-start: 18px;
}

.estadistica-consult__hojas :deep(.button-vue__text) {
	display: flex;
	flex: 1;
	gap: 8px;
	align-items: baseline;
	text-align: start;
	white-space: normal;
}

.estadistica-consult__hoja strong {
	flex: 0 0 44px;
}

.estadistica-consult__seccion strong {
	flex: 0 0 26px;
}

.estadistica-consult__list .estadistica-consult__seccion--vacia {
	color: var(--color-text-maxcontrast);
}

.estadistica-consult__seccion--vacia strong {
	font-weight: normal;
}

.estadistica-consult__list .estadistica-consult__seccion[aria-current] {
	--font-weight-element: bold;
	background-color: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
}

.estadistica-consult__content {
	display: flex;
	flex: 1;
	flex-direction: column;
	gap: 8px;
	min-width: 0;
	min-height: 0;
}

/* A long title takes the lines it needs: NcButton keeps its text in one and cuts it. */
.estadistica-consult__volver {
	height: auto;
	margin-bottom: 4px;
}

.estadistica-consult__volver :deep(.button-vue__text) {
	text-align: start;
	white-space: normal;
}

.estadistica-consult__nueva {
	padding: 1px 6px;
	border-radius: var(--border-radius-small);
	background-color: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-size: var(--font-size-small, 13px);
	font-weight: normal;
}

.estadistica-consult__encima {
	color: var(--color-text-maxcontrast);
	font-weight: normal;
}

.estadistica-consult__controls {
	display: flex;
	flex-wrap: wrap;
	gap: 8px 20px;
	align-items: end;
}

.estadistica-consult__fecha {
	flex: 1 1 480px;
	min-width: 0;
}

.estadistica-consult__manual {
	margin-inline-start: auto;
}

.estadistica-consult__header {
	display: flex;
	flex-wrap: wrap;
	gap: 8px 20px;
	align-items: flex-start;
}

.estadistica-consult__acciones {
	display: flex;
}

.estadistica-consult__titulo {
	flex: 1 1 320px;
	min-width: 0;
}

.estadistica-consult__header p {
	color: var(--color-text-maxcontrast);
}

/* Beside the list, the heading takes the whole width under the buttons: in a low window, one line more of it
   leaves the table too little height to keep its headings in place. */
@media screen and (min-width: 1021px) {
	.estadistica-consult__header {
		display: grid;
		grid-template-columns: minmax(0, 1fr) auto;
		row-gap: 0;
		justify-items: start;
	}

	.estadistica-consult__titulo {
		display: contents;
	}

	.estadistica-consult__titulo > :not(:first-child) {
		grid-column: 1 / -1;
	}

	.estadistica-consult__acciones {
		grid-area: 1 / 2;
	}
}

.estadistica-consult__controls > .estadistica-consult__columnas {
	flex: 0 1 300px;
	margin: 0;
}

.estadistica-consult__scroll {
	flex: 1;
	min-height: 0;
	overflow: auto;
}

.estadistica-consult__scroll--waiting {
	opacity: 0.5;
}

.estadistica-consult__scroll--unseen {
	visibility: hidden;
}

/* The manual leaves a low window too little height for the table: what is beside the list scrolls, and the table inside it. */
.estadistica-consult__content--manual {
	overflow-y: auto;
}

.estadistica-consult__content--manual > .estadistica-consult__scroll {
	flex: 1 0 280px;
}

@media (prefers-reduced-motion: no-preference) {
	.estadistica-consult__scroll {
		transition: opacity 0.2s;
	}
}

/* On a phone the page is one scroll (App.vue), and two selects take the place of the list. */
@media screen and (max-width: 1020px) {
	.estadistica-consult {
		flex: 1 0 auto;
		flex-direction: column;
	}

	.estadistica-consult__list {
		display: none;
	}

	.estadistica-consult__content {
		flex: 1 0 auto;
		overflow: visible;
	}

	.estadistica-consult__content > .estadistica-consult__scroll {
		flex: none;
		overflow: visible;
	}
}

/* On paper everything is as long as it is. */
@media print {
	.estadistica-consult {
		print-color-adjust: exact;
		--color-main-background: Canvas;
		--color-background-hover: Canvas;
		--color-background-dark: color-mix(in srgb, CanvasText 12%, Canvas);
		--color-border: color-mix(in srgb, CanvasText 30%, Canvas);
		--color-border-maxcontrast: CanvasText;
		--color-primary-element-light: Canvas;
	}

	.estadistica-consult,
	.estadistica-consult__content,
	.estadistica-consult__header,
	.estadistica-consult__scroll {
		display: block;
		overflow: visible;
		opacity: 1;
	}

	.estadistica-consult__header {
		margin-bottom: 8px;
		break-after: avoid;
	}

	/* The way back names the hoja and the sección of a row: on paper, its words alone. */
	.estadistica-consult__volver {
		position: static;
		display: block;
		margin: 0;
		padding: 0;
	}

	.estadistica-consult__volver :deep(.button-vue__icon) {
		display: none;
	}

	.estadistica-consult__volver :deep(.button-vue__text) {
		margin: 0;
		padding: 0;
		font-weight: normal;
	}

	/* What the screen tells by a colour, or under the pointer, is written. */
	.estadistica-consult :deep(:is(.estadistica-seccion, .estadistica-celdas) tbody .hidden-visually) {
		position: static;
		width: auto;
		height: auto;
		overflow: visible;
		clip: auto;
		white-space: normal;
	}
}
</style>
