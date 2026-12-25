<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	«Planillas REM»: the five series by the twelve months of a year, a serie the
	centre does not report said so in place of its months, each
	month's state told by an icon and a word, and the newest planilla of a
	serie and month in a panel. A month two or more read planillas say warns in
	its cell and names them in the panel. The panel has the reason, file, folder, version, where the
	month's figures come from, and the link to open it for whoever can reach
	the file. A file outside the table, a refused one beside a planilla whose
	figures count among them, opens the same panel from its own list. Every
	account sees it, read from GET planillas. «Crear», on a
	month with no planilla, is shown when that answer says the person may; it
	posts to planillas and opens the file it answers.
-->
<template>
	<section class="estadistica-forms">
		<NcNoteCard v-if="failed" type="error">
			{{ failed }}
		</NcNoteCard>

		<p v-else-if="!year" class="estadistica-forms__hint">
			Cargando…
		</p>

		<template v-if="year">
			<div class="estadistica-forms__anios" role="group" aria-label="Año">
				<NcButton
					v-for="anio in year.anios"
					:key="anio"
					:variant="anio === year.anio ? 'primary' : 'secondary'"
					:aria-pressed="anio === year.anio ? 'true' : 'false'"
					@click="read(anio)">
					{{ anio }}
				</NcButton>
			</div>

			<div class="estadistica-forms__scroll">
				<table class="estadistica-table estadistica-forms__grid">
					<caption>Planillas REM {{ year.anio }}, por serie y mes.</caption>
					<thead>
						<tr>
							<th scope="col">
								Serie
							</th>
							<th
								v-for="month in MONTHS"
								:key="month"
								scope="col"
								:abbr="month">
								{{ short(month) }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="row in rows" :key="row.serie">
							<th scope="row">
								Serie {{ row.serie }}
							</th>
							<td v-if="!row.informa" :colspan="MONTHS.length" class="estadistica-forms__no-informada">
								Este centro no la informa
							</td>
							<td v-for="(cell, index) in row.cells" :key="index">
								<NcButton
									v-if="cell?.crear && cell.estado === 'falta'"
									variant="secondary"
									:aria-label="`Crear planilla Serie ${row.serie}, ${MONTHS[index]}`"
									:disabled="creating"
									@click="create(row.serie, cell.mes)">
									<template #icon>
										<NcIconSvgWrapper :path="mdiPlus" />
									</template>
									Crear
								</NcButton>
								<NcButton
									v-else-if="cell?.estado"
									class="estadistica-forms__cell"
									:class="[`estadistica-forms__cell--${cell.estado}`, { 'estadistica-forms__cell--repetida': warns(cell) }]"
									variant="tertiary"
									:aria-label="`Serie ${row.serie}, ${MONTHS[index]}: ${stateOf(cell)}`"
									@click="open(`Serie ${row.serie}, ${MONTHS[index]}`, { ...cell, serie: row.serie }, $event.currentTarget)">
									<template #icon>
										<NcIconSvgWrapper :path="warns(cell) ? mdiAlertOutline : STATES[cell.estado].icon" />
									</template>
									{{ stateOf(cell) }}
								</NcButton>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<section v-if="year.otros.length" class="estadistica-forms__otros">
				<h3>Archivos fuera de la tabla</h3>
				<ul>
					<li v-for="(other, index) in year.otros" :key="index">
						<NcButton variant="tertiary" @click="open(other.archivo.nombre, other, $event.currentTarget)">
							<template #icon>
								<NcIconSvgWrapper :path="STATES[other.estado].icon" />
							</template>
							{{ other.archivo.nombre }}: {{ STATES[other.estado].label }}
						</NcButton>
					</li>
				</ul>
			</section>
		</template>

		<Teleport to="#content-vue">
			<NcAppSidebar
				v-if="panel"
				:key="panel.opening"
				class="estadistica-forms__panel"
				:name="panel.title"
				:subname="String(year.anio)"
				@close="close"
				@keydown.esc="close">
				<div class="estadistica-forms__detail">
					<p class="estadistica-forms__state">
						<NcIconSvgWrapper :path="STATES[panel.cell.estado].icon" />
						<strong>{{ STATES[panel.cell.estado].label }}</strong>
					</p>
					<NcNoteCard v-if="panel.cell.repetidas?.length" type="warning">
						<p>{{ panel.cell.repetidas.length }} planillas leídas dicen esta serie y este mes. Cuenta la más nueva, la primera de esta lista.</p>
						<ul class="estadistica-forms__repetidas">
							<li v-for="(file, index) in panel.cell.repetidas" :key="index">
								<a v-if="file.enlace" :href="urlOf(file.enlace)" target="_blank">{{ file.nombre }}</a>
								<template v-else>
									{{ file.nombre }}
								</template>
								({{ file.carpeta }})
							</li>
						</ul>
					</NcNoteCard>
					<NcNoteCard v-if="panel.cell.motivo" type="error">
						{{ panel.cell.motivo }}
					</NcNoteCard>
					<p>{{ STATES[panel.cell.estado].about }}</p>
					<dl>
						<template v-if="panel.cell.archivo">
							<dt>Archivo</dt>
							<dd>{{ panel.cell.archivo.nombre }}</dd>
							<dt>Carpeta</dt>
							<dd>{{ panel.cell.archivo.carpeta }}</dd>
							<template v-if="panel.cell.archivo.version">
								<dt>Formulario</dt>
								<dd>Oficial del DEIS, versión {{ panel.cell.archivo.version }}</dd>
							</template>
						</template>
						<template v-if="panel.cell.cifras !== undefined">
							<dt>Cifras del mes</dt>
							<dd>{{ SOURCES[panel.cell.cifras] ?? 'Ninguna todavía' }}</dd>
						</template>
					</dl>
					<NcButton
						v-if="panel.cell.archivo?.enlace"
						variant="primary"
						:href="urlOf(panel.cell.archivo.enlace)"
						target="_blank">
						<template #icon>
							<NcIconSvgWrapper :path="mdiOpenInNew" />
						</template>
						{{ panel.cell.archivo.puede_editar ? 'Abrir en Euro-Office' : 'Ver en Euro-Office' }}
					</NcButton>
					<NcButton
						v-if="panel.cell.crear"
						variant="primary"
						:disabled="creating"
						@click="create(panel.cell.serie, panel.cell.mes)">
						<template #icon>
							<NcIconSvgWrapper :path="mdiPlus" />
						</template>
						Crear
					</NcButton>
				</div>
			</NcAppSidebar>
		</Teleport>
	</section>
</template>

<script>
import { generateUrl } from '@nextcloud/router'
import NcAppSidebar from '@nextcloud/vue/components/NcAppSidebar'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { ocsGet, ocsMessageFrom, ocsPost, warnError } from '../api.js'
import { MONTHS } from '../aps/dates.js'
import { mdiAlertOutline, mdiOpenInNew, mdiPlus } from '../icons.js'
import { PLANILLA_STATES as STATES } from '../status.js'

/** Where a month's figures come from. */
const SOURCES = { planilla: 'De la planilla del establecimiento', deis: 'Datos públicos del DEIS' }

export default {
	name: 'RemForms',

	components: { NcAppSidebar, NcButton, NcIconSvgWrapper, NcNoteCard },

	emits: ['refused'],

	data() {
		return {
			MONTHS,
			STATES,
			SOURCES,
			mdiAlertOutline,
			mdiOpenInNew,
			mdiPlus,
			year: null,
			failed: '',
			/** How many times a year was asked for: an answer of an earlier asking is dropped. */
			asked: 0,
			/** «Crear» was pressed and is not answered yet. */
			creating: false,
			/** The open panel ({title, cell, opening}); opener is the button that opened it. */
			panel: null,
			opener: null,
		}
	},

	computed: {
		/** One row per serie, its twelve months; a month a serie does not have is undefined. */
		rows() {
			return this.year.series.map((series) => ({
				serie: series.serie,
				informa: series.informa,
				cells: series.informa ? MONTHS.map((month, index) => series.meses.find((cell) => cell.mes === index + 1)) : [],
			}))
		},
	},

	mounted() {
		return this.read()
	},

	methods: {
		/** @param {number} [anio] the current year when omitted */
		async read(anio) {
			const asking = ++this.asked
			try {
				const year = await ocsGet('planillas', anio ? { anio } : {})
				if (asking === this.asked) {
					Object.assign(this, { year, failed: '', panel: null })
					this.$emit('refused', year.rechazadas)
				}
			} catch (error) {
				warnError('could not read the planillas', error)
				const failed = await ocsMessageFrom(error, 'No se pudieron leer las planillas. Revisa la conexión e inténtalo de nuevo.')
				if (asking === this.asked) {
					this.failed = failed
				}
			}
		},

		/** The cell's word, which also says when the month is repeated. */
		stateOf(cell) {
			return `${STATES[cell.estado].label}${cell.repetidas.length ? ', repetida' : ''}`
		},

		/** Only a read month gives way to the warning's icon and border: a refused one keeps its refusal's. */
		warns(cell) {
			return cell.estado === 'leida' && cell.repetidas.length > 0
		},

		short(month) {
			return month.charAt(0).toUpperCase() + month.slice(1, 3)
		},

		urlOf(link) {
			return generateUrl(link)
		},

		/** Makes the month's planilla, or finds it, and leaves for it; an answer after another year was asked is dropped. */
		async create(serie, mes) {
			const asking = this.asked
			const anio = this.year.anio
			const current = () => asking === this.asked && this.$el.isConnected
			this.creating = true
			try {
				const { enlace } = await ocsPost('planillas', { anio, serie, mes })
				if (current()) {
					window.location.assign(generateUrl(enlace))
				}
			} catch (error) {
				warnError('could not create the planilla', error)
				const failed = await ocsMessageFrom(error, 'No se pudo crear la planilla. Revisa la conexión e inténtalo de nuevo.')
				if (current()) {
					Object.assign(this, { failed, panel: null })
				}
			}
			this.creating = false
		},

		open(title, cell, opener) {
			this.panel = { title, cell, opening: (this.panel?.opening ?? 0) + 1 }
			// The panel takes the focus itself once it has slid in; taking it before scrolls the page sideways.
			this.opener = opener
		},

		async close() {
			this.panel = null
			await this.$nextTick()
			this.opener?.focus()
		},
	},
}
</script>

<style scoped>
.estadistica-forms {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.estadistica-forms p,
.estadistica-forms h3,
.estadistica-forms ul {
	margin: 0;
	padding: 0;
	list-style: none;
}

.estadistica-forms__hint {
	color: var(--color-text-maxcontrast);
}

.estadistica-forms__anios {
	display: flex;
	gap: var(--default-grid-baseline);
}

/* The grid scrolls inside itself, never the page. */
.estadistica-forms__scroll {
	overflow-x: auto;
}

.estadistica-forms__grid th,
.estadistica-forms__grid td {
	padding-inline: var(--default-grid-baseline);
	text-align: center;
	white-space: nowrap;
}

.estadistica-forms__grid td.estadistica-forms__no-informada {
	text-align: start;
	color: var(--color-text-maxcontrast);
}

.estadistica-forms__grid th:first-child {
	position: sticky;
	inset-inline-start: 0;
	background-color: var(--color-main-background);
}

.estadistica-forms__grid :deep(.button-vue) {
	margin-inline: auto;
}

.estadistica-forms__cell--rechazada {
	border: 2px solid var(--color-border-error, var(--color-error));
}

.estadistica-forms__cell--repetida {
	border: 2px solid var(--color-element-warning, var(--color-warning));
}

.estadistica-forms__repetidas {
	overflow-wrap: anywhere;
}

.estadistica-forms__repetidas a {
	text-decoration: underline;
}

.estadistica-forms__detail {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding-inline: 12px;
}

.estadistica-forms__state {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline);
}

.estadistica-forms__detail dt {
	color: var(--color-text-maxcontrast);
}

.estadistica-forms__detail dd {
	margin: 0 0 var(--default-grid-baseline);
	overflow-wrap: anywhere;
}
</style>
