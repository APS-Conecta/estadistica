<!--
	Resumen (docs/adr/0009, #83): the view that opens first. One card per meta
	of the newest metas, for this install's establishment (MetaCard). At the
	top, once for the page, up to which month each REM series has data; and the
	counts of each status, which filter the cards, with a polite line saying how many are shown. Read from GET resumen alone, so the page shows what
	the API answers. A card's title opens its detail beside the cards on
	Avance, and its figure on Por mes (#86); closing it gives the focus back.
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

			<FilterTiles v-model="filtro" :counts="counts" />
			<p class="estadistica-resumen__hint" role="status">
				{{ shownText }}
			</p>

			<ul class="estadistica-resumen__metas">
				<li v-for="meta in shown" :key="meta.codigo">
					<MetaCard :meta="meta" :anio="resumen.anio" @open="(tab, event) => open(meta, tab, event.currentTarget)" />
				</li>
			</ul>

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
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import FilterTiles from './FilterTiles.vue'
import MetaCard from './MetaCard.vue'
import { monthName } from '../aps/dates.js'
import metas from '../composables/metas.js'
import { countByFilter, FILTERS, statusOf } from '../status.js'

export default {
	name: 'EstadisticaResumen',

	components: { FilterTiles, MetaCard, NcNoteCard },

	mixins: [metas],

	data() {
		return {
			/** The pressed filter tile's id (FILTERS). */
			filtro: 'todas',
		}
	},

	computed: {
		counts() {
			return countByFilter(this.resumen.metas)
		},

		shown() {
			return this.filtro === 'todas' ? this.resumen.metas : this.resumen.metas.filter((meta) => statusOf(meta).filter === this.filtro)
		},

		shownText() {
			const count = this.shown.length
			const metas = `${count} ${count === 1 ? 'meta' : 'metas'}`
			return this.filtro === 'todas' ? `${metas}.` : `${metas}: ${FILTERS.find((filter) => filter.id === this.filtro).label.toLowerCase()}.`
		},

		/** Up to which month each REM series the metas count has data, said once: «REM Serie A: datos al octubre de 2026», Serie P's as its corte; with none, that there are no figures yet. */
		freshness() {
			const series = new Map()
			for (const meta of this.resumen.metas) {
				const numerador = meta.historico.at(-1)?.ruta?.numerador
				if (numerador && meta.datos_al && !series.has(numerador.fuente)) {
					series.set(numerador.fuente, `${numerador.nombre}: ${numerador.fuente === 'rem-p' ? 'corte de' : 'datos al'} ${monthName(meta.datos_al)}`)
				}
			}
			return series.size ? [...series.values()].join(' · ') : `Metas Sanitarias ${this.resumen.anio}: sin cifras todavía`
		},
	},

}
</script>

<style scoped>
.estadistica-resumen {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.estadistica-resumen > p,
.estadistica-resumen > h2 {
	margin: 0;
}

.estadistica-resumen__hint {
	color: var(--color-text-maxcontrast);
}

/* As many cards as fit, one per row on a phone. */
.estadistica-resumen__metas {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
	gap: 12px;
	margin: 0;
	padding: 0;
	list-style: none;
}
</style>

<style>
/* A button that reads as its text: a card's title, which opens its detail
   on Avance, and its figure, which opens it on Por mes, underlined as a
   link. */
.estadistica-resumen .estadistica-cifra,
.estadistica-resumen .estadistica-cifra:hover,
.estadistica-resumen .estadistica-meta__abrir,
.estadistica-resumen .estadistica-meta__abrir:hover {
	min-height: 0;
	margin: 0;
	padding: 0;
	border: none;
	background: none;
	color: inherit;
	font: inherit;
	text-align: start;
	cursor: pointer;
}

.estadistica-resumen .estadistica-cifra .button-vue__text,
.estadistica-resumen .estadistica-meta__abrir .button-vue__text {
	padding: 0;
	font-weight: inherit;
	white-space: normal;
}

.estadistica-resumen .estadistica-cifra {
	text-decoration: underline dotted;
	text-underline-offset: 0.2em;
}
</style>
