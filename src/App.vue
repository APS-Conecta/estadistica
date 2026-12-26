<template>
	<NcContent appName="estadistica">
		<NcAppNavigation aria-label="Estadística">
			<template #list>
				<template v-for="item in VIEWS.filter((view) => !view.unlisted)" :key="item.id">
					<NcAppNavigationCaption v-if="item.caption" :name="item.caption" />
					<NcAppNavigationItem
						:name="item.nombre"
						:active="view === item.id || (view === 'informe' && item.id === 'resumen')"
						@click.prevent="show(item.id)">
						<template #icon>
							<NcIconSvgWrapper :path="item.icon" />
						</template>
						<template v-if="item.id === 'planillas' && refused" #counter>
							<NcCounterBubble :count="refused" :title="`Planillas rechazadas: ${refused}`" />
						</template>
					</NcAppNavigationItem>
				</template>
			</template>
			<!-- The admin section's page, offered to an administrator only (#84); a
			     delegate (docs/adr/0003) reaches it from Nextcloud's own settings. -->
			<template v-if="settingsUrl" #footer>
				<NcAppNavigationList>
					<NcAppNavigationItem name="Ajustes de Estadística" :href="settingsUrl">
						<template #icon>
							<NcIconSvgWrapper :path="mdiCogOutline" />
						</template>
					</NcAppNavigationItem>
				</NcAppNavigationList>
			</template>
		</NcAppNavigation>

		<NcAppContent :pageHeading="current.nombre">
			<header class="estadistica-heading">
				<h2>{{ current.nombre }}</h2>
			</header>

			<div class="estadistica-app">
				<!-- The mount-failure card (farmacia L2-22): data() that cannot read
				     its initial state renders THIS, not an endless spinner. -->
				<NcNoteCard v-if="stateFailed" type="error">
					No se pudieron cargar los datos de la aplicación. Recarga la página;
					si persiste, avisa al administrador.
				</NcNoteCard>

				<template v-else>
					<NcNoteCard v-if="!establishment.configured" type="warning">
						Esta instalación todavía no tiene su establecimiento configurado: sin su código DEIS no
						hay cifras REM propias. Aparecerán cuando el instalador configure el establecimiento.
					</NcNoteCard>

					<EstadisticaResumen v-if="view === 'resumen'" :planillas="planillas" />
					<!-- The builder mounts when Consultar first opens and then stays mounted,
					     so a consulta half-built survives a look at the tableros; the lists
					     are read afresh each time they open. -->
					<QueryBuilder
						v-if="builderOpened"
						v-show="view === 'consultar'"
						:establishment="establishment"
						:preguntaId="preguntaId" />
					<SavedQuestions v-if="view === 'preguntas'" @reopen="(id) => show('preguntas', `${id}/editar`)" />
					<EstadisticaDashboard
						v-if="view === 'tableros'"
						:tableroId="tableroId"
						@open="(id) => show('tableros', id)"
						@gone="follow('tableros', null)" />
					<SanitaryGoals v-if="view === 'metas'" />
					<MonthReport v-if="view === 'informe'" :establishment="establishment" :planillas="planillas" />
					<RemForms v-if="view === 'planillas'" @refused="refused = $event" />
					<template v-if="view === 'configuracion'">
						<GoalSettings />
						<PlanillaSettings @saved="readPlanillas" />
						<FormVersions />
					</template>
				</template>
			</div>
		</NcAppContent>
	</NcContent>
</template>

<script>
import { getCurrentUser } from '@nextcloud/auth'
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import { defineAsyncComponent, h } from 'vue'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationCaption from '@nextcloud/vue/components/NcAppNavigationCaption'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcAppNavigationList from '@nextcloud/vue/components/NcAppNavigationList'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcCounterBubble from '@nextcloud/vue/components/NcCounterBubble'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { ocsGet, safeError, warnError } from './api.js'
import { mdiBookmarkOutline, mdiBullseyeArrow, mdiChartBox, mdiCogOutline, mdiFileTableOutline, mdiMagnify, mdiViewGridOutline } from './icons.js'

