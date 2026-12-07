<?php

/**
 * Dossiq: the letter that answers a finding.
 *
 * A case type MAY declare the letter that follows its verdict
 * (`findingLetter`): a Filinq template by slug and namespace, the name of the
 * block the template reads, and which case field fills each key of that
 * block. The finding fills the verdict, its label and the motivation; the
 * letter is dated today and signed by whoever approved the verdict. When the
 * case type asks for approval, the letter waits for it, and a finding gets
 * one letter. The complaint type declares Filinq's "Antwoord op klacht"
 * (board DqComplaints, step 5 Antwoordbrief). Nothing here names a
 * procedure: the case type carries the procedure.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Finding
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Finding;

use InvalidArgumentException;
use OCA\Dossiq\Kernel\Contracts\CaseDocumentGenerationServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Defaults;
use RuntimeException;

/**
 * Write the letter a case type declares for an approved finding, and file it on the case.
 *
 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
 */
class FindingLetter {

	/**
	 * Constructor.
	 *
	 * @param FindingOnCase                          $findings  The finding with its case and case type.
	 * @param CaseDocumentGenerationServiceInterface $documents Asks Filinq for the letter and files it.
	 * @param ITimeFactory                           $clock     The letter's date.
	 * @param Defaults                               $defaults  The organisation's name, as the instance is themed.
	 */
	public function __construct(
		private readonly FindingOnCase $findings,
		private readonly CaseDocumentGenerationServiceInterface $documents,
		private readonly ITimeFactory $clock,
		private readonly Defaults $defaults,
	) {
	}//end __construct()

	/**
	 * Write the letter for a finding and file it on the case.
	 *
	 * @param string $caseId    The case uuid.
	 * @param string $findingId The finding uuid.
	 *
	 * @return array<string, mixed> The stored finding, naming the letter.
	 *
	 * @throws InvalidArgumentException When the case type declares no letter, the verdict waits for
	 *                                  approval, the letter was made already, or Filinq refused it.
	 * @throws RuntimeException When the case cannot be read or the register refuses the write.
	 *
	 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
	 */
	public function write(string $caseId, string $findingId): array {
		$read    = $this->findings->read(caseId: $caseId, findingId: $findingId);
		$letter  = $this->declaredLetter(caseType: $read['caseType']);
		$finding = $read['finding'];
		$this->assertDue(caseType: $read['caseType'], finding: $finding);

		$result = $this->documents->generateFromFilinqSlug(
			caseId: $caseId,
			template: $letter['template'],
			data: [$letter['block'] => $this->block(letter: $letter, case: $read['case'], finding: $finding)]
		);
		if ($result->succeeded === false) {
			throw new InvalidArgumentException('The letter could not be made: ' . (string)$result->error);
		}

		return $this->findings->write(
			findingId: $findingId,
			changes: [
				'letter'   => (string)($result->data['informatieobject'] ?? ''),
				'letterAt' => $this->clock->getDateTime()->format(DATE_ATOM),
			]
		);
	}//end write()

	/**
	 * The letter the case type declares.
	 *
	 * @param array<string, mixed> $caseType The case type.
	 *
	 * @return array{template: array{slug: string, namespace: string}, block: string, fields: array<string, mixed>}
	 *
	 * @throws InvalidArgumentException When it declares none.
	 */
	private function declaredLetter(array $caseType): array {
		$declared = $caseType['findingLetter'] ?? null;
		if (is_array($declared) === false) {
			$declared = [];
		}

		$template = (array)($declared['template'] ?? []);
		$slug     = trim((string)($template['slug'] ?? ''));
		if ($slug === '') {
			throw new InvalidArgumentException('This case type writes no letter from its verdict.');
		}

		$block = trim((string)($declared['block'] ?? ''));
		if ($block === '') {
			$block = 'finding';
		}

		return [
			'template' => ['slug' => $slug, 'namespace' => trim((string)($template['namespace'] ?? ''))],
			'block'    => $block,
			'fields'   => (array)($declared['fields'] ?? []),
		];
	}//end declaredLetter()

	/**
	 * Refuse a letter that is not due: the verdict waits for approval, or
	 * its letter was made already.
	 *
	 * @param array<string, mixed> $caseType The case type.
	 * @param array<string, mixed> $finding  The finding.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is not due.
	 */
	private function assertDue(array $caseType, array $finding): void {
		if ($this->findings->approvingRole(caseType: $caseType) !== '' && trim((string)($finding['approvedAt'] ?? '')) === '') {
			throw new InvalidArgumentException('The verdict is not approved yet.');
		}

		if (trim((string)($finding['letterAt'] ?? '')) !== '') {
			throw new InvalidArgumentException('The letter for this verdict is made already.');
		}
	}//end assertDue()

	/**
	 * The block the template reads: each declared key from the first case
	 * field that holds a value, then the verdict, the date and the signatory.
	 *
	 * @param array{fields: array<string, mixed>} $letter  The declared letter.
	 * @param array<string, mixed>                $case    The case.
	 * @param array<string, mixed>                $finding The finding.
	 *
	 * @return array<string, mixed>
	 */
	private function block(array $letter, array $case, array $finding): array {
		$block = [];
		foreach ($letter['fields'] as $key => $fields) {
			$block[(string)$key] = $this->firstValue(case: $case, fields: (array)$fields);
		}

		return array_merge(
			$block,
			[
				'verdict'      => (string)($finding['verdict'] ?? ''),
				'verdictLabel' => (string)($finding['verdictLabel'] ?? ''),
				'motivation'   => (string)($finding['motivation'] ?? ''),
				'date'         => $this->clock->getDateTime()->format('Y-m-d'),
				'signatory'    => (string)($finding['approvedByName'] ?? ''),
				'organisation' => $this->defaults->getName(),
			]
		);
	}//end block()

	/**
	 * The first of these case fields that holds a value: a field of the case
	 * itself, else one of its answered properties.
	 *
	 * @param array<string, mixed> $case   The case.
	 * @param array<int, mixed>    $fields The field names, in order.
	 *
	 * @return string The value, or ''.
	 */
	private function firstValue(array $case, array $fields): string {
		foreach ($fields as $field) {
			$value = $case[(string)$field] ?? self::propertyOf(case: $case, name: (string)$field);
			if (is_scalar($value) === true && trim((string)$value) !== '') {
				return trim((string)$value);
			}
		}

		return '';
	}//end firstValue()

	/**
	 * One answered property of the case: a list of `{name, value}` entries,
	 * or a map by name.
	 *
	 * @param array<string, mixed> $case The case.
	 * @param string               $name The property's name.
	 *
	 * @return mixed The value, or null.
	 */
	private static function propertyOf(array $case, string $name): mixed {
		$properties = $case['properties'] ?? null;
		if (is_array($properties) === false) {
			return null;
		}

		if (array_is_list($properties) === false) {
			return ($properties[$name] ?? null);
		}

		foreach ($properties as $entry) {
			if (is_array($entry) === true && ($entry['name'] ?? null) === $name) {
				return ($entry['value'] ?? null);
			}
		}

		return null;
	}//end propertyOf()
}//end class
