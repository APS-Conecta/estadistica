<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	One table of a sección as DEIS's form draws it: its headings by levels, its
	rows in order under their own headings, and our figures at one date. The
	server says which cells can have a figure (GET rem/seccion); a cell nobody
	filled is «–», a row with a figure DEIS's file gives no column has a «†», and
	a total the app cannot read whole, a «‡». The last column draws the first one
	over every date. Below, what each total adds that does not add every row in
	every column.
-->
<template>
	<table class="estadistica-seccion">
		<caption class="hidden-visually">
			{{ name }}
		</caption>
		<thead>
			<tr v-for="(cells, level) in head" :key="level">
				<th v-if="level === 0" class="estadistica-seccion__name" :rowspan="head.length">
					<span class="hidden-visually">Fila</span>
				</th>
				<th
					v-for="cell in cells"
					:key="cell.key"
					:scope="cell.colspan > 1 ? 'colgroup' : 'col'"
					:colspan="cell.colspan"
					:rowspan="cell.rowspan">
					{{ cell.text }}
				</th>
				<th
					v-if="level === 0"
					class="estadistica-seccion__evolucion"
					scope="col"
					:rowspan="head.length">
					Evolución
				</th>
			</tr>
		</thead>
		<tbody>
			<tr v-for="row in rows" :key="row.key" :class="row.kind && `estadistica-seccion__${row.kind}`">
				<th
					:scope="row.kind === 'heading' ? 'rowgroup' : 'row'"
					class="estadistica-seccion__name"
					:colspan="row.kind === 'heading' ? columns.length + 2 : 1"
					:style="{ '--nivel': row.depth }">
					{{ row.text }}{{ row.isUnnamed ? ' †' : '' }}{{ row.isUnread ? ' ‡' : '' }}
				</th>
				<template v-if="row.kind !== 'heading'">
					<td v-for="column in columns" :key="column.columna">
						{{ row.figures.has(column.columna) ? figure(row.figures.get(column.columna)) : '' }}
					</td>
					<td class="estadistica-seccion__evolucion">
						<EvolucionLine
							v-if="lines.has(row.key)"
							:fila="lines.get(row.key)"
							:fechas="evolucion.fechas"
							:mes="mes"
							:serie="serie" />
					</td>
				</template>
			</tr>
			<tr v-if="!rows.length">
				<td :colspan="columns.length + 2">
					Ninguna fila tiene cifras en esta fecha.
				</td>
			</tr>
		</tbody>
	</table>
	<template v-for="row in rows" :key="row.key">
		<p v-if="row.sum" class="estadistica-seccion__suma">
			{{ row.sum }}
		</p>
	</template>
</template>

<script>
import EvolucionLine from './EvolucionLine.vue'
import { normalText } from '../../form-text.js'
import { isUnread, sumInWords } from './totals.js'

/** A row DEIS gives a código and calls a total: the server's `total` is of the ones with none. */
const isTotal = (text) => /^(sub-?)?total\b/i.test(text)

/**
 * The rows with a figure and the headings above them. A heading left with no
 * row goes: the next one of its level, or a row outside it, ends it.
 *
 * @param {object[]} rows
 */
function filled(rows) {
	const kept = []
	let above = []
	let isBelowARow = false
	for (const row of rows) {
		if (row.kind !== 'heading' || isBelowARow) {
			above = above.filter(({ depth }) => depth < row.depth)
		}
		isBelowARow = row.kind !== 'heading'
		if (!isBelowARow) {
			above.push(row)
		} else if (row.isFilled) {
			kept.push(...above, row)
			above = []
		}
	}
	return kept
}

