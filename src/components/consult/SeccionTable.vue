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

	With isSince, each figure is what its months add since January; a cell whose
	months are not added is «–», and its title says why, as it says the months a
	sum is without. A month no figure of the table has is said below.

	With a comparison, the figures are one column's in the years chosen, and the
	change from the first to the last. GET rem/comparacion says what each year of
	a row is: a grey cell is one that does not compare, its title why, and a «‡»
	one the app cannot read.
-->
<template>
	<table
		class="estadistica-seccion"
		:class="{
			'estadistica-seccion--anios': comparacion,
			'estadistica-seccion--wide': shown.length > COLUMNS_ON_A_PAGE,
			'estadistica-seccion--many': !comparacion && shown.length > COLUMNS_WITH_LEVEL_HEADINGS,
		}"
		:style="{ '--columnas': shown.length, '--caracteres': characters }">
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
					<span>{{ cell.text }}</span>
				</th>
				<th
					v-if="level === 0"
					class="estadistica-seccion__evolucion"
					:class="{ 'estadistica-wide-only': comparacion }"
					scope="col"
					:rowspan="head.length">
					<span>Evolución</span>
				</th>
			</tr>
		</thead>
		<tbody>
			<tr v-for="row in rows" :key="row.key" :class="row.kind && `estadistica-seccion__${row.kind}`">
				<th
					:scope="row.kind === 'heading' ? 'rowgroup' : 'row'"
					class="estadistica-seccion__name"
					:colspan="row.kind === 'heading' ? shown.length + 2 : 1"
					:style="{ '--nivel': row.depth }">
					<NcButton
						v-if="row.kind !== 'heading'"
						alignment="start"
						variant="tertiary-no-background"
						wide
						class="estadistica-seccion__fila"
						:data-fila="row.name"
						@click="$emit('open', row.name)">
						{{ row.text }}{{ row.isUnnamed ? ' †' : '' }}{{ row.isUnread ? ' ‡' : '' }}<span v-if="row.kind === 'closed'" class="hidden-visually"> (cerrada)</span>
					</NcButton>
					<span v-else class="estadistica-seccion__titulo">{{ row.text }}</span>
					<span v-if="row.isNew" class="estadistica-seccion__nueva" :title="NEW_ROW_TITLE">Nueva</span>
				</th>
				<template v-if="row.kind !== 'heading'">
					<td
						v-for="column in shown"
						:key="column.columna"
						:class="{ 'estadistica-seccion__gris': row.cells.get(column.columna)?.estado === 'no_comparable' }"
						:title="row.cells.get(column.columna)?.why">
						<span v-if="row.cells.get(column.columna)?.estado === 'no_comparable'" class="hidden-visually">no comparable</span>
						<template v-else>
							{{ row.cells.get(column.columna)?.text }}<span v-if="row.cells.get(column.columna)?.estado === 'no_se_suma'" class="hidden-visually"> no se suma</span>
						</template>
					</td>
					<td class="estadistica-seccion__evolucion" :class="{ 'estadistica-wide-only': comparacion }">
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
				<td :colspan="shown.length + 2">
					Ninguna fila tiene cifras en {{ comparacion ? 'esos años' : 'esta fecha' }}.
				</td>
			</tr>
		</tbody>
	</table>
	<p v-if="missing" class="estadistica-seccion__suma estadistica-pinned">
		{{ missing }}
	</p>
	<template v-for="row in rows" :key="row.key">
		<p v-if="row.sum" class="estadistica-seccion__suma estadistica-pinned">
			{{ row.sum }}
		</p>
	</template>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import EvolucionLine from './EvolucionLine.vue'
import { normalText } from '../../form-text.js'
import { cellOf, change, COLUMNS_ON_A_PAGE } from './figures.js'
import { isNew, missingInWords, NEW_ROW_TITLE, sinceJanuary } from './since.js'
import { isUnread, sumInWords } from './totals.js'

/**
 * A row DEIS gives a código and calls a total: the server's `total` is of the ones with none.
 *
 * @param text
 */
const isTotal = (text) => /^(sub-?)?total\b/i.test(text)

/** With more columns of the form than these, its last headings are printed from top to bottom. */
const COLUMNS_WITH_LEVEL_HEADINGS = 10

/** The longest word a cell with no figure is printed with, by its estado: on paper what the screen hides from sight is written, and wraps. */
const LONGEST_WORD = { no_se_suma: 'suma', no_comparable: 'comparable' }

