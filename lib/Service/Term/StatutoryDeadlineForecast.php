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

use OCA\Dossiq\Kernel\Contracts\CaseTypeSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeTermStartInterface;
use OCA\Dossiq\Kernel\Contracts\TermResolutionInterface;
use OCA\Dossiq\Service\Support\ReferencedUuid;
use Psr\Log\LoggerInterface;
use Throwable;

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
	 * @param LoggerInterface               $logger        Logger.
	 * @param TermResolutionInterface|null  $resolution    The case type's own term per organisation,
	 *                                                     service and priority, as the binding resolves it.
	 * @param IntakeTermStartInterface|null $intake        When the term starts, as the binding reads it.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function __construct(
		private readonly TermStarts $starts,
		private readonly CaseTypeSlugResolverInterface $caseTypeSlugs,
		private readonly LoggerInterface $logger,
		private readonly ?TermResolutionInterface $resolution = null,
		private readonly ?IntakeTermStartInterface $intake = null,
	) {
	}//end __construct()

	/**
	 * The resolution context of a new case's term.
	 *
	 * Which term a case gets: one case type can carry one per participating
	 * organisation, per service and per priority, and a definition's
	 * `whenCase` reads the case's own fields.
	 *
	 * @param array<string, mixed> $payload The case payload.
	 *
	 * @return array<string, mixed> The organisation, service, priority, case type and the case itself.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public static function contextOf(array $payload): array {
		$referenced = new ReferencedUuid();

		return [
			'organisation' => $referenced->inReference(value: ($payload['competentAuthority'] ?? null)),
			'service' => $referenced->inReference(value: ($payload['procedureType'] ?? null)),
			'priority' => $referenced->inReference(value: ($payload['priority'] ?? null)),
			'caseTypeId' => $referenced->inReference(value: ($payload['caseType'] ?? null)),
			'case' => $payload,
		];
	}//end contextOf()

	/**
	 * The end date the statutory term of this case will have.
	 *
	 * Null whenever the binding would not start a statutory term from a
	 * definition (no case type, no definition, a fixed closing date), and
	 * whenever anything cannot be read: the case is then created without a
	 * forecast and the term engine copies the date as it always did.
	 *
	 * @param array<string, mixed> $case The case as it is about to be stored,
	 *                                   with its term start already stamped.
	 *
	 * @return string|null The end date, `Y-m-d`.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function forCase(array $case): ?string {
		$caseTypeRef = trim((string)($case['caseType'] ?? ''));
		if ($caseTypeRef === '') {
			return null;
		}

		try {
			$caseType = $this->caseTypeSlugs->toSlug(reference: $caseTypeRef);
			if ($caseType === '') {
				return null;
			}

			$start = $this->starts->begin(
				caseId: '',
				start: [
					'caseType' => $caseType,
					'startDate' => $this->intake?->termStartFor(case: $case),
					'resolution' => $this->resolution?->resolve(caseType: $caseType, context: self::contextOf(payload: $case)),
				]
			);

			return $this->starts->endDate(start: $start);
		} catch (Throwable $e) {
			// No definition is the ordinary path for a case type without a
			// statutory term; anything else is left to the binding to report.
			$this->logger->debug(
				'Dossiq termijn: no statutory deadline forecast for a new case',
				['caseType' => $caseTypeRef, 'error' => $e->getMessage()]
			);

			return null;
		}//end try
	}//end forCase()
}//end class