export default {
	name: 'SeccionTable',

	components: { EvolucionLine },

	props: {
		/** What a screen reader calls the table. */
		name: { type: String, required: true },
		/** The columns to show, of tabla. */
		columns: { type: Array, required: true },
		/** One tabla of GET rem/seccion, with all its columns. */
		tabla: { type: Object, required: true },
		/** The hoja and the sección the tabla is in, as GET rem/seccion names them. */
		hoja: { type: String, required: true },
		seccion: { type: String, required: true },
		/** The place in every fila's cifras of the date shown; -1 with none. */
		at: { type: Number, required: true },
		/** The date shown, which the line of each row marks. */
		mes: { type: String, required: true },
		serie: { type: String, required: true },
		/** GET rem/evolucion of the first of columns; null while there is none. */
		evolucion: { type: Object, default: null },
		/** Whether to leave out the rows with no figure in columns at that date. */
		onlyFilled: { type: Boolean, default: false },
	},

	computed: {
		/** The headings' rows: neighbours under the same levels share a cell, and a short heading reaches down to the figures. */
		head() {
			const levels = this.columns.map(({ niveles }) => niveles.length ? niveles.map(normalText) : [''])
			const depth = Math.max(1, ...levels.map(({ length }) => length))
			return Array.from({ length: depth }, (_, level) => {
				const cells = []
				levels.forEach((path, i) => {
					if (level >= path.length) {
						return
					}
					const rowspan = level === path.length - 1 ? depth - level : 1
					const key = JSON.stringify([path.slice(0, level + 1), rowspan])
					if (cells.at(-1)?.path === key && cells.at(-1).end === i) {
						cells.at(-1).colspan++
						cells.at(-1).end++
					} else {
						cells.push({ key: i, path: key, end: i + 1, text: path[level], colspan: 1, rowspan })
					}
				})
				return cells
			})
		},

		/** What GET rem/evolucion gives each fila, by its number in the form. */
		lines() {
			return new Map(this.evolucion?.filas.map((one) => [one.fila, one]))
		},

		/** The filas, with the headings above them the form writes once for several. */
		rows() {
			const rows = []
			let above = []
			for (const fila of this.tabla.filas) {
				const path = fila.niveles.map(normalText)
				const heads = fila.encabezado ? path : path.slice(0, -1)
				heads.forEach((text, depth) => {
					if (heads.slice(0, depth + 1).some((level, i) => level !== above[i])) {
						rows.push({ key: `${fila.fila}-${depth}`, kind: 'heading', text, depth })
						above = heads.slice(0, depth + 1)
					}
				})
				above = heads
				if (!fila.encabezado) {
					const text = path.at(-1) ?? ''
					const figures = new Map(fila.celdas.map((columna, i) => [columna, fila.cifras[this.at]?.[i] ?? null]))
					rows.push({
						key: fila.fila,
						kind: fila.cerrada ? 'closed' : (fila.total || isTotal(text)) && 'total',
						text,
						depth: heads.length,
						isUnnamed: fila.sin_columna,
						isUnread: isUnread(fila),
						sum: sumInWords(fila, this.tabla, this.hoja, this.seccion),
						figures,
						isFilled: this.columns.some(({ columna }) => typeof figures.get(columna) === 'number'),
					})
				}
			}
			return this.onlyFilled ? filled(rows) : rows
		},
	},

	methods: {
		/** @param {?number} value null when nobody filled the cell */
		figure(value) {
			return value === null ? '–' : value.toLocaleString('es-CL', { maximumFractionDigits: 6 })
		},
	},
}
</script>

<style scoped>
/* Separate borders: a collapsed one stays behind when its sticky cell moves. */
.estadistica-seccion {
	--evolucion: 190px;
	border-collapse: separate;
	border-spacing: 0;
	margin-bottom: 16px;
}

.estadistica-seccion th,
.estadistica-seccion td {
	padding: 3px 8px;
	border-bottom: 1px solid var(--color-border);
	text-align: end;
	white-space: nowrap;
	font-weight: normal;
	font-variant-numeric: tabular-nums;
}

.estadistica-seccion thead {
	position: sticky;
	top: 0;
	z-index: 2;
}

.estadistica-seccion thead th {
	max-width: 140px;
	background-color: var(--color-main-background);
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
	font-weight: 600;
	vertical-align: bottom;
	white-space: normal;
}

.estadistica-seccion thead th[scope='colgroup'] {
	max-width: none;
	text-align: center;
}

.estadistica-seccion .estadistica-seccion__evolucion {
	min-width: calc(var(--evolucion) + 16px);
	max-width: none;
}

/* It fits beside three columns at 1280 px. */
@media (max-width: 1365px) {
	.estadistica-seccion {
		--evolucion: 134px;
	}
}

.estadistica-seccion .estadistica-seccion__name {
	position: sticky;
	inset-inline-start: 0;
	z-index: 1;
	min-width: 212px;
	max-width: 320px;
	padding-inline-start: calc(8px + var(--nivel, 0) * 14px);
	background-color: var(--color-main-background);
	text-align: start;
	white-space: normal;
}

.estadistica-seccion tbody tr:hover > * {
	background-color: var(--color-background-hover);
}

.estadistica-seccion__heading th.estadistica-seccion__name,
.estadistica-seccion .estadistica-seccion__total > * {
	font-weight: bold;
}

.estadistica-seccion__suma {
	max-width: 100ch;
	margin-bottom: 8px;
	color: var(--color-text-maxcontrast);
}

/* A heading spans the row: its text, not its cell, stays in view. */
.estadistica-seccion__heading th.estadistica-seccion__name {
	max-width: none;
}

.estadistica-seccion__closed > *,
.estadistica-seccion .estadistica-seccion__closed .estadistica-seccion__name {
	background-color: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
}
</style>
