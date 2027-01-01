<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	One row of a sección at one date: its totals with the year before, its ages,
	every date as columns, and its other columns as a table. GET rem/fila says
	what each column is and gives every date at once, so moving the date asks for
	nothing while the form is the same one.

	With «anios», the same at one cut of several years side by side: the totals
	with their change from the first to the last, the ages by years, and the rest.
	With isSince, each figure is what its months add since January, and every date
	as columns stays month by month.

	What the question asked of it (marcas) is said on top with its figures, and is
	in bold below: columns the form does not cross are said apart, with no
	estimate, and an age it has not, with the ages it has.
-->
<template>
	<p v-if="bare" class="estadistica-pinned">
		{{ bare }}
	</p>
	<div v-if="!bare && note" class="estadistica-fila__pedido estadistica-pinned estadistica-off-paper">
		<strong>{{ note.title }}</strong> {{ note.text }}
	</div>
	<div v-if="!bare" class="estadistica-fila estadistica-holds-table" :class="{ 'estadistica-fila--sin-edades': !fila.grupos.length, 'estadistica-fila--anios': years.length, 'estadistica-fila--wide': years.length > COLUMNS_ON_A_PAGE }">
		<CellsTable
			v-if="fila.totales.length && years.length"
			class="estadistica-fila__totales"
			name="Total por año"
			:heads="years.length > 1 ? [...heads, 'Cambio'] : heads"
			:rows="totals">
			<template v-if="lead.niveles.length > 1">
				{{ normalText(lead.niveles[0]) }}
			</template>
			<span v-else class="hidden-visually">Columna</span>
		</CellsTable>
		<div v-else-if="fila.totales.length" class="estadistica-fila__totales estadistica-fila__cifras estadistica-pinned">
			<p v-for="total in totals"
				:key="total.key"
				class="estadistica-fila__total"
				:class="{ 'estadistica-fila__total--pedido': total.isMarked }">
				<strong>{{ total.text }}</strong>
				{{ total.name }}
				<small v-if="total.before" :title="total.beforeWhy">{{ total.before }}</small>
				<small v-if="total.note">{{ total.note }}</small>
			</p>
		</div>
		<!-- In the order they are read: at one date, the ages come right after the totals. -->
		<template v-for="part in years.length ? ['fechas', 'edades'] : ['edades', 'fechas']" :key="part">
			<DateColumns
				v-if="part === 'fechas'"
				class="estadistica-fila__fechas estadistica-pinned"
				:columna="lead"
				:name="fila.totales.length ? '' : nameOf(lead)"
				:fechas="fechas"
				:at="at"
				:years="years"
				:serie="fila.serie"
				:isBlank="isBlank"
				@go="$emit('go', $event)" />
			<div v-else-if="fila.grupos.length || otherAges" class="estadistica-fila__edades estadistica-holds-table">
				<p v-if="otherAges" class="estadistica-pinned">
					{{ otherAges }}
				</p>
				<AgeBars
					v-for="(grupo, i) in fila.grupos"
					:key="i"
					:grupo="grupo"
					:columnas="columnas"
					:fechas="fechas"
					:at="at"
					:before="before"
					:years="years"
					:isSince="isSince"
					:marked="marked" />
			</div>
		</template>
		<section v-if="fila.otras.length || years.length || hasState('no_se_suma')" class="estadistica-fila__otras estadistica-holds-table">
			<CellsTable
				v-if="fila.otras.length"
				name="En esta misma fila"
				:heads="heads"
				:rows="others">
				<h4>En esta misma fila</h4>
			</CellsTable>
			<p class="estadistica-fila__hint estadistica-pinned">
				El guion (–) significa «sin informar».
				<template v-if="hasState('no_se_suma')">
					<span class="estadistica-off-paper">{{ NOT_ADDED_HINT }}</span>
				</template>
				<template v-if="years.length">
					{{ missing }}
				</template>
				<template v-if="hasState('no_comparable')">
					{{ years.length ? greyInWords(fila.anio) : 'En gris: en esa fecha la fila o la columna no existía, o tenía otro texto.' }}
				</template>
				<template v-if="hasState('ilegible')">
					Donde dice ‡, el archivo del DEIS de ese año no permite saber la cifra.
				</template>
			</p>
		</section>
	</div>