// A tab whose chunk cannot be fetched shows this in its place, not an empty page.
// inheritAttrs: false — the loader's error and the tab's props stay off the card.
const TabLoadFailed = {
	name: 'TabLoadFailed',
	inheritAttrs: false,
	render: () => h(NcNoteCard, { type: 'error' }, () => 'No se pudo cargar esta vista. Recarga la página; si persiste, avisa al administrador.'),
}

// Each tab is its own chunk (js/estadistica-<view>.js), fetched the first time
// the tab opens, so the main bundle carries only the shell (#43, #23).
const lazyTab = (loader) => defineAsyncComponent({ loader, errorComponent: TabLoadFailed })

const EstadisticaResumen = lazyTab(() => import(/* webpackChunkName: "resumen" */ './components/Resumen.vue'))
const EstadisticaDashboard = lazyTab(() => import(/* webpackChunkName: "tableros" */ './components/Dashboard.vue'))
const SanitaryGoals = lazyTab(() => import(/* webpackChunkName: "metas" */ './components/Goals.vue'))
const MonthReport = lazyTab(() => import(/* webpackChunkName: "informe" */ './components/Report.vue'))
const RemForms = lazyTab(() => import(/* webpackChunkName: "planillas" */ './components/Forms.vue'))
const GoalSettings = lazyTab(() => import(/* webpackChunkName: "configuracion" */ './components/GoalSettings.vue'))
const PlanillaSettings = lazyTab(() => import(/* webpackChunkName: "configuracion" */ './components/PlanillaSettings.vue'))
const FormVersions = lazyTab(() => import(/* webpackChunkName: "configuracion" */ './components/FormVersions.vue'))
const QueryBuilder = lazyTab(() => import(/* webpackChunkName: "consultar" */ './components/QueryBuilder.vue'))
const SavedQuestions = lazyTab(() => import(/* webpackChunkName: "preguntas" */ './components/Questions.vue'))

/** The page's views, in the navigation's order, a caption opening its group; the first opens with the page (docs/adr/0009). */
const VIEWS = [
	{ id: 'resumen', nombre: 'Resumen', icon: mdiChartBox },
	{ id: 'metas', nombre: 'Metas Sanitarias', icon: mdiBullseyeArrow },
	{ id: 'planillas', nombre: 'Planillas REM', icon: mdiFileTableOutline },
	{ id: 'consultar', nombre: 'Consultar', icon: mdiMagnify, caption: 'Análisis' },
	{ id: 'preguntas', nombre: 'Preguntas', icon: mdiBookmarkOutline },
	{ id: 'tableros', nombre: 'Tableros', icon: mdiViewGridOutline },
	// «Informe del mes» is reached from the Resumen and Metas Sanitarias, not from the navigation.
	{ id: 'informe', nombre: 'Informe del mes', unlisted: true },
]

/** The view of whoever administers Estadística, last in the navigation. */
const SETTINGS = { id: 'configuracion', nombre: 'Configuración', icon: mdiCogOutline }

/**
 * A view's address: #/<view>, a tablero as #/tableros/<id>, and a
 * pregunta reopened in Consultar as #/preguntas/<id>/editar.
 *
 * @param view
 * @param item
 */
const addressOf = (view, item) => `#/${view}${item ? `/${item}` : ''}`

/** What an address may name after its view: a tablero's id, or a pregunta's to reopen. */
const ITEMS = { tableros: /^\d+$/, preguntas: /^\d+\/editar$/ }

/**
 * The view, tablero and reopened pregunta an address names; null for an address the app doesn't know.
 *
 * @param hash
 * @param views those the navigation offers
 */
function routeOf(hash, views) {
	const [, view, item] = /^#\/(\w+)(?:\/(\d+(?:\/editar)?))?$/.exec(hash) ?? []
	if (!views.some((entry) => entry.id === view) || (item && !ITEMS[view]?.test(item))) {
		return null
	}
	const number = item ? parseInt(item, 10) : null
	return {
		view: view === 'preguntas' && item ? 'consultar' : view,
		tableroId: view === 'tableros' ? number : null,
		preguntaId: view === 'preguntas' ? number : null,
	}
}

