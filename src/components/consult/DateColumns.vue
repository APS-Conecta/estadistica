<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	One column of a row at every date, as columns on one scale: a press on one
	moves the page to its date. A date with no figure has no column; one where the
	row does not compare is grey all the way up, and its name says so. Below, the
	highest in words, and since and until when it compares, with the row's other
	text.

	With several years side by side, each of them has a mark over its column. Only
	the dates of their cut can be pressed: one adds its year, or takes it away.
-->
<template>
	<section class="estadistica-fechas">
		<h4>{{ serie === 'P' ? 'En cada corte' : 'Mes a mes' }}</h4>
		<p v-if="name" class="estadistica-fechas__hint">
			{{ name }}
		</p>
		<div
			v-if="isDrawn"
			class="estadistica-fechas__todas"
			:class="{ 'estadistica-fechas__todas--anios': years.length }"
			role="group"
			:aria-label="`${serie === 'P' ? 'En cada corte' : 'Mes a mes'}: ${years.length ? 'elegir los años que se comparan' : 'ir a una fecha'}`">
			<NcButton
				v-for="(one, i) in columns"
				:key="one.fecha"
				variant="tertiary-no-background"
				class="estadistica-fechas__fecha"
				:class="{ 'estadistica-fechas__fecha--gris': one.estado === 'no_comparable' }"
				:aria-label="one.words"
				:aria-pressed="chosen.includes(i) ? 'true' : 'false'"
				:disabled="years.length > 0 && one.fecha.slice(5) !== fechas[at].slice(5)"
				:title="one.words"
				:style="{ '--alto': one.height, '--lugar': i / Math.max(1, columns.length - 1) }"
				@click="$emit('go', one.fecha)">
				<span v-if="one.value !== null" class="estadistica-fechas__cifra" aria-hidden="true">{{ figure(one.value) }}</span>
				<i v-if="one.value !== null" class="estadistica-fechas__barra" />
				<span v-if="years.length && chosen.includes(i)" class="estadistica-fechas__marca" aria-hidden="true">▼</span>
			</NcButton>
		</div>
		<div v-if="isDrawn" class="estadistica-fechas__anios" aria-hidden="true">
			<span v-for="year in calendar" :key="year.name" :style="{ flexGrow: year.dates }">{{ year.name }}</span>
		</div>
		<p>{{ summary }}</p>
		<p v-if="years.length || columna.estados.includes('no_comparable')" class="estadistica-fechas__hint">
			<template v-if="years.length">
				Con ▼, los años que comparas.
			</template>
			<template v-if="columna.estados.includes('no_comparable')">
				En gris, las fechas que no se comparan.
			</template>
		</p>
	</section>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import { dateName } from '../../query.js'
import { capitalized } from '../../status.js'
import { figure, inWords } from './figures.js'
import { limitInWords } from './stops.js'

export default {
	name: 'DateColumns',

	components: { NcButton },

	props: {
		/** One of the columnas of GET rem/fila. */
		columna: { type: Object, required: true },
		/** What to call it, when it is not the row's total. */
		name: { type: String, default: '' },
		/** The dates, as YYYY-MM, oldest first. */
		fechas: { type: Array, required: true },
		/** The place in them of the date shown, or of the newest one compared. */
		at: { type: Number, required: true },
		/** The places of the dates compared; empty for one date. */
		years: { type: Array, default: () => [] },
		serie: { type: String, required: true },
		/** Whether no cell of the whole row is filled at any date. */
		isBlank: { type: Boolean, required: true },
	},

	/** A date, when the person presses its column. */
	emits: ['go'],

	computed: {
		columns() {
			const tallest = Math.max(...this.columna.cifras.map((value) => value ?? 0)) || 1
			return this.fechas.map((fecha, i) => {
				const cell = { value: this.columna.cifras[i], estado: this.columna.estados[i] }
				return { ...cell, fecha, height: Math.max(0, cell.value ?? 0) / tallest, words: `${capitalized(dateName(this.serie, fecha))}: ${inWords(cell)}` }
			})
		},

		/** Whether some date is more than a blank: there is a column to draw, or one to say it cannot be. */
		isDrawn() {
			return this.columna.estados.some((estado) => estado !== 'sin_informar')
		},

		/** The one with the highest figure, the newest of those alike; null with none. */
		highest() {
			return this.columns.reduce((best, one) => one.value !== null && (best === null || one.value >= best.value) ? one : best, null)
		},

		chosen() {
			return this.years.length ? this.years : [this.at]
		},

		calendar() {
			const names = this.fechas.map((fecha) => fecha.slice(0, 4))
			return [...new Set(names)].map((name) => ({ name, dates: names.filter((one) => one === name).length }))
		},

		/** The years with a date whose figure DEIS's file does not let the app know. */
		unread() {
			return [...new Set(this.fechas.filter((_, i) => this.columna.estados[i] === 'ilegible').map((fecha) => fecha.slice(0, 4)))]
		},

		/** What its figures say, and only that: a date that does not compare, or cannot be read, is not a blank nor a 0. */
		figures() {
			const { highest, unread, columna: { cifras, estados } } = this
			if (highest === null) {
				if (unread.length) {
					return 'Aquí no hay cifras que se puedan leer.'
				}
				return this.isBlank ? 'El centro no tiene cifras en esta fila.' : 'Aquí no hay cifras en las fechas que se comparan.'
			}
			if (cifras.some(Boolean)) {
				return `El más alto${unread.length ? ' de las fechas que se pueden leer' : ''}: ${figure(highest.value)}, ${this.serie === 'P' ? 'al' : 'en'} ${dateName(this.serie, highest.fecha)}.`
			}
			const which = [
				!estados.every((estado) => ['cifra', 'sin_informar', 'ilegible'].includes(estado)) && 'se comparan',
				unread.length && 'se pueden leer',
			].filter(Boolean).join(' y ')
			return which ? `Todas las cifras de las fechas que ${which} son 0.` : 'Todas las cifras informadas son 0.'
		},

		summary() {
			const { unread, columna: { antes, despues } } = this
			const file = unread.length > 0 && `El archivo del DEIS no permite saber la cifra de ${new Intl.ListFormat('es').format(unread)}.`
			return [this.figures, file, antes && limitInWords(antes, 'desde'), despues && limitInWords(despues, 'hasta')].filter(Boolean).join(' ')
		},
	},

	methods: { figure },
}
</script>

