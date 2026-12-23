<!--
	A meta's panel beside the Resumen or the metas table (docs/adr/0009, #86,
	#195), in the app sidebar as Nextcloud lays one out. «Avance»: its figure
	against its target, how many people are missing and its evolution, one
	line per comparable year. «Por mes»: every month or corte with its source.
	«Cálculo»: what is counted, as the resolución writes it, and what it asks.
	Escape closes it.
-->
<template>
	<Teleport to="#content-vue">
		<NcAppSidebar
			ref="sidebar"
			v-model:active="active"
			:name="`Meta ${meta.codigo} ${anio}`"
			:subname="meta.nombre"
			@close="$emit('close')"
			@keydown.esc="$emit('close')">
			<NcAppSidebarTab id="avance" name="Avance" :order="1">
				<template #icon>
					<NcIconSvgWrapper :path="mdiChartLine" />
				</template>
				<div class="estadistica-detail">
					<template v-if="judged">
						<p class="estadistica-detail__cifra">
							<span class="estadistica-detail__porcentaje">{{ formatValue(meta.porcentaje) }} %</span> <span v-if="!meta.manual" class="estadistica-detail__cuenta">{{ formatValue(meta.numerador) }} de {{ formatValue(meta.denominador) }}</span>
						</p>
						<GoalMeter
							:value="meta.porcentaje"
							:target="target"
							:targetName="targetName"
							:label="`Meta ${meta.codigo} ${anio} frente a su ${targetName}`" />
						<p>{{ gapText }}</p>
					</template>
					<p v-else-if="counted">
						{{ formatValue(counted.numerador) }} personas ya contadas.
					</p>
					<StatusBadge :status="status" />

					<template v-if="years.length">
						<MetricChart
							:series="series"
							:target="target"
							:targetName="`${targetName[0].toUpperCase()}${targetName.slice(1)}`"
							:label="`Meta ${meta.codigo} por mes y año; sus valores están en «Por mes».`" />
					</template>
					<NcEmptyContent v-else name="Todavía no hay cifras" :description="status.label">
						<template #icon>
							<NcIconSvgWrapper :path="mdiChartLine" />
						</template>
					</NcEmptyContent>

					<p v-if="meta.datos_al" class="estadistica-detail__hint">
						Datos a {{ monthName(meta.datos_al) }}.
					</p>
					<p v-for="year in notes" :key="year.anio" class="estadistica-detail__hint">
						{{ year.anio }}: {{ year.estado }}.
					</p>
				</div>
			</NcAppSidebarTab>

			<NcAppSidebarTab id="mes" name="Por mes" :order="2">
				<template #icon>
					<NcIconSvgWrapper :path="mdiViewGridOutline" />
				</template>
				<MonthTable
					v-if="years.length"
					:years="years"
					:caption="`Meta ${meta.codigo} por mes. Porcentaje y, entre paréntesis, numerador y denominador.`" />
				<p v-else class="estadistica-detail__hint">
					{{ meta.manual ? 'Lo informa quien administra Estadística: no hay cifras por mes.' : 'Todavía no hay cifras.' }}
				</p>
			</NcAppSidebarTab>

			<NcAppSidebarTab id="calculo" name="Cálculo" :order="3">
				<template #icon>
					<NcIconSvgWrapper :path="mdiDatabaseOutline" />
				</template>
				<RouteList :meta="meta" :anio="anio" :referencia="referencia" />
			</NcAppSidebarTab>
		</NcAppSidebar>
	</Teleport>
</template>

<script>
import NcAppSidebar from '@nextcloud/vue/components/NcAppSidebar'
import NcAppSidebarTab from '@nextcloud/vue/components/NcAppSidebarTab'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import GoalMeter from './GoalMeter.vue'
import MetricChart from './MetricChart.vue'
import MonthTable from './MonthTable.vue'
import RouteList from './RouteList.vue'
import StatusBadge from './StatusBadge.vue'
import { monthName } from '../aps/dates.js'
import { formatValue } from '../charts.js'
import { mdiChartLine, mdiDatabaseOutline, mdiViewGridOutline } from '../icons.js'
import { countedOf, missingOf, statusOf, targetNameOf, targetOf } from '../status.js'

export default {
	name: 'DetailSidebar',

	components: { GoalMeter, MetricChart, MonthTable, NcAppSidebar, NcAppSidebarTab, NcEmptyContent, NcIconSvgWrapper, RouteList, StatusBadge },

	props: {
		/** One of GET resumen's metas, with its historico. */
		meta: { type: Object, required: true },
		/** GET resumen's anio and referencia. */
		anio: { type: Number, required: true },
		referencia: { type: String, required: true },
		/** The tab it opens on: 'avance', 'mes' or 'calculo'. */
		tab: { type: String, default: 'avance' },
	},

	emits: ['close'],

	data() {
		return { active: this.tab, mdiViewGridOutline, mdiChartLine, mdiDatabaseOutline }
	},

	computed: {
		status() {
			return statusOf(this.meta)
		},

		/** Whether the meta has a figure to judge: it cumple or it does not. */
		judged() {
			return this.status.kind === 'success' || this.status.kind === 'error'
		},

		counted() {
			return countedOf(this.meta)
		},

		target() {
			return targetOf(this.meta)
		},

		targetName() {
			return targetNameOf(this.meta)
		},

		/** How far the meta is from its target, in people where it counts people. */
		gapText() {
			const goal = `la ${this.targetName} (${formatValue(this.target)} %)`
			if (this.meta.cumple) {
				return `Alcanzada: llega a ${goal}.`
			}
			const missing = missingOf(this.meta)
			return missing === null
				? `Bajo ${goal}.`
				: `${missing === 1 ? 'Falta 1 persona' : `Faltan ${formatValue(missing)} personas`} para llegar a ${goal}.`
		},

		/** The comparable years, oldest first: those with figures to show. */
		years() {
			return this.meta.historico.filter((year) => year.estado === null)
		},

		/** The years that show none, and why. */
		notes() {
			return this.meta.historico.filter((year) => year.estado !== null)
		},

		/** One line per comparable year; the newest is the point, the earlier ones are context. */
		series() {
			const newest = this.meta.historico.at(-1)?.anio
			return this.years.map((year) => ({
				id: String(year.anio),
				name: year.anio === newest ? `${year.anio} (más reciente)` : String(year.anio),
				short: String(year.anio),
				emphasis: year.anio === newest,
				points: year.meses.map((mes) => ({
					i: Number(mes.mes.slice(5)) - 1,
					v: mes.porcentaje,
					detail: mes.porcentaje === null ? null : `${formatValue(mes.numerador)} de ${formatValue(mes.denominador)}`,
				})),
			}))
		},
	},

	// The focus moves into the panel at once, whatever a click did with it (a
	// button clicked in Firefox or Safari may not take it), so Escape reaches it.
	mounted() {
		this.$refs.sidebar.focus()
	},

	methods: {
		formatValue,
		monthName,
	},
}
</script>

<style scoped>
.estadistica-detail {
	display: grid;
	gap: calc(var(--default-grid-baseline) * 4);
	padding-bottom: calc(var(--default-grid-baseline) * 6);
}

.estadistica-detail p {
	margin: 0;
}

.estadistica-detail__cifra {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	gap: calc(var(--default-grid-baseline) * 2.5);
	font-variant-numeric: tabular-nums;
}

.estadistica-detail__porcentaje {
	font-size: var(--estadistica-title);
	font-weight: bold;
	line-height: 1.2;
}

.estadistica-detail__cuenta,
.estadistica-detail__hint {
	color: var(--color-text-maxcontrast);
}
</style>
