<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	One row's figures at every date, as a small line: from 0, with a gap where
	GET rem/evolucion gives none, and a dot at the date shown. Its title says it
	in words, with the years it stops at and why; the table has each figure at
	its own date. Nothing is drawn for a row with no figure. The table says
	how wide it is: the line stretches, and its stroke and the dot do not.
-->
<template>
	<svg
		v-if="points.length"
		class="estadistica-evolucion"
		:height="HEIGHT"
		role="img">
		<title>{{ words }}</title>
		<svg :viewBox="`0 0 ${WIDTH} ${HEIGHT}`" preserveAspectRatio="none">
			<path :d="path" vector-effect="non-scaling-stroke" />
		</svg>
		<circle
			v-if="shown"
			:cx="`${shown.x / WIDTH * 100}%`"
			:cy="shown.y"
			r="4" />
	</svg>
</template>

<script>
import { normalText } from '../../form-text.js'
import { dateName } from '../../query.js'

const WIDTH = 190
const HEIGHT = 26
/** The room a dot needs at either end of the line, and over and under it. */
const SIDE = 6
const EDGE = 4

/** What a year where the line stops did, by the motivo of GET rem/evolucion. */
const REASONS = {
	sin_formulario: ({ anio }) => `la app no tiene el formulario de ${anio}`,
	sin_fila: ({ anio }) => `el formulario de ${anio} no tiene esta fila`,
	otro_texto: ({ anio, niveles }) => `en el formulario de ${anio} la fila dice «${niveles.map(normalText).join(' › ')}»`,
	fila_repetida: ({ anio }) => `el formulario de ${anio} tiene más de una fila que podría ser esta`,
	sin_columna: ({ anio }) => `el formulario de ${anio} no tiene esta columna`,
	columna_repetida: ({ anio }) => `el formulario de ${anio} tiene más de una columna con este título`,
}

export default {
	name: 'EvolucionLine',

	props: {
		/** One of the filas of GET rem/evolucion. */
		fila: { type: Object, required: true },
		/** Its fechas. */
		fechas: { type: Array, required: true },
		/** The date the table shows. */
		mes: { type: String, required: true },
		serie: { type: String, required: true },
	},

	data() {
		return { WIDTH, HEIGHT }
	},

	computed: {
		/** The dates with a figure, each in its place: a negative one, of a total that subtracts, goes under 0. */
		points() {
			const values = this.fila.cifras.filter((value) => value !== null)
			const low = Math.min(0, ...values)
			const high = Math.max(1, ...values)
			const step = (WIDTH - 2 * SIDE) / Math.max(1, this.fechas.length - 1)
			return this.fila.cifras
				.map((value, at) => ({
					value,
					at,
					x: Number((SIDE + at * step).toFixed(1)),
					y: Number((HEIGHT - EDGE - (HEIGHT - 2 * EDGE) * (value - low) / (high - low)).toFixed(1)),
				}))
				.filter(({ value }) => value !== null)
		},

		/** A date with no neighbour is a dot: a line of no length with round ends. */
		path() {
			return this.points.map(({ x, y, at }, i) => {
				const isJoined = this.points[i - 1]?.at === at - 1
				const isAlone = !isJoined && this.points[i + 1]?.at !== at + 1
				return `${isJoined ? 'L' : 'M'}${x} ${y}${isAlone ? 'h.01' : ''}`
			}).join('')
		},

		shown() {
			return this.points.find(({ at }) => this.fechas[at] === this.mes)
		},

		words() {
			const say = ({ value, at }) => `${value.toLocaleString('es-CL', { maximumFractionDigits: 6 })} (${dateName(this.serie, this.fechas[at])})`
			const [first] = this.points
			const last = this.points.at(-1)
			const ordered = this.points.toSorted((one, other) => one.value - other.value)
			const { antes, despues } = this.fila
			return [
				first === last ? `Una sola cifra: ${say(first)}.` : `De ${say(first)} a ${say(last)}. La menor es ${say(ordered[0])} y la mayor, ${say(ordered.at(-1))}.`,
				`Con cifra comparable en ${this.points.length} de ${this.fechas.length} fechas.`,
				antes && `No se compara con ${antes.anio} ni antes: ${REASONS[antes.motivo](antes)}.`,
				despues && `No se compara con ${despues.anio} ni después: ${REASONS[despues.motivo](despues)}.`,
			].filter(Boolean).join(' ')
		},
	},
}
</script>

<style scoped>
.estadistica-evolucion {
	display: block;
	width: var(--evolucion);
	overflow: visible;
}

.estadistica-evolucion path {
	fill: none;
	stroke: var(--color-primary-element);
	stroke-linecap: round;
	stroke-linejoin: round;
	stroke-opacity: 0.7;
	stroke-width: 2;
}

.estadistica-evolucion circle {
	fill: var(--color-primary-element);
	stroke: var(--color-main-background);
	stroke-width: 2;
}

@media (prefers-reduced-motion: no-preference) {
	.estadistica-evolucion circle {
		transition: cx 0.3s, cy 0.3s;
	}
}
</style>
