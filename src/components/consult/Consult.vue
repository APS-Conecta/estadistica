<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	«Consultar el REM»: any hoja and sección of DEIS's form with our centre's
	figures in it. On the left, a tab per serie and its hojas; an open hoja shows
	its secciones, in grey the ones with no figure. On the right, the sección at
	its newest date with a figure. The address says which one is open
	(#/rem/<serie>/<hoja>/<sección>), so each is a history entry of its own.
-->
<template>
	<NcNoteCard v-if="failed" type="error">
		{{ failed }}
	</NcNoteCard>

	<div v-else-if="!index" class="estadistica-consult__wait">
		<Spinner label="Cargando el REM…" />
	</div>

	<section v-else class="estadistica-consult">
		<div class="estadistica-consult__list" role="group" aria-label="Hojas del REM">
			<div class="estadistica-consult__series" role="group" aria-label="Serie">
				<NcButton
					v-for="one in index.series"
					:key="one.serie"
					:aria-label="`Serie ${one.serie}`"
					:aria-pressed="one.serie === serie ? 'true' : 'false'"
					:variant="one.serie === serie ? 'primary' : 'tertiary'"
					@click="serie = one.serie">
					{{ one.serie }}
				</NcButton>
			</div>
			<p class="estadistica-consult__hint">
				Serie {{ serie }} de {{ index.anio }}. En gris, secciones sin informar.
			</p>
			<ul ref="hojas" class="estadistica-consult__hojas">
				<li v-for="one in hojas" :key="one.hoja">
					<NcButton
						class="estadistica-consult__hoja"
						alignment="start"
						variant="tertiary"
						wide
						:aria-expanded="opened === one.hoja ? 'true' : 'false'"
						@click="opened = opened === one.hoja ? '' : one.hoja">
						<strong>{{ one.hoja }}</strong>
						<span>{{ hojaTitle(one.titulo) }}</span>
					</NcButton>
					<ul v-if="opened === one.hoja">
						<li v-for="part in one.secciones" :key="part.seccion">
							<NcButton
								class="estadistica-consult__seccion"
								alignment="start"
								variant="tertiary"
								wide
								:class="{ 'estadistica-consult__seccion--vacia': !part.con_cifras }"
								:aria-current="isOpen(one.hoja, part.seccion) ? 'true' : undefined"
								@click="$emit('open', [serie, one.hoja, part.seccion])">
								<strong v-if="part.letra">{{ part.letra }}</strong>
								<span>{{ normalText(part.titulo) }}<span v-if="!part.con_cifras" class="hidden-visually">, sin informar</span></span>
							</NcButton>
						</li>
					</ul>
				</li>
			</ul>
		</div>

		<div class="estadistica-consult__content">
			<NcNoteCard v-if="refused" type="error">
				{{ refused }}
			</NcNoteCard>
			<p v-else-if="!place.length" class="estadistica-consult__start">
				Elige una hoja y una sección para ver las cifras del centro.
			</p>
			<div v-else-if="!seccion" class="estadistica-consult__wait">
				<Spinner label="Cargando la sección…" />
			</div>
			<template v-else>
				<header class="estadistica-consult__header">
					<div>
						<p>{{ seccion.hoja }} · {{ hojaTitle(seccion.hoja_titulo) }}</p>
						<h3>{{ title }}</h3>
						<p v-if="date">
							{{ capitalized(monthName(date.mes)) }}. {{ capitalized(originText(date.origen, date.fecha_corte)) }}.
						</p>
						<p v-else>
							El centro no informó esta sección en {{ seccion.anio }}.
						</p>
					</div>
					<NcSelect
						v-if="groups.length"
						class="estadistica-consult__columnas"
						inputLabel="Columnas"
						:options="groups"
						:clearable="false"
						:modelValue="groups[group]"
						@update:modelValue="group = $event.id" />
				</header>
				<!-- Focusable: a person without a mouse scrolls it with the arrows. -->
				<div
					class="estadistica-consult__scroll"
					role="region"
					:aria-label="title"
					tabindex="0">
					<SeccionTable
						v-for="(tabla, i) in seccion.tablas"
						:key="i"
						:name="title"
						:columns="groups[group]?.columns ?? tabla.columnas"
						:filas="tabla.filas"
						:at="seccion.fechas.indexOf(date)" />
					<p v-if="!seccion.tablas.length">
						El formulario no tiene filas con código en esta sección.
					</p>
					<p v-else class="estadistica-consult__hint">
						El guion (–) significa «sin informar».
						<template v-if="hasClosed">
							En gris, las filas que el formulario tiene cerradas.
						</template>
					</p>
				</div>
			</template>
		</div>
	</section>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import SeccionTable from './SeccionTable.vue'
import { ocsGet, ocsMessageFrom, warnError } from '../../api.js'
import { monthName } from '../../aps/dates.js'
import { Spinner } from '../../aps/spinner.js'
import { hojaTitle, normalText } from '../../form-text.js'
import { originText } from '../../query.js'
import { capitalized } from '../../status.js'

/** With more columns than these, a sección opens on its first group: as many fit beside the row names at 1280 px. */
const COLUMNS_THAT_FIT = 5

export default {
	name: 'RemConsult',

	components: { NcButton, NcNoteCard, NcSelect, SeccionTable, Spinner },

	props: {
		/** The sección the address names, as [serie, hoja, sección]; empty when it names none. */
		place: { type: Array, required: true },
	},

	emits: ['open'],

	data() {
		return {
			/** GET rem/hojas: the newest year with a figure of ours. */
			index: null,
			failed: '',
			/** The serie and the hoja open in the list. */
			serie: '',
			opened: '',
			/** GET rem/seccion, of the place the address names. */
			seccion: null,
			refused: '',
			/** How many times a sección was asked for: an answer of an earlier asking is dropped. */
			asked: 0,
			/** The id of the one of groups shown. */
			group: 0,
		}
	},

	computed: {
		hojas() {
			return this.index.series.find(({ serie }) => serie === this.serie)?.hojas ?? []
		},

		title() {
			const text = normalText(this.seccion.titulo)
			return this.seccion.letra ? `Sección ${this.seccion.letra}: ${text}` : text
		},

		/** The date shown, one of the sección's fechas; undefined without a figure. */
		date() {
			return this.seccion.fechas.find(({ mes }) => mes === this.seccion.fecha)
		},

		/** The choices of columns: those under each heading of the form's first level, then all; none when every column fits. */
		groups() {
			const [tabla, second] = this.seccion.tablas
			if (!tabla || second || tabla.columnas.length <= COLUMNS_THAT_FIT) {
				return []
			}
			const groups = []
			for (const column of tabla.columnas) {
				const label = normalText(column.niveles[0] ?? '')
				if (groups.at(-1)?.label !== label) {
					groups.push({ id: groups.length, label, columns: [] })
				}
				groups.at(-1).columns.push(column)
			}
			if (groups.length === 1) {
				return []
			}
			return [...groups, { id: groups.length, label: `Todas las columnas (${tabla.columnas.length})`, columns: tabla.columnas }]
		},

		hasClosed() {
			return this.seccion.tablas.some(({ filas }) => filas.some(({ cerrada }) => cerrada))
		},
	},

	watch: {
		place: 'follow',
	},

	async mounted() {
		try {
			this.index = await ocsGet('rem/hojas')
		} catch (error) {
			warnError('could not read the REM\'s hojas', error)
			this.failed = await ocsMessageFrom(error, 'No se pudo leer el REM. Revisa la conexión e inténtalo de nuevo.')
			return
		}
		this.serie = this.index.series.find(({ hojas }) => hojas.length).serie
		await this.follow()
	},

	methods: {
		capitalized,
		hojaTitle,
		monthName,
		normalText,
		originText,

		isOpen(hoja, seccion) {
			return [this.serie, hoja, seccion].join('/') === this.place.join('/')
		},

		/** Shows what the address names, in the list and beside it. */
		async follow() {
			const asking = ++this.asked
			Object.assign(this, { seccion: null, refused: '', group: 0 })
			if (!this.index || !this.place.length) {
				return
			}
			const [serie, hoja = '', seccion = ''] = this.place
			if (this.index.series.some((one) => one.serie === serie)) {
				Object.assign(this, { serie, opened: hoja })
			}
			await this.$nextTick()
			this.$refs.hojas.querySelector('[aria-current]')?.scrollIntoView?.({ block: 'nearest' })
			try {
				const answer = await ocsGet('rem/seccion', { anio: this.index.anio, serie, hoja, seccion })
				if (asking === this.asked) {
					this.seccion = answer
				}
			} catch (error) {
				warnError('could not read the sección', error)
				const refused = await ocsMessageFrom(error, 'No se pudo leer la sección. Revisa la conexión e inténtalo de nuevo.')
				if (asking === this.asked) {
					this.refused = refused
				}
			}
		},
	},
}
</script>

<style scoped>
/* The page fills the window: the list and the table scroll, each on its own. */
.estadistica-consult {
	display: flex;
	gap: 16px;
	flex: 1;
	min-height: 0;
}

.estadistica-consult p,
.estadistica-consult h3,
.estadistica-consult ul {
	margin: 0;
	padding: 0;
	list-style: none;
}

.estadistica-consult__wait {
	display: grid;
	flex: 1;
	place-items: center;
}

.estadistica-consult__list {
	display: flex;
	flex: 0 0 284px;
	flex-direction: column;
	gap: 8px;
	min-height: 0;
	padding-inline-end: 8px;
	border-inline-end: 1px solid var(--color-border);
}

.estadistica-consult__series {
	display: flex;
	gap: var(--default-grid-baseline);
}

.estadistica-consult__series > * {
	flex: 1;
}

/* Five to a row of 276 px: a button's own padding would cut «BM». */
.estadistica-consult__series .button-vue {
	padding-inline: 0;
}

.estadistica-consult__hint {
	color: var(--color-text-maxcontrast);
}

.estadistica-consult__hojas {
	flex: 1;
	min-height: 0;
	/* Room for the focus ring of the first row. */
	padding: 4px !important;
	overflow-y: auto;
}

/* A title takes the lines it needs: NcButton keeps its text in one and cuts it. */
.estadistica-consult__list .estadistica-consult__hoja,
.estadistica-consult__list .estadistica-consult__seccion {
	--font-weight-element: normal;
	padding-inline: 4px;
}

.estadistica-consult__list .estadistica-consult__seccion {
	padding-inline-start: 18px;
}

.estadistica-consult__hojas :deep(.button-vue__text) {
	display: flex;
	flex: 1;
	gap: 8px;
	align-items: baseline;
	text-align: start;
	white-space: normal;
}

.estadistica-consult__hoja strong {
	flex: 0 0 44px;
}

.estadistica-consult__seccion strong {
	flex: 0 0 26px;
}

.estadistica-consult__list .estadistica-consult__seccion--vacia {
	color: var(--color-text-maxcontrast);
}

.estadistica-consult__seccion--vacia strong {
	font-weight: normal;
}

.estadistica-consult__list .estadistica-consult__seccion[aria-current] {
	--font-weight-element: bold;
	background-color: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
}

.estadistica-consult__content {
	display: flex;
	flex: 1;
	flex-direction: column;
	gap: 12px;
	min-width: 0;
	min-height: 0;
}

.estadistica-consult__header {
	display: flex;
	flex-wrap: wrap;
	gap: 8px 20px;
	align-items: end;
	justify-content: space-between;
}

.estadistica-consult__header > div {
	flex: 1 1 320px;
	min-width: 0;
}

.estadistica-consult__header p {
	color: var(--color-text-maxcontrast);
}

.estadistica-consult__header > .estadistica-consult__columnas {
	flex: 0 1 300px;
}

.estadistica-consult__scroll {
	flex: 1;
	min-height: 0;
	overflow: auto;
}

@media (max-width: 1020px) {
	.estadistica-consult {
		flex-direction: column;
	}

	.estadistica-consult__list {
		flex: 0 0 40%;
		padding-inline-end: 0;
		border-inline-end: 0;
		border-bottom: 1px solid var(--color-border);
	}
}
</style>
