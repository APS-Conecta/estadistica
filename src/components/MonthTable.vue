<!--
	A meta's months (#86, #195): every month or corte of each comparable year,
	newest first, with its percentage, its numerador and denominador and where
	they come from. Sin informar is said in words, never 0.
-->
<template>
	<div class="estadistica-month-table">
		<table>
			<caption>{{ caption }}</caption>
			<thead>
				<tr>
					<th scope="col">
						Mes
					</th>
					<th scope="col">
						Resultado
					</th>
					<th scope="col">
						Fuente
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="mes in months" :key="mes.mes">
					<th scope="row">
						{{ monthName(mes.mes) }}
					</th>
					<td>
						{{ mes.porcentaje === null ? 'sin informar' : `${formatValue(mes.porcentaje)} %` }} <span v-if="mes.porcentaje !== null" class="estadistica-month-table__count">({{ formatValue(mes.numerador) }} de {{ formatValue(mes.denominador) }})</span>
					</td>
					<td>{{ mes.origen ? originText(mes.origen, mes.fecha_corte) : '—' }}</td>
				</tr>
			</tbody>
		</table>
	</div>
</template>

<script>
import { monthName } from '../aps/dates.js'
import { formatValue } from '../charts.js'
import { originText } from '../query.js'

export default {
	name: 'MonthTable',

	props: {
		/** GET resumen's historico years, with figures: [{ anio, meses: [{ mes, numerador, denominador, porcentaje, origen, fecha_corte }] }]. */
		years: { type: Array, required: true },
		caption: { type: String, required: true },
	},

	computed: {
		/** Every month of every year, the newest first. */
		months() {
			return this.years.flatMap((year) => year.meses).toSorted((a, b) => b.mes.localeCompare(a.mes))
		},
	},

	methods: {
		formatValue,
		monthName,
		originText,
	},
}
</script>

<style scoped>
/* A narrow sidebar scrolls the table, never the page. */
.estadistica-month-table {
	min-width: 0;
	overflow-x: auto;
}

.estadistica-month-table table {
	width: 100%;
	border-collapse: collapse;
	font-variant-numeric: tabular-nums;
}

.estadistica-month-table caption {
	white-space: normal;
	text-align: start;
	font-weight: bold;
}

.estadistica-month-table th,
.estadistica-month-table td {
	padding: 2px 6px;
	border-bottom: 1px solid var(--color-border);
	text-align: end;
	vertical-align: top;
}

/* «N de D» under its percentage, so a year's column stays narrow enough for the sidebar. */
.estadistica-month-table__count {
	display: block;
	color: var(--color-text-maxcontrast);
	white-space: nowrap;
}

.estadistica-month-table th[scope='row'],
.estadistica-month-table th:first-child,
.estadistica-month-table td:last-child {
	text-align: start;
}
</style>
