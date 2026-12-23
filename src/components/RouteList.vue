<!--
	«Cálculo» (#86, #195): what a meta's numerador and denominador count, as
	its resolución writes them, the REM sheet each comes from, how often it is
	evaluated, what the centre may commit to and the resolución. A meta whose
	seed writes no such text says its indicador.
-->
<template>
	<div class="estadistica-route">
		<p v-if="!meta.resolucion">
			{{ meta.indicador }}.
		</p>
		<p v-if="meta.manual">
			Lo informa quien administra Estadística: no se cuenta en el REM.
		</p>
		<section v-for="part in parts" :key="part.label" class="estadistica-route__parte">
			<h3>{{ part.label }}</h3>
			<p v-if="part.text">
				{{ part.text }}
			</p>
			<p v-if="part.source" class="estadistica-route__hint">
				{{ part.source }}
			</p>
		</section>

		<dl>
			<template v-for="row in facts" :key="row.label">
				<dt>{{ row.label }}</dt>
				<dd>{{ row.value }}</dd>
			</template>
		</dl>

		<section v-if="meta.resolucion" class="estadistica-route__regla">
			<h3>Qué debe comprometer el centro</h3>
			<p>{{ meta.resolucion.regla }}</p>
		</section>

		<p class="estadistica-route__hint">
			Referencia: {{ referencia }}
		</p>
	</div>
</template>

<script>
import { formatValue } from '../charts.js'

export default {
	name: 'RouteList',

	props: {
		/** One of GET resumen's metas. */
		meta: { type: Object, required: true },
		anio: { type: Number, required: true },
		referencia: { type: String, required: true },
	},

	computed: {
		parts() {
			const ruta = this.meta.historico.at(-1)?.ruta
			return [['Numerador', 'numerador'], ['Denominador', 'denominador']]
				.map(([label, side]) => ({ label, text: this.meta.resolucion?.[side], source: this.meta.manual || !ruta ? '' : this.source(ruta[side]) }))
				.filter((part) => part.text || part.source)
		},

		facts() {
			const minima = this.meta.meta_minima
			const percent = (value) => `${formatValue(value)} %`
			return [
				this.meta.resolucion && { label: 'Evaluación', value: this.meta.resolucion.evaluacion },
				{ label: 'Meta nacional', value: percent(this.meta.meta_nacional) },
				{ label: 'Meta comprometida', value: this.meta.meta_comprometida === null ? 'Sin definir' : percent(this.meta.meta_comprometida) },
				minima && { label: `Mínimo ${this.anio}`, value: minima.porcentaje === null ? `Sin mínimo: ${minima.motivo}.` : `${percent(minima.porcentaje)}${minima.motivo ? ` (${minima.motivo})` : ''}` },
			].filter(Boolean)
		},
	},

	methods: {
		/**
		 * Where a part of the ruta is counted: its REM sheets, FONASA's inscritos, or the figure the centre types.
		 *
		 * @param part GET resumen's ruta numerador or denominador
		 */
		source(part) {
			if (!part) {
				return 'Es la cifra que escribe el centro.'
			}
			if (part.fuente === 'piv') {
				return `${part.nombre}.`
			}
			const hojas = [...new Set([...part.sumar, ...part.restar].flat().map((codigo) => codigo.hoja).filter(Boolean))]
			return hojas.length ? `Se cuenta en el REM ${hojas.join(', ')}.` : `Se cuenta en el ${part.nombre}.`
		},
	},
}
</script>

<style scoped>
.estadistica-route {
	display: grid;
	gap: calc(var(--default-grid-baseline) * 3);
}

.estadistica-route p,
.estadistica-route dl {
	margin: 0;
}

.estadistica-route__hint {
	color: var(--color-text-maxcontrast);
}

.estadistica-route__parte,
.estadistica-route__regla {
	display: grid;
	gap: calc(var(--default-grid-baseline) * 1.5);
	padding: calc(var(--default-grid-baseline) * 3) calc(var(--default-grid-baseline) * 3.5);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-container);
}

.estadistica-route h3 {
	margin: 0;
}

/* One fact a line, label then value: the server's reset makes dt and dd inline blocks of its own widths. */
.estadistica-route dl {
	display: grid;
	grid-template-columns: max-content minmax(0, 1fr);
	gap: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 3);
}

.estadistica-route dt,
.estadistica-route dd {
	display: block;
	width: auto;
	margin: 0;
	padding: 0;
	text-align: start;
	white-space: normal;
}

.estadistica-route dt {
	font-weight: bold;
}

.estadistica-route__regla p {
	white-space: pre-line;
}
</style>
