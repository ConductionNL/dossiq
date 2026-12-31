<?php

/**
 * Dossiq statutory deadline forecast.
 *
 * The end a new case's statutory term will have, worked out while the case
 * is being created, by the same resolution and the same count and roll the
 * term binding uses a moment later ({@see \OCA\Dossiq\Listener\DeadlineCaseCreatedListener}).
 * A case created with it already agrees with its term, so the term engine
 * does not have to save the case a second time to copy the date onto it.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use OCA\Dossiq\Exception\NoTermDefinitionException;
use OCA\Dossiq\Kernel\Contracts\CaseTypeSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeTermStartInterface;
use OCA\Dossiq\Kernel\Contracts\TermResolutionInterface;

/**
 * Forecasts the statutory deadline of a case that is being created.
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
class StatutoryDeadlineForecast {

	/**
	 * Constructor.
	 *
	 * @param TermStarts                    $starts        How a statutory term starts and where it ends.
	 * @param CaseTypeSlugResolverInterface $caseTypeSlugs Case-type uuid-to-slug resolver.
	 * @param TermResolutionInterface|null  $resolution    The case type's own term per organisation,
	 *                                                     service and priority, as the binding resolves it.
	 * @param IntakeTermStartInterface|null $intake        When the term starts, as the binding reads it.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function __construct(
		private readonly TermStarts $starts,
		private readonly CaseTypeSlugResolverInterface $caseTypeSlugs,
		private readonly ?TermResolutionInterface $resolution = null,
		private readonly ?IntakeTermStartInterface $intake = null,
	) {
	}//end __construct()

	/**
	 * The end date the statutory term of this case will have.
	 *
	 * Null when the case names no case type the binding could resolve. A
	 * case type without a definition refuses as the binding does, and the
	 * caller then creates the case without a forecast: the term engine
	 * copies the date as it always did.
	 *
	 * @param array<string, mixed> $case The case as it is about to be stored,
	 *                                   with its term start already stamped.
	 *
	 * @return string|null The end date, `Y-m-d`.
	 *
	 * @throws NoTermDefinitionException When the case type has no statutory term definition.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function forCase(array $case): ?string {
		$caseType = $this->caseTypeSlugOf(case: $case);
		if ($caseType === '') {
			return null;
		}

		$start = $this->starts->begin(
			caseId: '',
			start: [
				'caseType' => $caseType,
				'startDate' => $this->intake?->termStartFor(case: $case),
				'resolution' => $this->resolution?->resolve(caseType: $caseType, context: (new NewCaseTermContext())->contextFor(payload: $case)),
			]
		);

		return $this->starts->endDate(start: $start);
	}//end forCase()

	/**
	 * The slug of the case type the case names, or '' when it names none or
	 * one the binding cannot resolve.
	 *
	 * @param array<string, mixed> $case The case as it is about to be stored.
	 *
	 * @return string The case type slug, or ''.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	private function caseTypeSlugOf(array $case): string {
		$caseTypeRef = trim((string)($case['caseType'] ?? ''));
		if ($caseTypeRef === '') {
			return '';
		}

		return $this->caseTypeSlugs->toSlug(reference: $caseTypeRef);
	}//end caseTypeSlugOf()
}//end class
