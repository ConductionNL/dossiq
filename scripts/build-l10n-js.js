#!/usr/bin/env node
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// build-l10n-js.js — generate l10n/<locale>.js and l10n/<locale>.json from
// the source catalogue l10n/source/<locale>.json.
//
// WHY THIS EXISTS
//
//   Nextcloud loads a locale catalogue in TWO formats and neither substitutes
//   for the other:
//
//     l10n/<locale>.json — read server-side by PHP `$l->t()`.
//     l10n/<locale>.js   — an `OC.L10N.register(<appId>, {…}, <pluralForm>)`
//                          call, the ONLY thing the browser ever sees. Raw
//                          JSON is not served from an app directory at all:
//                          `/custom_apps/humaniq/l10n/nl.json` is a 404.
//
//   Both are generated from l10n/source/<locale>.json, the one file a human
//   edits. The server's l10n/<locale>.json holds only the BACKEND SLICE: the
//   keys scripts/backend-l10n-keys.js finds in the server tree, minus every
//   entry equal to its own key (PHP's t() and n() fall back to the key). PHP
//   decodes the whole file the first time a request translates one dossiq
//   string, and every dashboard widget title or button does: the full
//   catalogue cost 7-8 ms per launchpad render and per dashboard widget list
//   (PERF-HANDOFF.md, perf-K1/perf-K2 4 Dec 2026). Decision: FINISH-ORDER.md
//   DECISIONS, 29 Nov 2026, "fleet backend l10n catalogue size", option (a).
//   Nextcloud lists an app's languages from the *.json files directly in
//   l10n/, so l10n/source/ is never read as a language.
//
//   The pair was hand-maintained, which is exactly the shape of drift the
//   parity guard exists to catch: a key added to the .json and forgotten in
//   the .js renders in English for every browser while every server-rendered
//   string is Dutch, and nothing throws. Deriving the .js removes the chance
//   to forget.
//
//   `npm run check:l10n` still asserts the two carry identical pairs — this
//   script makes that assertion cheap to satisfy rather than replacing it.
//
//   One exception: l10n/en.js leaves out every entry equal to its own key (see
//   SOURCE_LOCALE). `t()` falls back to the key, so the browser renders the
//   same English, and the file shrinks from about 1.25 MB to about 16 KB.
//
// EVERY locale in l10n/ is generated, not just en/nl. larpinq ships 37 locale
// catalogues and had .js for none of them, so 35 languages' translations were
// unreachable on top of the two this script was first written for.
//
// pluralForm: taken from the catalogue when it declares one. When it does not,
// the fallback is the two-form rule `nplurals=2; plural=(n != 1);` — which is
// what every generated catalogue in this fleet already carries, including for
// languages that genuinely have more forms (cs, pl, ru). That is a known
// simplification, not a verified per-language rule: a catalogue that starts
// using plural strings in such a language needs its real rule declared in the
// JSON, which this script will then honour.
//
// Usage:
//   node scripts/build-l10n-js.js            (npm run l10n:build)
//   node scripts/build-l10n-js.js --check    exit 1 if any .js is stale
//
// Exit codes:
//   0 — every .js written (or already current, under --check)
//   1 — a catalogue is malformed, or --check found a stale .js

'use strict'

const fs = require('fs')
const path = require('path')

const REPO_ROOT = path.resolve(__dirname, '..')

/**
 * The locale the keys are written in. Its browser catalogue drops every entry
 * equal to its own key: `t()` already falls back to the key, so those entries
 * only add weight (about 99% of l10n/source/en.json). The source stays
 * complete, because the extraction step and the en/nl parity checks read it.
 */
const SOURCE_LOCALE = 'en'

/** Fallback when a catalogue declares no pluralForm — see the header note. */
const DEFAULT_PLURAL_FORM = 'nplurals=2; plural=(n != 1);'
const L10N_DIR = path.join(REPO_ROOT, 'l10n')
const SOURCE_DIR = path.join(L10N_DIR, 'source')

/**
 * The one order every catalogue writer agrees on.
 *
 * Case-insensitive so a reader scanning for "Add a case" is not sent to a
 * separate upper-case block, and tie-broken by code point so two keys that
 * differ only in case still have ONE defined order. `localeCompare` is
 * deliberately avoided: its result depends on the machine's ICU data, so two
 * developers running the same writer could produce two different files and
 * each would see the other's as a diff.
 *
 * Deterministic order is what makes the catalogues mergeable. Appended keys
 * all landed on the same last line, so every branch that added a string
 * conflicted with every other one; sorted, "Add a case" and "Zoom to fit" are
 * thousands of lines apart and the two edits never meet.
 *
 * @param {string[]} keys - the keys to order
 * @return {string[]} a new array in canonical order
 */
