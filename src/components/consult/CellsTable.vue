<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	Columns of a row as a table, a line for each and a date or a year for each of
	its figures. A cell that does not compare is grey, and its title says why, as
	that of a sum with a month missing or of months not added; with no figure it
	is blank, «–» or «‡» as its estado says. A table that does
	not fit scrolls sideways with its names in view. With isShaded, one colour
	goes from light to dark up to the table's highest figure, under the number.
-->
<template>
	<div
		class="estadistica-celdas estadistica-holds-table"
		:role="isLong ? 'region' : undefined"
		:aria-label="isLong ? name : undefined"
		:tabindex="isLong ? 0 : undefined">
		<!-- Focusable where it may not fit: a person without a mouse scrolls it with the arrows. -->
		<table :aria-label="name" :class="{ 'estadistica-celdas__tonos': isShaded }" :style="{ '--columnas': heads.length }">
			<thead>
				<tr>
					<th scope="col">
						<slot />
					</th>
					<th v-for="head in heads" :key="head" scope="col">
						{{ head }}
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="row in rows" :key="row.key" :class="{ 'estadistica-celdas__pedida': row.isMarked }">
					<th scope="row">
						{{ row.name }}
					</th>
					<td
						v-for="(cell, i) in row.cells"
						:key="i"
						:class="{ 'estadistica-celdas__gris': cell.estado === 'no_comparable', 'estadistica-celdas__tono': isShaded && cell.value > 0 }"
						:style="isShaded && cell.value > 0 ? { '--tono': cell.value / highest } : undefined"
						:title="cell.why">
						<span v-if="cell.estado === 'no_comparable'" class="hidden-visually">no comparable</span>
						<template v-else>
							{{ cell.text }}<span v-if="cell.estado === 'no_se_suma'" class="hidden-visually"> no se suma</span>
						</template>
					</td>
				</tr>
			</tbody>
		</table>
	</div>
</template>

<script>
/** More columns than these may not fit: one date has two, itself and the year before. */
const COLUMNS_THAT_FIT = 2

export default {
	name: 'CellsTable',

	props: {
		name: { type: String, required: true },
		/** The heading of each column of figures. */
		heads: { type: Array, required: true },
		/** {key, name, cells, isMarked}, with one of cells a head: {value, estado, text, why}, as cellOf (figures.js) gives it; isMarked when the question asked for it. */
		rows: { type: Array, required: true },
		isShaded: { type: Boolean, default: false },
	},

	computed: {
		isLong() {
			return this.heads.length > COLUMNS_THAT_FIT
		},

		highest() {
			return Math.max(...this.rows.flatMap(({ cells }) => cells.map(({ value }) => value ?? 0)))
		},
	},
}
</script>

<style scoped>
.estadistica-celdas {
	overflow-x: auto;
}

/* Separate borders: a collapsed one stays behind when its sticky cell moves. */
.estadistica-celdas table {
	width: 100%;
	border-collapse: separate;
	border-spacing: 0;
}

.estadistica-celdas th,
.estadistica-celdas td {
	padding: 4px 6px;
	border-bottom: 1px solid var(--color-border);
	font-variant-numeric: tabular-nums;
	font-weight: normal;
	text-align: end;
	vertical-align: bottom;
	white-space: normal;
}

.estadistica-celdas td {
	white-space: nowrap;
}

.estadistica-celdas thead th {
	color: var(--color-text-maxcontrast);
}

.estadistica-celdas th:first-child {
	position: sticky;
	z-index: 1;
	inset-inline-start: 0;
	min-width: 110px;
	padding-inline-start: 0;
	background-color: var(--color-main-background);
	text-align: start;
}

.estadistica-celdas :deep(h4),
.estadistica-celdas :deep(h5) {
	margin: 0;
	color: var(--color-main-text);
}

.estadistica-celdas :deep(h5) {
	font-size: inherit;
	font-weight: 600;
}

.estadistica-celdas .estadistica-celdas__pedida > * {
	font-weight: bold;
}

.estadistica-celdas .estadistica-celdas__pedida > th {
	background-color: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
}

/* Eight years fit in half a page. */
.estadistica-celdas .estadistica-celdas__tonos {
	border-spacing: 2px;
}

.estadistica-celdas__tonos th,
.estadistica-celdas__tonos td {
	padding: 2px 3px;
	border-bottom: 0;
	border-radius: 3px;
}

.estadistica-celdas .estadistica-celdas__gris {
	background-color: var(--color-background-dark);
}

/* Up to 35 %: the number keeps 4.5:1 over any colour the theme may have, in light and in dark. */
.estadistica-celdas .estadistica-celdas__tono {
	background-color: color-mix(in srgb, var(--color-primary-element) calc(5% + 30% * var(--tono)), var(--color-main-background));
	color: var(--color-main-text);
}

/* On a phone the page is its scroll (App.vue), so the headings stay in view too. */
@media screen and (max-width: 1020px) {
	.estadistica-celdas {
		padding-inline: 24px;
		overflow: visible;
	}

	.estadistica-celdas table {
		width: var(--in-sight);
	}

	.estadistica-celdas thead th {
		position: sticky;
		top: 0;
		z-index: 1;
		background-color: var(--color-main-background);
	}

	.estadistica-celdas thead th:first-child {
		z-index: 2;
	}
}

@media print {
	.estadistica-celdas {
		overflow: visible;
	}

	.estadistica-celdas tr {
		break-inside: avoid;
	}

	.estadistica-celdas th:first-child {
		position: static;
		min-width: 8em;
	}

	.estadistica-celdas th,
	.estadistica-celdas td {
		padding-inline: 3px;
		/* What fits beside the names with «no comparable» in every year but one: in bold, its longest word is 6.6 em wide. Up to nine years, that is 13 px. */
		font-size: min(var(--font-size-small, 13px), calc((990px - 6px * var(--columnas)) / (5.5 + 6.6 * var(--columnas))));
	}
}
</style>
