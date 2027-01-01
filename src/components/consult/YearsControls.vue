<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	What «Comparar años» sets side by side: a strip with every year of the serie
	that has a date, each on or off, and the cut of Serie P or the month of the
	others. A year with no figure at that cut cannot be chosen, and says so; the
	last one on stays on.
-->
<template>
	<div class="estadistica-anios">
		<div class="estadistica-anios__strip" role="group" aria-label="Años que se comparan">
			<NcButton
				v-for="one in strip"
				:key="one.anio"
				:aria-pressed="one.isOn ? 'true' : 'false'"
				:variant="one.isOn ? 'primary' : 'tertiary'"
				:disabled="Boolean(one.missing)"
				@click="toggle(one)">
				{{ one.anio }}{{ one.missing }}
			</NcButton>
		</div>
		<NcSelect
			class="estadistica-consult__mes"
			:inputLabel="serie === 'P' ? 'Corte' : 'Mes'"
			:options="months"
			:clearable="false"
			:searchable="false"
			:modelValue="months.find(({ id }) => id === mes)"
			@update:modelValue="$emit('change', { anios: kept, mes: $event.id })" />
	</div>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { cutName } from '../../query.js'
import { capitalized } from '../../status.js'

export default {
	name: 'YearsControls',

	components: { NcButton, NcSelect },

	props: {
		/** The dates of the serie with a figure, as YYYY-MM, oldest first; at least one. */
		dates: { type: Array, required: true },
		serie: { type: String, required: true },
		/** The years compared, each with a date in mes; at least one. */
		anios: { type: Array, required: true },
		/** The years the person chose, those with no date in mes included. */
		kept: { type: Array, required: true },
		/** The month compared, as MM. */
		mes: { type: String, required: true },
	},

	/** {anios, mes}: what the person chose, with the years a cut leaves out kept for another one. */
	emits: ['change'],

	computed: {
		strip() {
			return [...new Set(this.dates.map((date) => Number(date.slice(0, 4))))].map((anio) => {
				const date = `${anio}-${this.mes}`
				const isMissing = !this.dates.includes(date)
				return {
					anio,
					isOn: this.anios.includes(anio),
					missing: isMissing ? ` (${date > this.dates.at(-1) ? 'sin publicar' : 'sin cifras'})` : '',
				}
			})
		},

		months() {
			return [...new Set(this.dates.map((date) => date.slice(5)))].sort().map((id) => ({ id, label: capitalized(cutName(this.serie, id)) }))
		},
	},

	methods: {
		toggle({ anio, isOn }) {
			if (!isOn) {
				this.$emit('change', { anios: [...this.kept, anio].sort(), mes: this.mes })
			} else if (this.anios.length > 1) {
				this.$emit('change', { anios: this.kept.filter((one) => one !== anio), mes: this.mes })
			}
		},
	},
}
</script>

<style scoped>
.estadistica-anios {
	display: flex;
	flex-wrap: wrap;
	gap: 8px 20px;
	align-items: end;
}

.estadistica-anios__strip {
	display: flex;
	flex-wrap: wrap;
	gap: 1px;
}

/* Ten years in a strip: a button's own padding would take half as much again. */
.estadistica-anios__strip .button-vue {
	padding-inline: 9px;
}

.estadistica-anios .estadistica-consult__mes {
	width: 190px;
	min-width: 0;
	margin: 0;
}
</style>