export default {
	name: 'App',

	components: {
		EstadisticaDashboard,
		EstadisticaResumen,
		FormVersions,
		MonthReport,
		RemForms,
		GoalSettings,
		PlanillaSettings,
		NcAppContent,
		NcAppNavigation,
		NcAppNavigationCaption,
		NcAppNavigationItem,
		NcAppNavigationList,
		NcContent,
		NcCounterBubble,
		NcIconSvgWrapper,
		NcNoteCard,
		QueryBuilder,
		SanitaryGoals,
		SavedQuestions,
	},

	data() {
		const shared = {
			VIEWS: loadState('estadistica', 'administers', false) ? [...VIEWS, SETTINGS] : VIEWS,
			mdiCogOutline,
			view: VIEWS[0].id,
			/** The tablero the address names; null for the list alone. */
			tableroId: null,
			/** The pregunta the address reopens in Consultar; null for the builder as it stands. */
			preguntaId: null,
			builderOpened: false,
			/** The current year's planillas, which the Resumen counts; null until read. */
			planillas: null,
			/** How many times they were asked for: an answer of an earlier asking is dropped. */
			askedPlanillas: 0,
			/** The refused planillas, which the menu counts. */
			refused: 0,
			settingsUrl: getCurrentUser()?.isAdmin ? generateUrl('/settings/admin/estadistica') : null,
		}
		try {
			return {
				...shared,
				stateFailed: false,
				establishment: loadState('estadistica', 'establishment'),
			}
		} catch (error) {
			safeError('could not read the initial state', error)
			return { ...shared, stateFailed: true, establishment: { configured: false } }
		}
	},

	computed: {
		current() {
			return this.VIEWS.find((item) => item.id === this.view)
		},
	},

	watch: {
		view(id) {
			this.builderOpened ||= id === 'consultar'
		},
	},

	created() {
		this.route()
		window.addEventListener('hashchange', this.route)
		this.readPlanillas()
	},

	methods: {
		/** The counts of the menu and the Resumen; without an answer they show none, and «Planillas REM» says why. */
		async readPlanillas() {
			const asking = ++this.askedPlanillas
			try {
				const planillas = await ocsGet('planillas')
				if (asking !== this.askedPlanillas) {
					return
				}
				this.planillas = planillas
				this.refused = planillas.rechazadas
			} catch (error) {
				warnError('could not read the planillas', error)
			}
		},

		/** Opens the view the address names; an address the app doesn't know opens the Resumen as #/resumen. */
		route() {
			const route = routeOf(window.location.hash, this.VIEWS)
			if (!route) {
				window.history.replaceState(null, '', addressOf('resumen'))
			}
			Object.assign(this, route ?? { view: 'resumen', tableroId: null, preguntaId: null })
		},

		/**
		 * Opens a view as a new history entry, so Back returns to the one before.
		 *
		 * @param id
		 * @param item
		 */
		show(id, item = null) {
			const address = addressOf(id, item)
			if (window.location.hash !== address) {
				window.history.pushState(null, '', address)
			}
			this.route()
		},

		/**
		 * The address follows what the open view shows (the tablero gone), in the same history entry.
		 *
		 * @param view
		 * @param item
		 */
		follow(view, item) {
			if (this.view === view) {
				window.history.replaceState(null, '', addressOf(view, item))
				this.route()
			}
		},
	},
}
</script>

<style scoped>
/* NcAppNavigation's toggle sits in the content's top corner, open or folded:
   the view's title starts beside it, never under it. */
.estadistica-heading {
	display: flex;
	align-items: center;
	min-height: var(--default-clickable-area);
	margin-top: var(--app-navigation-padding);
	padding-inline: calc(var(--default-clickable-area) + var(--default-grid-baseline) * 3) 24px;
}

.estadistica-heading h2 {
	margin: 0;
}

.estadistica-app {
	display: flex;
	flex-direction: column;
	gap: 16px;
	padding: 16px 24px 24px;
}
</style>

