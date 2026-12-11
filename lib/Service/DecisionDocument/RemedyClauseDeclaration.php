<?php

/**
 * The remedy open against a case type's decisions, declared once.
 *
 * A besluit has to say how to object to it: what you may lodge, within how
 * long, and with whom. Today that sentence lives in whichever document template
 * somebody last edited, which means a change in the law is forty template edits
 * and a guess about which ones were missed.
 *
 * 🔑 SO THE CASE TYPE DECLARES IT AND THE DOCUMENT PRINTS IT (D-4). Two case
 * types sharing one template print different terms, because the term is the
 * case type's and not the template's, and a change in the law is one
 * configuration change.
 *
 * 🔴 AN ABSENT DECLARATION IS NOT A DEFAULT CLAUSE. It warns at publication and
 * names the case type. Filling in six weeks and a bezwaar because that is
 * usually right would print a clause nobody chose onto a decision somebody has
 * to act on, and there would be nothing anywhere saying it was a guess.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\Dossiq\Service\Support\StoredArray;
use OCA\Dossiq\Service\Term\RemedyExpiryActs;
use OCP\IL10N;

/**
 * Reads the remedy a case type declares, and writes the clause its decisions print.
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */
class RemedyClauseDeclaration {

	/**
	 * Constructor.
	 *
	 * @param IL10N           $l10n Words the publication warning in the reader's language.
	 * @param LanguageMapText $text A translatable title or name as one string.
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly LanguageMapText $text = new LanguageMapText(),
	) {
	}//end __construct()

	/**
	 * The case type property holding the declaration.
	 *
	 * @var string
	 */
	public const DECLARATION = 'remedy';

	/**
	 * The kinds this app knows how to write a sentence for.
	 *
	 * A kind outside this list is printed literally rather than refused: a
	 * bestuursorgaan with a remedy nobody here anticipated should still get its
	 * clause on the decision, and a refusal would take the whole decision down
	 * over a word.
	 *
	 * @var array<string, array{verb: string, english: string}>
	 */
	private const KINDS = [
		'bezwaar' => ['verb' => 'bezwaar maken', 'english' => 'lodge an objection'],
		'beroep' => ['verb' => 'beroep instellen', 'english' => 'appeal'],
		'zienswijze' => ['verb' => 'een zienswijze indienen', 'english' => 'submit a view'],
	];

	/**
	 * Whether a case type declares a remedy at all.
	 *
	 * Separate from {@see self::declarationFor()} because the two answer
	 * different questions: this one is what publication warns about, and that
	 * one is what the document prints.
	 *
	 * @param array<string, mixed> $caseType The effective case type row.
	 *
	 * @return bool True when a kind, a term and a body are all named.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md#requirement-the-remedy-clause-is-declared-on-the-case-type-and-printed-req-dec-03
	 */
	public function isDeclared(array $caseType): bool {
		$declaration = $this->declarationFor(caseType: $caseType);

		return ($declaration['kind'] !== '' && $declaration['termDays'] > 0 && $declaration['body'] !== '');
	}//end isDeclared()

	/**
	 * The declaration on a case type, normalised.
	 *
	 * @param array<string, mixed> $caseType The effective case type row.
	 *
	 * @return array{kind: string, termDays: int, body: string, enabled: bool, caseType: string, id: string, label: string,
	 *               description: string, onExpiry: array<int, string>}
	 *         The declaration;
	 *         `caseType` is the case type a lodged remedy opens, '' when none is named;
	 *         `onExpiry` the acts the term core runs when the remedy term runs out, from the closed list.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md#requirement-the-remedy-clause-is-declared-on-the-case-type-and-printed-req-dec-03
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function declarationFor(array $caseType): array {
		$declared = (new StoredArray())->from(value: ($caseType[self::DECLARATION] ?? null));

		return [
			'kind' => strtolower(trim((string)($declared['kind'] ?? ''))),
			'termDays' => max(0, (int)($declared['termDays'] ?? 0)),
			'body' => trim((string)($declared['body'] ?? '')),
			'enabled' => (($declared['enabled'] ?? true) !== false),
			'caseType' => trim((string)($declared['caseType'] ?? '')),
			'id' => trim((string)($declared['id'] ?? '')),
			'label' => trim((string)($declared['label'] ?? '')),
			'description' => trim((string)($declared['description'] ?? '')),
			'onExpiry' => $this->expiryActs(declared: ($declared['onExpiry'] ?? null)),
		];
	}//end declarationFor()

	/**
	 * The declared expiry acts that are in the closed list, in declared order, once each.
	 *
	 * @param mixed $declared The declared `onExpiry`.
	 *
	 * @return array<int, string> The acts.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
	 */
	private function expiryActs(mixed $declared): array {
		if (is_array($declared) === false) {
			return [];
		}

		$acts = [];
		foreach ($declared as $act) {
			if (is_string($act) === true) {
				$acts[] = trim($act);
			}
		}

		return array_values(array_unique(array_intersect($acts, RemedyExpiryActs::ACTS)));
	}//end expiryActs()

