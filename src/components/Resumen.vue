<!--
	Resumen (docs/adr/0009, #83, #196): the view that opens first, for this
	install's establishment. At the top, up to which month each REM series has
	data, how many metas are below, above and waiting, as Metas Sanitarias
	groups them, and how many of this month's planillas are read. Then one row per meta, the furthest from its goal first, with
	a bar and the people missing; the ones waiting say which figure; then each
	meta's evolution. The metas are read from GET resumen, the planillas
	from GET planillas. A row or a chart's name opens the meta's panel; closing it gives the focus back.
-->
<template>
	<section class="estadistica-resumen">
		<NcNoteCard v-if="failed" type="error">
			{{ failed }}
		</NcNoteCard>

		<NcNoteCard v-else-if="missing" type="info">
			Todavía no hay Metas Sanitarias cargadas. Quien administra Estadística las carga como un
			archivo en «Cargar un archivo a mano».
		</NcNoteCard>

		<p v-else-if="!resumen" class="estadistica-resumen__hint">
			Cargando…
		</p>

		<template v-else>
			<h2>{{ resumen.nombre }}</h2>
			<p class="estadistica-resumen__hint">
				{{ freshness }}
			</p>
			<p v-if="earlierText" class="estadistica-resumen__hint">
				{{ earlierText }}
			</p>

			<ul class="estadistica-resumen__cuentas">
				<li v-for="count in counts" :key="count.label">
					<strong>{{ count.value }}</strong> {{ count.label }}
				</li>
			</ul>

			<section v-for="group in ordered" :key="group.label" class="estadistica-resumen__grupo">
				<h3>{{ group.label }}</h3>
				<ul>
					<!-- The row's click is the name button's too, so a keyboard opens it. -->
					<li
						v-for="meta in group.metas"
						:key="meta.codigo"
						class="estadistica-resumen__meta"
						:class="{ 'estadistica-resumen__meta--waiting': meta.cumple === null }"
						@click="open(meta, $event.currentTarget.querySelector('button'))">
						<div>
							<NcButton class="estadistica-resumen__abrir" variant="tertiary-no-background" alignment="start">
								{{ nameOf(meta) }}
							</NcButton>
							<small v-if="meta.cumple === null">{{ lackingOf(meta) }} {{ countedTextOf(meta) }}</small>
							<small v-else>{{ gapOf(meta) }}</small>
						</div>
						<template v-if="meta.cumple !== null">
							<GoalMeter
								:value="meta.porcentaje"
								:target="targetOf(meta)"
								:targetName="targetNameOf(meta)"
								:label="meterLabelOf(meta, resumen.anio)" />
							<strong class="estadistica-resumen__porcentaje">{{ formatValue(meta.porcentaje) }} %</strong>
						</template>
					</li>
				</ul>
			</section>

			<section v-if="charts.length">
				<h3>Evolución</h3>
				<p class="estadistica-resumen__hint">
					En porcentaje; en personas cuando no hay porcentaje.
				</p>
				<div class="estadistica-resumen__evolucion">
					<div v-for="chart in charts" :key="chart.meta.codigo">
						<h4>
							<NcButton
								class="estadistica-resumen__abrir"
								variant="tertiary-no-background"
								alignment="start"
								@click="open(chart.meta, $event.currentTarget)">
								{{ nameOf(chart.meta) }}
							</NcButton>
						</h4>
						<MetricChart
							:series="chart.series"
							:target="chart.percentage ? targetOf(chart.meta) : null"
							:targetName="targetTitleOf(chart.meta)"
							:max="chart.percentage ? 100 : 0"
							:unit="chart.percentage ? '%' : ''"
							:label="chartLabelOf(chart.meta)" />
					</div>
				</div>
			</section>

			<!-- Mounted afresh on each opening, so each one moves the focus into the panel. -->
			<DetailSidebar
				v-if="panel"
				:key="panel.opening"
				:meta="panel.meta"
				:anio="resumen.anio"
				:referencia="resumen.referencia"
				@close="close" />
		</template>
	</section>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import GoalMeter from './GoalMeter.vue'
import MetricChart from './MetricChart.vue'
import { ocsGet, warnError } from '../api.js'
import { monthName } from '../aps/dates.js'
import { formatValue, seriesOf } from '../charts.js'
import metas from '../composables/metas.js'
import { chartLabelOf, countedTextOf, gapOf, lackingOf, meterLabelOf, nameOf, targetNameOf, targetOf, targetTitleOf } from '../status.js'

export default {
	name: 'EstadisticaResumen',

	components: { GoalMeter, MetricChart, NcButton, NcNoteCard },

	mixins: [metas],

	data() {
		return {
			/** The current year's planillas; null until read. */
			planillas: null,
		}
	},

	computed: {
		/** How many metas are below, above and waiting, and how many of the month's planillas are read. */
		counts() {
			const [below, above, waiting] = this.allGroups.map((group) => group.metas.length)
			return [
				{ value: below, label: 'bajo la meta' },
				{ value: above, label: 'sobre la meta' },
				{ value: waiting, label: waiting === 1 ? 'espera un dato' : 'esperan un dato' },
				...this.planillasCount,
			]
		},

		/** «2 de 4 planillas de enero de 2027 leídas», over the series that have the month; none until read. */
		planillasCount() {
			const { anio, mes, series } = this.planillas ?? { series: [] }
			const cells = series.flatMap((serie) => serie.meses.filter((cell) => cell.mes === mes))
			return cells.length
				? [{ value: `${cells.filter((cell) => cell.estado === 'leida').length} de ${cells.length}`, label: `planillas de ${monthName(`${anio}-${String(mes).padStart(2, '0')}`)} leídas` }]
				: []
		},

		/** The groups, each judged one with the furthest from its goal first, in points, as the «Metas sanitarias» widget orders them; the waiting keep the resolución's order. */
		ordered() {
			const short = (meta) => targetOf(meta) - meta.porcentaje
			return this.groups.map((group) => ({
				...group,
				metas: group.cumple === null ? group.metas : group.metas.toSorted((a, b) => short(b) - short(a)),
			}))
		},

		/** Each meta with a figure in a comparable year: its percentages, or its people when no month has one. */
		charts() {
			return this.resumen.metas.flatMap((meta) => {
				const has = (series) => series.some((line) => line.points.some((point) => point.v !== null))
				const percentages = seriesOf(meta)
				const percentage = has(percentages)
				const series = percentage ? percentages : seriesOf(meta, 'numerador')
				return has(series) ? [{ meta, percentage, series }] : []
			})
		},

		/** Up to which month each REM series the metas count has data, said once: «REM Serie A: datos a octubre de 2026», Serie P's as its corte; with none, that there are no figures yet. */
		freshness() {
			const series = new Map()
			for (const meta of this.resumen.metas) {
				const numerador = meta.historico.at(-1)?.ruta?.numerador
				if (numerador && meta.datos_al && !series.has(numerador.fuente)) {
					series.set(numerador.fuente, `${numerador.nombre}: ${numerador.fuente === 'rem-p' ? 'corte de' : 'datos a'} ${monthName(meta.datos_al)}`)
				}
			}
			return series.size ? [...series.values()].join(' · ') : `Metas Sanitarias ${this.resumen.anio}: sin cifras todavía`
		},
	},

	async mounted() {
		try {
			this.planillas = await ocsGet('planillas')
		} catch (error) {
			warnError('could not read the planillas', error)
		}
	},

	methods: {
		chartLabelOf,
		countedTextOf,
		formatValue,
		gapOf,
		lackingOf,
		meterLabelOf,
		nameOf,
		targetNameOf,
		targetOf,
		targetTitleOf,
	},
}
</script>

<style scoped>
.estadistica-resumen {
	container-type: inline-size;
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.estadistica-resumen p,
.estadistica-resumen h2,
.estadistica-resumen h3,
.estadistica-resumen h4 {
	margin: 0;
}

.estadistica-resumen__hint,
.estadistica-resumen small {
	color: var(--color-text-maxcontrast);
}

.estadistica-resumen ul {
	margin: 0;
	padding: 0;
	list-style: none;
}

.estadistica-resumen .estadistica-resumen__cuentas {
	display: flex;
	flex-wrap: wrap;
	gap: calc(var(--default-grid-baseline) * 2) calc(var(--default-grid-baseline) * 8);
}

.estadistica-resumen__cuentas strong {
	display: block;
	font-size: var(--estadistica-title);
	line-height: 1.2;
}

.estadistica-resumen__meta {
	display: grid;
	grid-template-columns: minmax(0, 1fr) minmax(80px, 200px) 5em;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 3);
	padding-block: var(--default-grid-baseline);
	border-block-end: 1px solid var(--color-border);
	cursor: pointer;
}

.estadistica-resumen__meta--waiting {
	grid-template-columns: minmax(0, 1fr);
}

.estadistica-resumen__meta:hover {
	background-color: var(--color-background-hover);
}

.estadistica-resumen small {
	display: block;
}

.estadistica-resumen__porcentaje {
	text-align: end;
	font-variant-numeric: tabular-nums;
}

/* On a phone, or beside the panel, the bar takes its own line. */
@container (max-width: 560px) {
	.estadistica-resumen__meta:not(.estadistica-resumen__meta--waiting) {
		grid-template-columns: minmax(0, 1fr) auto;
	}

	.estadistica-resumen__meta > :first-child {
		grid-column: 1 / -1;
	}
}

/* A button that reads as its text, lined up with the line under it. A name is never cut: it wraps. */
.estadistica-resumen .estadistica-resumen__abrir {
	max-inline-size: 100%;
	height: auto;
	min-height: 0;
	padding: 0;
}

/* Outranks NcButton's own inline padding for a button with no icon, which would push the name off that line. */
.estadistica-resumen .estadistica-resumen__abrir.button-vue :deep(.button-vue__wrapper .button-vue__text) {
	padding: 0;
	white-space: normal;
	text-align: start;
}

.estadistica-resumen__evolucion {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
	gap: calc(var(--default-grid-baseline) * 6);
}
</style>
