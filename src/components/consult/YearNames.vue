<!--
  - SPDX-FileCopyrightText: 2026 APS Conecta
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!--
	The names of the years under a line of dates, each from its place on. A name
	has the room up to the next one: where it does not fit it is left out, never
	cut. The newest is always written.
-->
<template>
	<div class="estadistica-years" :class="{ 'estadistica-years--many': years.length > 6 }" aria-hidden="true">
		<span
			v-for="(year, i) in years"
			:key="year.name"
			:style="{ '--at': year.at, '--next': years[i + 1]?.at, '--second': years[i + 2]?.at }">{{ year.name }}</span>
	</div>
</template>

<script>
export default {
	name: 'YearNames',

	props: {
		/** Each year as {name, at}, oldest first: `at` is its place, from 0 to 1. */
		years: { type: Array, required: true },
	},
}
</script>

<style scoped>
.estadistica-years {
	position: relative;
	height: 1lh;
	container-type: inline-size;
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
}

/* No name starts after --last: the newest, with few dates, leans inwards, and the one before it has that much less room. */
.estadistica-years span {
	--start: min(100% * var(--at), var(--last, 100% - 4ch));
	--to: var(--next);
	position: absolute;
	inset-inline-start: var(--start);
	box-sizing: border-box;
	width: calc(min(100% * var(--to), var(--last, 100% - 4ch)) - var(--start));
	height: 100%;
	padding-inline-end: 2px;
	overflow: hidden;
}

/* A name with no room goes whole to a second line, out of sight: a line breaks only after something. */
.estadistica-years span::before {
	display: inline-block;
	content: '';
}

.estadistica-years span:last-child {
	width: auto;
	padding: 0;
	white-space: nowrap;
}

/* More than six years do not fit side by side on a phone: every other one is written, the last always. */
@container (max-width: 416px) {
	.estadistica-years--many span {
		--to: var(--second);
	}

	.estadistica-years--many span:nth-last-child(even) {
		display: none;
	}
}
</style>
