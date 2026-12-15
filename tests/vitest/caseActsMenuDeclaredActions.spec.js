/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An always-available act that names a declared action takes OpenRegister's
 * verdict and posts to OpenRegister's action route.
 *
 * @spec openspec/specs/process-step-configuration/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	ACTION_NOT_OFFERED_REASON,
	ACTION_UNREAD_REASON,
	buildActsMenu,
	declaredActionBody,
	endpointFor,
	inputsFor,
	namesDeclaredActions,
} from '../../src/utils/caseActsMenu.js'

const acts = (alwaysAvailable) => ({ acts: [], alwaysAvailable })

const always = (menu) => menu.filter((entry) => entry.kind === 'always')

describe('always-available acts that name a declared action', () => {
	it('asks for the action list only when an act names an action', () => {
		expect(namesDeclaredActions(acts([{ id: 'note' }]))).toBe(false)
		expect(
			namesDeclaredActions(
				acts([{ id: 'note' }, { id: 'hold', action: ' hold ' }]),
			),
		).toBe(true)
		expect(namesDeclaredActions(null)).toBe(false)
		expect(namesDeclaredActions(acts([{ id: 'x', action: '  ' }]))).toBe(false)
	})

	it('copies an offered action and its label, description and inputs', () => {
		const inputs = { type: 'object', properties: { reason: { type: 'string' } } }
		const [entry] = always(
			buildActsMenu({
				acts: acts([
					{
						id: 'hold',
						label: 'hold',
						description: '',
						action: 'hold',
						available: true,
						reason: '',
					},
				]),
				objectActions: [
					{
						key: 'hold',
						label: 'On hold',
						description: 'Park the case.',
						available: true,
						inputs,
					},
				],
			}),
		)

		expect(entry).toMatchObject({
			id: 'hold',
			action: 'hold',
			label: 'On hold',
			explainer: 'Park the case.',
			disabled: false,
			reason: '',
			inputs,
		})
		expect(endpointFor(entry)).toBe('')
		expect(inputsFor(entry)).toEqual({
			reason: true,
			result: false,
			until: false,
			days: false,
		})
		expect(
			inputsFor({
				...entry,
				inputs: { properties: { reason: {}, until: { format: 'date' } } },
			}),
		).toEqual({ reason: true, result: false, until: true, days: false })
	})

	it('keeps the label and description the case type wrote', () => {
		const [entry] = always(
			buildActsMenu({
				acts: acts([
					{
						id: 'pauze',
						label: 'Pauzeren',
						description: 'Eigen tekst',
						action: 'hold',
						available: true,
					},
				]),
				objectActions: [
					{
						key: 'hold',
						label: 'On hold',
						description: 'Park the case.',
						available: true,
						inputs: null,
					},
				],
			}),
		)

		expect(entry).toMatchObject({
			label: 'Pauzeren',
			explainer: 'Eigen tekst',
			disabled: false,
		})
		expect(inputsFor(entry).reason).toBe(false)
	})

	it('disables an action OpenRegister lists as unavailable, with its reason', () => {
		const [entry] = always(
			buildActsMenu({
				acts: acts([{ id: 'claim', action: 'claim', available: true }]),
				objectActions: [
					{
						key: 'claim',
						available: false,
						reason: 'Someone already took this on.',
					},
				],
			}),
		)

		expect(entry).toMatchObject({
			disabled: true,
			reason: 'Someone already took this on.',
		})
	})

	it('shows an action the list does not carry as disabled, never drops it', () => {
		const [entry] = always(
			buildActsMenu({
				acts: acts([
					{ id: 'archive-now', action: 'archive', available: true },
				]),
				objectActions: [{ key: 'hold', available: true }],
			}),
		)

		expect(entry).toMatchObject({
			id: 'archive-now',
			disabled: true,
			reason: ACTION_NOT_OFFERED_REASON,
		})
	})

	it('disables an action whose list could not be read', () => {
		const [entry] = always(
			buildActsMenu({
				acts: acts([{ id: 'hold', action: 'hold', available: true }]),
				objectActions: null,
			}),
		)

		expect(entry).toMatchObject({ disabled: true, reason: ACTION_UNREAD_REASON })
	})

	it("lets dossiq's own role refusal stand over an offered action", () => {
		const [entry] = always(
			buildActsMenu({
				acts: acts([
					{
						id: 'hold',
						action: 'hold',
						available: false,
						reason: 'Needs the role Jurist.',
					},
				]),
				objectActions: [{ key: 'hold', available: true }],
			}),
		)

		expect(entry).toMatchObject({
			disabled: true,
			reason: 'Needs the role Jurist.',
		})
	})

	it("leaves an act of the case type's own as it was", () => {
		const [entry] = always(
			buildActsMenu({
				acts: acts([{ id: 'note', label: 'Note', available: true }]),
				objectActions: null,
			}),
		)

		expect(entry.action).toBeUndefined()
		expect(entry).toMatchObject({ disabled: false, reason: '' })
		expect(endpointFor(entry)).toBe('note')
		expect(inputsFor(entry).reason).toBe(true)
	})

	it('sends the inputs as one object, as OpenRegister reads them', () => {
		expect(
			declaredActionBody({ reason: 'Wacht op stukken', resultTypeId: '' }),
		).toEqual({ inputs: { reason: 'Wacht op stukken' } })
		expect(declaredActionBody({ reason: '' })).toEqual({ inputs: {} })
		expect(declaredActionBody(undefined)).toEqual({ inputs: {} })
		expect(
			declaredActionBody({ reason: 'r', until: '2026-12-20', days: '' }),
		).toEqual({ inputs: { reason: 'r', until: '2026-12-20' } })
	})
})