</template>

<script>
import AgeBars from './AgeBars.vue'
import CellsTable from './CellsTable.vue'
import DateColumns from './DateColumns.vue'
import { normalText } from '../../form-text.js'
import { capitalized } from '../../status.js'
import { ageInWords } from './asked.js'
import { cellOf, change, COLUMNS_ON_A_PAGE, inWords } from './figures.js'
import { missingInWords, NOT_ADDED_HINT, periodName, sinceJanuary } from './since.js'
import { greyInWords } from './stops.js'

const list = (words) => new Intl.ListFormat('es').format(words)

/** The last heading of a column that is a sex, and what its figure is followed by: for one person, and for any other number. */
const SEXES = [
	[/^hombres?$/i, 'hombre', 'hombres'],
	[/^mujer(es)?$/i, 'mujer', 'mujeres'],
	[/^ambos sexos$/i, 'de ambos sexos', 'de ambos sexos'],
]

/** Whether what the form has not is a sex, not an age or a column. */
const isSex = (one) => ['hombres', 'mujeres'].includes(one)

/** A heading that only says that ages or totals come under it. */
const OVER_ALL = /^(rango|grupo|total)/i

export default {
	name: 'RowPage',

	components: { AgeBars, CellsTable, DateColumns },

	props: {
		/** GET rem/fila. */
		fila: { type: Object, required: true },
		/** The date shown, one of its fechas; with none in the year of its form, a month of that year. */
		mes: { type: String, required: true },
		/** The years compared at the month of mes, the newest one: each has that date. Empty for one date. */
		anios: { type: Array, default: () => [] },
		/** Whether to add the months from January to mes, where they may be. */
		isSince: { type: Boolean, default: false },
	},

	/** A date, when the person presses its column. */
	emits: ['go'],

	data() {
		return { COLUMNS_ON_A_PAGE, NOT_ADDED_HINT }
	},

	computed: {
		/** Why there is nothing to draw; '' when there is. */
		bare() {
			const { anio, serie, cerrada, columnas, fechas } = this.fila
			if (!columnas.length) {
				return cerrada ? `El formulario de ${anio} tiene cerrada esta fila.` : `El archivo del DEIS de ${anio} no dice en qué columna va cada cifra de esta fila.`
			}
			if (!fechas.length) {
				return `El centro no tiene cifras de la Serie ${serie}.`
			}
			return this.at < 0 && !this.years.length ? `El centro no tiene cifras de la Serie ${serie} en ${anio}.` : ''
		},

		fechas() {
			return this.fila.fechas.map(({ mes }) => mes)
		},

		at() {
			return this.fechas.indexOf(this.mes)
		},

		/** The same date of the year before; -1 when the serie has none then: no other one takes its place. */
		before() {
			return this.fechas.indexOf(`${this.mes.slice(0, 4) - 1}${this.mes.slice(4)}`)
		},

		/** The places of the dates compared. */
		years() {
			return this.anios.map((anio) => this.fechas.indexOf(`${anio}${this.mes.slice(4)}`))
		},

		/** The dates the tables have. */
		shown() {
			return this.years.length ? this.years : [this.at, this.before].filter((i) => i >= 0)
		},

		heads() {
			return this.years.length ? this.anios.map(String) : this.shown.map((i) => capitalized(periodName(this.fechas[i], this.isSince)))
		},

		/** That a year compared had ages the form in use does not, which have no row here. */
		otherAges() {
			const anios = this.fila.otras_edades.filter((anio) => this.anios.includes(anio)).map(String)
			if (!anios.length) {
				return ''
			}
			const forms = anios.length > 1 ? `Los formularios de ${new Intl.ListFormat('es').format(anios)} tenían` : `El formulario de ${anios[0]} tenía`
			return `${forms} otras edades, que aquí no se muestran: las filas son las del formulario de ${this.fila.anio}.`
		},

		columnas() {
			return new Map(this.fila.columnas.map((one) => [one.columna, this.isSince ? { ...one, ...sinceJanuary(one, this.fechas) } : one]))
		},

		/** The column drawn over the dates: the row's total or, with none, its first. */
		lead() {
			return this.fila.columnas.find(({ columna }) => columna === this.fila.totales[0]) ?? this.fila.columnas[0]
		},

		/** Whether nobody filled any cell of the row, at any date. */
		isBlank() {
			return this.fila.columnas.every(({ estados }) => estados.every((estado) => estado === 'sin_informar'))
		},

		/** The columns asked for. */
		marked() {
			return new Set(this.fila.marcas.cosas.flat())
		},

		/** What the question asked of the row, with its figures at the date shown, and what the form has not; null for nothing. */
		note() {
			const { cosas, faltan } = this.fila.marcas
			if (!cosas.length && !faltan.length) {
				return null
			}
			const titles = ['Lo que preguntaste no está en esta fila.', 'Lo que preguntaste.', 'El REM no cruza esos dos datos.']
			const period = periodName(this.mes, this.isSince)
			const figures = cosas.flatMap((columnas) => this.figuresOf(columnas)).join(' ')
			return {
				// A row not told apart by sex is still the answer.
				title: titles[cosas.length || Number(faltan.every(isSex))] ?? 'El REM no cruza esos datos.',
				text: [
					cosas.length > 1 && 'Los cuenta en columnas separadas, y la app no estima lo que falta.',
					figures && (this.years.length ? `${period.startsWith('enero a ') ? 'De' : 'En'} ${period}, ${figures}` : figures),
					...this.absences,
				].filter(Boolean).join(' '),
			}
		},

		/** What was asked and the form of this year has no column for, a sentence each. */
		absences() {
			const { faltan, edades } = this.fila.marcas
			const form = `El formulario de ${this.fila.anio}`
			const ages = faltan.filter((one) => /[a-z]/.test(one) && !isSex(one))
			return [
				ages.length && (edades.length
					? `${form} no tiene en esta fila la edad ${list(ages.map((age) => `«${ageInWords(age)}»`))}. Las que tiene son: ${list(edades.map(normalText))}.`
					: `${form} no separa esta fila por edad.`),
				faltan.some(isSex) && `${form} no separa esta fila por sexo.`,
				faltan.some((one) => /^[\d.]+$/.test(one)) && `${form} no tiene en esta fila, con el mismo título, una columna que pediste.`,
			].filter(Boolean)
		},

		totals() {
			return this.fila.totales.map((columna) => {
				const one = this.columnas.get(columna)
				const cells = this.shown.map((i) => cellOf(one, i))
				const [first, last] = [cells[0], cells.at(-1)].map(({ value }) => value)
				return {
					key: columna,
					isMarked: this.marked.has(columna),
					text: capitalized(inWords(cellOf(one, this.at))),
					name: one.niveles.slice(one.niveles.length > 1 ? 1 : 0).map(normalText).join(', '),
					before: this.before < 0 ? '' : `${inWords(cellOf(one, this.before))} ${this.isSince ? 'de' : 'en'} ${periodName(this.fechas[this.before], this.isSince)}`,
					beforeWhy: cells[1]?.estado === 'no_se_suma' ? cells[1].why : undefined,
					note: cells[0].estado === 'no_se_suma' ? cells[0].why : this.missingIn([columna]),
					cells: this.years.length > 1 ? [...cells, { text: change(first === null || last === null ? null : last - first) }] : cells,
				}
			})
		},

		/** The months a year compared is without in the row's totals or, with none, in its first column. */
		missing() {
			return this.missingIn(this.fila.totales.length ? this.fila.totales : [this.lead.columna])
		},

		others() {
			return this.fila.otras.map((columna) => {
				const one = this.columnas.get(columna)
				return { key: columna, isMarked: this.marked.has(columna), name: this.nameOf(one), cells: this.shown.map((i) => cellOf(one, i)) }
			})
		},
	},

	methods: {
		greyInWords,
		normalText,

		/** @param {object} one of the columnas */
		nameOf(one) {
			return one.niveles.map(normalText).join(', ') || 'Sin título'
		},

		/**
		 * Columns with their figures, a sentence for each heading: «15 a 19 años: 45 hombres y 83 mujeres.»
		 *
		 * @param {number[]} columnas
		 */
		figuresOf(columnas) {
			const said = new Map()
			for (const columna of columnas) {
				const one = this.columnas.get(columna)
				const path = one.niveles.map(normalText)
				const sex = path.length > 1 && SEXES.find(([is]) => is.test(path.at(-1)))
				const above = sex ? path.slice(0, -1) : path
				const name = (above.length > 1 && OVER_ALL.test(above[0]) ? above.slice(1) : above).join(', ') || 'Sin título'
				const cell = cellOf(one, this.at)
				const text = inWords(cell)
				const figure = !sex ? text : cell.estado === 'cifra' ? `${text} ${sex[cell.value === 1 ? 1 : 2]}` : `${sex[2]}, ${text}`
				said.set(name, [...said.get(name) ?? [], figure])
			}
			return [...said].map(([name, figures]) => `${name}: ${figures.some((one) => one.includes(', ')) ? figures.join('; ') : list(figures)}.`)
		},

		/**
		 * The months some of these columns is without, at the dates shown.
		 *
		 * @param {number[]} columnas
		 */
		missingIn(columnas) {
			const months = columnas.flatMap((columna) => this.shown.flatMap((i) => this.columnas.get(columna).missing?.[i] ?? []))
			return missingInWords([...new Set(months)].sort())
		},

		/**
		 * Whether some cell of the tables is so: of «En esta misma fila» alone at one date, but for a sum not made.
		 *
		 * @param {string} estado
		 */
		hasState(estado) {
			const columnas = this.years.length || estado === 'no_se_suma' ? [...this.columnas.values()] : this.fila.otras.map((columna) => this.columnas.get(columna))
			return columnas.some(({ estados }) => this.shown.some((i) => estados[i] === estado))
		},
	},
}
</script>