	/**
	 * How many days the remedy term runs, or 0 when none is declared.
	 *
	 * @param array<string, mixed> $caseType The effective case type row.
	 *
	 * @return int The term in days.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md#requirement-sending-a-decision-starts-the-remedy-term-req-dec-04
	 */
	public function termDaysFor(array $caseType): int {
		$declaration = $this->declarationFor(caseType: $caseType);
		if ($declaration['enabled'] === false) {
			return 0;
		}

		return $declaration['termDays'];
	}//end termDaysFor()

	/**
	 * The clause this case type's decisions print, in Dutch.
	 *
	 * Two sentences, because one sentence carrying a verb, a term and a body is
	 * the sentence people skim past. The first says they may act, the second
	 * says by when and where.
	 *
	 * @param array<string, mixed> $caseType The effective case type row.
	 *
	 * @return string The clause, '' when the case type declares no remedy.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md#requirement-the-remedy-clause-is-declared-on-the-case-type-and-printed-req-dec-03
	 */
	public function clauseFor(array $caseType): string {
		$declaration = $this->declarationFor(caseType: $caseType);
		if ($declaration['enabled'] === false || $this->isDeclared(caseType: $caseType) === false) {
			return '';
		}

		$verb = ($declaration['kind'] . ' indienen');
		if (array_key_exists($declaration['kind'], self::KINDS) === true) {
			$verb = self::KINDS[$declaration['kind']]['verb'];
		}

		return 'U kunt ' . $verb . ' tegen dit besluit. Doe dat binnen '
			. $declaration['termDays'] . ' dagen bij ' . $declaration['body'] . '.';
	}//end clauseFor()

	/**
	 * The same clause in English, for a decision written in English.
	 *
	 * A separate sentence rather than a translation of the Dutch one, for the
	 * reason the acknowledgement records: these are two letters, not one letter
	 * with branches.
	 *
	 * @param array<string, mixed> $caseType The effective case type row.
	 *
	 * @return string The clause, '' when the case type declares no remedy.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md#requirement-the-remedy-clause-is-declared-on-the-case-type-and-printed-req-dec-03
	 */
	public function clauseInEnglishFor(array $caseType): string {
		$declaration = $this->declarationFor(caseType: $caseType);
		if ($declaration['enabled'] === false || $this->isDeclared(caseType: $caseType) === false) {
			return '';
		}

		$verb = ('submit a ' . $declaration['kind']);
		if (array_key_exists($declaration['kind'], self::KINDS) === true) {
			$verb = self::KINDS[$declaration['kind']]['english'];
		}

		return 'You can ' . $verb . ' against this decision. Do that within '
			. $declaration['termDays'] . ' days, with ' . $declaration['body'] . '.';
	}//end clauseInEnglishFor()

	/**
	 * What publishing this case type should say out loud about the remedy.
	 *
	 * A warning and not a refusal: a case type whose decisions genuinely carry
	 * no remedy exists, and refusing would make it unpublishable. What must not
	 * happen is the clause going missing quietly, because a besluit that does
	 * not say how to object to it is one somebody cannot object to in time.
	 *
	 * @param array<string, mixed> $caseType The effective case type row.
	 *
	 * @return array<int, string> The warnings, empty when the declaration is complete.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md#requirement-the-remedy-clause-is-declared-on-the-case-type-and-printed-req-dec-03
	 */
	public function publicationWarnings(array $caseType): array {
		$declaration = $this->declarationFor(caseType: $caseType);
		if ($declaration['enabled'] === false) {
			return [];
		}

		if ($this->isDeclared(caseType: $caseType) === true) {
			return [];
		}

		$title = $this->text->textOf(value: ($caseType['title'] ?? null));
		if ($title === '') {
			$title = $this->l10n->t('this case type');
		}

		return [
			$this->l10n->t(
				'The decisions of %s declare no remedy, so they print no bezwaarclausule. Name the kind, '
				. 'the term in days and the body it is lodged with.',
				[$title]
			),
		];
	}//end publicationWarnings()
}//end class