/** The place of the change among the columns of a comparison, beside the years. */
const CHANGE = 'cambio'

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

	components: { EvolucionLine, NcButton },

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
		/** The dates of every fila's cifras, to add each year's months from January to the date shown; none for that month alone. */
		fechas: { type: Array, default: () => [] },
		/** The date shown, which the line of each row marks. */
		mes: { type: String, required: true },
		serie: { type: String, required: true },
		/** GET rem/evolucion of the first of columns; null while there is none. */
		evolucion: { type: Object, default: null },
		/** GET rem/comparacion of the sección: its years are shown in the place of columns. Null for one date. */
		comparacion: { type: Object, default: null },
		/** The heading to write over the years, by levels; empty where the person chose the column. */
		heading: { type: Array, default: () => [] },
		/** Whether to leave out the rows with no figure in columns at that date, or in any year of comparacion. */
		onlyFilled: { type: Boolean, default: false },
	},

	/** The row the person pressed: its código or, when it has none, its number in the form. */
	emits: ['open'],

	data() {
		return { COLUMNS_ON_A_PAGE, COLUMNS_WITH_LEVEL_HEADINGS, NEW_ROW_TITLE }
	},

	computed: {
		/** The columns drawn: those of the form, or the years compared and, from the first to the last of them, the change. */
		shown() {
			if (!this.comparacion) {
				return this.columns
			}
			const years = this.comparacion.anios.map(({ anio }) => anio)
			return [
				...years.map((anio) => ({ columna: anio, niveles: [...this.heading, String(anio)] })),
				...(years.length > 1 ? [{ columna: CHANGE, niveles: [`Cambio ${years[0]} a ${years.at(-1)}`] }] : []),
			]
		},

		/** What GET rem/comparacion gives each fila, by its number in the form. */
		compared() {
			return new Map(this.comparacion?.filas.map((one) => [one.fila, one]))
		},

		/** The headings' rows: neighbours under the same levels share a cell, and a short heading reaches down to the figures. */
		head() {
			const levels = this.shown.map(({ niveles }) => niveles.length ? niveles.map(normalText) : [''])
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
					const cells = this.cellsOf(fila)
					rows.push({
						key: fila.fila,
						name: fila.codigo ?? String(fila.fila),
						kind: fila.cerrada ? 'closed' : (fila.total || isTotal(text)) && 'total',
						text,
						depth: heads.length,
						isUnnamed: !this.comparacion && fila.sin_columna,
						isNew: isNew(fila.no_suman),
						isUnread: !this.comparacion && isUnread(fila),
						sum: sumInWords(fila, this.tabla, this.hoja, this.seccion),
						cells,
						isFilled: this.shown.some(({ columna }) => typeof cells.get(columna)?.value === 'number'),
					})
				}
			}
			return this.onlyFilled ? filled(rows) : rows
		},

		/** The longest word each column prints, all together, in figures: a point is half of one. On paper the letter is as small as they need. */
		characters() {
			const width = (text) => [...text].reduce((sum, character) => sum + (character === '.' ? 0.5 : 1), 0)
			const word = (cell) => LONGEST_WORD[cell?.estado] ?? cell?.text ?? ''
			const longest = ({ columna }) => Math.max(2, ...this.rows.map(({ cells }) => width(word(cells?.get(columna)))))
			return this.shown.reduce((sum, column) => sum + longest(column), 0)
		},

		/** The months that no sum shown has, in words. */
		missing() {
			return missingInWords(this.shown.flatMap(({ columna }) => {
				const sums = this.rows.map(({ cells }) => cells?.get(columna)).filter((cell) => cell?.estado === 'cifra')
				return (sums[0]?.missing ?? []).filter((mes) => sums.every(({ missing }) => missing.includes(mes)))
			}).filter((mes, i, all) => all.indexOf(mes) === i).sort())
		},
	},

	methods: {
		/**
		 * What the fila has in each column: its figure and its text or, where that year does not compare, why. A column it has no
		 * cell in is left out.
		 *
		 * @param {object} fila
		 */
		cellsOf(fila) {
			if (!this.comparacion) {
				return new Map(fila.celdas.map((columna, i) => {
					const cifras = fila.cifras.map((row) => row[i] ?? null)
					const one = { cifras, estados: cifras.map((value) => value === null ? 'sin_informar' : 'cifra'), no_suman: cifras.map(() => fila.no_suman[i]) }
					return [columna, cellOf(this.fechas.length ? { ...one, ...sinceJanuary(one, this.fechas) } : one, this.at)]
				}))
			}
			const one = this.compared.get(fila.fila)
			if (!one) {
				return new Map()
			}
			const { anios } = this.comparacion
			const missing = one.faltan.map((months, i) => months.map((month) => `${anios[i].anio}-${String(month).padStart(2, '0')}`))
			return new Map([
				...anios.map(({ anio }, i) => [anio, cellOf({ ...one, missing }, i)]),
				[CHANGE, { text: change(one.cambio) }],
			])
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

.estadistica-seccion--anios {
	--evolucion: 120px;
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

/* A year that does not compare stays grey under the pointer. */
.estadistica-seccion tbody tr > .estadistica-seccion__gris,
.estadistica-seccion tbody tr:hover > .estadistica-seccion__gris {
	background-color: var(--color-background-dark);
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

/* The whole name is the button, and it looks like the text it was; NcButton's own rules weigh more than one class. */
.estadistica-seccion .estadistica-seccion__name .estadistica-seccion__fila {
	min-height: 0;
	height: auto;
	margin: 0;
	padding: 0;
	border: 0;
	color: inherit;
	font: inherit;
}

.estadistica-seccion__fila :deep(.button-vue__text) {
	margin-block: 0;
	margin-inline-start: calc(-1 * var(--default-grid-baseline));
	padding-block: 0;
	font-weight: inherit;
	text-align: start;
	white-space: normal;
}

.estadistica-seccion__fila:hover :deep(.button-vue__text) {
	text-decoration: underline;
}

.estadistica-seccion__nueva {
	padding: 1px 6px;
	border-radius: var(--border-radius-small);
	background-color: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-size: var(--font-size-small, 13px);
}

/* A heading spans the row: its text, not its cell, stays in view. */
.estadistica-seccion__heading th.estadistica-seccion__name {
	max-width: none;
}

@media screen {
	/* The line gives way to the figures, down to half of itself. */
	.estadistica-seccion .estadistica-seccion__evolucion {
		width: calc(var(--evolucion) + 16px);
		min-width: 111px;
	}

	.estadistica-seccion .estadistica-seccion__evolucion > * {
		width: 100%;
		max-width: var(--evolucion);
	}

	.estadistica-seccion__titulo {
		display: inline-block;
		position: sticky;
		inset-inline-start: calc(8px + var(--nivel, 0) * 14px);
	}
}

@media screen and (max-width: 1020px) {
	.estadistica-seccion {
		width: var(--in-sight);
		margin-inline: 24px;
	}

	.estadistica-seccion .estadistica-seccion__name {
		min-width: 122px;
		max-width: 150px;
	}

	.estadistica-seccion__heading th.estadistica-seccion__name {
		max-width: none;
	}

	.estadistica-seccion__titulo {
		max-width: var(--in-sight);
	}

	.estadistica-seccion .estadistica-seccion__name .estadistica-seccion__fila {
		min-height: var(--default-clickable-area);
	}
}

.estadistica-seccion__closed > *,
.estadistica-seccion .estadistica-seccion__closed .estadistica-seccion__name {
	background-color: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
}

@media print {
	.estadistica-seccion {
		--evolucion: 90px;
	}

	.estadistica-seccion thead,
	.estadistica-seccion .estadistica-seccion__name {
		position: static;
	}

	.estadistica-seccion tr {
		break-inside: avoid;
	}

	.estadistica-seccion__heading {
		break-after: avoid;
	}

	.estadistica-seccion--wide {
		--evolucion: 5em;
		width: 100%;
		/* What fits beside 45 em of names, headings and padding, and a line for each column: a figure, or a letter of a word, is at most 0.6 em wide. */
		font-size: min(13px, calc((990px - 1px * var(--columnas)) / (45 + 0.6 * var(--caracteres))));
	}

	.estadistica-seccion--wide th,
	.estadistica-seccion--wide td {
		padding: 0.2em 0.3em;
		font-size: inherit !important;
	}

	.estadistica-seccion--wide thead th {
		line-height: 1.15;
	}

	.estadistica-seccion--wide .estadistica-seccion__name {
		min-width: 11em;
		max-width: 20em;
		padding-inline-start: calc(var(--nivel, 0) * 1em);
	}

	.estadistica-seccion--many {
		--evolucion: 3em;
	}

	.estadistica-seccion--many th,
	.estadistica-seccion--many td {
		padding-inline: 0.12em;
	}

	.estadistica-seccion--many .estadistica-seccion__name {
		min-width: 8em;
	}

	.estadistica-seccion--many .estadistica-seccion__evolucion {
		min-width: 0;
		padding-inline-end: 4px;
	}

	.estadistica-seccion--many thead th[scope='col'] > span {
		writing-mode: vertical-rl;
		max-height: 12em;
	}

	/* The long ones, beside several levels: with no height of its own, Chromium's first print takes them for wider and shrinks the page. */
	.estadistica-seccion--many thead th[scope='col']:not([rowspan='1']) > span {
		height: 12em;
	}

	.estadistica-seccion--many td {
		border-inline-start: 1px solid var(--color-border);
	}

	/* Static: a name is drawn, and read from the PDF, before its figures. */
	.estadistica-seccion__fila {
		position: static;
	}

	.estadistica-seccion__fila :deep(.button-vue__text) {
		margin-inline-start: 0;
	}
}
</style>
