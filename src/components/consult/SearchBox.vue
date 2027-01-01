<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!-- Where a question is asked, over the whole of «Consultar el REM». It keeps its text while the page is open. -->
<template>
	<form class="estadistica-buscar" role="search" @submit.prevent="text.trim() && $emit('ask', text.trim())">
		<!-- NcTextField's own label would sit where the placeholder is. -->
		<label class="hidden-visually" for="estadistica-pregunta">Pregunta al REM</label>
		<NcTextField
			id="estadistica-pregunta"
			:modelValue="text"
			type="search"
			labelOutside
			placeholder="Pregunta con tus palabras, o escribe una hoja o un código"
			autocomplete="off"
			:maxlength="MAX_LENGTH"
			@update:modelValue="$emit('update:text', $event)" />
		<NcButton type="submit" variant="primary" :aria-busy="isAsking ? 'true' : 'false'">
			<template #icon>
				<NcIconSvgWrapper :path="mdiMagnify" />
			</template>
			Buscar
		</NcButton>
	</form>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { mdiMagnify } from '../../icons.js'

/** What POST rem/buscar takes at most. */
const MAX_LENGTH = 200

export default {
	name: 'SearchBox',

	components: { NcButton, NcIconSvgWrapper, NcTextField },

	props: {
		text: { type: String, required: true },
		/** Whether an answer is on its way. */
		isAsking: { type: Boolean, required: true },
	},

	emits: ['ask', 'update:text'],

	data() {
		return { MAX_LENGTH, mdiMagnify }
	},
}
</script>

<style scoped>
.estadistica-buscar {
	display: flex;
	flex: none;
	gap: 8px;
	align-items: end;
	padding-bottom: 12px;
	border-bottom: 1px solid var(--color-border);
}

.estadistica-buscar > .input-field {
	flex: 1;
	min-width: 0;
}

@media (max-width: 1020px) {
	.estadistica-buscar {
		padding-top: 16px;
	}

	/* The field is the target, and NcTextField keeps its own smaller than its box. */
	.estadistica-buscar :deep(.input-field__main-wrapper) {
		height: calc(var(--default-clickable-area) + 2 * var(--border-width-input-focused, 2px));
		margin-block: calc(-1 * var(--border-width-input-focused, 2px));
	}
}
</style>
