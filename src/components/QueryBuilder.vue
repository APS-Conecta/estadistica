<!--
	The builder: Datos → Filtrar → Resumir → Visualizar, one consulta, its
	answer (a7, a22). It posts the spec query.js makes to the OCS route every
	other caller uses, so what the page shows is what the API answers (a15).

	No control names an establishment: the local series is this install's, from
	app config (suite ADR-0009), and «pares» are chosen by register traits.
	A consulta runs on «Consultar», never on every change: a national series
	costs about two seconds, and the route spends the read limit. The steps sit
	in a column beside the answer, which stays in view as they scroll (#88).

	An answer can be saved as a pregunta, under a title, for all the staff
	(a8, a22): what is saved is the spec that was asked and the chart it is
	shown as, not the steps as they now stand. A pregunta reopens here from its
	address, #/preguntas/<id>/editar: its consulta back in the four steps
	(stepsFrom), asked again, and saved with «Guardar como nueva» as another.
	Its creator, or whoever administers Estadística, may «Reemplazar» it: every
	tablero that shows it asks the new consulta, once the dialog names them.

	An Archivo de la unidad is asked in the same steps: its number columns are
	summed, its dimensions filter and group, and it is never compared.
-->
<template>
	<div class="estadistica-builder">
		<NcNoteCard v-if="reopenFailed" type="error">
			{{ reopenFailed }}
		</NcNoteCard>

		<NcNoteCard v-if="loadFailed" type="error">
			{{ loadFailed }}
		</NcNoteCard>

		<p v-else-if="state === null" class="estadistica-builder__hint">
			Cargando…
		</p>

		<NcEmptyContent
			v-else-if="state.datos.fuente === null"
			name="Todavía no hay cifras REM"
			description="Aparecerán aquí cuando se carguen los datos públicos del DEIS." />

		<div v-else class="estadistica-builder__layout">
			<form class="estadistica-builder__steps" @submit.prevent="ask">
				<fieldset class="estadistica-builder__step">
					<legend>1. Datos</legend>
					<SourcesPanel
						:fuentes="fuentes"
						:modelValue="state.datos.fuente"
						@update:modelValue="chooseFuente" />
				</fieldset>

				<fieldset class="estadistica-builder__step">
					<legend>2. Filtrar</legend>
					<NcSelect
						:modelValue="state.filtrar.desde"
						inputLabel="Desde"
						:options="months"
						:reduce="id"
						:clearable="false"
						@update:modelValue="choosePeriod('desde', $event)" />
					<NcSelect
						:modelValue="state.filtrar.hasta"
						inputLabel="Hasta"
						:options="months"
						:reduce="id"
						:clearable="false"
						@update:modelValue="choosePeriod('hasta', $event)" />

					<NcNoteCard v-if="catalogFailed" type="error">
						{{ catalogFailed }}
					</NcNoteCard>
					<p v-else-if="catalogo === null" class="estadistica-builder__hint">
						{{ archivo ? 'Cargando las columnas del archivo…' : 'Cargando las hojas del REM…' }}
					</p>
					<template v-else-if="archivo">
						<NcSelect
							v-model="state.filtrar.columnas"
							inputLabel="Columnas que se suman"
							:options="fuente.archivo.numericas.map((c) => ({ id: c, label: c }))"
							:reduce="id"
							multiple />
						<NcSelect
							v-for="(values, dimension) in catalogo.dimensiones"
							:key="dimension"
							:modelValue="state.filtrar.dimensiones[dimension] ?? []"
							:inputLabel="`${dimension} (vacío: todos)`"
							:options="values.map((v) => ({ id: v, label: v }))"
							:reduce="id"
							multiple
							@update:modelValue="state.filtrar.dimensiones[dimension] = $event" />
					</template>
					<p v-else-if="catalogo.hojas.length === 0" class="estadistica-builder__hint">
						No hay diccionario de {{ catalogo.anio }} ni de un año posterior: sus hojas no se pueden elegir.
					</p>
					<template v-else>
						<p v-if="catalogo.etiquetas_de !== catalogo.anio" class="estadistica-builder__hint">
							{{ catalogo.anio }} no trae un diccionario que se pueda leer: las hojas y columnas son las del
							diccionario de {{ catalogo.etiquetas_de }}.
						</p>
						<NcSelect
							:modelValue="null"
							inputLabel="Buscar una prestación"
							placeholder="Su código o parte de su nombre"
							:options="catalogPrestaciones"
							:filterBy="(option, label, text) => textMatches(text, [label])"
							:limit="SEARCH_LIMIT"
							@update:modelValue="choosePrestacion" />
						<NcSelect
							:modelValue="state.filtrar.hoja"
							inputLabel="Hoja del REM"
							:options="hojas"
							:reduce="id"
							:clearable="false"
							@update:modelValue="chooseHoja" />
						<NcSelect
							v-if="state.filtrar.hoja"
							:modelValue="state.filtrar.seccion"
							inputLabel="Sección"
							:options="secciones"
							:reduce="id"
							:clearable="false"
							@update:modelValue="chooseSeccion" />
						<template v-if="seccion">
							<NcSelect
								v-model="state.filtrar.codigos"
								inputLabel="Prestaciones (vacío: todas las de la sección)"
								:options="prestaciones"
								:reduce="id"
								multiple />
							<NcSelect
								v-model="state.filtrar.columnas"
								inputLabel="Columnas que se suman"
								:options="columnas"
								:reduce="id"
								multiple />
						</template>
					</template>
				</fieldset>

				<fieldset class="estadistica-builder__step">
					<legend>3. Resumir</legend>
					<NcSelect
						v-model="state.resumir.agrupar"
						inputLabel="Agrupar por (hasta 2)"
						:options="dimensionOptions"
						:reduce="id"
						:selectable="() => state.resumir.agrupar.length < MAX_DIMENSIONS"
						multiple />

					<p v-if="archivo" class="estadistica-builder__hint">
						Las cifras de un Archivo de la unidad se suman, y no se comparan con el país ni con pares.
					</p>
					<fieldset v-else class="estadistica-builder__group">
						<legend>Métrica</legend>
						<NcCheckboxRadioSwitch
							:modelValue="metrica"
							value="suma"
							name="estadistica-metrica"
							type="radio"
							:disabled="comparing"
							@update:modelValue="state.resumir.metrica = $event">
							Suma
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							:modelValue="metrica"
							value="promedio_establecimiento"
							name="estadistica-metrica"
							type="radio"
							@update:modelValue="state.resumir.metrica = $event">
							Promedio por establecimiento
						</NcCheckboxRadioSwitch>
						<p v-if="comparing" class="estadistica-builder__hint">
							Al comparar se usa el promedio por establecimiento: la suma del país no se puede poner al
							lado de la de un establecimiento.
						</p>
					</fieldset>

					<fieldset v-if="!archivo" class="estadistica-builder__group">
						<legend>Comparar con</legend>
						<NcCheckboxRadioSwitch
							:modelValue="state.resumir.nacional"
							@update:modelValue="state.resumir.nacional = $event">
							Todo el país
						</NcCheckboxRadioSwitch>
						<p class="estadistica-builder__hint">
							Pares: los establecimientos que comparten lo que elija aquí.
						</p>
						<NcSelect
							v-for="trait in traits"
							:key="trait.id"
							v-model="state.resumir.pares[trait.id]"
							:inputLabel="trait.nombre"
							:options="trait.options"
							:reduce="id"
							placeholder="Sin usar" />
					</fieldset>
				</fieldset>

				<fieldset class="estadistica-builder__step">
					<legend>4. Visualizar</legend>
					<fieldset class="estadistica-builder__group">
						<legend>Mostrar como</legend>
						<NcCheckboxRadioSwitch
							v-for="chart in CHART_TYPES"
							:key="chart.id"
							:modelValue="state.visualizar.tipo"
							:value="chart.id"
							name="estadistica-tipo"
							type="radio"
							@update:modelValue="state.visualizar.tipo = $event">
							{{ chart.nombre }}
						</NcCheckboxRadioSwitch>
					</fieldset>
				</fieldset>

				<div class="estadistica-builder__ask">
					<NcButton type="submit" variant="primary" :disabled="reason !== '' || asking">
						{{ asking ? 'Consultando…' : 'Consultar' }}
					</NcButton>
					<span v-if="reason" class="estadistica-builder__hint">{{ reason }}</span>
				</div>
			</form>

			<div class="estadistica-builder__answer">
				<NcNoteCard v-if="askFailed" type="error">
					{{ askFailed }}
				</NcNoteCard>

				<template v-else-if="answer">
					<Visualization
						:answer="answer"
						:spec="asked"
						:tipo="state.visualizar.tipo" />

					<form class="estadistica-builder__save" @submit.prevent="save">
						<NcTextField v-model="title" label="Título de la pregunta" :maxlength="MAX_TITLE" />
						<NcButton type="submit" :disabled="title.trim() === '' || saving">
							{{ reopened ? 'Guardar como nueva' : 'Guardar como pregunta' }}
						</NcButton>
						<NcButton v-if="reopened?.editable" :disabled="title.trim() === '' || saving" @click="confirmReplace">
							Reemplazar
						</NcButton>
						<p class="estadistica-builder__hint">
							Lo que guarde queda visible para todo el personal.
						</p>
					</form>
					<NcNoteCard v-if="saved" type="success">
						«{{ saved }}» quedó guardada en Preguntas.
					</NcNoteCard>
					<NcNoteCard v-if="saveFailed" type="error">
						{{ saveFailed }}
					</NcNoteCard>
					<NcDialog
						v-if="replacing"
						open
						name="Reemplazar la pregunta"
						:message="replaceMessage"
						:buttons="replaceButtons"
						@update:open="replacing = null" />
				</template>

				<NcEmptyContent
					v-else
					name="El resultado aparece aquí"
					description="Elija qué contar y presione «Consultar»." />
			</div>
		</div>
	</div>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import SourcesPanel from './SourcesPanel.vue'
import Visualization from './Visualization.vue'
import { ocsGet, ocsMessageFrom, ocsPost, ocsPut, warnError } from '../api.js'
import { textMatches } from '../aps/filters.js'
import { formatValue } from '../charts.js'
import {
	CHART_TYPES,
	consult,
	dimensionName,
	dimensionsOf,
	freshFilters,
	hojaOf,
	initialState,
	loadSource,
	loadSources,
	MAX_DIMENSIONS,
	MAX_TITLE,
	metricFor,
	missing,
	monthsOf,
	sameConsulta,
	seccionOf,
	seriesCount,
	specFrom,
	stepsFrom,
	TRAITS,
	UNSHOWABLE,
} from '../query.js'

/** The search lists this many prestaciones at most: a year's catálogo holds thousands. */
const SEARCH_LIMIT = 50

export default {
	name: 'QueryBuilder',

	components: { NcButton, NcCheckboxRadioSwitch, NcDialog, NcEmptyContent, NcNoteCard, NcSelect, NcTextField, SourcesPanel, Visualization },

	props: {
		/** This install's establishment (initial state; Establishment::jsonSerialize). */
		establishment: { type: Object, required: true },
		/** The pregunta the address reopens in the four steps, or null. */
		preguntaId: { type: Number, default: null },
	},

	data() {
		return {
			CHART_TYPES,
			MAX_DIMENSIONS,
			SEARCH_LIMIT,
			fuentes: [],
			loadFailed: '',
			state: null,
			catalogo: null,
			catalogFailed: '',
			/** Which loadCatalog() is the latest: an earlier one answering late is dropped. */
			catalogAsked: 0,
			register: {},
			asking: false,
			asked: null,
			answer: null,
			askFailed: '',
			MAX_TITLE,
			title: '',
			saving: false,
			saved: '',
			saveFailed: '',
			/** The reopened pregunta the steps hold, as GET preguntas/{id} serves it, or null. */
			reopened: null,
			/** The reopened pregunta read afresh for the «Reemplazar» dialog, or null when it is closed. */
			replacing: null,
			reopenFailed: '',
		}
	},

	computed: {
		configured() {
			return this.establishment.configured === true
		},

		fuente() {
			return this.fuentes.find((fuente) => fuente.id === this.state?.datos.fuente) ?? null
		},

		archivo() {
			return this.fuente?.tipo === 'archivo'
		},

		months() {
			return monthsOf(this.fuente)
		},

		hojas() {
			return (this.catalogo?.hojas ?? []).map((h) => ({ id: h.hoja, label: h.titulo ? `${h.hoja} — ${h.titulo}` : h.hoja }))
		},

		secciones() {
			return (hojaOf(this.catalogo, this.state.filtrar.hoja)?.secciones ?? [])
				.map((s) => ({ id: s.seccion, label: s.seccion || 'Sin título de sección' }))
		},

		seccion() {
			return this.state.filtrar.seccion === null ? null : seccionOf(this.catalogo, this.state.filtrar.hoja, this.state.filtrar.seccion)
		},

		/** Every prestación of the catálogo, for the search: each carries its hoja and sección. */
		catalogPrestaciones() {
			return (this.catalogo?.hojas ?? []).flatMap((h) => h.secciones.flatMap((s) => s.prestaciones.map((p) => ({
				id: p.codigo,
				label: `${p.etiqueta} (${p.codigo}) — ${h.hoja}`,
				hoja: h.hoja,
				seccion: s.seccion,
			}))))
		},

		prestaciones() {
			return (this.seccion?.prestaciones ?? []).map((p) => ({ id: p.codigo, label: `${p.etiqueta} (${p.codigo})` }))
		},

		columnas() {
			return (this.seccion?.columnas ?? []).map((c) => ({ id: c.col, label: `${c.etiqueta} (${c.col})` }))
		},

		dimensionOptions() {
			return dimensionsOf(this.fuente).map((d) => ({ id: d.id, label: d.nombre }))
		},

		traits() {
			return TRAITS.map((trait) => ({
				id: trait.id,
				nombre: dimensionName(trait.id),
				options: [
					...(this.configured ? [{ id: true, label: 'Igual que su establecimiento' }] : []),
					...(this.register[trait.valores] ?? []).map((v) => ({ id: v.valor, label: `${v.valor} (${formatValue(v.establecimientos)})` })),
				],
			})).filter((trait) => trait.options.length > 0)
		},

		comparing() {
			return seriesCount(this.state.resumir, this.configured) >= 2
		},

		metrica() {
			return metricFor(this.state.resumir, this.configured)
		},

		reason() {
			return missing(this.state, this.configured)
		},

		replaceMessage() {
			const { titulo, tableros } = this.replacing
			return tableros.length === 0
				? `¿Reemplazar la pregunta «${titulo}»? Ningún tablero la muestra.`
				: `¿Reemplazar la pregunta «${titulo}»? Los tableros que la muestran preguntarán lo nuevo: ${tableros.map((t) => `«${t.titulo}»`).join(', ')}.`
		},

		replaceButtons() {
			return [
				{ label: 'Cancelar' },
				{ label: 'Reemplazar', variant: 'primary', callback: () => this.replace(this.replacing.id) },
			]
		},
	},

	watch: {
		preguntaId: 'reopen',
	},

	async mounted() {
		try {
			this.fuentes = await loadSources()
			this.state = initialState(this.fuentes)
		} catch (error) {
			warnError('could not read the fuentes', error)
			this.loadFailed = await ocsMessageFrom(error, 'No se pudieron leer las fuentes. Recargue la página.')
			return
		}
		await Promise.all([this.loadCatalog(), this.loadRegister()])
		await this.reopen()
	},

	methods: {
		id: (option) => option.id,
		textMatches,

		/** The catálogo of the periodo's last year: the year the answer is labelled from (QueryExecutor). */
		async loadCatalog() {
			const hasta = this.state.filtrar.hasta
			if (this.state.datos.fuente === null || hasta === null) {
				return
			}
			const asked = ++this.catalogAsked
			this.catalogFailed = ''
			try {
				const catalogo = (await loadSource(this.state.datos.fuente, Number(hasta.slice(0, 4)))).catalogo
				if (asked !== this.catalogAsked) {
					return
				}
				this.catalogo = catalogo
				this.keepWhatStillExists()
			} catch (error) {
				if (asked !== this.catalogAsked) {
					return
				}
				warnError('could not read the catálogo', error)
				this.catalogFailed = await ocsMessageFrom(error, this.archivo
					? 'No se pudieron leer las columnas del archivo. Inténtelo de nuevo.'
					: 'No se pudieron leer las hojas del REM. Inténtelo de nuevo.')
			}
		},

		/** The peer values, when the register is loaded. Without it, only «igual que su establecimiento». */
		async loadRegister() {
			if (!this.fuentes.some((fuente) => fuente.id === 'establecimientos' && fuente.filas > 0)) {
				return
			}
			try {
				this.register = (await loadSource('establecimientos')).catalogo
			} catch (error) {
				warnError('could not read the establishments', error)
			}
		},

		chooseFuente(fuente) {
			this.state.datos.fuente = fuente
			this.state.filtrar = freshFilters(this.fuente)
			this.state.resumir.agrupar = this.state.resumir.agrupar.filter((d) => this.dimensionOptions.some((option) => option.id === d))
			this.catalogo = null
			this.loadCatalog()
		},

		choosePeriod(end, month) {
			const year = this.state.filtrar.hasta?.slice(0, 4)
			this.state.filtrar[end] = month
			if (end === 'hasta' && month.slice(0, 4) !== year && !this.archivo) {
				this.loadCatalog()
			}
		},

		chooseHoja(hoja) {
			const secciones = hojaOf(this.catalogo, hoja)?.secciones ?? []
			this.state.filtrar.hoja = hoja
			this.state.filtrar.seccion = secciones.length === 1 ? secciones[0].seccion : null
			this.state.filtrar.codigos = []
			this.state.filtrar.columnas = []
		},

		chooseSeccion(seccion) {
			this.state.filtrar.seccion = seccion
			this.state.filtrar.codigos = []
			this.state.filtrar.columnas = []
		},

		/**
		 * A prestación the search found: its hoja and sección are chosen with it, and it joins the prestaciones.
		 *
		 * @param prestacion
		 */
		choosePrestacion(prestacion) {
			if (prestacion.hoja !== this.state.filtrar.hoja || prestacion.seccion !== this.state.filtrar.seccion) {
				this.chooseHoja(prestacion.hoja)
				this.chooseSeccion(prestacion.seccion)
			}
			if (!this.state.filtrar.codigos.includes(prestacion.id)) {
				this.state.filtrar.codigos.push(prestacion.id)
			}
		},

		/**
		 * Another year's dictionary may not have the chosen hoja, sección,
		 * prestaciones or columns: what it lacks is let go, and the rest kept.
		 * An Archivo de la unidad's catálogo is the same for every year.
		 */
		keepWhatStillExists() {
			if (this.archivo) {
				return
			}
			const filtrar = this.state.filtrar
			if (filtrar.hoja !== null && hojaOf(this.catalogo, filtrar.hoja) === null) {
				filtrar.hoja = null
				filtrar.seccion = null
			}
			const seccion = filtrar.seccion === null ? null : seccionOf(this.catalogo, filtrar.hoja, filtrar.seccion)
			if (seccion === null) {
				filtrar.seccion = null
			}
			filtrar.codigos = filtrar.codigos.filter((codigo) => seccion?.prestaciones.some((p) => p.codigo === codigo))
			filtrar.columnas = filtrar.columnas.filter((col) => seccion?.columnas.some((c) => c.col === col))
		},

		async ask() {
			if (this.reason !== '') {
				return
			}
			const spec = specFrom(this.state, { configured: this.configured, catalogo: this.catalogo })
			this.asking = true
			this.askFailed = ''
			this.saved = ''
			this.saveFailed = ''
			try {
				this.answer = await consult(spec)
				this.asked = spec
			} catch (error) {
				warnError('could not answer the consulta', error)
				this.askFailed = await ocsMessageFrom(error, 'No se pudo hacer la consulta. Revise la conexión e inténtelo de nuevo.')
			} finally {
				this.asking = false
			}
		},

		/**
		 * The steps set to `state`, with the catálogo its periodo reads.
		 *
		 * @param state
		 */
		startFrom(state) {
			this.state = state
			this.catalogo = null
			return this.loadCatalog()
		},

		/**
		 * Whether each pares value and both ends of the periodo are among their controls' options (traits, months).
		 *
		 * @param state
		 */
		offered(state) {
			const months = monthsOf(this.fuentes.find((fuente) => fuente.id === state.datos.fuente)).map((month) => month.id)
			return [state.filtrar.desde, state.filtrar.hasta].every((month) => months.includes(month))
				&& Object.entries(state.resumir.pares).every(([trait, value]) => this.traits
					.find((t) => t.id === trait)?.options.some((option) => option.id === value))
		},

		/**
		 * The pregunta the address names, in the four steps and asked. One
		 * stepsFrom() refuses, or one with a pares value or a month its control
		 * does not offer (offered), leaves the steps as they are. The catálogo
		 * lets go of what it lacks (keepWhatStillExists), so a consulta that
		 * changes once it is read has a part no control shows: the steps start
		 * afresh.
		 */
		async reopen() {
			if (this.preguntaId === null) {
				return
			}
			this.reopenFailed = ''
			try {
				const pregunta = await ocsGet(`preguntas/${this.preguntaId}`)
				const state = stepsFrom(pregunta.consulta, pregunta.tipo, this.configured)
				if (state === null || !this.offered(state)) {
					this.reopenFailed = UNSHOWABLE
					return
				}
				this.answer = null
				await this.startFrom(state)
				// specFrom() sends a sección with no name as its códigos: all of them are its empty Prestaciones choice.
				const seccion = seccionOf(this.catalogo, state.filtrar.hoja, state.filtrar.seccion)
				if (state.filtrar.seccion === '' && sameConsulta(this.state.filtrar.codigos, seccion?.prestaciones.map((p) => p.codigo))) {
					this.state.filtrar.codigos = []
				}
				this.reopened = sameConsulta(specFrom(this.state, { configured: this.configured, catalogo: this.catalogo }), pregunta.consulta) ? pregunta : null
				if (!this.reopened) {
					this.reopenFailed = UNSHOWABLE
					this.startFrom(initialState(this.fuentes))
					return
				}
				this.title = pregunta.titulo
				await this.ask()
			} catch (error) {
				warnError('could not reopen the pregunta', error)
				this.reopenFailed = await ocsMessageFrom(error, 'No se pudo abrir la pregunta. Recargue la página.')
			}
		},

		/** The answer on screen as a pregunta: the spec that was asked, drawn as it is now shown. */
		async save() {
			this.saving = true
			this.saved = ''
			this.saveFailed = ''
			try {
				const pregunta = await ocsPost('preguntas', { titulo: this.title, consulta: this.asked, tipo: this.state.visualizar.tipo })
				this.saved = pregunta.titulo
				this.title = ''
			} catch (error) {
				warnError('could not save the pregunta', error)
				this.saveFailed = await ocsMessageFrom(error, 'No se pudo guardar la pregunta. Inténtelo de nuevo.')
			} finally {
				this.saving = false
			}
		},

		/** The reopened pregunta read afresh, so the dialog names every tablero that shows it now. */
		async confirmReplace() {
			this.saved = ''
			this.saveFailed = ''
			try {
				this.replacing = await ocsGet(`preguntas/${this.reopened.id}`)
			} catch (error) {
				await this.replaceFailed(error)
			}
		},

		/**
		 * The answer on screen in place of what pregunta `id` asks, in every tablero that shows it.
		 *
		 * @param id
		 */
		async replace(id) {
			this.saving = true
			try {
				this.saved = (await ocsPut(`preguntas/${id}`, { titulo: this.title, consulta: this.asked, tipo: this.state.visualizar.tipo })).titulo
			} catch (error) {
				await this.replaceFailed(error)
			} finally {
				this.saving = false
			}
		},

		/**
		 * A pregunta deleted since it was reopened is said so; the steps keep the work for «Guardar como nueva».
		 *
		 * @param error
		 */
		async replaceFailed(error) {
			warnError('could not replace the pregunta', error)
			this.saveFailed = error?.response?.status === 404
				? 'La pregunta ya no existe.'
				: await ocsMessageFrom(error, 'No se pudo reemplazar la pregunta. Inténtelo de nuevo.')
		},
	},
}
</script>

<style scoped>
.estadistica-builder {
	display: flex;
	flex-direction: column;
	gap: 24px;
}

/* The steps beside the answer. The answer's column is never narrower than
   Visualization's narrowest panel (320px) with this box's padding and border;
   both columns fit beside the open navigation of a 1024px screen. */
.estadistica-builder__layout {
	display: grid;
	grid-template-columns: minmax(240px, 380px) minmax(360px, 1fr);
	gap: calc(var(--default-grid-baseline) * 5);
	align-items: start;
}

.estadistica-builder__steps,
.estadistica-builder__step,
.estadistica-builder__group,
.estadistica-builder__answer {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	/* A fieldset is min-content wide by default: these shrink with their column. */
	min-inline-size: 0;
}

.estadistica-builder__step,
.estadistica-builder__answer {
	margin: 0;
	padding: calc(var(--default-grid-baseline) * 4);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-container);
}

.estadistica-builder__step > legend,
.estadistica-builder__group legend {
	padding-inline: var(--default-grid-baseline);
	font-weight: bold;
}

/* NcSelect keeps a 260px minimum of its own: in a step it fills its column and shrinks with it. */
.estadistica-builder__step :deep(.v-select.select) {
	min-inline-size: 0;
	inline-size: 100%;
}

/* The answer stays in view as the steps scroll; a table wider than its column scrolls inside it. */
.estadistica-builder__answer {
	position: sticky;
	inset-block-start: calc(var(--default-grid-baseline) * 4);
	overflow-x: auto;
}

.estadistica-builder__hint {
	color: var(--color-text-maxcontrast);
}

.estadistica-builder__save {
	display: flex;
	flex-wrap: wrap;
	align-items: end;
	gap: 8px;
}

.estadistica-builder__ask {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 12px;
}

/* A narrow screen: the answer follows the steps. */
@media (max-width: 900px) {
	.estadistica-builder__layout {
		grid-template-columns: minmax(0, 1fr);
	}

	.estadistica-builder__answer {
		position: static;
	}
}
</style>
