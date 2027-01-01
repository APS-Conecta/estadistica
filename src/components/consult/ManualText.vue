<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!-- What DEIS's manual says of a sección, with the document and its printed page. Focusable: a person without a mouse scrolls it with the arrows. -->
<template>
	<div
		class="estadistica-manual"
		role="region"
		aria-label="Qué dice el manual"
		tabindex="0">
		<p v-if="failed">
			{{ failed }}
		</p>
		<Spinner v-else-if="!manual" label="Cargando el manual…" />
		<template v-else>
			<p v-if="manual.anio !== anio">
				La app no tiene el manual de {{ anio }}: este texto es del manual de {{ manual.anio }}.
			</p>
			<p v-for="(paragraph, i) in manual.texto" :key="i">
				{{ paragraph }}
			</p>
			<p v-if="manual.sigue">
				El manual sigue con una tabla en la página {{ manual.sigue }}.
			</p>
			<p class="estadistica-manual__fuente">
				{{ manual.titulo }}, página {{ manual.pagina }}.
			</p>
		</template>
	</div>
</template>

<script>
import { Spinner } from '../../aps/spinner.js'

export default {
	name: 'ManualText',

	components: { Spinner },

	props: {
		/** GET rem/manual; null while it is on its way. */
		manual: { type: Object, default: null },
		/** The year of the form on screen. */
		anio: { type: Number, required: true },
		/** Why it could not be read. */
		failed: { type: String, default: '' },
	},
}
</script>

<style scoped>
.estadistica-manual {
	flex: none;
	max-width: 84ch;
	max-height: 168px;
	/* Room for the focus ring. */
	padding: 4px;
	overflow: auto;
}

.estadistica-manual p + p {
	margin-top: 8px;
}

.estadistica-manual__fuente {
	color: var(--color-text-maxcontrast);
}

@media print {
	.estadistica-manual {
		max-width: none;
		max-height: none;
		padding: 0 0 8px;
		overflow: visible;
	}
}
</style>