function sortKeys(keys) {
	return [...keys].sort((a, b) => {
		const la = a.toLowerCase()
		const lb = b.toLowerCase()
		if (la !== lb) {
			return la < lb ? -1 : 1
		}
		if (a === b) {
			return 0
		}
		return a < b ? -1 : 1
	})
}

/**
 * The app id the browser catalogue must register under. Read from
 * appinfo/info.xml rather than hard-coded: this app has already been renamed
 * once (hrmq -> humaniq), and a catalogue registered under the old id is
 * silently ignored by `t()` — every string falls back to its English key with
 * no error anywhere.
 *
 * @return {string} the <id> declared in appinfo/info.xml
 */
function appId() {
	const xml = fs.readFileSync(path.join(REPO_ROOT, 'appinfo', 'info.xml'), 'utf8')
	const match = xml.match(/<id>([^<]+)<\/id>/)
	if (match === null) {
		console.error('appinfo/info.xml declares no <id>')
		process.exit(1)
	}
	return match[1].trim()
}

/**
 * The entries the browser needs from one catalogue: all of them, except for
 * the source locale, where an entry equal to its own key is dropped.
 *
 * @spec PERF-HANDOFF.md (all apps: drop identity entries from the English catalogue at build time)
 * @param {string} locale - the catalogue's locale code
 * @param {object} translations - key -> translation
 * @return {object} key -> translation, as served to the browser
 */
function browserEntries(locale, translations) {
	if (locale !== SOURCE_LOCALE) {
		return translations
	}
	const kept = {}
	for (const key of Object.keys(translations)) {
		if (translations[key] !== key) {
			kept[key] = translations[key]
		}
	}
	return kept
}

/**
 * Whether an entry renders the same as having no entry: a string equal to its
 * key, or a plural `_<singular>_::_<plural>_` whose forms are exactly that
 * singular and plural (PHP's n() falls back to them).
 *
 * @param {string} key - the catalogue key
 * @param {string|string[]} value - its translation
 * @return {boolean} true when dropping the entry changes nothing PHP renders
 */
function isIdentity(key, value) {
	if (typeof value === 'string') {
		return value === key
	}
	const plural = /^_(.*)_::_(.*)_$/s.exec(key)
	return (
		plural !== null
		&& Array.isArray(value)
		&& value.length === 2
		&& value[0] === plural[1]
		&& value[1] === plural[2]
	)
}

/**
 * The entries the server needs from one catalogue: the backend keys only,
 * without the entries that equal their key.
 *
 * @spec PERF-HANDOFF.md (dossiq: the PHP catalogue holds only what PHP translates)
 * @param {object} translations - key -> translation (the source catalogue)
 * @param {Set<string>} backendKeys - the keys the server tree can translate
 * @return {object} key -> translation, as PHP reads it
 */
function backendEntries(translations, backendKeys) {
	const kept = {}
	for (const key of Object.keys(translations)) {
		if (backendKeys.has(key) && !isIdentity(key, translations[key])) {
			kept[key] = translations[key]
		}
	}
	return kept
}

/**
 * Render the server catalogue, in the layout the source uses.
 *
 * @param {object} doc - the source document (its fields other than `translations` are kept)
 * @param {object} translations - key -> translation
 * @return {string} the .json file body
 */
function renderBackendJson(doc, translations) {
	return JSON.stringify({ ...doc, translations }, null, 4) + '\n'
}

/**
 * Render one catalogue as the `OC.L10N.register` call the browser expects.
 *
 * @param {string} id - the app id to register under
 * @param {object} translations - key -> translation
 * @param {string} pluralForm - the catalogue's gettext plural rule
 * @return {string} the .js file body
 */
function renderJs(id, translations, pluralForm) {
	const body = Object.keys(translations)
		.map(
			(key) =>
				`        ${JSON.stringify(key)}: ${JSON.stringify(translations[key])}`,
		)
		.join(',\n')
	return [
		'OC.L10N.register(',
		`    ${JSON.stringify(id)},`,
		'    {',
		body,
		'    },',
		`    ${JSON.stringify(pluralForm)}`,
		')',
		'',
	].join('\n')
}

/**
 * The app's source-language catalogue, whose keys are the app's English text.
 *
 * @return {object} the translations of l10n/source/en.json
 */
