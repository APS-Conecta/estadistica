<template>
	<NcContent appName="estadistica">
		<NcAppNavigation ref="menu" aria-label="Estadística">
			<template #list>
				<NcAppNavigationItem
					v-for="item in VIEWS.filter((view) => !view.unlisted)"
					:key="item.id"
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

			<div class="estadistica-app" :class="{ 'estadistica-app--window': view === 'rem' }">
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
					<SanitaryGoals v-if="view === 'metas'" />
					<MonthReport v-if="view === 'informe'" :establishment="establishment" :planillas="planillas" />
					<!-- Without an establishment there are no figures to look for: the card above says what is missing. -->
					<RemConsult
						v-if="view === 'rem' && establishment.configured"
						:centreName="establishmentName(establishment)"
						:place="place"
						@open="show(['rem', ...$event].join('/'))"
						@move="replace(['rem', ...$event].join('/'))" />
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
import { emit, subscribe } from '@nextcloud/event-bus'
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import { useIsMobile } from '@nextcloud/vue/composables/useIsMobile'
import { defineAsyncComponent, h } from 'vue'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcAppNavigationList from '@nextcloud/vue/components/NcAppNavigationList'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcCounterBubble from '@nextcloud/vue/components/NcCounterBubble'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { ocsGet, safeError, warnError } from './api.js'
import { mdiBullseyeArrow, mdiChartBox, mdiCogOutline, mdiFileTableOutline, mdiTableSearch } from './icons.js'
import { establishmentName } from './status.js'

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
const SanitaryGoals = lazyTab(() => import(/* webpackChunkName: "metas" */ './components/Goals.vue'))
const MonthReport = lazyTab(() => import(/* webpackChunkName: "informe" */ './components/Report.vue'))
const RemConsult = lazyTab(() => import(/* webpackChunkName: "rem" */ './components/consult/Consult.vue'))
const RemForms = lazyTab(() => import(/* webpackChunkName: "planillas" */ './components/Forms.vue'))
const GoalSettings = lazyTab(() => import(/* webpackChunkName: "configuracion" */ './components/GoalSettings.vue'))
const PlanillaSettings = lazyTab(() => import(/* webpackChunkName: "configuracion" */ './components/PlanillaSettings.vue'))
const FormVersions = lazyTab(() => import(/* webpackChunkName: "configuracion" */ './components/FormVersions.vue'))

/** The page's views, in the navigation's order; the first opens with the page (docs/adr/0009). */
const VIEWS = [
	{ id: 'resumen', nombre: 'Resumen', icon: mdiChartBox },
	{ id: 'metas', nombre: 'Metas Sanitarias', icon: mdiBullseyeArrow },
	{ id: 'rem', nombre: 'Consultar el REM', icon: mdiTableSearch },
	{ id: 'planillas', nombre: 'Planillas REM', icon: mdiFileTableOutline },
	// «Informe del mes» is reached from the Resumen and Metas Sanitarias, not from the navigation.
	{ id: 'informe', nombre: 'Informe del mes', unlisted: true },
]

/** The view of whoever administers Estadística, last in the navigation. */
const SETTINGS = { id: 'configuracion', nombre: 'Configuración', icon: mdiCogOutline }

/** Up to this width the menu starts folded in «Consultar el REM», in px. */
const FOLDED_UP_TO = 1400

/**
 * A view's address.
 *
 * @param view
 */
const addressOf = (view) => `#/${view}`