<style scoped>
.estadistica-fila__pedido {
	margin-bottom: 16px;
	padding: 10px 16px;
	border-radius: var(--border-radius-element);
	background-color: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
}

.estadistica-fila__total--pedido {
	font-weight: bold;
}

.estadistica-fila {
	display: grid;
	grid-template-areas:
		'totales fechas'
		'edades fechas'
		'edades otras';
	grid-template-rows: auto auto 1fr;
	grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
	gap: 20px 48px;
}

/* With no ages there is nothing to put beside the rest. */
.estadistica-fila--sin-edades {
	grid-template-areas:
		'totales fechas'
		'otras fechas';
	grid-template-rows: auto 1fr;
}

/* Two tables of ages take the whole width. */
.estadistica-fila--anios {
	grid-template-areas:
		'totales fechas'
		'edades edades'
		'otras .';
	grid-template-rows: none;
	grid-template-columns: minmax(0, 1.9fr) minmax(0, 1fr);
}

.estadistica-fila--anios > .estadistica-fila__fechas:first-child {
	grid-column: 1 / -1;
}

.estadistica-fila--anios .estadistica-fila__totales :deep(tbody tr:first-child > *) {
	font-weight: bold;
}

.estadistica-fila__totales {
	grid-area: totales;
	min-width: 0;
}

