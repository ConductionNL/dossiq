/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Where a panel of the case page lives, now that the strip is folded.
 *
 * The strip carried fourteen tabs, one per panel, so every spec could write
 * `getByRole('tab', { name: /Parties/ })` and be done. A folded strip means most
 * panels are a SECTION inside a tab instead, and a spec that keeps clicking
 * for a tab named `Parties` fails with a locator timeout that says nothing
 * about what changed.
 *
 * This is the one place that mapping lives, so the next fold moves one table
 * rather than nine spec files. It returns the SECTION locator, not the panel
 * root, because two collections now share a tab: an unscoped assertion inside
 * a merged tab can be satisfied by the wrong half of it, which is a test that
 * passes for the wrong reason.
 *
 * 🔴 AND `[aria-label="<widget id>"]` DOES NOT REACH A PANEL, which is the
 * other half of the same trap. `CnDetailPage` sets that label from the
 * manifest id only on the widgets it lays out itself, and `case-panels`
 * renders its children instead of the grid. So a widget that moved into the
 * strip keeps its id in the manifest and loses the attribute in the DOM, and a
 * locator naming it matches nothing while the panel renders perfectly.
 * `case-core` made that move: it is the strip's first tab, Overview.
 *
 * The panels are also LAZY. A panel does not mount, and therefore does not
 * query, until its tab has been opened once, so the click is part of reaching
 * the content rather than a convenience.
 *
 * Scoping to the strip matters for a third reason: the app sidebar's own
 * panels carry `role="tabpanel"` too and hide with `aria-hidden` rather than
 * `hidden`, so an unscoped query matches a hidden sidebar panel as readily as
 * this one.
 */

import type { Locator, Page } from '@playwright/test'

import { expect } from '@playwright/test'
import { dismissSupportDialog } from './nav.ts'

/**
 * Every panel of the case page: which tab opens it, and the section it is.
 *
 * `section` is null for a tab that still holds exactly one widget, where the
 * panel body IS the tab body.
 */
export const CASE_PANELS = {
	// The case's own fields. Two layouts draw them, so either section answers:
	// the `full` structure profile has the `case-core` section on the Overview
	// (`case-data-panel`), and the `simple` profile, the default on a fresh
	// instance (src/utils/structureProfile.js), draws the same `data` widget as
	// the Overview's "Case details" card (`case-details` in
	// src/menu-layout.simple.json, board DqCase Zaakgegevens), team included.
	data: {
		tab: /^(Overview|Overzicht)\b/,
		section: ['cn-section-case-core', 'cn-tabs-widget-stack-case-details'],
	},
	locations: {
		tab: /^(Overview|Overzicht)\b/,
		section: 'cn-section-case-location-map',
	},
	// The Files tab IS the case folder: one widget, no sections. It pointed at
	// `/^Documents$/` until 2026-09-13, a tab that had already been renamed, so
	// every spec reaching for it timed out on a tab that does not exist.
	files: { tab: /^(Files|Bestanden)\b/, section: null },
	notes: { tab: /^(Notes|Notities)\b/, section: null },
	// 🔴 STALE, and kept so the break stays a runtime one with a message.
	// `case-documents`, the ZGW dossier list this opened, left the manifest
	// when the Documents tab became Files, but `document-zaakdossier.spec.ts`
	// still asks for it, so on development the key is simply absent and the
	// call does not type-check. Pointing it at Files keeps the suite
	// compiling; the spec belongs with whoever retired the list.
	documents: { tab: /^(Files|Bestanden)\b/, section: null },
	// The Parties tab (it was People); its party list is the `case-party-roles`
	// section, the library `parties` widget over the case's parties.
	parties: {
		tab: /^(Parties|Betrokkenen)\b/,
		section: 'cn-section-case-party-roles',
	},
	communication: {
		tab: /^Contact\b/,
		section: 'cn-section-case-communication',
	},
	conversations: {
		tab: /^Contact\b/,
		section: 'cn-section-case-conversations',
	},
	customerRecord: {
		tab: /^Contact\b/,
		section: 'cn-section-linked-contact-moments',
	},
	programme: { tab: /^(Related|Gerelateerd)\b/, section: 'cn-section-case-programme' },
	email: { tab: /^(Email|E-mail)\b/, section: null },
	tasks: { tab: /^(Tasks|Taken)\b/, section: 'cn-section-case-tasks' },
	appointments: { tab: /^(Tasks|Taken)\b/, section: 'cn-section-case-calendar' },
	besluiten: { tab: /^(Decisions|Besluiten)\b/, section: null },
	relatedCases: { tab: /^(Related|Gerelateerd)\b/, section: 'cn-section-case-related' },
	subCases: { tab: /^(Related|Gerelateerd)\b/, section: 'cn-section-case-sub-cases' },
	// The full profile draws the objects as a section of the related panel;
	// the simple profile, the default on a fresh instance, as the stacked card
	// `case-objects-card` (src/menu-layout.simple.json, board DqCaseRelated).
	objects: {
		tab: /^(Related|Gerelateerd)\b/,
		section: ['cn-section-case-objects', 'cn-tabs-widget-stack-case-objects-card'],
	},
} as const

export type CasePanel = keyof typeof CASE_PANELS

/** The tab strip on the case page. */
export function caseStrip(page: Page): Locator {
	return page.locator('.cn-tabs-widget')
}

/**
 * Open a case tab by its label, through the More menu when it is not on the
 * strip (REQ-CDV-16: five tabs on the strip, the rest under More).
 *
 * @param page The page, already on a case.
 * @param name The tab's label.
 */
export async function openCaseTab(page: Page, name: RegExp): Promise<void> {
	await openTabOnStrip(page, caseStrip(page), name, 'the case strip')
}

