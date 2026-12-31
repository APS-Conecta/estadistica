// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

import { describe, expect, it } from 'vitest'
import { hojaTitle, normalText } from './form-text.js'

// DEIS's own texts of 2017–2027, and what a person reads.
describe('normalText', () => {
	it.each([
		['T O T A L', 'Total'],
		['RANGO ETARIO Y SEXO', 'Rango etario y sexo'],
		['RANGO ETARIO (en meses - años)  Y SEXO ', 'Rango etario (en meses - años) y sexo'],
		['POBLACIÓN EN CONTROL EN APS AL CORTE', 'Población en control en APS al corte'],
		['EXAMEN MHA-TP POR GRUPO DE USUARIOS (Uso exclusivo de establecimientos que Compran Servicio)', 'Examen MHA-TP por grupo de usuarios (Uso exclusivo de establecimientos que Compran Servicio)'],
		['CONSULTAS ANTICONCEPCIÓN DE EMERGENCIA (Incluidas en Sección A y B, respectivamente.)', 'Consultas anticoncepción de emergencia (Incluidas en Sección A y B, respectivamente.)'],
		['MÉDICO/A', 'Médico/a'],
		['HEPATITIS A', 'Hepatitis A'],
		['VIH', 'VIH'],
		['POBLACIÓN DONANTE (CS-UMT-BS)', 'Población donante (CS-UMT-BS)'],
		['TAMIZAJE TRASTORNO ESPECTRO AUTISTA (MCHAT-RF)', 'Tamizaje trastorno espectro autista (MCHAT-RF)'],
		['PROGRAMA FENILQUETONURIA (PKU) E HIPOTIROIDISMO CONGENITO (HC)', 'Programa fenilquetonuria (PKU) e hipotiroidismo congenito (HC)'],
		['Nº DE ASSIST/CRAFF (EMP/EMPAM)', 'Nº de ASSIST/CRAFF (EMP/EMPAM)'],
		['XVI RETIRO ELEMENTOS OSTEOSINTESIS', 'XVI retiro elementos osteosintesis'],
	])('writes %s in normal letters, its acronyms as they are', (text, read) => {
		expect(normalText(text)).toBe(read)
	})

	it.each([
		'1 a 2',
		'0 a 4 años',
		'Colesterol LDL < 100 mg/dL',
		'Personas Bajo Control por Hipertensión',
		'Examen: PCR Traslocación t(15:17) gen de fusión PML-RARA',
		'',
	])('leaves «%s» as it is', (text) => {
		expect(normalText(text)).toBe(text)
	})
})

describe('hojaTitle', () => {
	it.each([
		['REM-P6. POBLACIÓN EN CONTROL PROGRAMA DE SALUD MENTAL', 'Población en control programa de salud mental'],
		['REM-34 DISPOSITIVOS PRAIS SERVICIOS DE SALUD', 'Dispositivos PRAIS servicios de salud'],
		['REM-A30 AR: ATENCIÓN Y ORIENTACIÓN DE SALUD A DISTANCIA (HD)', 'Atención y orientación de salud a distancia (HD)'],
		['REM - A33. CUIDADOS PALIATIVOS NIVEL APS Y HOSPITALARIO', 'Cuidados paliativos nivel APS y hospitalario'],
		['REM-D.15 - Programa Nacional de Alimentación Complementaria (PNAC)', 'Programa Nacional de Alimentación Complementaria (PNAC)'],
		['REM-B: ATENCIONES Y ACTIVIDADES DE APOYO DIAGNÓSTICO Y TERAPÉUTICO', 'Atenciones y actividades de apoyo diagnóstico y terapéutico'],
		['', ''],
	])('drops the number of %s', (title, read) => {
		expect(hojaTitle(title)).toBe(read)
	})
})
