// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later
/** The words of DEIS's form in normal letters. Only capitals and spaces change: never a word. */
import acronyms from './acronyms.json'

/** The acronyms DEIS writes in its own titles, headings and rows (tests/unit/Consult/AcronymsTest.php reads them there). */
const ACRONYMS = new Set(acronyms)

const isCapitals = (word) => word === word.toUpperCase() && word !== word.toLowerCase()

/**
 * A text of the form as a person reads it: one written in capitals becomes a
 * sentence, its acronyms as they are; one in normal letters stays. «T O T A L»
 * is one word. A single vowel is a word («Y», «O», «MÉDICO/A») unless it names
 * something: «SECCIÓN A», «TIPO A», «A.1».
 *
 * @param {string} text
 */
export function normalText(text) {
	let line = text.replace(/\s+/g, ' ').trim()
	if (/^(\p{L} ){2,}\p{L}$/u.test(line)) {
		line = line.replaceAll(' ', '')
	}

	const letters = line.match(/\p{L}/gu) ?? []
	const words = (line.match(/\p{L}{2,}/gu) ?? []).filter((word) => isCapitals(word) && !ACRONYMS.has(word))
	const isMostlyCapitals = letters.length > 2 && letters.filter(isCapitals).length > 0.6 * letters.length
	// A title in capitals with a note in normal letters: «CONSULTAS … (incluidas en Sección A)».
	const hasCapitalTitle = words.length >= 3 && words.filter((word) => word.length > 3).length >= 2
	if (!isMostlyCapitals && !hasCapitalTitle) {
		return line
	}

	const sentence = line.replace(/\p{L}+/gu, (word, at) => {
		const isName = word.length > 1
			? !isCapitals(word) || ACRONYMS.has(word)
			: !/[AEOUY]/.test(word)
				|| /(secci[oó]n(es)?|tipo|hepatitis) $/i.test(line.slice(0, at))
				|| (/[\d.]/.test(line[at + 1] ?? '') && line[at - 1] !== '/')
		return isName ? word : word.toLowerCase()
	})
	return sentence.replace(/\p{L}/u, (letter) => letter.toUpperCase())
}

/**
 * A hoja's title without the number it starts with («REM-P6. …»), which the
 * page writes beside it.
 *
 * @param {string} title
 */
export function hojaTitle(title) {
	return normalText(title.replace(/^\s*REM\s*-\s*[A-Z]{0,2}\.?\d*[A-Za-z]?( ?AR(?=:))?\s*[.:–-]*\s*/, ''))
}
