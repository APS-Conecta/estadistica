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
-->
<template>
	<p v-if="bare">
		{{ bare }}
	</p>
	<div v-else class="estadistica-fila" :class="{ 'estadistica-fila--sin-edades': !fila.grupos.length, 'estadistica-fila--anios': years.length }">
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
		<div v-else-if="fila.totales.length" class="estadistica-fila__totales estadistica-fila__cifras">
			<p v-for="total in totals" :key="total.key" class="estadistica-fila__total">
				<strong>{{ total.text }}</strong>
				{{ total.name }}
				<small v-if="total.before" :title="total.beforeWhy">{{ total.before }}</small>
				<small v-if="total.note">{{ total.note }}</small>
			</p>
		</div>
		<DateColumns
			class="estadistica-fila__fechas"
			:columna="lead"
			:name="fila.totales.length ? '' : nameOf(lead)"
			:fechas="fechas"
			:at="at"
			:years="years"
			:serie="fila.serie"
			:isBlank="isBlank"
			@go="$emit('go', $event)" />
		<div v-if="fila.grupos.length || otherAges" class="estadistica-fila__edades">
			<p v-if="otherAges">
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
				:isSince="isSince" />
		</div>
		<section v-if="fila.otras.length || years.length || hasState('no_se_suma')" class="estadistica-fila__otras">
			<CellsTable
				v-if="fila.otras.length"
				name="En esta misma fila"
				:heads="heads"
				:rows="others">
				<h4>En esta misma fila</h4>
			</CellsTable>
			<p class="estadistica-fila__hint">
				El guion (–) significa «sin informar».
				<template v-if="hasState('no_se_suma')">
					{{ NOT_ADDED_HINT }}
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
import { cellOf, change, inWords } from './figures.js'
import { missingInWords, NOT_ADDED_HINT, periodName, sinceJanuary } from './since.js'
import { greyInWords } from './stops.js'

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
		return { NOT_ADDED_HINT }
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

		totals() {
			return this.fila.totales.map((columna) => {
				const one = this.columnas.get(columna)
				const cells = this.shown.map((i) => cellOf(one, i))
				const [first, last] = [cells[0], cells.at(-1)].map(({ value }) => value)
				return {
					key: columna,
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
				return { key: columna, name: this.nameOf(one), cells: this.shown.map((i) => cellOf(one, i)) }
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

	/* At one date the ages come right after the totals. */
	.estadistica-fila:not(.estadistica-fila--anios) .estadistica-fila__fechas,
	.estadistica-fila__otras {
		order: 1;
	}
}
</style>