.estadistica-fila__cifras {
	display: flex;
	flex-wrap: wrap;
	gap: 8px 36px;
	align-items: end;
}

.estadistica-fila__total strong,
.estadistica-fila__total small {
	display: block;
}

.estadistica-fila__total strong {
	font-size: var(--estadistica-title);
	line-height: 1.2;
}

.estadistica-fila__total small {
	color: var(--color-text-maxcontrast);
}

.estadistica-fila__fechas {
	grid-area: fechas;
	min-width: 0;
}

.estadistica-fila__edades {
	display: flex;
	flex-direction: column;
	grid-area: edades;
	gap: 20px;
}

.estadistica-fila__otras {
	grid-area: otras;
	min-width: 0;
}

.estadistica-fila:not(.estadistica-fila--anios) .estadistica-fila__otras :deep(th:first-child) {
	width: 56%;
}

.estadistica-fila:not(.estadistica-fila--anios) .estadistica-fila__otras :deep(td:nth-child(2)) {
	font-weight: 600;
}

.estadistica-fila__hint {
	padding-top: 4px;
	color: var(--color-text-maxcontrast);
}

@media (max-width: 1180px) {
	.estadistica-fila,
	.estadistica-fila--sin-edades,
	.estadistica-fila--anios {
		grid-template-areas: none;
		grid-template-rows: none;
		grid-template-columns: minmax(0, 1fr);
	}

	.estadistica-fila > * {
		grid-area: auto;
	}
}
</style>
