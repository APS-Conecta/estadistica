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
	that gives the sección its name when it is not the date's own. A sección
	and a movement of the slider are a history entry each.
-->
<template>
	<NcNoteCard v-if="failed" type="error">
		{{ failed }}
	</NcNoteCard>

	<div v-else-if="!index" class="estadistica-consult__wait">
		<Spinner label="Cargando el REM…" />
	</div>

	<section v-else class="estadistica-consult">
		<div class="estadistica-consult__list" role="group" aria-label="Hojas del REM">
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
								@click="$emit('open', [serie, one.hoja, part.seccion, ...when])">
								<strong v-if="part.letra">{{ part.letra }}</strong>
								<span>{{ normalText(part.titulo) }}<span v-if="!part.con_cifras" class="hidden-visually">, sin informar</span></span>
							</NcButton>
						</li>
					</ul>
				</li>
			</ul>
		</div>

		<div class="estadistica-consult__content">
			<p v-if="!place.length" class="estadistica-consult__start">
				Elige una hoja y una sección para ver las cifras del centro.
			</p>
			<div v-else-if="!seccion && !refused" class="estadistica-consult__wait">
				<Spinner label="Cargando la sección…" />
			</div>
			<template v-else>
				<header v-if="seccion" class="estadistica-consult__header">
					<p>{{ seccion.hoja }} · {{ hojaTitle(seccion.hoja_titulo) }}</p>
					<h3>{{ title }}</h3>
					<template v-if="!refused">
						<p v-if="seccion.fecha && at >= 0">
							{{ capitalized(dateName(seccion.serie, shown)) }}. {{ capitalized(originText(seccion.fechas[at].origen, seccion.fechas[at].fecha_corte)) }}.
						</p>
						<p v-else>
							El centro no informó esta sección en {{ seccion.fecha ? dateName(seccion.serie, shown) : seccion.anio }}.
						</p>
						<p v-if="hasRow((fila) => fila.sin_columna)">
							En las filas con †, el archivo del DEIS de {{ seccion.anio }} no dice en qué columna va una cifra, y esa cifra queda en blanco.
						</p>
						<p v-if="hasRow(isUnread)">
							En los totales con ‡, el archivo del DEIS de {{ seccion.anio }} no dice qué cifras se suman, y esa casilla queda en blanco.
						</p>
					</template>
				</header>
				<div class="estadistica-consult__controls">
					<DateSlider
						v-if="dates.length"
						class="estadistica-consult__fecha"
						:dates="dates"
						:date="mes"
						:serie="named.serie"
						@move="move"
						@settle="settle" />
					<NcSelect
						v-if="groups.length"
						class="estadistica-consult__columnas"
						inputLabel="Columnas"
						:options="groups"
						:clearable="false"
						:modelValue="group"
						@update:modelValue="chosen = $event.id" />
					<NcCheckboxRadioSwitch v-if="seccion" v-model="onlyFilled">
						Solo filas con datos
					</NcCheckboxRadioSwitch>
				</div>
				<NcNoteCard v-if="refused" :type="refused.type">
					{{ refused.text }}
				</NcNoteCard>
				<!-- Focusable: a person without a mouse scrolls it with the arrows. Unseen while a date has no table, it keeps
				     where it was scrolled to. -->
				<div
					v-if="seccion"
					class="estadistica-consult__scroll"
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
						:mes="shown"
						:serie="seccion.serie"
						:evolucion="evolucion"
						:onlyFilled="onlyFilled" />
					<p v-if="!seccion.tablas.length">
						El formulario no tiene filas con código en esta sección.
					</p>
					<p v-else class="estadistica-consult__hint">
						El guion (–) significa «sin informar».
						<template v-if="hasRow((fila) => fila.cerrada)">
							En gris, las filas que el formulario tiene cerradas.
						</template>
						<template v-if="evolucion?.fechas.length">
							La evolución sigue la primera columna de la tabla en todas las fechas: {{ span }}. Cada línea tiene su propia escala, que parte en 0, y se corta en las fechas sin cifra o cuando la fila o la columna no es la misma en el formulario de ese año.
						</template>
						<template v-else-if="isLineless">
							No se pudo leer la evolución.
						</template>
					</p>
				</div>
			</template>
		</div>
	</section>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import DateSlider from './DateSlider.vue'
import SeccionTable from './SeccionTable.vue'
import { ocsGet, ocsMessageFrom, warnError } from '../../api.js'
import { Spinner } from '../../aps/spinner.js'
import { hojaTitle, normalText } from '../../form-text.js'
import { dateName, originText } from '../../query.js'
import { capitalized } from '../../status.js'
import { isUnread } from './totals.js'

/** With more columns than these, a sección opens on its first group: as many fit beside the row names at 1280 px, «Evolución» aside. */
const COLUMNS_THAT_FIT = 5

