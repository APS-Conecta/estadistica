<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	The slider over a sección's table: a tick per date with a figure of our
	centre and the years below. It moves by dragging, by its arrows and by the
	keyboard, and says the date in words. `move` is every date it passes through
	and `settle` the end of a movement: the release of a drag or of a key, or a
	press on an arrow.
-->
<template>
	<div class="estadistica-fecha">
		<NcButton
			aria-label="Fecha anterior"
			variant="tertiary"
			:disabled="!previous"
			@click="step(previous)">
			<template #icon>
				<NcIconSvgWrapper :path="mdiChevronLeft" />
			</template>
		</NcButton>
		<div class="estadistica-fecha__track">
			<input
				type="range"
				min="0"
				:max="dates.length - 1"
				step="1"
				aria-label="Fecha"
				:aria-valuetext="words"
				:style="{ '--at': placeOf(at) }"
				:value="at"
				@input="$emit('move', dates[$event.target.value])"
				@change="held || $emit('settle')"
				@keydown="held = true"
				@keyup="release"
				@blur="release">
			<div class="estadistica-fecha__ticks" aria-hidden="true">
				<span v-for="(date, i) in dates" :key="date" :style="{ '--at': placeOf(i) }" />
			</div>
			<div class="estadistica-fecha__years" :class="{ 'estadistica-fecha__years--many': years.length > 6 }" aria-hidden="true">
				<span v-for="year in years" :key="year.name" :style="{ '--at': placeOf(year.middle) }">{{ year.name }}</span>
			</div>
		</div>
		<NcButton
			aria-label="Fecha siguiente"
			variant="tertiary"
			:disabled="!next"
			@click="step(next)">
			<template #icon>
				<NcIconSvgWrapper :path="mdiChevronRight" />
			</template>
		</NcButton>
		<strong aria-live="polite">{{ capitalized(words) }}</strong>
	</div>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import { mdiChevronLeft, mdiChevronRight } from '../../icons.js'
import { dateName } from '../../query.js'
import { capitalized } from '../../status.js'

export default {
	name: 'DateSlider',

	components: { NcButton, NcIconSvgWrapper },

	props: {
		/** The dates it stops at, as YYYY-MM, oldest first; at least one. */
		dates: { type: Array, required: true },
		/** The date shown; one that is none of dates sits on the last before it and has no words. */
		date: { type: String, required: true },
		/** The serie the dates are of: the cuts of Serie P are said with their day. */
		serie: { type: String, required: true },
	},

	emits: ['move', 'settle'],

	data() {
		return {
			mdiChevronLeft,
			mdiChevronRight,
			/** Whether a key is down: held, it is one movement. */
			held: false,
		}
	},

	computed: {
		at() {
			return Math.max(0, this.dates.findLastIndex((date) => date <= this.date))
		},

		/** The dates the two arrows go to; undefined where there is none. */
		previous() {
			return this.dates.findLast((date) => date < this.date)
		},

		next() {
			return this.dates.find((date) => date > this.date)
		},

		words() {
			return this.dates.includes(this.date) ? dateName(this.serie, this.date) : 'elige una fecha'
		},

		/** Each year with a date, and the middle of its dates, where its name goes. */
		years() {
			const names = this.dates.map((date) => date.slice(0, 4))
			return [...new Set(names)].map((name) => ({ name, middle: (names.indexOf(name) + names.lastIndexOf(name)) / 2 }))
		},
	},

	methods: {
		capitalized,

		/**
		 * Where the thumb's centre is at the i-th date, from 0 to 1.
		 *
		 * @param i
		 */
		placeOf(i) {
			return i / Math.max(1, this.dates.length - 1)
		},

		step(date) {
			this.$emit('move', date)
			this.$emit('settle')
		},

		release() {
			this.held = false
			this.$emit('settle')
		},
	},
}
</script>

<style scoped>
.estadistica-fecha {
	display: flex;
	flex-wrap: wrap;
	gap: 4px;
	align-items: center;
}

.estadistica-fecha__track {
	--thumb: 24px;
	container-type: inline-size;
	flex: 1 1 200px;
	min-width: 0;
}

/* Room for the longest date, «31 de diciembre de 2025». Were it as wide as its text, the slider would move under the pointer. */
.estadistica-fecha strong {
	box-sizing: border-box;
	flex: 0 0 15em;
	min-width: 0;
	padding-inline-start: 8px;
	white-space: nowrap;
}

.estadistica-fecha input {
	--rail: linear-gradient(var(--color-primary-element), var(--color-primary-element));
	--rest: linear-gradient(var(--color-border-maxcontrast), var(--color-border-maxcontrast));
	display: block;
	width: 100%;
	height: var(--thumb);
	min-height: 0;
	margin: 0;
	padding: 0;
	border: 0;
	border-radius: var(--border-radius-small, 4px);
	background:
		var(--rail) 0 50% / calc(var(--thumb) / 2 + (100% - var(--thumb)) * var(--at)) 6px no-repeat,
		var(--rest) 0 50% / 100% 2px no-repeat;
	appearance: none;
	cursor: grab;
}

.estadistica-fecha input:active {
	cursor: grabbing;
}

.estadistica-fecha input:focus-visible {
	outline: 2px solid var(--color-main-text);
	outline-offset: 2px;
}

/* One rule per engine: a selector the other does not know drops the whole rule. */
.estadistica-fecha input::-webkit-slider-thumb {
	box-sizing: border-box;
	width: var(--thumb);
	height: var(--thumb);
	border: 4px solid var(--color-main-background);
	border-radius: 50%;
	background: var(--color-primary-element);
	box-shadow: 0 0 0 1px var(--color-primary-element);
	appearance: none;
}

.estadistica-fecha input::-moz-range-thumb {
	box-sizing: border-box;
	width: var(--thumb);
	height: var(--thumb);
	border: 4px solid var(--color-main-background);
	border-radius: 50%;
	background: var(--color-primary-element);
	box-shadow: 0 0 0 1px var(--color-primary-element);
}

.estadistica-fecha__ticks,
.estadistica-fecha__years {
	position: relative;
	height: 5px;
}

.estadistica-fecha__years {
	height: 1.3em;
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
	line-height: 1.3;
}

.estadistica-fecha__ticks span,
.estadistica-fecha__years span {
	position: absolute;
	inset-inline-start: calc(var(--thumb) / 2 + (100% - var(--thumb)) * var(--at));
	transform: translateX(-50%);
}

.estadistica-fecha__ticks span {
	width: 1px;
	height: 100%;
	background-color: var(--color-border-maxcontrast);
}

/* More than six years do not fit side by side on a phone: every other one is written, the last always. */
@container (max-width: 440px) {
	.estadistica-fecha__years--many span:nth-last-child(even) {
		display: none;
	}
}

@media (max-width: 1020px) {
	.estadistica-fecha strong {
		flex-basis: 100%;
	}

	/* As high as a finger needs, over the marks. */
	.estadistica-fecha input {
		height: var(--default-clickable-area);
		margin-bottom: calc((var(--thumb) - var(--default-clickable-area)) / 2);
	}
}
</style>