function sourceTranslations() {
	const file = path.join(SOURCE_DIR, `${SOURCE_LOCALE}.json`)
	return JSON.parse(fs.readFileSync(file, 'utf8')).translations
}

/**
 *
 */
function main() {
	const check = process.argv.includes('--check')
	const id = appId()
	const stale = []

	const { scan } = require('./backend-l10n-keys.js')
	const backendKeys = new Set(scan(REPO_ROOT).keys)

	const locales = fs
		.readdirSync(SOURCE_DIR)
		// Dotfiles are never locale catalogues. `l10n/.schema-l10n-baseline.json`
		// sits here so prettier ignores it, and without this guard it was read as
		// a locale named `.schema-l10n-baseline` and failed for having no
		// `translations` key.
		.filter((f) => f.endsWith('.json') && !f.startsWith('.'))
		.map((f) => f.slice(0, -5))
		.sort()
	if (locales.length === 0) {
		console.error(
			'l10n/source/ holds no <locale>.json catalogue to generate from',
		)
		process.exit(1)
	}

	for (const locale of locales) {
		const jsonFile = path.join(SOURCE_DIR, `${locale}.json`)
		const jsFile = path.join(L10N_DIR, `${locale}.js`)
		const backendFile = path.join(L10N_DIR, `${locale}.json`)

		let doc
		try {
			doc = JSON.parse(fs.readFileSync(jsonFile, 'utf8'))
		} catch (error) {
			console.error(
				`l10n/source/${locale}.json does not parse: ${error.message}`,
			)
			process.exit(1)
		}
		if (doc.translations === undefined) {
			console.error(`l10n/source/${locale}.json is missing "translations"`)
			process.exit(1)
		}

		const backend = backendEntries(doc.translations, backendKeys)
		const renderedBackend = renderBackendJson(doc, backend)
		const currentBackend = fs.existsSync(backendFile)
			? fs.readFileSync(backendFile, 'utf8')
			: null
		if (currentBackend === renderedBackend) {
			console.log(
				`  ✓ l10n/${locale}.json up to date (${Object.keys(backend).length} keys)`,
			)
		} else if (check) {
			stale.push(`l10n/${locale}.json`)
		} else {
			fs.writeFileSync(backendFile, renderedBackend)
			console.log(
				`  ✎ l10n/${locale}.json written (${Object.keys(backend).length} keys)`,
			)
		}

		// The library's strings ride in the app's own catalogue, so Nextcloud
		// serves only the reader's language and nothing is bundled. The app wins
		// on a shared key, also where its entry is an identity one that
		// browserEntries drops: in English the app's key is its own text.
		// Required here, not at load: the coverage check imports this file for
		// sortKeys only and runs where node_modules is not installed.
		const {
			libraryEntries,
		} = require('@conduction/nextcloud-vue/scripts/library-l10n-entries.js')
		const library = libraryEntries(locale)
		const appKeys = locale.startsWith(SOURCE_LOCALE)
			? { ...sourceTranslations(), ...doc.translations }
			: doc.translations
		for (const key of Object.keys(appKeys)) {
			delete library[key]
		}
		const entries = {
			...library,
			...browserEntries(locale, doc.translations),
		}
		const rendered = renderJs(id, entries, doc.pluralForm || DEFAULT_PLURAL_FORM)
		const current = fs.existsSync(jsFile)
			? fs.readFileSync(jsFile, 'utf8')
			: null

		if (current === rendered) {
			console.log(
				`  ✓ l10n/${locale}.js up to date (${Object.keys(entries).length} keys)`,
			)
			continue
		}
		if (check) {
			stale.push(`l10n/${locale}.js`)
			continue
		}
		fs.writeFileSync(jsFile, rendered)
		console.log(
			`  ✎ l10n/${locale}.js written (${Object.keys(entries).length} keys)`,
		)
	}

	if (stale.length > 0) {
		console.error('')
		console.error(`Stale generated catalogue: ${stale.join(', ')}`)
		console.error(
			'Edit l10n/source/<locale>.json only, then run `npm run l10n:build` and commit the result.',
		)
		process.exit(1)
	}
}

// `renderJs` is shared with tools/merge-l10n.js so a merged l10n/<locale>.js is
// byte-identical to a rebuilt one; without the guard, requiring this file would
// run the whole build as a side effect.
if (require.main === module) {
	main()
}

module.exports = {
	backendEntries,
	browserEntries,
	isIdentity,
	renderJs,
	sortKeys,
	DEFAULT_PLURAL_FORM,
	SOURCE_LOCALE,
}