/** What an address has in the place of its date when it names none: nothing, or a year alone. */
const NO_DATE = /^(\d{4})?$/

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

	components: { DateSlider, NcButton, NcCheckboxRadioSwitch, NcNoteCard, NcSelect, SeccionTable, Spinner },

	props: {
		/** What the address names, in its order; empty when it names no sección. */
		place: { type: Array, required: true },
	},

	/** Both carry a place: open leaves the one before a Back away, and move takes its place. */
	emits: ['open', 'move'],

	data() {
		return {
			/** GET rem/hojas, of the year shown. */
			index: null,
			/** The newest year with a figure of ours: the list opens in it, and it names the sección of an address with no year. */
			newest: 0,
			failed: '',
			/** The serie and the hoja open in the list. */
			serie: '',
			opened: '',
			/** GET rem/seccion, of the place the address names, and the date of it the table shows. */
			seccion: null,
			shown: '',
			/** Why there is no table to show: {text, type}. */
			refused: null,
			/** Whether the year of the date asked for is still on its way: the table shows the date before. */
			isWaiting: false,
			/** How many times a sección was asked for: an answer of an earlier asking is dropped. */
			asked: 0,
			/** The id of the one of groups the person chose, in every year that has it. */
			chosen: '',
			onlyFilled: false,
			/** GET rem/evolucion of the sección shown, in its first column shown; and whether it could not be read. */
			evolucion: null,
			isLineless: false,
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

		/**
		 * The place in words: the sección as the form of the year `de` names it, read in the form of `anio`. With no date in the
		 * address, that is the serie's last year with a date up to the one asked, or its first.
		 */
		named() {
			const [serie, hoja = '', seccion = '', fecha = '', de] = this.place
			const year = Number(fecha.slice(0, 4)) || this.newest
			const years = NO_DATE.test(fecha) ? this.datesOf(serie).map((date) => Number(date.slice(0, 4))) : []
			const anio = years.findLast((one) => one <= year) ?? years[0] ?? year
			return { serie, hoja, seccion, fecha, anio, de: Number(de) || year }
		},

		/** The dates the slider stops at. */
		dates() {
			return this.datesOf(this.named.serie)
		},

		/** The date the slider is at: the address's or, when it has none, the sección's newest with a figure in the year `named` opens. */
		mes() {
			const { fecha, anio } = this.named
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

		/**
		 * What the address of a sección of the list adds: the date chosen, or the list's year when that serie has no such date.
		 * With none chosen, nothing in the newest year's list and its year in another's.
		 */
		when() {
			const { fecha } = this.named
			const year = String(this.index.anio)
			const isKept = fecha.startsWith(year) && this.datesOf(this.serie).includes(fecha)
			return fecha === '' && this.index.anio === this.newest ? [] : [isKept ? fecha : year]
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

		/** What to ask GET rem/evolucion, as text: it changes with the form or the first column shown, not with each date of a year. */
		line() {
			if (!this.seccion?.tablas.length || !this.dates.length) {
				return ''
			}
			const { anio, serie, hoja, seccion } = this.seccion
			return JSON.stringify({ anio, serie, hoja, seccion, columna: this.group?.columns[0].columna })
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
	},

	created() {
		/** The year's answers, by year: GET rem/hojas, and GET rem/seccion of the sección open. Each is asked for once, and so is each of its columns' GET rem/evolucion. */
		this.indexes = new Map()
		this.secciones = new Map()
		this.evoluciones = new Map()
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
		hojaTitle,
		isUnread,
		normalText,
		originText,

		datesOf(serie) {
			return this.index.series.find((one) => one.serie === serie)?.fechas ?? []
		},

		/**
		 * Whether some row of the sección is so.
		 *
		 * @param {Function} isSo of a fila
		 */
		hasRow(isSo) {
			return this.seccion.tablas.some(({ filas }) => filas.some(isSo))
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
				Object.assign(this, { seccion: null, chosen: '' })
			}
			Object.assign(this, { refused: null, isWaiting: true })
			try {
				const asked = this.place.length > 0 && this.askSeccion(anio)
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
				this.seccion = answer
				if (!NO_DATE.test(fecha) && !this.dates.includes(fecha)) {
					this.refused = { text: 'El centro no tiene cifras en esa fecha.', type: 'info' }
				}
				this.shown = this.mes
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
			if (!this.seccion) {
				return
			}
			const { anio } = this.named
			const years = this.dates.map((date) => Number(date.slice(0, 4)))
			for (const year of [years.findLast((one) => one < anio), years.find((one) => one > anio)]) {
				if (year) {
					this.askIndex(year)
					this.askSeccion(year)
				}
			}
		},

		/**
		 * The address follows the slider, in the place of the one before.
		 *
		 * @param {string} mes one of dates
		 */
		move(mes) {
			const { serie, hoja, seccion, de } = this.named
			this.leaving ??= this.place
			this.reached = [serie, hoja, seccion, mes, ...(mes.startsWith(de) ? [] : [String(de)])]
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

/* Five to a row of 276 px: a button's own padding would cut «BM». */
.estadistica-consult__series .button-vue {
	padding-inline: 0;
}

.estadistica-consult__hint {
	color: var(--color-text-maxcontrast);
}

.estadistica-consult__hojas {
	flex: 1;
	min-height: 0;
	/* Room for the focus ring of the first row. */
	padding: 4px !important;
	overflow-y: auto;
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
	gap: 12px;
	min-width: 0;
	min-height: 0;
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

.estadistica-consult__header p {
	color: var(--color-text-maxcontrast);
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

@media (prefers-reduced-motion: no-preference) {
	.estadistica-consult__scroll {
		transition: opacity 0.2s;
	}
}

@media (max-width: 1020px) {
	.estadistica-consult {
		flex-direction: column;
	}

	.estadistica-consult__list {
		flex: 0 0 40%;
		padding-inline-end: 0;
		border-inline-end: 0;
		border-bottom: 1px solid var(--color-border);
	}

	/* The controls leave a phone too little height for the table: what is beside the list scrolls, and the table inside it. */
	.estadistica-consult__content {
		overflow-y: auto;
	}

	.estadistica-consult__scroll {
		flex: 1 0 280px;
	}
}
</style>