<style>
/* The app's four letter sizes (APS-Conecta/estadistica#187), set once for every view: text, page title, section
   title and secondary text. A component's own rule that sets a size takes one of these four. */
.app-estadistica {
	/* 15 px is the theme's default text size; the titles follow it. */
	--estadistica-title: calc(var(--default-font-size, 15px) + 7px);
	--estadistica-section: calc(var(--default-font-size, 15px) + 2px);
	font-size: var(--default-font-size, 15px);
}

.app-estadistica .estadistica-heading h2 {
	font-size: var(--estadistica-title);
}

/* The panel's name and an empty view's are section titles too; NcEmptyContent's own rule weighs two classes
   and NcAppSidebar's six. */
.app-estadistica :where(h2, h3, h4),
.app-estadistica .app-sidebar .app-sidebar-header .app-sidebar-header__desc .app-sidebar-header__name-container .app-sidebar-header__mainname-container .app-sidebar-header__mainname,
.app-estadistica .app-content .empty-content__name,
.app-estadistica .estadistica-builder__step > legend {
	font-size: var(--estadistica-section);
}

.app-estadistica :where(
	[class*='__hint'],
	[class*='__about'],
	caption,
	small,
	.estadistica-detail__cuenta,
	.estadistica-month-table__count,
	.estadistica-answer__who
) {
	font-size: var(--font-size-small, 13px);
}

/* A view that only waits fills the content area, so its spinner sits in the middle, as in Nextcloud's Files. The
   height left out is the view title's. */
.app-estadistica .estadistica-app {
	box-sizing: border-box;
	min-height: calc(100% - var(--default-clickable-area) - var(--app-navigation-padding));
}

.app-estadistica .estadistica-app > :has(> .loading-icon:only-child) {
	display: grid;
	flex-grow: 1;
	max-width: none;
}

/* A title field, as every view that saves one writes it: a native input,
   which Nextcloud's own stylesheet already dresses (owner, Slice 7:
   NcTextField weighed 35 KB for three fields). */
.estadistica-field {
	display: flex;
	flex-direction: column;
	gap: 2px;
}

.estadistica-field input {
	width: min(100%, 360px);
	margin: 0;
}

/* Every view's data table (#83): the header row stays in view while the
   content scrolls, the caption says what the table holds, and the figures
   line up. Header cells carry scope="col" or scope="row" in the markup. */
.estadistica-table {
	width: 100%;
	border-collapse: collapse;
}

.estadistica-table caption {
	caption-side: bottom;
	padding: calc(var(--default-grid-baseline) * 2) 0;
	color: var(--color-text-maxcontrast);
	text-align: start;
}

.estadistica-table th,
.estadistica-table td {
	padding: calc(var(--default-grid-baseline) * 1.5) calc(var(--default-grid-baseline) * 2.5);
	border-bottom: 1px solid var(--color-border);
	text-align: end;
	font-variant-numeric: tabular-nums;
}

.estadistica-table th:first-child,
.estadistica-table td:first-child {
	text-align: start;
}

.estadistica-table thead th {
	position: sticky;
	top: 0;
	z-index: 1;
	background-color: var(--color-main-background);
	color: var(--color-text-maxcontrast);
}

/* The browser's print, where «Informe del mes» is also saved as PDF: one Carta page's margins, without the
   suite's bar, the app's menu or a panel, and the content as long as it is instead of scrolling inside itself. */
@page {
	size: letter;
	margin: 12mm;
}

@media print {
	#header,
	.app-estadistica .app-navigation,
	.app-estadistica .app-navigation-toggle,
	.app-estadistica .app-sidebar,
	.app-estadistica .estadistica-heading {
		display: none !important;
	}

	/* .app-estadistica is Nextcloud's #content and NcContent inside it, both flex boxes. */
	html:has(.app-estadistica),
	body:has(.app-estadistica),
	.app-estadistica,
	.app-estadistica .app-content {
		display: block !important;
		position: static !important;
		width: auto !important;
		height: auto !important;
		margin: 0 !important;
		background: none !important;
		overflow: visible !important;
	}

	.app-estadistica .estadistica-app {
		padding: 0;
	}
}
</style>
