<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	The ages of a row under one heading of the form: a pyramid when the form has
	each by sex, hombres on the left, and bars when it has not. Each bar has its
	number as text, and behind it a light one of a year before. Every date has the
	same scale, so that a bar that grows is a figure that grows. «% del total» is
	of the row's own total column at that date, of the same sex where the form has
	it; it is not offered without one, nor while it is blank or 0, nor when a
	month is missing in its sum since January.

	With several years side by side, a shaded table of ages by years instead: one
	for hombres and one for mujeres, or one alone when the form has no sex.
-->
<template>
	<section class="estadistica-edades estadistica-holds-table" :class="{ 'estadistica-edades--porcentaje': isShare }" :style="isShare ? undefined : { '--numero': `max(46px, ${figure(longest).length}ch + 14px)` }">
		<div class="estadistica-edades__header estadistica-pinned">
			<h4>{{ title }}</h4>
			<div
				v-if="canShare"
				class="estadistica-off-paper"
				role="group"
				aria-label="Ver como">
				<NcButton
					v-for="one in [false, true]"
					:key="one"
					:aria-pressed="isShare === one ? 'true' : 'false'"
					:variant="isShare === one ? 'primary' : 'tertiary'"
					@click="asShare = one">
					{{ one ? '% del total' : 'Cantidad' }}
				</NcButton>
			</div>
		</div>
		<div v-if="years.length" class="estadistica-edades__tablas estadistica-holds-table">
			<CellsTable
				v-for="side in sides"
				:key="side"
				:name="`${title || 'Edades'}${isPyramid ? `, ${side}` : ''}, por año`"
				:heads="years.map((i) => fechas[i].slice(0, 4))"
				:rows="grupo.edades.map((edad) => ({ key: edad.edad, name: normalText(edad.edad), isMarked: marked.has(edad[side]), cells: years.map((i) => yearOf(edad, side, i)) }))"
				isShaded>
				<h5 v-if="isPyramid">
					{{ capitalized(side) }}
				</h5>
				<span v-else class="hidden-visually">Edad</span>
			</CellsTable>
		</div>
		<table v-else class="estadistica-pinned" :aria-label="title || 'Edades'">
			<thead v-if="isPyramid">
				<tr>
					<th scope="col">
						Hombres
					</th>
					<th scope="col" class="estadistica-edades__edad">
						<span class="hidden-visually">Edad</span>
					</th>
					<th scope="col">
						Mujeres
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="row in rows" :key="row.edad">
					<template v-for="cell in row.cells" :key="cell.key">
						<th v-if="cell.key === 'edad'"
							scope="row"
							class="estadistica-edades__edad"
							:class="{ 'estadistica-edades__pedida': row.isMarked }">
							{{ normalText(row.edad) }}
						</th>
						<td v-else :class="[`estadistica-edades__${cell.key}`, { 'estadistica-edades__pedida': cell.isMarked }]" :title="cell.now.why">
							<div :style="{ '--largo-mayor': Math.max(cell.now.length, cell.before?.length ?? 0) }">
								<span v-if="cell.before?.value > 0" class="estadistica-edades__antes" :style="{ '--largo': cell.before.length }" />
								<span v-if="cell.now.value !== null" class="estadistica-edades__barra" :style="{ '--largo': cell.now.length }" />
								<span class="estadistica-edades__numero">{{ cell.now.text }}<span v-if="cell.before" class="hidden-visually">; un año antes, {{ cell.before.words }}</span></span>
							</div>
						</td>
					</template>
				</tr>
			</tbody>
		</table>
		<p class="estadistica-edades__hint estadistica-pinned">
			<span v-if="years.length">En cada tabla, mientras más intenso es el color, más alta es la cifra.</span>
			<span v-else><i class="estadistica-edades__muestra" />{{ capitalized(periodName(fechas[at], isSince)) }}</span>
			<span v-if="!years.length && hasBefore"><i class="estadistica-edades__muestra estadistica-edades__muestra--antes" />{{ capitalized(periodName(fechas[before], isSince)) }}, un año antes</span>
			<span v-if="isShare">{{ isOfEachSex ? 'Cada porcentaje es del total de su sexo.' : 'Cada porcentaje es del total de la fila.' }}</span>
		</p>
	</section>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import CellsTable from './CellsTable.vue'
import { normalText } from '../../form-text.js'
import { capitalized } from '../../status.js'
import { cellOf, figure, inWords } from './figures.js'
import { periodName } from './since.js'

const percentage = (value) => `${value.toLocaleString('es-CL', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} %`

