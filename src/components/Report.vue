<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	«Informe del mes» (#210): one page to print or save as PDF, with the eight
	metas in the resolución's order, the month's planillas and the sources of
	the figures. It counts nothing of its own: the metas are GET resumen's, the
	planillas App's GET planillas, and each figure is written as Metas
	Sanitarias writes it. App.vue's print rules leave the menu out.
-->
<template>
	<section class="estadistica-report">
		<NcNoteCard v-if="failed" type="error">
			{{ failed }}
		</NcNoteCard>

		<NcNoteCard v-else-if="missing" type="info">
			{{ NO_METAS }}
		</NcNoteCard>

		<Spinner v-else-if="!resumen" label="Cargando el informe del mes…" />

		<template v-else>
			<div class="estadistica-report__actions">
				<NcButton variant="primary" @click="print">
					Imprimir
				</NcButton>
			</div>

			<h2>{{ resumen.nombre }}</h2>
			<p>{{ heading }}</p>
			<p v-if="earlierText">
				{{ earlierText }}
			</p>

			<div class="estadistica-report__scroll">
				<table class="estadistica-table estadistica-report__table">
					<thead>
						<tr>
							<th v-for="column in COLUMNS" :key="column" scope="col">
								{{ column }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="meta in resumen.metas" :key="meta.codigo">
							<th scope="row">
								{{ nameOf(meta) }}
								<small v-if="meta.cumple === null">{{ lackingOf(meta) }}</small>
							</th>
							<td>{{ meta.cumple === null ? 'Espera un dato' : `${formatValue(meta.porcentaje)} %` }}</td>
							<td>{{ peopleOf(meta) }}</td>
							<td>{{ formatValue(targetOf(meta)) }} % <small>{{ meta.meta_comprometida === null ? 'nacional' : 'comprometida' }}</small></td>
							<td>{{ shortfallOf(meta) }}</td>
						</tr>
					</tbody>
				</table>
			</div>

			<section v-if="month">
				<h3>Planillas de {{ month }}</h3>
				<p>{{ planillasText }}</p>
			</section>

			<section>
				<h3>Fuentes</h3>
				<ul>
					<li v-for="source in sources" :key="source">
						{{ source }}
					</li>
					<li v-if="typedText">
						{{ typedText }}
					</li>
					<li>Fórmulas: {{ resumen.referencia }}</li>
				</ul>
			</section>
		</template>
	</section>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { monthName } from '../aps/dates.js'
import { Spinner } from '../aps/spinner.js'
import { formatValue } from '../charts.js'
import metas from '../composables/metas.js'
import { originText } from '../query.js'
import { capitalized, lackingOf, nameOf, peopleOf, PLANILLA_STATES, shortfallOf, targetOf } from '../status.js'

const COLUMNS = ['Meta', 'Resultado', 'Personas', 'Meta exigida', 'Faltan']

/** Resumen::TYPED, GET resumen's origen of a figure typed in Configuración: no REM serie is credited with it. */
const TYPED = 'escrito en Configuración'

export default {
	name: 'MonthReport',

	components: { NcButton, NcNoteCard, Spinner },

	mixins: [metas],

	props: {
		/** The initial state's establishment. */
		establishment: { type: Object, required: true },
		/** The current year's planillas, as App read them; null without an answer. */
		planillas: { type: Object, default: null },
	},

	data() {
		return { COLUMNS }
	},

	computed: {
		/** «enero de 2027», the planillas' month; '' until they are read. */
		month() {
			return this.planillas ? monthName(`${this.planillas.anio}-${String(this.planillas.mes).padStart(2, '0')}`) : ''
		},

		/** «Centro de Salud Familiar Uno. Enero de 2027.», or the type and the code where the DEIS register has no name. */
		heading() {
			const { configured, name: registered, type, deisCode } = this.establishment
			const name = registered ?? (configured ? `${type || 'Establecimiento'} ${deisCode}` : '')
			const month = this.month && capitalized(this.month)
			return [name, month].filter(Boolean).map((part) => part.replace(/\.?$/, '.')).join(' ')
		},

		/** The state of the month's planilla of each serie that has the month. */
		planillasText() {
			return this.planillas.series.flatMap(({ serie, meses }) => {
				const state = meses.find((cell) => cell.mes === this.planillas.mes)?.estado
				return state ? [`Serie ${serie}: ${PLANILLA_STATES[state].label}.`] : []
			}).join(' ')
		},

		/** Each REM serie's freshness line, with where its metas' figures come from and their dates. */
		sources() {
			const origins = new Map()
			for (const meta of this.resumen.metas) {
				const nombre = meta.historico.at(-1)?.ruta?.numerador?.nombre
				if (nombre && meta.origen && meta.origen !== TYPED) {
					origins.set(nombre, (origins.get(nombre) ?? new Set()).add(originText(meta.origen, meta.fecha_corte)))
				}
			}
			const lines = this.series.map(({ nombre, text }) => origins.has(nombre) ? `${text} (${[...origins.get(nombre)].join('; ')}).` : `${text}.`)
			return lines.length ? lines : [`${this.freshness}.`]
		},

		/** «Escrito en Configuración: Metas II y VIII.», the metas whose percentage counts a typed figure; '' with none. */
		typedText() {
			const codes = this.resumen.metas
				.filter((meta) => meta.porcentaje !== null && (meta.manual || meta.origen === TYPED || meta.historico.at(-1)?.ruta?.denominador === null))
				.map((meta) => meta.codigo)
			return codes.length ? `Escrito en Configuración: ${codes.length === 1 ? 'Meta' : 'Metas'} ${new Intl.ListFormat('es').format(codes)}.` : ''
		},
	},

	methods: {
		formatValue,
		lackingOf,
		nameOf,
		peopleOf,
		shortfallOf,
		targetOf,

		print() {
			window.print()
		},
	},
}
</script>

<style scoped>
.estadistica-report {
	container-type: inline-size;
	display: flex;
	flex-direction: column;
	gap: 12px;
	max-inline-size: 900px;
}

.estadistica-report h2,
.estadistica-report h3,
.estadistica-report p,
.estadistica-report ul {
	margin: 0;
	padding: 0;
	list-style: none;
}

/* The table scrolls inside itself on a phone, never the page. */
.estadistica-report__scroll {
	overflow-x: auto;
}

/* A name and what its meta waits for wrap, so the table is as wide as the page; the figures never do. */
.estadistica-report__table th {
	white-space: normal;
}

.estadistica-report__table td {
	white-space: nowrap;
}

.estadistica-report__table tbody th {
	inline-size: 100%;
	min-inline-size: 12em;
}

.estadistica-report__table tbody th small {
	display: block;
}

/* Black on white, whatever the theme on screen: paper has no dark theme. */
@media print {
	.estadistica-report,
	.estadistica-report :deep(*) {
		color: CanvasText !important;
		color-scheme: light;
	}

	.estadistica-report__actions {
		display: none;
	}

	.estadistica-report__scroll {
		overflow: visible;
	}

	/* On paper the text under the headings takes the secondary size, with tighter gaps and lines, so the longest
	   report, eight whole names and wide figures, fits one Carta page. */
	.estadistica-report {
		gap: calc(var(--default-grid-baseline) * 2);
		line-height: 1.3;
	}

	.estadistica-report h2,
	.estadistica-report h3 {
		line-height: 1.2;
	}

	.estadistica-report p,
	.estadistica-report ul,
	.estadistica-report__table {
		font-size: var(--font-size-small, 13px);
	}

	.estadistica-report__table th,
	.estadistica-report__table td {
		padding-block: var(--default-grid-baseline);
		padding-inline: calc(var(--default-grid-baseline) * 1.5);
	}

	.estadistica-report__table thead th {
		position: static;
		background: none;
	}
}
</style>
