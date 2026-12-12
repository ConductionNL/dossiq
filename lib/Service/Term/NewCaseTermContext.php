<?php

/**
 * Dossiq new case term context.
 *
 * The values a new case's term is resolved by. Shared by the term binding
 * and the deadline forecast, so the two resolve the same term.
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

use OCA\Dossiq\Service\Support\ReferencedUuid;

/**
 * The resolution context of a new case's term.
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
final class NewCaseTermContext {

	/**
	 * The organisation, service, priority, case type and the case itself.
	 *
	 * One case type can carry a term per participating organisation, per
	 * service and per priority, and a definition's `whenCase` reads the
	 * case's own fields.
	 *
	 * @param array<string, mixed> $payload The case payload.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function contextFor(array $payload): array {
		$referenced = new ReferencedUuid();

		return [
			'organisation' => $referenced->inReference(value: ($payload['competentAuthority'] ?? null)),
			'service' => $referenced->inReference(value: ($payload['procedureType'] ?? null)),
			'priority' => $referenced->inReference(value: ($payload['priority'] ?? null)),
			'caseTypeId' => $referenced->inReference(value: ($payload['caseType'] ?? null)),
			'case' => $payload,
		];
	}//end contextFor()
}//end class