export default {
	name: 'AgeBars',

	components: { CellsTable, NcButton },

	props: {
		/** One of the grupos of GET rem/fila. */
		grupo: { type: Object, required: true },
		/** Its columnas, by their number. */
		columnas: { type: Map, required: true },
		/** Its dates, as YYYY-MM. */
		fechas: { type: Array, required: true },
		/** The place in them of the date shown, and of the one a year before: -1 when there is none. */
		at: { type: Number, required: true },
		before: { type: Number, required: true },
		/** The places of the dates compared, one of each year; empty for one date. */
		years: { type: Array, default: () => [] },
		/** Whether the figures of columnas are sums since January, with their months missing. */
		isSince: { type: Boolean, default: false },
		/** The columns the question asked for. */
		marked: { type: Set, default: () => new Set() },
	},

	data() {
		return {
			/** Whether the person asked for percentages: a date with no total shows figures, and the next one percentages again. */
			asShare: false,
		}
	},

	computed: {
		title() {
			return this.grupo.niveles.map(normalText).join(', ')
		},

		isPyramid() {
			return this.grupo.edades[0].todos === null
		},

		/** The sides of the drawing, in their order. */
		sides() {
			return this.isPyramid ? ['hombres', 'mujeres'] : ['todos']
		},

		isOfEachSex() {
			return this.grupo.total.hombres !== this.grupo.total.mujeres
		},

		/** Every date shown must have its totals, but for a year compared with no figure of these ages. */
		canShare() {
			const shown = this.years.filter((i) => this.grupo.edades.some((edad) => this.sides.some((side) => this.figureOf(edad[side], i) !== null)))
			const dates = this.years.length ? shown : [this.at]
			return this.grupo.total !== null && dates.length > 0
				&& dates.every((i) => this.sides.every((side) => this.totalOf(side, i) > 0))
		},

		isShare() {
			return this.asShare && this.canShare
		},

		/** The longest bar there is at any date. */
		longest() {
			const all = this.fechas.flatMap((_, i) => this.grupo.edades.flatMap((edad) => this.sides.map((side) => this.valueOf(edad, side, i) ?? 0)))
			return Math.max(...all) || 1
		},

		rows() {
			const order = this.isPyramid ? ['hombres', 'edad', 'mujeres'] : ['edad', 'todos']
			return this.grupo.edades.map((edad) => ({
				edad: edad.edad,
				isMarked: this.sides.some((side) => this.marked.has(edad[side])),
				cells: order.map((key) => key === 'edad'
					? { key }
					: { key, isMarked: this.marked.has(edad[key]), now: this.barOf(edad, key, this.at), before: this.before < 0 ? null : this.barOf(edad, key, this.before) }),
			}))
		},

		hasBefore() {
			return this.rows.some(({ cells }) => cells.some((cell) => typeof cell.before?.value === 'number'))
		},
	},

	methods: {
		capitalized,
		figure,
		periodName,
		normalText,

		/**
		 * @param {number} columna
		 * @param {number} i the place of a date
		 */
		figureOf(columna, i) {
			return this.columnas.get(columna).cifras[i]
		},

		/**
		 * What the ages are a percentage of; null when it is not whole.
		 *
		 * @param {string} side
		 * @param {number} i
		 */
		totalOf(side, i) {
			const { cifras, missing } = this.columnas.get(this.grupo.total[side])
			return missing?.[i].length ? null : cifras[i]
		},

		/**
		 * What a bar is as long as: the figure or its percentage, null when there is none.
		 *
		 * @param {object} edad
		 * @param {string} side
		 * @param {number} i
		 */
		valueOf(edad, side, i) {
			const value = this.figureOf(edad[side], i)
			if (!this.isShare || value === null) {
				return value
			}
			const total = this.totalOf(side, i)
			return total > 0 ? value / total * 100 : null
		},

		/**
		 * An age in a year of the table: its figure or its percentage.
		 *
		 * @param {object} edad
		 * @param {string} side
		 * @param {number} i
		 */
		yearOf(edad, side, i) {
			const value = this.valueOf(edad, side, i)
			return { ...cellOf(this.columnas.get(edad[side]), i), ...(this.isShare && value !== null && { value, text: percentage(value) }) }
		},

		/**
		 * @param {object} edad
		 * @param {string} side
		 * @param {number} i
		 */
		barOf(edad, side, i) {
			const value = this.valueOf(edad, side, i)
			const { estado, why } = cellOf(this.columnas.get(edad[side]), i)
			const write = this.isShare && value !== null ? percentage : figure
			return {
				value,
				length: Math.max(0, value ?? 0) / this.longest,
				text: write(value),
				why: this.isSince ? why : undefined,
				words: this.isShare && estado === 'cifra' ? (value === null ? 'sin total' : percentage(value)) : inWords({ value, estado }),
			}
		},
	},
}
</script>

