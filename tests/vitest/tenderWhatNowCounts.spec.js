/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqTender, "Wat nu? Stap 5: beoordeling": "5 inschrijvingen ontvangen
 * voor de sluiting op 13 okt" and "2 van de 3 beoordelaars hebben hun scores
 * ingevuld". The counts are not fields of the tender: the evaluation and
 * submission stages read them from the evaluation matrix (`received`,
 * `unassessed`, `closesOn`, `evaluators`, `expectedEvaluators`, `awaitingEvaluators`),
 * which the case page puts under `@source` (nextcloud-vue
 * next-step-checklist-tokens). Each item ends on the plain text, which shows
 * while the matrix reads or when it cannot be read.
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const caseType = JSON.parse(
	fs.readFileSync(
		path.join(ROOT, 'lib/Settings/packages/aanbesteding/case-type.json'),
		'utf8',
	),
).caseType[0]
const stages = caseType.nextStep.stages
const MATRIX = '/apps/dossiq/api/cases/@objectId/scoring/matrix'

describe('the tender What now? counts', () => {
	it('reads the evaluation and submission stages from the evaluation matrix', () => {
		expect(stages.beoordeling.source).toEqual({ url: MATRIX })
		expect(stages.inschrijving.source).toEqual({ url: MATRIX })
	})

	it('names the bids received and the closing day, ticking once a bid is in', () => {
		for (const stage of ['inschrijving', 'beoordeling']) {
			const item = stages[stage].checklist[0]
			expect(item.label[0]).toBe(
				'{@source.received|plural:inschrijving:inschrijvingen} ontvangen voor de sluiting op {@source.closesOn|date}',
			)
			expect(item.label.at(-1)).toBe(
				'De inschrijvingen zijn ontvangen voor de sluiting',
			)
			expect(item.doneWhen).toEqual({
				field: '@source.received',
				op: 'gt',
				value: 0,
			})
		}
	})

	it('ticks the check on exclusion grounds once every bid in has been assessed', () => {
		expect(stages.beoordeling.checklist[1].doneWhen).toEqual({
			all: [
				{ field: '@source.received', op: 'gt', value: 0 },
				{ field: '@source.unassessed', op: 'eq', value: 0 },
			],
		})
	})

	it('names how many of the evaluators have scored, ticking when none is awaited', () => {
		const item = stages.beoordeling.checklist[2]
		// The counts as words, as board DqTender writes them ("Twee van de drie"): nextcloud-vue's {n|words:...}.
		expect(item.label).toEqual([
			'{@source.evaluators|words:Nul:Eén:Twee:Drie:Vier:Vijf:Zes:Zeven:Acht:Negen:Tien:Elf:Twaalf} van de {@source.expectedEvaluators|words:nul:één:twee:drie:vier:vijf:zes:zeven:acht:negen:tien:elf:twaalf} beoordelaars hebben hun scores ingevuld',
			'De beoordelaars hebben hun scores ingevuld',
		])
		expect(item.doneWhen).toEqual({
			field: '@source.awaitingEvaluators',
			op: 'eq',
			value: 0,
		})
	})

	it('reads only answers the matrix gives', () => {
		const php = fs.readFileSync(
			path.join(ROOT, 'lib/Service/Scoring/EvaluationMatrix.php'),
			'utf8',
		)
		const named = JSON.stringify(stages)
			.match(/@source\.[A-Za-z]+/g)
			.map((token) => token.slice('@source.'.length))
		for (const key of new Set(named)) {
			expect(php, key).toContain(`'${key}' =>`)
		}
	})
})
