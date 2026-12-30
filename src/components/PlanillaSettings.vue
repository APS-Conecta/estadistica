<!--
	SPDX-FileCopyrightText: 2026 APS Conecta
	SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	«Configuración» → «Planillas y permisos», for whoever administers
	Estadística: which groups fill the planillas, written as the groups of the
	team folder «REM» and read back from there (docs/adr/0013), and that folder.
	Without the team folder, the folder where the planillas are kept is chosen
	in the person's Files (docs/adr/0010). Then the series the centre reports,
	each ticked until unticked. Read from GET admin/planillas; each
	change is saved at once.
-->
<template>
	<section class="estadistica-permisos">
		<h3>Planillas y permisos</h3>

		<NcNoteCard v-if="failed" type="error">
			{{ failed }}
		</NcNoteCard>

		<NcNoteCard v-else-if="saved" type="success">
			{{ saved }}
		</NcNoteCard>

		<Spinner v-if="!page && !failed" label="Cargando los permisos de las planillas…" />

		<template v-if="page && page.groups">
			<h4>Quién llena las planillas</h4>
			<p class="estadistica-permisos__hint">
				Todo el personal puede verlas. Solo estos grupos pueden cambiarlas.
			</p>
			<div class="estadistica-permisos__groups" role="group" aria-label="Quién llena las planillas">
				<NcCheckboxRadioSwitch
					v-for="name in ALWAYS"
					:key="name"
					:modelValue="true"
					disabled>
					{{ name }}
				</NcCheckboxRadioSwitch>
				<NcCheckboxRadioSwitch
					v-for="group in page.groups"
					:key="group.id"
					:modelValue="group.fills"
					:disabled="saving"
					@update:modelValue="choose(group.id, $event)">
					{{ group.name }}
				</NcCheckboxRadioSwitch>
			</div>

			<h4>Carpeta</h4>
			<p>
				<a v-if="page.link" class="estadistica-permisos__link" :href="url(page.link)">REM</a>
				<strong v-else>REM</strong>
			</p>
			<p class="estadistica-permisos__hint">
				Se crea una carpeta por año y otra por serie, por ejemplo REM / {{ year }} / Serie A.
				<template v-if="page.folder !== null">
					También se lee la carpeta «{{ page.folder }}», en los archivos de {{ page.owner }}.
				</template>
			</p>
		</template>

		<template v-else-if="page">
			<h4>Carpeta de las planillas</h4>
			<p class="estadistica-permisos__hint">
				El formulario REM del DEIS que tu establecimiento llena cada mes (.xlsm o .xlsx), guardado en una
				carpeta de Archivos. La carpeta se revisa cada hora, y por cada serie y mes cuenta la planilla guardada
				más reciente: sus cifras reemplazan las del DEIS en la serie del establecimiento, y una celda en blanco
				queda sin informar. Los meses sin planilla siguen siendo del DEIS.
			</p>
			<p>
				<template v-if="page.folder === null">
					Todavía no hay una carpeta de planillas elegida.
				</template>
				<template v-else>
					Carpeta:
					<a v-if="page.link" class="estadistica-permisos__link" :href="url(page.link)">«{{ page.folder }}»</a>
					<span v-else>«{{ page.folder }}»</span>, en los archivos de {{ page.owner }}.
				</template>
			</p>
			<NcNoteCard v-if="page.error" type="warning">
				{{ page.error }}
			</NcNoteCard>
			<NcButton class="estadistica-permisos__pick" :disabled="saving" @click="pickFolder">
				Elegir la carpeta en Archivos…
			</NcButton>
		</template>

		<template v-if="page">
			<h4>Series que informa el centro</h4>
			<p class="estadistica-permisos__hint">
				Las que no marques no aparecen como pendientes.
			</p>
			<div role="group" aria-label="Series que informa el centro">
				<NcCheckboxRadioSwitch
					v-for="{ serie, informa } in page.series"
					:key="serie"
					:modelValue="informa"
					:disabled="saving"
					@update:modelValue="report(serie, $event)">
					Serie {{ serie }} ({{ serie === 'P' ? 'junio y diciembre' : 'mensual' }})
				</NcCheckboxRadioSwitch>
			</div>
		</template>
	</section>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { messageFrom, warnError } from '../api.js'
import { Spinner } from '../aps/spinner.js'

/** The groups that always fill them (TeamFolder::ALWAYS). */
const ALWAYS = ['Jefaturas', 'Encargado/a de Estadística (REM)', 'Administradores']

const api = (path = '') => generateUrl(`/apps/estadistica/admin/planillas${path}`)

export default {
	name: 'PlanillaSettings',

	components: { NcButton, NcCheckboxRadioSwitch, NcNoteCard, Spinner },

	emits: ['saved'],

	data() {
		return {
			ALWAYS,
			page: null,
			failed: '',
			saved: '',
			saving: false,
			year: new Date().getFullYear(),
		}
	},

	async mounted() {
		try {
			this.page = (await axios.get(api())).data
		} catch (error) {
			warnError('could not read the planilla settings', error)
			this.failed = await messageFrom(error, 'No se pudo leer quién llena las planillas. Revisa la conexión e inténtalo de nuevo.')
		}
	},

	methods: {
		url: generateUrl,

		/**
		 * The whole choice is sent, one save at a time.
		 *
		 * @param id the group's
		 * @param fills
		 */
		choose(id, fills) {
			const groups = this.page.groups.filter((group) => (group.id === id ? fills : group.fills)).map((group) => group.id)
			return this.save(
				() => axios.put(api('/groups'), { groups }),
				'Guardado. Rige desde ahora.',
			)
		},

		/**
		 * The series ticked are sent whole, as the groups are.
		 *
		 * @param serie the one ticked or unticked
		 * @param informa
		 */
		report(serie, informa) {
			const series = this.page.series.filter((one) => (one.serie === serie ? informa : one.informa)).map((one) => one.serie)
			return this.save(
				() => axios.put(api('/series'), { series }),
				'Guardado. Rige desde ahora.',
			)
		},

		/** The platform's picker, folders only: it hands back a path. */
		pickFolder() {
			if (!window.OC?.dialogs?.filepicker) {
				this.failed = 'Esta versión de Nextcloud no ofrece el selector de archivos.'
				return
			}
			window.OC.dialogs.filepicker(
				'Elegir la carpeta de las planillas',
				(path) => this.save(
					() => axios.put(api(), { path }),
					'Carpeta guardada. Sus planillas se leen en la próxima hora.',
				),
				false,
				['httpd/unix-directory'],
				true,
				window.OC.dialogs.FILEPICKER_TYPE_CHOOSE,
			)
		},

		/**
		 * @param request answering the page as it is now
		 * @param said
		 */
		async save(request, said) {
			this.saving = true
			this.failed = ''
			this.saved = ''
			try {
				this.page = (await request()).data
				this.saved = said
				this.$emit('saved')
			} catch (error) {
				warnError('could not save the planilla settings', error)
				this.failed = await messageFrom(error, 'No se pudo guardar. Revisa la conexión e inténtalo de nuevo.')
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.estadistica-permisos {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.estadistica-permisos h3,
.estadistica-permisos h4,
.estadistica-permisos p {
	margin: 0;
}

.estadistica-permisos__hint {
	color: var(--color-text-maxcontrast);
}

/* A suite has some forty groups. */
.estadistica-permisos__groups {
	columns: 18em;
}

.estadistica-permisos__link {
	text-decoration: underline;
}

.estadistica-permisos__pick {
	align-self: flex-start;
}
</style>
