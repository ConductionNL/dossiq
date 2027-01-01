// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The mail intake log is a manifest index page over the intake-log endpoint.
 *
 * It replaces the hand-written MailIntakeLogView, so each thing that view
 * offered is asserted here in the manifest: the endpoint that holds the role
 * check, the sender search and outcome filter, the filter order, the refusal
 * for a reader without the role, the four sender checks, and the three row
 * acts.
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */
import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const fragment = JSON.parse(
	fs.readFileSync(
		path.resolve(__dirname, '../../src/manifest.d/37-mail-intake.json'),
		'utf8',
	),
)
const page = fragment.pages.find((p) => p.id === 'MailIntakeLog')
const config = page.config
const column = (key) => config.columns.find((c) => c.key === key)
const action = (id) => config.actions.find((a) => a.id === id)

describe('the mail intake log page', () => {
	it('is an index page over the dossiq intake-log endpoint, not a custom page', () => {
		expect(page.type).toBe('index')
		expect(page.component).toBeUndefined()
		expect(config.entitySource).toBe('endpoint')
		expect(config.sourceConfig.url).toBe('/apps/dossiq/api/mail-intake/log')
		expect(config.sourceConfig.rowsPath).toBe('results')
	})

	it("does not read the generic object endpoint, whose permissions are the register's", () => {
		expect(config.register).toBeUndefined()
		expect(config.schema).toBeUndefined()
		expect(JSON.stringify(page)).not.toContain('/index.php/apps/openregister')
	})

	it('finds a message by its sender and narrows by outcome on the server', () => {
		expect(config.sourceConfig.searchParam).toBe('sender')
		expect(config.sourceConfig.searchFields.outcome).toEqual({
			param: 'outcome',
			single: true,
		})
		expect(Object.keys(config.sidebar.fields.outcome.enumLabels)).toEqual([
			'case',
			'quarantined',
			'released',
			'inbox',
			'refused',
			'forwarded',
			'moved',
		])
	})

	it('says the order the filters ran in', () => {
		expect(config.sourceConfig.notePath).toBe('filterOrder')
		expect(config.sourceConfig.noteText).toBe(
			'Filters run in this order: {order}',
		)
	})

	it('refuses a reader without the intake role instead of showing an empty log', () => {
		expect(config.sourceConfig.refusedText).toContain('intake role')
	})

	it('names a check nobody made rather than leaving it blank', () => {
		for (const key of [
			'spfResult',
			'dkimResult',
			'dmarcResult',
			'threadingResult',
		]) {
			const col = column(key)
			expect(col.widget).toBe('badge')
			expect(col.enumLabels.unavailable).toBe('not checked')
			expect(col.enumLabels.pass).not.toBe(col.enumLabels.unavailable)
			expect(col.widgetProps.colorMap.pass).toBe('success')
			expect(col.widgetProps.colorMap.fail).toBe('error')
		}
	})

	it('names the rule that junked a message and links the case it opened', () => {
		expect(column('reason').secondary).toBe('{junkRule}')
		expect(column('case').widgetProps).toMatchObject({
			route: 'CaseDetail',
			params: { id: 'case' },
		})
	})

	it('offers release on a held message and on nothing else', () => {
		const release = action('release')
		expect(release.type).toBe('api-call')
		expect(release.url).toBe(
			'/apps/dossiq/api/mail-intake/log/{objectId}/release',
		)
		expect(release.visibleWhen).toEqual({
			field: 'outcome',
			op: 'eq',
			value: 'quarantined',
		})
	})

	it('lets a person correct a wrong junk verdict, on a junked message only', () => {
		const notJunk = action('not-junk')
		expect(notJunk.url).toBe('/apps/dossiq/api/mail-intake/log/{objectId}/junk')
		expect(notJunk.payload).toEqual({ junk: false })
		expect(notJunk.visibleWhen).toEqual({ field: 'junkRule', op: 'notEmpty' })
	})

	it('offers Link to case on every entry, matched or not', () => {
		const file = action('file-on-case')
		expect(file.type).toBe('open-modal')
		expect(file.target).toBe('LinkToCaseDialog')
		expect(file.visibleWhen).toBeUndefined()
	})

	it('puts the three acts on each row', () => {
		expect(column('actions').widgetProps.actions).toEqual([
			'release',
			'not-junk',
			'file-on-case',
		])
	})
})