<style scoped>
.estadistica-fechas h4 {
	margin: 0;
}

.estadistica-fechas__todas {
	display: flex;
	align-items: stretch;
	height: 168px;
	padding-top: 22px;
	border-bottom: 1px solid var(--color-border-maxcontrast);
}

/* The button is the whole height of its date; NcButton's own rules weigh more than one class. */
.estadistica-fechas__todas .estadistica-fechas__fecha {
	flex: 1 1 0;
	min-width: 0;
	min-height: 0;
	height: 100%;
	margin: 0;
	padding: 0;
	overflow: visible;
	border: 0;
	border-radius: 0;
}

.estadistica-fechas__todas .estadistica-fechas__fecha--gris,
.estadistica-fechas__todas .estadistica-fechas__fecha--gris:hover:not(:disabled) {
	background-color: var(--color-background-dark);
}

/* A reported 0 is a line on the floor; a blank is nothing. */
.estadistica-fechas__barra {
	position: absolute;
	bottom: 0;
	inset-inline: 1px;
	height: max(2px, 100% * var(--alto));
	border-radius: 4px 4px 0 0;
	background-color: color-mix(in srgb, var(--color-primary-element) 32%, var(--color-main-background));
}

.estadistica-fechas__fecha[aria-pressed='true'] .estadistica-fechas__barra,
.estadistica-fechas__fecha:hover .estadistica-fechas__barra {
	background-color: var(--color-primary-element);
}

/* Its number: over the one shown, and over another under the pointer or the focus. It leans inwards at either end. */
.estadistica-fechas__cifra {
	position: absolute;
	z-index: 1;
	bottom: calc(100% * var(--alto) + 2px);
	inset-inline-start: 50%;
	padding: 0 3px;
	border-radius: 4px;
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	font-size: var(--font-size-small, 13px);
	font-weight: 600;
	line-height: 1.3;
	opacity: 0;
	pointer-events: none;
	transform: translateX(calc(-100% * var(--lugar)));
	white-space: nowrap;
}

.estadistica-fechas__fecha[aria-pressed='true'] .estadistica-fechas__cifra,
.estadistica-fechas__fecha:hover .estadistica-fechas__cifra,
.estadistica-fechas__fecha:focus-visible .estadistica-fechas__cifra {
	opacity: 1;
}

.estadistica-fechas__fecha:hover .estadistica-fechas__cifra,
.estadistica-fechas__fecha:focus-visible .estadistica-fechas__cifra {
	z-index: 2;
}

/* As many marks as years: their numbers would be one over the other, and are in the tables. */
.estadistica-fechas__todas--anios {
	height: 112px;
}

.estadistica-fechas__todas--anios .estadistica-fechas__fecha {
	opacity: 1;
}

.estadistica-fechas__todas--anios .estadistica-fechas__fecha:not(:hover, :focus-visible) .estadistica-fechas__cifra {
	opacity: 0;
}

.estadistica-fechas__marca {
	position: absolute;
	bottom: calc(100% * var(--alto) + 2px);
	inset-inline: 0;
	color: var(--color-main-text);
	font-size: var(--font-size-small, 13px);
	line-height: 1;
}

/* Wider than its date where there are many: it leans inwards at either end, as the numbers do. */
@media screen {
	.estadistica-fechas__marca {
		inset-inline: 50% auto;
		transform: translateX(calc(-100% * var(--lugar)));
	}

	/* NcButton's padding of its text, wider than a date where there are many. */
	.estadistica-fechas__fecha {
		--default-grid-baseline: 0px;
	}
}

.estadistica-fechas__anios {
	display: flex;
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
}

.estadistica-fechas__anios span {
	flex: 1 1 0;
	min-width: 0;
	overflow: hidden;
}

.estadistica-fechas__hint {
	color: var(--color-text-maxcontrast);
}

@media (prefers-reduced-motion: no-preference) {
	.estadistica-fechas__barra {
		transition: background-color 0.25s;
	}
}

@media print {
	.estadistica-fechas {
		break-inside: avoid;
	}
}
</style>