/**
 * Open a tab by its label on any CnTabs strip (the case page, a contact or
 * organisation page), through its More menu when the tab does not fit.
 *
 * @param page The page.
 * @param strip The strip holding the tabs.
 * @param name The tab's label.
 * @param where How the error names the strip.
 */
export async function openTabOnStrip(page: Page, strip: Locator, name: RegExp, where = 'the strip'): Promise<void> {
	// The strip must have drawn its tabs before they are counted: a count
	// taken while the page is still loading reads 0 for a tab that is on the
	// strip, and the helper then looks for it in the overflow menu, where it
	// never is.
	await expect(strip.getByRole('tab').first()).toBeVisible({ timeout: 30_000 })
	// The strip measures itself after it draws and then folds the tabs that
	// do not fit under its last tab, so a tab seen on screen can be gone a
	// moment later. Try each way in again until one lands rather than trusting
	// one look.
	for (let attempt = 0; attempt < 5; attempt++) {
		if (await clickTabOnStrip(page, strip, name)) {
			return
		}
		await page.waitForTimeout(1_000)
	}
	throw new Error(`no tab or menu entry ${name} on ${where}`)
}

/**
 * One try at opening a tab: on the strip, under its "More" tab, or in the
 * older overflow menu.
 *
 * @param page The page.
 * @param strip The case strip.
 * @param name The tab's name.
 * @return Whether a tab was opened.
 */
async function clickTabOnStrip(page: Page, strip: Locator, name: RegExp): Promise<boolean> {
	// Only a tab on screen counts: the strip keeps the tabs that do not fit
	// in the DOM, hidden, to measure them.
	const tab = strip.getByRole('tab', { name }).filter({ visible: true })
	if ((await tab.count()) > 0) {
		try {
			await tab.first().click({ timeout: 3_000 })
			return true
		} catch {
			return false
		}
	}
	// The tabs that do not fit the strip's width sit under its last tab,
	// "More" (nextcloud-vue CnTabs, the tabs redesign of design-system#1344).
	// That tab is a real tab whose chevron opens the menu of hidden sections;
	// clicking the tab itself opens the section it last carried instead, so
	// the chevron is what is pressed. Which tabs fold depends on the viewport.
	const fitMore = strip.getByTestId('cn-tabs-fit-more-chevron').filter({ visible: true })
	if ((await fitMore.count()) > 0) {
		await fitMore.first().click()
		const menu = page.getByTestId('cn-tabs-fit-menu')
		await expect(menu).toBeVisible({ timeout: 10_000 })
		const hidden = menu.getByRole('menuitem', { name })
		if ((await hidden.count()) > 0) {
			await hidden.first().click()
			return true
		}
		await page.keyboard.press('Escape')
	}
	// The older overflow shapes: a `.cn-tabs__more` button labelled More, or
	// an NcActions toggle labelled Actions listing the folded tabs beside the
	// page actions. Both are accepted, so the helper does not depend on the
	// library build.
	const toggle = strip.locator('.cn-tabs__more button, .action-item__menutoggle').filter({ visible: true })
	if ((await toggle.count()) === 0) {
		return false
	}
	await toggle.first().click()
	const entry = page.getByRole('menuitem', { name }).filter({ visible: true })
	await entry.first().waitFor({ timeout: 3_000 }).catch(() => undefined)
	if ((await entry.count()) > 0) {
		await entry.first().click()
		return true
	}
	await page.keyboard.press('Escape')
	return false
}

/**
 * Open the tab a panel lives on, and return that panel.
 *
 * @param page The page, already on a case.
 * @param panel Which panel to open.
 * @return The section locator, or the open tab panel when the tab holds one widget.
 */
export async function openCasePanel(page: Page, panel: CasePanel): Promise<Locator> {
	// The support dialog and the first-run wizard each mount a modal mask that
	// swallows every click on the app behind it, and a swallowed click reports
	// as a locator timeout, which reads as a missing tab rather than a covered
	// one. This helper's whole job is to reach a panel, so getting past the
	// masks is part of it.
	await dismissSupportDialog(page)

	const { tab, section } = CASE_PANELS[panel]
	const strip = caseStrip(page)
	await expect(strip).toBeVisible({ timeout: 30_000 })
	await openCaseTab(page, tab)

	// `.cn-tabs__content >` is development's scoping (#2001) and it matters
	// more here than it did there: a folded tab can hold a widget that draws
	// its own tabpanel, so an unscoped query inside the strip is ambiguous.
	const open = strip.locator('.cn-tabs__content > [role="tabpanel"]:not([hidden])')
	if (!section) return open
	// A panel two layouts draw differently names one section per layout; the
	// one this instance drew answers.
	const ids: readonly string[] = typeof section === 'string' ? [section] : section
	const body = open.locator(ids.map((id) => `[data-testid="${id}"]`).join(', ')).first()
	await expect(
		body,
		`the ${panel} section did not render inside its tab`,
	).toBeVisible({ timeout: 30_000 })
	return body
}

/**
 * Open the case sidebar and return it.
 *
 * The sidebar starts closed and its own toggle is hidden; the page opens it
 * from the header's More menu.
 *
 * @param page The Playwright page, on a case.
 * @return The open sidebar.
 */
export async function openCaseSidebar(page: Page): Promise<Locator> {
	const sidebar = page.locator('.app-sidebar')
	if ((await sidebar.isVisible()) === false) {
		await dismissSupportDialog(page)
		await page.getByRole('button', { name: 'More', exact: true }).first().click()
		await page.getByRole('menuitem', { name: 'Open sidebar' }).click()
	}
	await expect(sidebar).toBeVisible({ timeout: 15_000 })
	return sidebar
}
