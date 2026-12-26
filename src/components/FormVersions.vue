<!--
	SPDX-FileCopyrightText: 2026 APS Conecta
	SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	«Configuración» → «Formularios del DEIS», for whoever administers
	Estadística: per serie the versión de formulario in use and since when, the
	last look at DEIS and what failed, and a version loaded by hand, its form
	and its diccionario picked one after the other in the person's Files
	(docs/adr/0012).
-->
<template>
	<section class="estadistica-forms-config">
		<h3>Formularios del DEIS</h3>

		<p class="estadistica-forms-config__hint">
			El sitio del DEIS se revisa cada día; una instalación sin internet carga las versiones a mano. Cada
			planilla se lee con la versión que trae escrita: una versión nueva no cambia las ya guardadas.
		</p>

		<NcNoteCard v-if="failed" type="error">
			{{ failed }}
		</NcNoteCard>

		<NcNoteCard v-if="loaded" type="success">
			{{ loaded }}
		</NcNoteCard>

		<Spinner v-if="!page && !failed" label="Cargando los formularios del DEIS…" />

		<template v-if="page">
			<table class="estadistica-table">
				<thead>
					<tr>
						<th scope="col">
							Serie
						</th>
						<th scope="col">
							Versión en uso
						</th>
						<th scope="col">
							Desde
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="form in page.inUse" :key="form.serie" :data-serie="form.serie">
						<th scope="row">
							Serie {{ form.serie }}
						</th>
						<td>{{ form.name ?? 'ninguna' }}</td>
						<td>{{ form.since ? new Date(form.since * 1000).toLocaleDateString('es-CL') : '—' }}</td>
					</tr>
				</tbody>
			</table>

			<p class="estadistica-forms-config__hint">
				Última revisión del DEIS: {{ page.checked ? new Date(page.checked * 1000).toLocaleString('es-CL') : 'todavía ninguna' }}.
			</p>

			<NcNoteCard v-if="page.error || page.failures.length" type="warning">
				<p v-if="page.error">
					{{ page.error }}
				</p>
				<p v-for="failure in page.failures" :key="failure.name">
					{{ failure.name }} no está en uso. {{ failure.reason }}
				</p>
			</NcNoteCard>

			<p class="estadistica-forms-config__hint">
				Para cargar una versión, guarda en tus archivos el formulario y su «DICCIONARIO CODIGOS», con los
				nombres del DEIS, y elígelos en ese orden.
			</p>

			<NcButton class="estadistica-forms-config__load" :disabled="loading" @click="choose">
				<template v-if="loading" #icon>
					<Spinner inButton />
				</template>
				Cargar una versión a mano
			</NcButton>
		</template>
	</section>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { messageFrom, warnError } from '../api.js'
import { Spinner } from '../aps/spinner.js'

const url = () => generateUrl('/apps/estadistica/admin/forms')

export default {
	name: 'FormVersions',

	components: { NcButton, NcNoteCard, Spinner },

	data() {
		return {
			page: null,
			failed: '',
			loaded: '',
			loading: false,
		}
	},

	async mounted() {
		try {
			this.page = (await axios.get(url())).data
		} catch (error) {
			warnError('could not read the forms in use', error)
			this.failed = await messageFrom(error, 'No se pudieron leer los formularios. Revisa la conexión e inténtalo de nuevo.')
		}
	},

	methods: {
		choose() {
			if (!window.OC?.dialogs?.filepicker) {
				this.failed = 'Esta versión de Nextcloud no ofrece el selector de archivos.'
				return
			}
			this.pick('Elegir el formulario', (form) => {
				this.pick('Elegir su diccionario (DICCIONARIO CODIGOS)', (dictionary) => this.load(form, dictionary))
			})
		},

		/**
		 * The platform's picker, one file: it hands back a path.
		 *
		 * @param title
		 * @param chosen
		 */
		pick(title, chosen) {
			window.OC.dialogs.filepicker(title, chosen, false, [], true)
		},

		async load(form, dictionary) {
			this.loading = true
			this.failed = ''
			this.loaded = ''
			try {
				const { data } = await axios.post(url(), { form, dictionary })
				this.page = data
				this.loaded = this.said(data)
			} catch (error) {
				warnError('could not load a form by hand', error)
				this.failed = await messageFrom(error, 'No se pudo cargar la versión. Revisa la conexión e inténtalo de nuevo.')
			} finally {
				this.loading = false
			}
		},

		/** What a load that was not refused did with the version. */
		said({ name, added, inUse }) {
			if (!added) {
				return `${name} ya estaba guardada: no se reemplaza.`
			}
			return inUse.some((form) => form.name === name)
				? `${name} quedó en uso.`
				: `${name} quedó guardada; sigue en uso una versión más nueva de esa serie.`
		},
	},
}
</script>

<style scoped>
.estadistica-forms-config {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.estadistica-forms-config h3,
.estadistica-forms-config p {
	margin: 0;
}

.estadistica-forms-config__hint {
	color: var(--color-text-maxcontrast);
}

.estadistica-forms-config__load {
	align-self: flex-start;
}
</style>