export default {
	name: 'App',

	components: {
		EstadisticaResumen,
		FormVersions,
		MonthReport,
		RemConsult,
		RemForms,
		GoalSettings,
		PlanillaSettings,
		NcAppContent,
		NcAppNavigation,
		NcAppNavigationItem,
		NcAppNavigationList,
		NcContent,
		NcCounterBubble,
		NcIconSvgWrapper,
		NcNoteCard,
		SanitaryGoals,
	},

	setup() {
		return { isMobile: useIsMobile() }
	},

	data() {
		const shared = {
			VIEWS: loadState('estadistica', 'administers', false) ? [...VIEWS, SETTINGS] : VIEWS,
			mdiCogOutline,
			view: VIEWS[0].id,
			/** What the address names inside «Consultar el REM»: [serie, hoja, sección, date, year of the form that names the sección], or its first parts; a row comes before the date, and years compared have their own parts in its place, and «buscar» alone is the rows a question found (Consult.vue). */
			place: [],
			/** The current year's planillas, which the Resumen counts; null until read. */
			planillas: null,
			/** How many times they were asked for: an answer of an earlier asking is dropped. */
			askedPlanillas: 0,
			/** The refused planillas, which the menu counts. */
			refused: 0,
			/** Whether «Consultar el REM» folded the menu, and nobody has opened it since. */
			isFolded: false,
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

		/** Whether the open view folds the menu; on a phone NcAppNavigation does, in every view. */
		foldsMenu() {
			return this.view === 'rem' && !this.isMobile
		},
	},

	watch: {
		// After NcAppNavigation's own change, which opens the menu of a window that stops being a phone's.
		foldsMenu: { handler: 'foldMenu', flush: 'post' },
	},

	created() {
		this.route()
		window.addEventListener('hashchange', this.route)
		this.readPlanillas()
	},

	mounted() {
		subscribe('navigation-toggled', ({ open }) => {
			this.isFolded &&= !open
		})
		this.foldMenu()
	},

	methods: {
		establishmentName,

		/** Folds the menu where the view needs its width, and opens it again after, when it was this that folded it. */
		foldMenu() {
			if (!this.foldsMenu) {
				if (this.isFolded && !this.isMobile) {
					emit('toggle-navigation', { open: true })
				}
				this.isFolded = false
			} else if (window.innerWidth <= FOLDED_UP_TO && !this.$refs.menu.$el.classList.contains('app-navigation--closed')) {
				this.isFolded = true
				emit('toggle-navigation', { open: false })
			}
		},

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
			const { hash } = window.location
			const named = this.VIEWS.find((item) => addressOf(item.id) === hash || (item.id === 'rem' && hash.startsWith(addressOf('rem/'))))
			if (!named) {
				window.history.replaceState(null, '', addressOf(VIEWS[0].id))
			}
			this.view = (named ?? VIEWS[0]).id
			this.place = this.view === 'rem' ? hash.split('/').slice(2) : []
		},

		/**
		 * Opens a view, or a sección inside «Consultar el REM», as a new history entry, so Back returns to the one before.
		 *
		 * @param id
		 */
		show(id) {
			if (window.location.hash !== addressOf(id)) {
				window.history.pushState(null, '', addressOf(id))
			}
			this.route()
		},

		/**
		 * Opens a view in the place of the history entry shown, so Back does not stop at it.
		 *
		 * @param id
		 */
		replace(id) {
			window.history.replaceState(null, '', addressOf(id))
			this.route()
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

/* The panel's name is a section title too; NcAppSidebar's own rule weighs six classes. */
.app-estadistica :where(h2, h3, h4),
.app-estadistica .app-sidebar .app-sidebar-header .app-sidebar-header__desc .app-sidebar-header__name-container .app-sidebar-header__mainname-container .app-sidebar-header__mainname {
	font-size: var(--estadistica-section);
}

.app-estadistica :where(
	[class*='__hint'],
	caption,
	small,
	.estadistica-detail__cuenta,
	.estadistica-month-table__count
) {
	font-size: var(--font-size-small, 13px);
}

/* A view that only waits fills the content area, so its spinner sits in the middle, as in Nextcloud's Files. The
   height left out is the view title's. */
.app-estadistica .estadistica-app {
	box-sizing: border-box;
	min-height: calc(100% - var(--default-clickable-area) - var(--app-navigation-padding));
}

/* «Consultar el REM» is never longer than the window: its parts scroll inside it. */
.app-estadistica .estadistica-app--window {
	height: calc(100% - var(--default-clickable-area) - var(--app-navigation-padding));
}

/* On a phone it is one scroll, down and sideways, where a wide table keeps its headings and its names in sight: what
   is not a table stays in its place, and what holds one is as wide as it. */
@media screen and (max-width: 1020px) {
	.app-estadistica .estadistica-app--window {
		/* The width in sight beside the margins, which are not this box's: a padding would part the headings and the names from its edges. */
		--in-sight: calc(100cqi - 48px);
		container-type: inline-size;
		padding: 0 0 24px;
		overflow: auto;
	}

	.app-estadistica .estadistica-app--window .estadistica-pinned {
		position: sticky;
		inset-inline-start: 24px;
		box-sizing: border-box;
		width: var(--in-sight);
	}

	.app-estadistica .estadistica-app--window .estadistica-holds-table {
		width: max-content;
		min-width: 100%;
	}

	/* As high as a finger needs. */
	.app-estadistica:has(.estadistica-app--window) {
		--default-clickable-area: 44px;
	}
}

/* What leaves a narrow window for the figures. */
@media screen and (max-width: 1180px) {
	.app-estadistica .estadistica-wide-only {
		display: none;
	}
}

.app-estadistica .estadistica-app > :has(> .loading-icon:only-child) {
	display: grid;
	flex-grow: 1;
	max-width: none;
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

/* A table of many columns, on the same paper on its side. */
@page estadistica-wide {
	size: letter landscape;
	margin: 8mm;
}

/* What a view says on paper alone: what its controls, which stay off it, had chosen. */
@media screen {
	.app-estadistica .estadistica-on-paper {
		display: none;
	}
}

@media print {
	#header,
	.app-estadistica .estadistica-off-paper,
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

	.app-estadistica .estadistica-app--window {
		display: block;
		height: auto;
		min-height: 0;
	}

	/* Of the whole body: what comes after a part with a page of its own starts another one. */
	body:has(.estadistica-seccion--wide, .estadistica-fila--wide) {
		page: estadistica-wide;
	}

	/* Black on white, whatever the theme on screen: paper has no dark theme. */
	:is(.estadistica-report, .estadistica-consult),
	:is(.estadistica-report, .estadistica-consult) * {
		color: CanvasText !important;
		color-scheme: light;
		/* From the colours of the screen, a print would start half way. */
		transition: none !important;
	}
}
</style>
