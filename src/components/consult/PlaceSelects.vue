<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	The hoja and the sección open, as two selects side by side: on a phone they
	take the place of the list. A hoja opens on its first sección with a figure.
-->
<template>
	<div class="estadistica-lugar" role="group" aria-label="Hoja y sección">
		<NcSelect
			v-for="one in selects"
			:key="one.label"
			:inputLabel="one.label"
			:options="one.options"
			:disabled="!one.options.length"
			:clearable="false"
			:appendToBody="false"
			:modelValue="one.value"
			@update:modelValue="$emit('open', ...$event.place)">
			<template #option="{ label, isEmpty }">
				<span :class="{ 'estadistica-lugar__vacia': isEmpty }">{{ label }}</span>
			</template>
			<!-- NcSelect's own keeps the end of a text that does not fit, and the number is at its start. -->
			<template #selected-option="{ label }">
				<span class="estadistica-lugar__elegida">{{ label }}</span>
			</template>
		</NcSelect>
	</div>
</template>

<script>
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { hojaTitle, normalText } from '../../form-text.js'

export default {
	name: 'PlaceSelects',

	components: { NcSelect },

	props: {
		/** The series of GET rem/hojas. */
		series: { type: Array, required: true },
		/** The hoja open; '' while there is none. */
		hoja: { type: String, required: true },
		/** Whether a sección, by its hoja and its name, is the one open. */
		isOpen: { type: Function, required: true },
	},

	/** Carries the serie, the hoja and the sección chosen. */
	emits: ['open'],

	computed: {
		selects() {
			const hojas = this.series.flatMap(({ serie, hojas }) => hojas.filter(({ secciones }) => secciones.length).map(({ hoja, titulo, secciones }) => ({
				id: hoja,
				label: `${hoja} · ${hojaTitle(titulo)}`,
				place: [serie, hoja, (secciones.find(({ con_cifras: isFilled }) => isFilled) ?? secciones[0]).seccion],
				secciones,
			})))
			const open = hojas.find(({ id }) => id === this.hoja) ?? null
			const secciones = (open?.secciones ?? []).map(({ seccion, letra, titulo, con_cifras: isFilled }) => ({
				id: seccion,
				label: `${letra ? `${letra} · ` : ''}${normalText(titulo)}${isFilled ? '' : ', sin informar'}`,
				isEmpty: !isFilled,
				place: [...open.place.slice(0, 2), seccion],
			}))
			return [
				{ label: 'Hoja', options: hojas, value: open },
				{ label: 'Sección', options: secciones, value: secciones.find(({ id }) => this.isOpen(this.hoja, id)) ?? null },
			]
		},
	},
}
</script>

<style scoped>
.estadistica-lugar {
	display: flex;
	gap: 8px;
	/* Its lists open over the table's headings. */
	z-index: 3;
}

.estadistica-lugar > * {
	flex: 1 1 0;
	min-width: 0;
	margin: 0;
}

/* A list is as wide as the two selects, and a title takes the lines it needs. */
.estadistica-lugar :deep(.vs__dropdown-menu) {
	width: calc(200% + 8px);
}

.estadistica-lugar > :last-child :deep(.vs__dropdown-menu) {
	inset-inline: auto 0;
}

.estadistica-lugar :deep(.vs__dropdown-option) {
	white-space: normal;
}

.estadistica-lugar__elegida {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.estadistica-lugar__vacia {
	color: var(--color-text-maxcontrast);
}

@media (min-width: 1021px) {
	.estadistica-lugar {
		display: none;
	}
}
</style>
