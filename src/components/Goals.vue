<!--
	Metas Sanitarias (#195): one table of the newest metas, read from GET
	resumen alone, grouped as below, above and waiting for a figure. A meta's
	row opens its panel (DetailSidebar). On a phone each row reads as a card;
	between a phone and a desktop two columns are left to the panel.
-->
<template>
	<section class="estadistica-goals">
		<NcNoteCard v-if="failed" type="error">
			{{ failed }}
		</NcNoteCard>

		<NcNoteCard v-else-if="missing" type="info">
			Todavía no hay Metas Sanitarias cargadas. Quien administra Estadística las carga como un
			archivo en «Cargar un archivo a mano».
		</NcNoteCard>

		<p v-else-if="!resumen" class="estadistica-goals__hint">
			Cargando…
		</p>

		<template v-else>
			<h2>{{ resumen.nombre }}</h2>
			<p v-if="earlier" class="estadistica-goals__hint">
				Las Metas Sanitarias {{ resumen.anio }} se calculan con las cifras de {{ earlier }}, hasta que se lean planillas de {{ resumen.anio }}.
			</p>

			<table class="estadistica-table estadistica-goals__table">
				<thead>
					<tr>
						<th v-for="column in COLUMNS" :key="column" scope="col">
							{{ column }}
						</th>
					</tr>
				</thead>
				<tbody v-for="group in groups" :key="group.label">
					<tr>
						<th class="estadistica-goals__group" scope="rowgroup" :colspan="COLUMNS.length">
							{{ group.label }} ({{ group.metas.length }})
						</th>
					</tr>
					<!-- The row's click is the name button's too, so a keyboard opens it. -->
					<tr
						v-for="meta in group.metas"
						:key="meta.codigo"
						class="estadistica-goals__meta"
						@click="open(meta, 'avance', $event.currentTarget.querySelector('button'))">
						<th scope="row">
							<NcButton
								class="estadistica-goals__open"
								variant="tertiary-no-background"
								alignment="start"
								:title="`${meta.codigo}. ${meta.nombre}`">
								{{ meta.codigo }}. {{ meta.nombre }}
							</NcButton>
						</th>
						<td :data-label="COLUMNS[1]">
							{{ meta.porcentaje === null ? statusOf(meta).label : percent(meta.porcentaje) }}
						</td>
						<td :data-label="COLUMNS[2]">
							{{ people(meta) }}
						</td>
						<td :data-label="COLUMNS[3]">
							{{ meta.cumple ? 'Alcanzada' : figure(missingOf(meta)) }}
						</td>
						<td :data-label="COLUMNS[4]">
							{{ percent(targetOf(meta)) }} <small>{{ meta.meta_comprometida === null ? 'nacional' : 'comprometida' }}</small>
						</td>
						<td :data-label="COLUMNS[5]">
							{{ meta.datos_al ? monthName(meta.datos_al) : '—' }}
						</td>
					</tr>
				</tbody>
			</table>

			<!-- Mounted afresh on each opening, so each one moves the focus into the panel. -->
			<DetailSidebar
				v-if="panel"
				:key="panel.opening"
				:meta="panel.meta"
				:tab="panel.tab"
				:anio="resumen.anio"
				:referencia="resumen.referencia"
				@close="close" />
		</template>
	</section>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { monthName } from '../aps/dates.js'
import { formatValue } from '../charts.js'
import metas from '../composables/metas.js'
import { countedOf, missingOf, statusOf, targetOf } from '../status.js'

const COLUMNS = ['Meta', 'Resultado', 'Personas', 'Faltan', 'Meta exigida', 'Datos a']

export default {
	name: 'SanitaryGoals',

	components: { NcButton, NcNoteCard },

	mixins: [metas],

	data() {
		return { COLUMNS }
	},

	computed: {
		/** The year the figures are of, when it is earlier than the metas'. */
		earlier() {
			const years = this.resumen.metas.map((meta) => meta.historico.at(-1)?.anio).filter(Boolean)
			const year = Math.max(...years)
			return years.length && year < this.resumen.anio ? year : null
		},

		/** The metas below their goal, above it and waiting for a figure; an empty group is left out. */
		groups() {
			return [['Bajo la meta', false], ['Sobre la meta', true], ['Esperan un dato', null]]
				.map(([label, cumple]) => ({ label, metas: this.resumen.metas.filter((meta) => meta.cumple === cumple) }))
				.filter((group) => group.metas.length > 0)
		},
	},

	methods: {
		missingOf,
		monthName,
		statusOf,
		targetOf,

		figure(value) {
			return value === null ? '—' : formatValue(value)
		},

		percent(value) {
			return `${formatValue(value)} %`
		},

		/**
		 * «1.806 de 3.187»; a meta with no percentage shows the numerador already counted.
		 *
		 * @param meta
		 */
		people(meta) {
			if (meta.porcentaje !== null) {
				return meta.denominador === null ? '—' : `${formatValue(meta.numerador)} de ${formatValue(meta.denominador)}`
			}
			return this.figure(countedOf(meta)?.numerador ?? null)
		},
	},
}
</script>

<style scoped>
.estadistica-goals {
	container-type: inline-size;
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.estadistica-goals > p,
.estadistica-goals > h2 {
	margin: 0;
}

.estadistica-goals__hint {
	color: var(--color-text-maxcontrast);
}

.estadistica-goals__meta {
	cursor: pointer;
}

.estadistica-goals__meta:hover {
	background-color: var(--color-background-hover);
}

.estadistica-goals__table .estadistica-goals__group {
	padding-top: calc(var(--default-grid-baseline) * 4);
	text-align: start;
}

/* One line per meta: the name takes what the figures leave and ends in an ellipsis; its title says it whole. */
.estadistica-goals__open {
	max-inline-size: 100%;
}

.estadistica-goals__table tbody th:first-child {
	inline-size: 100%;
	max-inline-size: 0;
}

.estadistica-goals__table td {
	white-space: nowrap;
}

/* Beside the panel: «Meta exigida» and «Datos a» give their room to the name. */
@container (min-width: 560.02px) and (max-width: 900px) {
	.estadistica-goals__table thead th:nth-child(n+5),
	.estadistica-goals__table td:nth-child(n+5) {
		display: none;
	}
}

/* On a phone each row is a card: the name, then a labelled line per figure. */
@container (max-width: 560px) {
	.estadistica-goals__table thead {
		display: none;
	}

	.estadistica-goals__table,
	.estadistica-goals__table tbody,
	.estadistica-goals__table tr,
	.estadistica-goals__table th,
	.estadistica-goals__table td {
		display: block;
	}

	.estadistica-goals__meta {
		margin-block-end: calc(var(--default-grid-baseline) * 2);
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-container);
	}

	.estadistica-goals__table tbody th:first-child {
		inline-size: auto;
		max-inline-size: none;
	}

	.estadistica-goals__open {
		height: auto;
	}

	.estadistica-goals__open :deep(.button-vue__text) {
		white-space: normal;
		text-align: start;
	}

	.estadistica-goals__table td {
		text-align: start;
		white-space: normal;
		border-bottom: 0;
	}

	.estadistica-goals__table td::before {
		content: attr(data-label) ": ";
		color: var(--color-text-maxcontrast);
	}
}
</style>
