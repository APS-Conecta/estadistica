<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	One table of a sección as DEIS's form draws it: its headings by levels, its
	rows in order under their own headings, and our figures at one date. The
	server says which cells can have a figure (GET rem/seccion); a cell nobody
	filled is «–».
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
			</tr>
		</thead>
		<tbody>
			<tr v-for="row in rows" :key="row.key" :class="row.kind && `estadistica-seccion__${row.kind}`">
				<th
					:scope="row.kind === 'heading' ? 'rowgroup' : 'row'"
					class="estadistica-seccion__name"
					:colspan="row.kind === 'heading' ? columns.length + 1 : 1"
					:style="{ '--nivel': row.depth }">
					{{ row.text }}
				</th>
				<template v-if="row.kind !== 'heading'">
					<td v-for="column in columns" :key="column.columna">
						{{ row.figures.has(column.columna) ? figure(row.figures.get(column.columna)) : '' }}
					</td>
				</template>
			</tr>
		</tbody>
	</table>
</template>

<script>
import { normalText } from '../../form-text.js'

export default {
	name: 'SeccionTable',

	props: {
		/** What a screen reader calls the table. */
		name: { type: String, required: true },
		/** The columns to show, of one tabla of GET rem/seccion. */
		columns: { type: Array, required: true },
		/** The tabla's filas. */
		filas: { type: Array, required: true },
		/** The place in every fila's cifras of the date shown; -1 with none. */
		at: { type: Number, required: true },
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

		/** The filas, with the headings above them the form writes once for several. */
		rows() {
			const rows = []
			let above = []
			for (const fila of this.filas) {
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
					rows.push({
						key: fila.fila,
						kind: fila.cerrada ? 'closed' : /^(sub-?)?total\b/i.test(text) && 'total',
						text,
						depth: heads.length,
						figures: new Map(fila.celdas.map((columna, i) => [columna, fila.cifras[this.at]?.[i] ?? null])),
					})
				}
			}
			return rows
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
	border-collapse: separate;
	border-spacing: 0;
	margin-bottom: 16px;
}

.estadistica-seccion th,
.estadistica-seccion td {
	padding: 3px 12px;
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

.estadistica-seccion .estadistica-seccion__name {
	position: sticky;
	inset-inline-start: 0;
	z-index: 1;
	min-width: 212px;
	max-width: 320px;
	padding-inline-start: calc(12px + var(--nivel, 0) * 14px);
	background-color: var(--color-main-background);
	text-align: start;
	white-space: normal;
}

.estadistica-seccion tbody tr:hover > * {
	background-color: var(--color-background-hover);
}

.estadistica-seccion__heading th.estadistica-seccion__name,
.estadistica-seccion__total > * {
	font-weight: bold;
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
