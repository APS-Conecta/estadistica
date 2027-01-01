<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	One row of a sección at one date: its totals with the year before, its ages,
	every date as columns, and its other columns as a table. GET rem/fila says
	what each column is and gives every date at once, so moving the date asks for
	nothing while the form is the same one.
-->
<template>
	<p v-if="bare">
		{{ bare }}
	</p>
	<div v-else class="estadistica-fila" :class="{ 'estadistica-fila--sin-edades': !fila.grupos.length }">
		<div v-if="fila.totales.length" class="estadistica-fila__totales">
			<p v-for="total in totals" :key="total.columna" class="estadistica-fila__total">
				<strong>{{ total.text }}</strong>
				{{ total.name }}
				<small v-if="total.before">{{ total.before }}</small>
			</p>
		</div>
		<DateColumns
			class="estadistica-fila__fechas"
			:columna="lead"
			:name="fila.totales.length ? '' : nameOf(lead)"
			:fechas="fechas"
			:at="at"
			:serie="fila.serie"
			:isBlank="isBlank"
			@go="$emit('go', $event)" />
		<div v-if="fila.grupos.length" class="estadistica-fila__edades">
			<AgeBars
				v-for="(grupo, i) in fila.grupos"
				:key="i"
				:grupo="grupo"
				:columnas="columnas"
				:fechas="fechas"
				:at="at"
				:before="before" />
		</div>
		<section v-if="fila.otras.length" class="estadistica-fila__otras">
			<table aria-label="En esta misma fila">
				<thead>
					<tr>
						<th scope="col">
							<h4>En esta misma fila</h4>
						</th>
						<th v-for="i in shown" :key="i" scope="col">
							{{ capitalized(monthName(fechas[i])) }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="other in others" :key="other.columna">
						<th scope="row">
							{{ other.name }}
						</th>
						<td v-for="(cell, i) in other.cells" :key="i" :class="{ 'estadistica-fila__gris': cell.estado === 'no_comparable' }">
							<span v-if="cell.estado === 'no_comparable'" class="hidden-visually">no comparable</span>
							<template v-else>
								{{ cell.estado === 'ilegible' ? '‡' : cell.estado === 'sin_celda' ? '' : figure(cell.value) }}
							</template>
						</td>
					</tr>
				</tbody>
			</table>
			<p class="estadistica-fila__hint">
				El guion (–) significa «sin informar».
				<template v-if="hasOther('no_comparable')">
					En gris: en esa fecha la fila o la columna no existía, o tenía otro texto.
				</template>
				<template v-if="hasOther('ilegible')">
					Donde dice ‡, el archivo del DEIS de ese año no permite saber la cifra.
				</template>
			</p>
		</section>
	</div>
</template>

<script>
import AgeBars from './AgeBars.vue'
import DateColumns from './DateColumns.vue'
import { monthName } from '../../aps/dates.js'
import { normalText } from '../../form-text.js'
import { capitalized } from '../../status.js'
import { figure, inWords } from './figures.js'

export default {
	name: 'RowPage',

	components: { AgeBars, DateColumns },

	props: {
		/** GET rem/fila. */
		fila: { type: Object, required: true },
		/** The date shown, one of its fechas. */
		mes: { type: String, required: true },
	},

	/** A date, when the person presses its column. */
	emits: ['go'],

	computed: {
		/** Why there is nothing to draw; '' when there is. */
		bare() {
			const { anio, serie, cerrada, columnas, fechas } = this.fila
			if (!columnas.length) {
				return cerrada ? `El formulario de ${anio} tiene cerrada esta fila.` : `El archivo del DEIS de ${anio} no dice en qué columna va cada cifra de esta fila.`
			}
			return fechas.length ? '' : `El centro no tiene cifras de la Serie ${serie}.`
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

		/** The dates «En esta misma fila» has. */
		shown() {
			return [this.at, this.before].filter((i) => i >= 0)
		},

		columnas() {
			return new Map(this.fila.columnas.map((one) => [one.columna, one]))
		},

		/** The column drawn over the dates: the row's total or, with none, its first. */
		lead() {
			return this.columnas.get(this.fila.totales[0]) ?? this.fila.columnas[0]
		},

		/** Whether nobody filled any cell of the row, at any date. */
		isBlank() {
			return this.fila.columnas.every(({ estados }) => estados.every((estado) => estado === 'sin_informar'))
		},

		totals() {
			return this.fila.totales.map((columna) => {
				const one = this.columnas.get(columna)
				return {
					columna,
					text: capitalized(inWords(this.cellOf(one, this.at))),
					name: one.niveles.slice(one.niveles.length > 1 ? 1 : 0).map(normalText).join(', '),
					before: this.before < 0 ? '' : `${inWords(this.cellOf(one, this.before))} en ${monthName(this.fechas[this.before])}`,
				}
			})
		},

		others() {
			return this.fila.otras.map((columna) => {
				const one = this.columnas.get(columna)
				return { columna, name: this.nameOf(one), cells: this.shown.map((i) => this.cellOf(one, i)) }
			})
		},
	},

	methods: {
		capitalized,
		figure,
		monthName,

		/** @param {object} one of the columnas */
		nameOf(one) {
			return one.niveles.map(normalText).join(', ') || 'Sin título'
		},

		/**
		 * @param {object} one of the columnas
		 * @param {number} i the place of a date
		 */
		cellOf(one, i) {
			return { value: one.cifras[i], estado: one.estados[i] }
		},

		/**
		 * Whether some cell of «En esta misma fila» is so.
		 *
		 * @param {string} estado
		 */
		hasOther(estado) {
			return this.others.some(({ cells }) => cells.some((cell) => cell.estado === estado))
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

.estadistica-fila__totales {
	display: flex;
	flex-wrap: wrap;
	grid-area: totales;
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

.estadistica-fila__otras table {
	width: 100%;
	border-collapse: collapse;
}

.estadistica-fila__otras th,
.estadistica-fila__otras td {
	padding: 4px 8px;
	border-bottom: 1px solid var(--color-border);
	font-variant-numeric: tabular-nums;
	font-weight: normal;
	text-align: end;
	vertical-align: bottom;
	white-space: normal;
}

.estadistica-fila__otras thead th {
	color: var(--color-text-maxcontrast);
}

.estadistica-fila__otras th:first-child {
	width: 56%;
	padding-inline-start: 0;
	text-align: start;
}

.estadistica-fila__otras h4 {
	margin: 0;
	color: var(--color-main-text);
}

.estadistica-fila__otras td:nth-child(2) {
	font-weight: 600;
}

.estadistica-fila__otras .estadistica-fila__gris {
	background-color: var(--color-background-dark);
}

.estadistica-fila__hint {
	padding-top: 4px;
	color: var(--color-text-maxcontrast);
}

@media (max-width: 1180px) {
	.estadistica-fila,
	.estadistica-fila--sin-edades {
		grid-template-areas: none;
		grid-template-rows: none;
		grid-template-columns: minmax(0, 1fr);
	}

	.estadistica-fila > * {
		grid-area: auto;
	}

	/* The ages come right after the totals. */
	.estadistica-fila__fechas,
	.estadistica-fila__otras {
		order: 1;
	}
}
</style>
