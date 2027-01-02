<?php

/**
 * Dossiq finding recorder.
 *
 * A finding is its own record on a case: the verdict a worker reaches and
 * the motivation for it. The case type declares the verdicts its workers
 * choose from (`findingVerdicts`); a verdict it does not declare is refused.
 * Recording a finding neither closes the case nor sets its result, which is
 * still picked at close, and a later finding leaves the earlier ones in place.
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
 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Finding;

use InvalidArgumentException;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\FindingRecorderInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\CaseRegisterReads;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\L10N\IFactory;
use Override;
use RuntimeException;

/**
 * Record a finding on a case, with a verdict its case type declares.
 *
 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
 */
class FindingRecorder implements FindingRecorderInterface {
	use SearchesObjects;

	/**
	 * The schema a finding is stored in.
	 */
	public const SCHEMA = 'finding';

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Register, schema keys and the object service.
	 * @param ITimeFactory    $timeFactory     The clock.
	 * @param IFactory        $l10nFactory     The language the verdict's label is read in.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly ITimeFactory $timeFactory,
		private readonly IFactory $l10nFactory,
	) {
	}//end __construct()

	/**
	 * Record a finding on a case.
	 *
	 * @param string $caseId     The case uuid.
	 * @param string $verdict    The key of one of the case type's findingVerdicts.
	 * @param string $motivation Why the worker reached this verdict.
	 * @param string $recordedBy The user who records it.
	 *
	 * @return array<string, mixed> The stored finding.
	 *
	 * @throws InvalidArgumentException When the verdict is not declared or the motivation is empty.
	 * @throws RuntimeException When the case cannot be read or the register refuses the write.
	 *
	 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
	 */
	#[Override]
	public function record(string $caseId, string $verdict, string $motivation, string $recordedBy): array {
		$motivation = self::requiredMotivation(motivation: $motivation);
		$reads         = new CaseRegisterReads(settingsService: $this->settingsService);
		$objectService = $reads->objectService();
		$caseType      = $reads->caseTypeOf(location: [$objectService, AppIdentity::REGISTER_SLUG], caseId: $caseId) ?? [];
		$declared      = $this->declaredVerdict(caseType: $caseType, verdict: trim($verdict));

		$finding = [
			'case'         => $caseId,
			'verdict'      => (string)$declared['key'],
			'verdictLabel' => $this->labelOf(label: $declared['label'] ?? null, fallback: (string)$declared['key']),
			'motivation'   => $motivation,
			'recordedBy'   => $recordedBy,
		];

		return $this->store(objectService: $objectService, finding: $finding);
	}//end record()

	/**
	 * The motivation, trimmed; a finding without one is refused.
	 *
	 * @param string $motivation Why the worker reached the verdict.
	 *
	 * @return string The trimmed motivation.
	 *
	 * @throws InvalidArgumentException When the motivation is empty.
	 *
	 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
	 */
	private static function requiredMotivation(string $motivation): string {
		$motivation = trim($motivation);
		if ($motivation === '') {
			throw new InvalidArgumentException('Write the motivation for the verdict.');
		}

		return $motivation;
	}//end requiredMotivation()

	/**
	 * Save a finding, stamped with the moment it is recorded.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $finding       The finding without its `recordedAt`.
	 *
	 * @return array<string, mixed> The stored finding.
	 *
	 * @throws RuntimeException When the register refuses the write.
	 *
	 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
	 */
	private function store(object $objectService, array $finding): array {
		$stored = $this->saveObjectAsArray(
			objectService: $objectService,
			write: new ObjectWrite(
				register: AppIdentity::REGISTER_SLUG,
				schema: self::SCHEMA,
				object: ($finding + ['recordedAt' => $this->timeFactory->getDateTime()->format(DATE_ATOM)])
			)
		);
		if ($stored === null) {
			throw new RuntimeException('The register stored no finding.');
		}

		return $stored;
	}//end store()

	/**
	 * The verdicts the case's type offers, read as the reader reads them, and the findings the case holds, newest first.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array{verdicts: list<array{key: string, label: string}>, findings: list<array<string, mixed>>}
	 *
	 * @throws RuntimeException When the case cannot be read.
	 *
	 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
	 */
	#[Override]
	public function findingsFor(string $caseId): array {
		$reads         = new CaseRegisterReads(settingsService: $this->settingsService);
		$objectService = $reads->objectService();
		$caseType      = $reads->caseTypeOf(location: [$objectService, AppIdentity::REGISTER_SLUG], caseId: $caseId) ?? [];

		$verdicts = [];
		foreach ((array)($caseType['findingVerdicts'] ?? []) as $declared) {
			$declared = (array)$declared;
			$key      = trim((string)($declared['key'] ?? ''));
			if ($key !== '') {
				$verdicts[] = ['key' => $key, 'label' => $this->labelOf(label: $declared['label'] ?? null, fallback: $key)];
			}
		}

		$findings = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: AppIdentity::REGISTER_SLUG,
			schema: self::SCHEMA,
			filters: ['case' => $caseId]
		);
		usort($findings, static fn (array $left, array $right): int => strcmp((string)($right['recordedAt'] ?? ''), (string)($left['recordedAt'] ?? '')));

		return ['verdicts' => $verdicts, 'findings' => $findings];
	}//end findingsFor()

	/**
	 * The case type's declared verdict with this key.
	 *
	 * @param array<string, mixed> $caseType The case type.
	 * @param string               $verdict  The verdict's key.
	 *
	 * @return array<string, mixed> The declared verdict.
	 *
	 * @throws InvalidArgumentException When the case type does not declare it.
	 */
	private function declaredVerdict(array $caseType, string $verdict): array {
		foreach ((array)($caseType['findingVerdicts'] ?? []) as $declared) {
			if (is_array($declared) === true && $verdict !== '' && (string)($declared['key'] ?? '') === $verdict) {
				return $declared;
			}
		}

		throw new InvalidArgumentException('Choose one of the verdicts this case type offers.');
	}//end declaredVerdict()

	/**
	 * A declared label in the reader's language: that language, then Dutch, then the first one given.
	 *
	 * @param mixed  $label    A string, or a label per language.
	 * @param string $fallback What to read when no label is given.
	 *
	 * @return string
	 */
	private function labelOf(mixed $label, string $fallback): string {
		if (is_string($label) === true && $label !== '') {
			return $label;
		}

		if (is_array($label) === false) {
			return $fallback;
		}

		return ($this->textInReaderLanguage(label: $label) ?? $this->firstText(label: $label, fallback: $fallback));
	}//end labelOf()

	/**
	 * The text of a translated label in the reader's language, else its base language, else Dutch.
	 *
	 * @param array<array-key, mixed> $label The label, by language.
	 *
	 * @return string|null The text, or null when none of those languages has one.
	 */
	private function textInReaderLanguage(array $label): ?string {
		$language = $this->l10nFactory->findLanguage(AppIdentity::APP_ID);
		$base     = explode('_', str_replace('-', '_', $language))[0];
		foreach ([$language, $base, 'nl'] as $key) {
			if (is_string($label[$key] ?? null) === true && $label[$key] !== '') {
				return $label[$key];
			}
		}

		return null;
	}//end textInReaderLanguage()

	/**
	 * The first non-empty text of a translated label, or the fallback when it holds none.
	 *
	 * @param array<array-key, mixed> $label    The label per language.
	 * @param string                  $fallback What to answer when no language has text.
	 *
	 * @return string
	 */
	private function firstText(array $label, string $fallback): string {
		$first = array_values(array_filter($label, static fn (mixed $value): bool => is_string($value) && $value !== ''));
		return (string)($first[0] ?? $fallback);
	}//end firstText()
}//end class
