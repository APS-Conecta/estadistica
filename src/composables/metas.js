/**
 * SPDX-FileCopyrightText: 2026 APS Conecta
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
/**
 * What the three views of the metas share (#195): the Resumen, Metas Sanitarias
 * and «Informe del mes». GET resumen, read once, its groups (below, above,
 * waiting), the line that says its figures are of an earlier year, the
 * freshness line (up to which month each REM serie has data), and the panel
 * beside a view that shows one meta, which gives the focus back to the button
 * that opened it.
 */
import { defineAsyncComponent } from 'vue'
import { ocsGet, ocsMessageFrom, warnError } from '../api.js'
import { monthName } from '../aps/dates.js'

// The panel, its chart and the app sidebar are their own chunk, fetched on the first click (#43's way).
const DetailSidebar = defineAsyncComponent(() => import(/* webpackChunkName: "detalle" */ '../components/DetailSidebar.vue'))

/** What a view says when `missing`: GET resumen answered that no Metas Sanitarias are loaded. */
export const NO_METAS = 'Todavía no hay Metas Sanitarias cargadas. Quien administra Estadística las carga como un archivo en «Cargar un archivo a mano».'

export default {
	components: { DetailSidebar },

	data() {
		return {
			NO_METAS,
			resumen: null,
			missing: false,
			failed: '',
			/** The open panel's meta, and its opening count ({meta, opening}); opener is the button that opened it. */
			panel: null,
			opener: null,
		}
	},

	computed: {
		/** That the figures are of an earlier year than the metas'; '' when they are not. */
		earlierText() {
			const years = this.resumen.metas.map((meta) => meta.historico.at(-1)?.anio).filter(Boolean)
			const year = Math.max(...years)
			const { anio } = this.resumen
			return years.length && year < anio ? `Las Metas Sanitarias ${anio} se calculan con las cifras de ${year}, hasta que se lean planillas de ${anio}.` : ''
		},

		/** Up to which month each REM series the metas count has data, said once per serie: «REM Serie A: datos a octubre de 2026», Serie P's as its corte. */
		series() {
			const series = new Map()
			for (const meta of this.resumen.metas) {
				const numerador = meta.historico.at(-1)?.ruta?.numerador
				if (numerador && meta.datos_al && !series.has(numerador.fuente)) {
					series.set(numerador.fuente, { nombre: numerador.nombre, text: `${numerador.nombre}: ${numerador.fuente === 'rem-p' ? 'corte de' : 'datos a'} ${monthName(meta.datos_al)}` })
				}
			}
			return [...series.values()]
		},

		/** series on one line; with none, that there are no figures yet. */
		freshness() {
			return this.series.map((serie) => serie.text).join(' · ') || `Metas Sanitarias ${this.resumen.anio}: sin cifras todavía`
		},

		/** The metas below their goal, above it and waiting for a figure. */
		allGroups() {
			return [['Bajo la meta', false], ['Sobre la meta', true], ['Esperan un dato', null]]
				.map(([label, cumple]) => ({ label, cumple, metas: this.resumen.metas.filter((meta) => meta.cumple === cumple) }))
		},

		/** allGroups without the empty ones. */
		groups() {
			return this.allGroups.filter((group) => group.metas.length > 0)
		},
	},

	async mounted() {
		try {
			this.resumen = await ocsGet('resumen')
		} catch (error) {
			if (error?.response?.status === 404) {
				this.missing = true
				return
			}
			warnError('could not read the resumen', error)
			this.failed = await ocsMessageFrom(error, 'No se pudieron leer las metas. Revisa la conexión e inténtalo de nuevo.')
		}
	},

	methods: {
		open(meta, opener) {
			this.panel = { meta, opening: (this.panel?.opening ?? 0) + 1 }
			this.opener = opener
		},

		async close() {
			this.panel = null
			await this.$nextTick()
			this.opener?.focus()
		},
	},
}