<style scoped>
.estadistica-edades {
	--antes: color-mix(in srgb, var(--color-primary-element) 32%, var(--color-main-background));
	/* The room a number needs beside the longest bar. */
	--numero: 46px;
	min-width: 0;
}

.estadistica-edades--porcentaje {
	--numero: 62px;
}

.estadistica-edades__header {
	display: flex;
	flex-wrap: wrap;
	gap: 4px 16px;
	align-items: center;
	justify-content: space-between;
	min-height: var(--default-clickable-area);
}

.estadistica-edades__header h4 {
	margin: 0;
}

.estadistica-edades__header > div {
	display: flex;
	gap: var(--default-grid-baseline);
}

/* Side by side where ten years fit in each. */
.estadistica-edades__tablas {
	display: flex;
	flex-wrap: wrap;
	gap: 16px 32px;
}

.estadistica-edades__tablas > * {
	flex: 1 1 500px;
	min-width: 0;
}

.estadistica-edades > table {
	width: 100%;
	table-layout: fixed;
	border-collapse: collapse;
}

.estadistica-edades > table th,
.estadistica-edades > table td {
	padding: 1px 0;
	font-weight: normal;
}

.estadistica-edades > table thead th {
	font-weight: 600;
	text-align: end;
}

.estadistica-edades > table thead th:last-child {
	text-align: start;
}

.estadistica-edades > table thead .estadistica-edades__edad {
	width: 124px;
}

.estadistica-edades tbody .estadistica-edades__edad {
	line-height: 1.3;
	text-align: center;
}

/* After the weight of every other cell. */
.estadistica-edades > table .estadistica-edades__pedida {
	background-color: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-weight: bold;
}

.estadistica-edades__pedida .estadistica-edades__numero {
	font-weight: bold;
}

/* Bars with no sex: the ages at the left. */
.estadistica-edades tbody .estadistica-edades__edad:first-child {
	width: 36%;
	padding-inline-end: 12px;
	text-align: start;
}

.estadistica-edades td > div {
	position: relative;
	height: 20px;
}

.estadistica-edades__antes,
.estadistica-edades__barra,
.estadistica-edades__numero {
	--desde: 0;
	position: absolute;
	inset-block: 0;
	inset-inline-start: var(--desde);
}

.estadistica-edades__antes,
.estadistica-edades__barra {
	width: calc((100% - var(--numero)) * var(--largo));
	border-start-end-radius: 4px;
	border-end-end-radius: 4px;
	background-color: var(--antes);
}

.estadistica-edades__barra {
	inset-block: 5px;
	background-color: var(--color-primary-element);
}

.estadistica-edades__numero {
	--desde: calc((100% - var(--numero)) * var(--largo-mayor) + 7px);
	font-variant-numeric: tabular-nums;
	font-weight: 600;
	line-height: 20px;
	white-space: nowrap;
}

/* Hombres grow to the left. */
.estadistica-edades__hombres > div > * {
	inset-inline: auto var(--desde);
}

.estadistica-edades__hombres .estadistica-edades__antes,
.estadistica-edades__hombres .estadistica-edades__barra {
	border-radius: 0;
	border-start-start-radius: 4px;
	border-end-start-radius: 4px;
}

.estadistica-edades__hint {
	display: flex;
	flex-wrap: wrap;
	gap: 4px 20px;
	padding-top: 4px;
	color: var(--color-text-maxcontrast);
}

.estadistica-edades__muestra {
	display: inline-block;
	width: 20px;
	height: 10px;
	margin-inline-end: 6px;
	background-color: var(--color-primary-element);
}

.estadistica-edades__muestra--antes {
	height: 16px;
	background-color: var(--antes);
	vertical-align: middle;
}

@media screen and (max-width: 1020px) {
	.estadistica-edades__tablas {
		flex-flow: column;
	}

	.estadistica-edades__tablas > * {
		flex: none;
	}
}

@media (prefers-reduced-motion: no-preference) {
	.estadistica-edades__antes,
	.estadistica-edades__barra,
	.estadistica-edades__numero {
		transition: width 0.4s cubic-bezier(0.2, 0.7, 0.2, 1), inset-inline 0.4s cubic-bezier(0.2, 0.7, 0.2, 1);
	}
}

@media print {
	.estadistica-edades tr {
		break-inside: avoid;
	}
}
</style>
