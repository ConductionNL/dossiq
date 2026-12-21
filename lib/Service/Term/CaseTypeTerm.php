<?php

/**
 * The statutory term of a case type: its end and its one extension
 *
 * A case type's statutory term is a term like any other (one term engine,
 * Ruben 2026-10-09): its length and its extension come from the case type's
 * active term definition (for a Woo request `td-woo-verzoek`, Woo art. 4.4),
 * it counts from receipt and it is rolled by the Algemene termijnenwet. This
 * class keeps no clock of its own and names no procedure; the caller says
 * which case type and under which rule scope its refusals are published
 * (procedures-are-configuration-dossiq T11, C01).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-4
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md
 * @spec openspec/specs/woo-case-type/spec.md#requirement-woo-deadline-tracking-and-extension
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseTypeTermInterface;
use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\DeadlineExtensionService;
use Psr\Log\LoggerInterface;
use Override;

/**
 * The statutory term of a case type: its end and its one extension.
 *
 * @spec openspec/specs/woo-case-type/spec.md#requirement-woo-deadline-tracking-and-extension
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md
 */
class CaseTypeTerm implements CaseTypeTermInterface {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface               $logger      Logger
	 * @param CaseDateNormaliser            $dates       The one date write path.
	 * @param TermDefinitions|null          $definitions What the case type's term definition declares.
	 * @param DeadlineExtensionService|null $extensions  The one extension path, with its ceiling and its roll.
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-woo-deadline-tracking-and-extension
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly CaseDateNormaliser $dates,
		private readonly ?TermDefinitions $definitions = null,
		private readonly ?DeadlineExtensionService $extensions = null,
	) {
	}//end __construct()

	/**
	 * The end of a case type's statutory term for a receipt date, as the term engine counts it.
	 *
	 * @param string $caseType    The case type slug the term definition binds to.
	 * @param string $receiptDate ISO 8601 date of receipt (e.g. '2026-05-01').
	 * @param string $ruleScope   The prefix of the published refusal rules (e.g. 'woo').
	 *
	 * @return array{deadline: string, expectedResolution: string, processingPeriod: string}
	 *
	 * @throws \InvalidArgumentException When the receipt date cannot be read
	 * @throws RefusedException When no term definition is administered for the case type
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-woo-deadline-tracking-and-extension
	 */
	public function endFor(string $caseType, string $receiptDate, string $ruleScope='term'): array {
		$receipt    = $this->dates->parse($receiptDate, 'receiptDate');
		$definition = $this->definitionOf(caseType: $caseType, ruleScope: $ruleScope);
		$days       = (int)($definition['standardDurationDays'] ?? 0);
		$deadline   = $this->dates->formatCalendarDate(
			$this->definitions->endDateFor(start: $receipt, days: $days, definitie: $definition)
		);

		return [
			'deadline'           => $deadline,
			'expectedResolution' => $deadline,
			'processingPeriod'   => 'P'.$days.'D',
		];
	}//end endFor()

	/**
	 * The case type's administered term definition, or a refusal.
	 *
	 * @param string $caseType  The case type slug.
	 * @param string $ruleScope The prefix of the refusal rule.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RefusedException When none is administered
	 */
	private function definitionOf(string $caseType, string $ruleScope): array {
		$definition = $this->definitions?->activeFor(caseType: $caseType);
		if ($definition === null || $this->definitions === null) {
			throw new RefusedException(
				rule: $ruleScope.'-term-definition-missing',
				sentence: 'No term definition is set up for case type '.$caseType.', so its term cannot be counted.',
				status: RefusedException::STATUS_INDETERMINATE,
			);
		}

		return $definition;
	}//end definitionOf()

	/**
	 * Extend a case's statutory term once, by its case type's extension period.
	 *
	 * The length is the definition's `extensionCapacity` (for a Woo request
	 * two weeks, Woo art. 4.4 lid 2). The extension goes through the term
	 * engine on the case's statutory term: the new end is rolled there, the
	 * one-extension ceiling is the term definition's and is read from the
	 * term instance, and the case's deadline follows the term. The reason is
	 * the `verleng` event's rationale. Nothing is written onto the case here.
	 *
	 * @param string $caseType  The case type slug the term definition binds to.
	 * @param string $caseId    The case UUID.
	 * @param string $reason    Mandatory reason for the extension.
	 * @param string $ruleScope The prefix of the published refusal rules (e.g. 'woo').
	 *
	 * @return array<string, mixed> The new deadline, with `expectedResolution` kept as an alias
	 *
	 * @throws RefusedException When there is no term to extend, or the extension is refused
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-woo-deadline-tracking-and-extension
	 */
	#[Override]
	public function extendTermOfCase(string $caseType, string $caseId, string $reason, string $ruleScope='term'): array {
		$this->refuseWithoutReason(reason: $reason, ruleScope: $ruleScope);

		$definition = $this->definitionOf(caseType: $caseType, ruleScope: $ruleScope);
		$period     = $this->extensionPeriod(definition: $definition, caseType: $caseType, ruleScope: $ruleScope);

		// The ceiling (one extension) is the term engine's, and refuses with
		// 409 and its own rule. FROM THE ORIGINAL END, UNROLLED (Ruben,
		// 2026-10-09): the extension runs from the last day of the first term,
		// as counted, not from the day the Algemene termijnenwet moved it to;
		// the new end is then rolled.
		$extended = $this->extensions->extendStatutoryTermOfCase(
			caseId: $caseId,
			rationale: $reason,
			days: $period,
			baseOf: $this->countedEndOf(definition: $definition),
		);

		$this->logExtension(caseType: $caseType, caseId: $caseId, extended: $extended);

		return self::extensionAnswer(caseId: $caseId, reason: $reason, extended: $extended);
	}//end extendTermOfCase()

	/**
	 * Log the new end date an extension gave the case.
	 *
	 * @param string               $caseType The zaaktype slug.
	 * @param string               $caseId   The case.
	 * @param array<string, mixed> $extended What the term engine answered.
	 *
	 * @return void
	 */
	private function logExtension(string $caseType, string $caseId, array $extended): void {
		$deadline = (string)($extended['instance']['endDateCurrent'] ?? '');
		$this->logger->info(
			'Statutory term of '.$caseType.' case '.$caseId.' extended to '.$deadline,
			['app' => AppIdentity::APP_ID],
		);
	}//end logExtension()

	/**
	 * What an extension answers: the old and new deadline, the reason, the count and the notice.
	 *
	 * @param string               $caseId   The case uuid.
	 * @param string               $reason   The reason given.
	 * @param array<string, mixed> $extended The term engine's answer: `instance`, `previous` and an optional `notice`.
	 *
	 * @return array<string, mixed> The answer.
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-woo-deadline-tracking-and-extension
	 */
	private static function extensionAnswer(string $caseId, string $reason, array $extended): array {
		$term     = $extended['instance'];
		$deadline = (string)($term['endDateCurrent'] ?? '');

		return [
			'caseId'             => $caseId,
			'previousDeadline'   => $extended['previous'],
			'deadline'           => $deadline,
			'expectedResolution' => $deadline,
			'extensionReason'    => $reason,
			'countExtensions'    => (int)($term['countExtensions'] ?? 0),
			'extensionCount'     => (int)($term['countExtensions'] ?? 0),
			'termInstanceId'     => (string)($term['id'] ?? ''),
		] + (array)($extended['notice'] ?? []);
	}//end extensionAnswer()

	/**
	 * Refuse an extension without a reason.
	 *
	 * @param string $reason    The reason given.
	 * @param string $ruleScope The prefix of the refusal rule.
	 *
	 * @return void
	 *
	 * @throws RefusedException When the reason is blank
	 */
	private function refuseWithoutReason(string $reason, string $ruleScope): void {
		if (trim($reason) === '') {
			throw new RefusedException(
				rule: $ruleScope.'-extension-reason-missing',
				sentence: 'A reason is required to extend the term.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			);
		}
	}//end refuseWithoutReason()

	/**
	 * The days the term may be extended by, refused when none is declared or there is no term engine.
	 *
	 * @param array<string, mixed> $definition The term definition.
	 * @param string               $caseType   The case type slug.
	 * @param string               $ruleScope  The prefix of the refusal rule.
	 *
	 * @return integer
	 *
	 * @throws RefusedException When the term cannot be extended
	 */
	private function extensionPeriod(array $definition, string $caseType, string $ruleScope): int {
		$period = (int)($definition['extensionCapacity'] ?? 0);
		if ($period <= 0 || $this->extensions === null) {
			throw new RefusedException(
				rule: $ruleScope.'-extension-unavailable',
				sentence: 'The term of case type '.$caseType.' cannot be extended: no extension is declared, or the term engine is not available.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			);
		}

		return $period;
	}//end extensionPeriod()

	/**
	 * The counted (unrolled) end of a term instance, which the extension runs from.
	 *
	 * @param array<string, mixed> $definition The term definition.
	 *
	 * @return \Closure(array<string, mixed>): string
	 */
	private function countedEndOf(array $definition): \Closure {
		return fn (array $term): string => $this->dates->formatCalendarDate(
			$this->definitions->countedEndDateFor(
				start: $this->dates->parse((string)($term['startDate'] ?? ''), 'startDate'),
				days: (int)($definition['standardDurationDays'] ?? 0),
				definitie: $definition
			)
		);
	}//end countedEndOf()
}//end class
