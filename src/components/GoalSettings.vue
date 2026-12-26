<!--
	SPDX-FileCopyrightText: 2026 APS Conecta
	SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	«Configuración» → «Metas Sanitarias», for whoever administers Estadística:
	each meta of the newest metas with its numerador and denominador, the
	projection to December, the meta mínima and the meta comprometida. A figure
	the REM gives is shown locked; the others are typed, saved one by one, and
	the server answers the page again. On a phone each row reads as a card.
-->
<template>
	<section class="estadistica-settings">
		<h3>Metas Sanitarias</h3>

		<NcNoteCard v-if="failed" type="error">
			{{ failed }}
		</NcNoteCard>

		<Spinner v-if="!page && !failed" label="Cargando las metas…" />

		<NcNoteCard v-if="page && !page.establecimiento" type="warning">
			Sin un establecimiento configurado no hay metas propias que comprometer.
		</NcNoteCard>

		<template v-else-if="page">
			<p class="estadistica-settings__hint">
				Lo que viene del REM no se cambia aquí, se corrige en la planilla. Completa lo que dice «por llenar».
				La proyección parte del último dato leído de {{ page.anio - 1 }} y puedes escribir otra. El mínimo se
				calcula con la regla de la resolución de metas {{ page.anio }}. Los cambios se guardan al escribir.
			</p>

			<NcNoteCard v-if="page.resumen && page.resumen.error" type="error">
				No se pudo volver a calcular el Resumen: {{ page.resumen.error }}
				{{ page.resumen.builtAt ? 'Sigue en uso el anterior.' : '' }}
			</NcNoteCard>

			<table class="estadistica-table estadistica-settings__table">
				<thead>
					<tr>
						<th scope="col">
							Meta
						</th>
						<th scope="col">
							Numerador
						</th>
						<th scope="col">
							Denominador
						</th>
						<th scope="col">
							Proyección a dic. {{ page.anio - 1 }}
						</th>
						<th scope="col">
							Mínimo a comprometer
						</th>
						<th scope="col">
							Meta comprometida {{ page.anio }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="meta in page.metas" :key="meta.codigo" :data-meta="meta.codigo">
						<th scope="row">
							{{ meta.codigo }}. {{ meta.nombre }}
							<details v-if="meta.resolucion">
								<summary>Qué se cuenta</summary>
								<p><b>Numerador:</b> {{ meta.resolucion.numerador }}</p>
								<p><b>Denominador:</b> {{ meta.resolucion.denominador }}</p>
							</details>
						</th>
						<td v-for="side in SIDES" :key="side.field" :data-label="side.label">
							<template v-if="meta[side.field].rem">
								<span>{{ formatValue(meta[side.field].valor) }}</span>
								<small>del REM</small>
							</template>
							<template v-else>
								<input
									v-bind="input(meta, side.field, meta[side.field].valor, figuresYear(meta))"
									inputmode="numeric"
									:aria-label="`${side.label} de la Meta ${meta.codigo}`">
								<small>{{ meta[side.field].valor === null ? 'por llenar' : 'escrito a mano' }}, {{ figuresYear(meta) }}</small>
							</template>
							<small v-if="side.field === 'numerador' && over(meta)" class="estadistica-settings__warning" role="status">
								Mayor que el denominador
							</small>
						</td>
						<td :data-label="`Proyección a dic. ${page.anio - 1}`">
							<template v-if="meta.proyeccion">
								<input
									v-bind="input(meta, 'proyeccion', meta.proyeccion.valor, page.anio - 1)"
									inputmode="decimal"
									:aria-label="`Proyección de la Meta ${meta.codigo}`">
								<small>{{ origin(meta.proyeccion) }}, dic. {{ page.anio - 1 }}</small>
								<NcCheckboxRadioSwitch
									v-if="meta.cumplio !== null"
									:modelValue="meta.cumplio"
									@update:modelValue="save(meta.codigo, 'cumplio', $event, page.anio - 1)">
									Cumple la de {{ page.anio - 1 }}
								</NcCheckboxRadioSwitch>
							</template>
							<span v-else>—</span>
						</td>
						<td data-label="Mínimo a comprometer">
							<span class="estadistica-settings__minimum">{{ minimum(meta) }}</span>
							<small>{{ meta.fija ? 'fija' : `nacional ${formatValue(meta.meta_nacional)} %` }}</small>
						</td>
						<td :data-label="`Meta comprometida ${page.anio}`">
							<input
								v-bind="input(meta, 'meta', meta.comprometida, page.anio)"
								inputmode="decimal"
								:aria-label="`Meta comprometida de la Meta ${meta.codigo}`">
							<small>{{ page.anio }}</small>
							<small v-if="under(meta)" class="estadistica-settings__warning" role="status">Bajo el mínimo</small>
							<small v-if="meta.manual && meta.cumplimiento !== null && (meta.numerador.valor === null || meta.denominador.valor === null)">
								Cuenta el {{ formatValue(meta.cumplimiento) }} % escrito antes
							</small>
						</td>
					</tr>
				</tbody>
			</table>
		</template>
	</section>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { messageFrom, warnError } from '../api.js'
import { Spinner } from '../aps/spinner.js'
import { formatValue } from '../charts.js'

const SIDES = [{ field: 'numerador', label: 'Numerador' }, { field: 'denominador', label: 'Denominador' }]

/** What each typed figure accepts: whole people, or a percentage with a decimal comma or point. */
const TYPED = { numerador: /^\d+$/, denominador: /^\d+$/, proyeccion: /^\d+([.,]\d+)?$/, meta: /^\d+([.,]\d+)?$/ }

const url = () => generateUrl('/apps/estadistica/admin/goals')

export default {
	name: 'GoalSettings',

	components: { NcCheckboxRadioSwitch, NcNoteCard, Spinner },

	data() {
		return {
			SIDES,
			page: null,
			failed: '',
			/** What is typed in a field and not yet kept by the server, by «codigo field». */
			drafts: {},
		}
	},

	created() {
		/** Writes go one after the other, so the last answer is the last write's. */
		this.writes = Promise.resolve()
	},

	async mounted() {
		try {
			this.page = (await axios.get(url())).data
		} catch (error) {
			warnError('could not read the configuration of the metas', error)
			this.failed = await messageFrom(error, 'No se pudieron leer las metas. Revisa la conexión e inténtalo de nuevo.')
		}
	},

	methods: {
		formatValue,

		/**
		 * The year a meta's numerador and denominador belong to: a manual meta's are the metas'.
		 *
		 * @param meta
		 */
		figuresYear(meta) {
			return meta.manual ? this.page.anio : this.page.anio_cifras
		},

		/**
		 * A typed field's bindings: its draft while one waits, else the server's figure.
		 *
		 * @param meta
		 * @param field
		 * @param value
		 * @param year
		 */
		input(meta, field, value, year) {
			const key = `${meta.codigo} ${field}`
			return {
				type: 'text',
				autocomplete: 'off',
				value: this.drafts[key] ?? (value === null ? '' : String(value).replace('.', ',')),
				onInput: (event) => { this.drafts[key] = event.target.value },
				onChange: (event) => this.type(meta.codigo, field, event.target.value.trim(), year),
			}
		},

		type(codigo, field, text, year) {
			if (text !== '' && !TYPED[field].test(text)) {
				this.failed = `Meta ${codigo}: escribe ${field === 'meta' || field === 'proyeccion' ? 'un porcentaje, como 62,5' : 'un número de personas sin puntos, como 1250'}, o deja la casilla en blanco.`
				return
			}
			this.save(codigo, field, text === '' ? null : Number(text.replace(',', '.')), year)
		},

		save(codigo, field, value, year) {
			const key = `${codigo} ${field}`
			const sent = this.drafts[key]
			this.writes = this.writes.then(async () => {
				try {
					this.page = (await axios.put(url(), { year, commitments: [{ codigo, [field]: value }] })).data
					this.failed = ''
					// What was typed since this write left stays in its field.
					if (this.drafts[key] === sent) {
						delete this.drafts[key]
					}
				} catch (error) {
					warnError('could not save a figure of the metas', error)
					this.failed = await messageFrom(error, 'No se pudo guardar. Revisa la conexión e inténtalo de nuevo.')
				}
			})
		},

		origin(projection) {
			if (projection.typed) {
				return 'escrita a mano'
			}
			return projection.valor === null ? 'por llenar' : 'último dato leído'
		},

		minimum(meta) {
			const value = meta.minimo?.porcentaje ?? null
			return value === null ? '—' : `${formatValue(value)} %`
		},

		over(meta) {
			const { valor: numerador } = meta.numerador
			const { valor: denominador } = meta.denominador
			return numerador !== null && denominador !== null && numerador > denominador
		},

		under(meta) {
			const value = meta.minimo?.porcentaje ?? null
			return value !== null && meta.comprometida !== null && meta.comprometida < value
		},
	},
}
</script>

<style scoped>
.estadistica-settings {
	container-type: inline-size;
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.estadistica-settings > h3,
.estadistica-settings > p,
.estadistica-settings p {
	margin: 0;
}

.estadistica-settings__hint,
.estadistica-settings small {
	color: var(--color-text-maxcontrast);
}

.estadistica-settings small {
	display: block;
}

.estadistica-settings small.estadistica-settings__warning {
	color: var(--color-error-text);
	font-weight: bold;
}

/* Nextcloud keeps a table's text on one line: here the names and the resolución's words wrap. */
.estadistica-settings__table th,
.estadistica-settings__table td,
.estadistica-settings__table p {
	white-space: normal;
}

.estadistica-settings__table th,
.estadistica-settings__table td {
	vertical-align: top;
}

.estadistica-settings__table tbody th {
	min-width: 12em;
}

.estadistica-settings__table input[type='text'] {
	width: 7em;
	margin: 0;
}

/* Narrower than its six columns, each row is a card: the name, then a labelled line per figure. */
@container (max-width: 900px) {
	.estadistica-settings__table thead {
		display: none;
	}

	.estadistica-settings__table,
	.estadistica-settings__table tbody,
	.estadistica-settings__table tr,
	.estadistica-settings__table th,
	.estadistica-settings__table td {
		display: block;
	}

	.estadistica-settings__table tbody th {
		min-width: 0;
	}

	.estadistica-settings__table tbody tr {
		margin-block-end: calc(var(--default-grid-baseline) * 2);
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-container);
	}

	.estadistica-settings__table td {
		text-align: start;
		border-bottom: 0;
	}

	.estadistica-settings__table td::before {
		content: attr(data-label) ": ";
		color: var(--color-text-maxcontrast);
	}
}
</style>
