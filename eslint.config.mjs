import { recommendedJavascript } from '@nextcloud/eslint-config'

// Nextcloud's ESLint config as shipped (rule 13 of «Estándares de código»): its code style, Vue 3, and JavaScript in
// .vue files. The theme check is the shared style check (ci.yml's job style).
export default [
	// aps-common's js half, which make aps-sync copies and make aps-drift compares with the package.
	{ ignores: ['src/aps/'] },
	...recommendedJavascript,
	{
		files: ['src/**/*.{js,vue}'],
		// The preset declares the browser's globals. __webpack_public_path__: main.js points the tabs' chunks at the
		// app's js/.
		languageOptions: {
			globals: {
				__webpack_public_path__: 'writable',
			},
		},
		rules: {
			// A rule with teeth, named so that no preset change drops it: undeclared identifiers (territorio's "Guardar
			// never submitted the form" lesson, farmacia's copy of it).
			'no-undef': 'error',
		},
	},
]
