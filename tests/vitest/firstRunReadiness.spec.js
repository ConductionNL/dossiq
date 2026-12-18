/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The first run reports the minimum, and requires none of it.
 *
 * The failure this guards is quiet in a browser: a readiness item promoted into
 * `setup.steps` becomes a prompt CnSetupWizard cannot fulfil, and a step marked
 * `required` blocks the whole app behind something an administrator is allowed
 * to leave open. Both look like a working wizard until somebody installs the
 * app on a fresh instance and cannot get past it.
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { fold } from './support/foldSource.js'

const ROOT = path.resolve(__dirname, '../..')

const read = (...parts) => fs.readFileSync(path.join(ROOT, ...parts), 'utf8')
const readJson = (...parts) => JSON.parse(read(...parts))

const manifest = readJson('src', 'manifest.json')
const readiness = readJson('lib', 'Settings', 'first_run_readiness.json')
const adminRoot = read('src', 'views', 'settings', 'AdminRoot.vue')
const tab = read('src', 'views', 'settings', 'tabs', 'FirstRunTab.vue')
const controller = read('lib', 'Controller', 'SetupController.php')

describe('the readiness declaration', () => {
	it('names the five items the change asks for', () => {
		expect(readiness.items.map((item) => item.id)).toEqual([
			'organisation',
			'mail-account',
			'published-case-type',
			'role-with-holder',
			'working-calendar',
		])
	})

	it('gives every item a title and the screen that satisfies it', () => {
		for (const item of readiness.items) {
			expect(item.title, `${item.id} has no title`).toBeTruthy()
			expect(item.screen, `${item.id} leads nowhere`).toBeTruthy()
			expect(item.body, `${item.id} says nothing about itself`).toBeTruthy()
		}
	})

	it('leads every item to a screen that exists, on the tab that satisfies it', () => {
		// The admin page keeps its open tab in the fragment (tabInFragment), so
		// `/index.php/settings/admin/dossiq#<tab>` must name a declared tab.
		// `/settings#case-email` named none and landed on personal settings.
		const tabIds = [
			...adminRoot.matchAll(/\{ id: '([a-z-]+)', label: this\.t\('dossiq'/g),
		].map((m) => m[1])
		expect(tabIds).toContain('general')
		for (const item of readiness.items) {
			expect(item.screen, `${item.id} is not an /index.php address`).toMatch(
				/^\/index\.php\//,
			)
			const own = item.screen.match(
				/^\/index\.php\/settings\/admin\/dossiq#(.+)$/,
			)
			if (own) {
				expect(
					tabIds,
					`${item.id} names tab #${own[1]}, which the admin page does not declare`,
				).toContain(own[1])
			}
		}
		const screens = Object.fromEntries(
			readiness.items.map((item) => [item.id, item.screen]),
		)
		expect(screens['mail-account']).toBe(
			'/index.php/settings/admin/dossiq#system',
		)
		expect(adminRoot.indexOf('id="section-mailbox"')).toBeGreaterThan(
			adminRoot.indexOf('<template #tab-system>'),
		)
		expect(adminRoot.indexOf('id="section-mailbox"')).toBeLessThan(
			adminRoot.indexOf('<template #tab-integrations>'),
		)
		expect(adminRoot.indexOf('id="section-role-acts"')).toBeGreaterThan(
			adminRoot.indexOf('<template #tab-advanced>'),
		)
		expect(adminRoot.indexOf('id="section-working-days"')).toBeLessThan(
			adminRoot.indexOf('<template #tab-system>'),
		)
	})

	it('lives outside the manifest, because the v2 schema forbids the key', () => {
		// additionalProperties:false holds at the top level and on `setup`, in
		// all three copies that matter. A readiness block in the manifest would
		// fail validate-manifest.js the day it shipped.
		expect(manifest.readiness).toBeUndefined()
		expect(manifest.setup.readiness).toBeUndefined()

		const schema = readJson('tests', 'schemas', 'app-manifest-v2.schema.json')
		expect(schema.additionalProperties).toBe(false)
		expect(schema.properties.setup.additionalProperties).toBe(false)
		expect(Object.keys(schema.properties)).not.toContain('readiness')
	})
})

describe('nothing in the readiness list gates the app', () => {
	// register-check left the wizard for the admin settings page
	// (wizard-dataset-card-load), so no wizard step is required.
	it('leaves no step required', () => {
		const required = manifest.setup.steps.filter(
			(step) => step.required === true,
		)
		expect(required.map((step) => step.id)).toEqual([])
	})

	it('promotes no readiness item into the wizard steps', () => {
		const stepIds = manifest.setup.steps.map((step) => step.id)
		for (const item of readiness.items) {
			expect(
				stepIds,
				`${item.id} is both a readiness item and a wizard step`,
			).not.toContain(item.id)
		}
	})

	it('reports readiness beside the steps rather than inside them', () => {
		// This asserted the literal `$response['readiness']`, a spelling the
		// controller never had: it builds both keys in `firstRun()` and
		// array_merges that beside `steps`. A test pinning a spelling instead
		// of the fact fails on the code that is right, which is what it did
		// from the merge that added it.
		expect(controller).toContain("'readiness' => $this->readiness->report()")
		expect(controller).toContain(
			"'tourSteps' => $this->readiness->brokenTourSteps()",
		)
		// And that block reaches the status payload at the top level. Building
		// it and never merging it is the silent half of this failure: the
		// method reads correct and the endpoint reports nothing.
		expect(controller).toMatch(
			/array_merge\(\s*\$response,[^;]*\$this->firstRun\(\)/,
		)
		// Not folded into `steps`: an unreported step is UNKNOWN to CnAppRoot
		// and a reported one it cannot prompt for is worse.
		expect(controller).not.toContain("'steps' => $this->readiness")
	})
})

describe('the screen an administrator reads it on', () => {
	it('is a section of admin settings, mounted first', () => {
		expect(adminRoot).toContain('id="section-first-run"')
		expect(adminRoot).toContain('<FirstRunTab')
		expect(adminRoot.indexOf('section-first-run')).toBeLessThan(
			adminRoot.indexOf(':href="caseTypesUrl"'),
		)
	})

	it('reads the status live rather than a stored flag', () => {
		expect(tab).toContain('/apps/dossiq/api/setup/status')
		expect(tab).toContain('async reload()')
		expect(tab).not.toContain('localStorage')
	})

	it('shows the failure sentence when a read could not be made', () => {
		expect(tab).toContain('item.failure')
		expect(tab).toContain('This could not be read: {reason}')
	})

	it('links each item to the screen it names', () => {
		expect(tab).toContain(':href="item.screen"')
	})

	it('draws each item as the board does: title and hint, the badge at the end, in Dutch', () => {
		expect(tab).toContain("{{ t('dossiq', item.title) }}")
		expect(fold(tab)).toContain("{{ t('dossiq', item.body) }}")
		expect(tab.indexOf('first-run-tab__body')).toBeLessThan(
			tab.indexOf('class="first-run-tab__state"'),
		)
		const nl = JSON.parse(read('l10n', 'source', 'nl.json')).translations
		for (const item of readiness.items) {
			expect(nl[item.title], item.id).toBeTruthy()
			expect(nl[item.body], item.id).toBeTruthy()
		}
	})
})
