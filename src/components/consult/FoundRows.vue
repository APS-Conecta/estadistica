<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	The rows POST rem/buscar found for a question, best first, each with its
	newest figure and its «Evolución»; or that there is none, and the two ways
	on. The title takes the focus when an answer comes: it is read aloud, and the
	rows are the next thing a keyboard reaches.
-->
<template>
	<div class="estadistica-halladas">
		<h3 ref="title" tabindex="-1">
			{{ title }}
		</h3>
		<p v-if="!filas.length">
			Prueba con otra palabra, o elige la hoja en la lista, por su número y título.
		</p>
		<template v-else>
			<p>Cada una es una fila del REM. La app no las suma.</p>
			<table aria-label="Filas del REM que calzan">
				<thead>
					<tr>
						<th scope="col">
							Hoja
						</th>
						<th scope="col">
							Fila
						</th>
						<th scope="col" class="estadistica-halladas__cifra">
							Última cifra
						</th>
						<th scope="col" class="estadistica-halladas__evolucion estadistica-wide-only">
							Evolución
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="fila in filas" :key="placeOf(fila).join('/')">
						<td><strong>{{ fila.hoja }}</strong></td>
						<th scope="row">
							<NcButton
								variant="tertiary"
								alignment="start"
								@click="$emit('open', placeOf(fila))">
								{{ nameOf(fila) }}
							</NcButton>
							<small>{{ seccionOf(fila) }}</small>
							<small v-if="fila.hasta">Solo en formularios anteriores, hasta el de {{ fila.hasta }}</small>
						</th>
						<td class="estadistica-halladas__cifra">
							<template v-if="fila.mes">
								<strong>{{ figure(fila.cifra) }}</strong>
								<small>{{ dateName(fila.serie, fila.mes) }}</small>
							</template>
							<template v-else>
								Sin informar
							</template>
							<small>{{ fila.columna.map(normalText).join(', ') }}</small>
						</td>
						<td class="estadistica-halladas__evolucion estadistica-wide-only">
							<EvolucionLine
								v-if="fila.mes"
								:fila="fila"
								:fechas="fila.fechas"
								:mes="fila.mes"
								:serie="fila.serie" />
						</td>
					</tr>
				</tbody>
			</table>
		</template>
	</div>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import EvolucionLine from './EvolucionLine.vue'
import { normalText } from '../../form-text.js'
import { dateName } from '../../query.js'
import { figure } from './figures.js'
import { nameOf, placeOf, seccionOf } from './found.js'

/** The most rows an answer has: with these, there may be more that fit. */
const MOST = 10

export default {
	name: 'FoundRows',

	components: { EvolucionLine, NcButton },

	props: {
		/** What was asked. */
		question: { type: String, required: true },
		/** The filas of POST rem/buscar. */
		filas: { type: Array, required: true },
	},

	/** Carries the place of a row. */
	emits: ['open'],

	computed: {
		title() {
			const many = this.filas.length
			if (!many) {
				return 'No encontré esas palabras en el REM'
			}
			if (many === MOST) {
				return `Las ${MOST} filas que mejor calzan con «${this.question}»`
			}
			return `${many} ${many === 1 ? 'fila calza' : 'filas calzan'} con «${this.question}»`
		},
	},

	watch: {
		filas: { handler: 'focus', flush: 'post' },
	},

	mounted() {
		this.focus()
	},

	methods: {
		dateName,
		figure,
		nameOf,
		normalText,
		placeOf,
		seccionOf,

		focus() {
			this.$refs.title.focus()
		},
	},
}
</script>

<style scoped>
.estadistica-halladas {
	flex: 1;
	min-height: 0;
	overflow-y: auto;
}

.estadistica-halladas h3 {
	margin: 0;
	outline: none;
	overflow-wrap: anywhere;
}

.estadistica-halladas p {
	padding: 4px 0 12px;
	color: var(--color-text-maxcontrast);
}

.estadistica-halladas table {
	width: 100%;
	border-collapse: collapse;
	table-layout: fixed;
}

.estadistica-halladas thead th:first-child {
	width: 44px;
}

.estadistica-halladas th,
.estadistica-halladas td {
	padding: 6px 8px;
	border-bottom: 1px solid var(--color-border);
	text-align: start;
	vertical-align: top;
	white-space: normal;
}

.estadistica-halladas tbody th {
	font-weight: normal;
}

.estadistica-halladas thead th {
	color: var(--color-text-maxcontrast);
}

/* A row's name takes the lines it needs: NcButton keeps its text in one and cuts it. */
.estadistica-halladas .button-vue {
	height: auto;
	margin-inline-start: -12px;
	padding-inline: 8px;
}

.estadistica-halladas :deep(.button-vue__text) {
	text-align: start;
	white-space: normal;
}

.estadistica-halladas small {
	display: block;
	color: var(--color-text-maxcontrast);
}

.estadistica-halladas .estadistica-halladas__cifra {
	width: 160px;
	text-align: end;
}

.estadistica-halladas .estadistica-halladas__evolucion {
	width: 190px;
}

.estadistica-halladas :deep(.estadistica-evolucion) {
	width: 100%;
}

@media screen and (max-width: 1020px) {
	.estadistica-halladas {
		overflow: visible;
	}

	.estadistica-halladas .estadistica-halladas__cifra {
		width: 110px;
	}
}
</style>
