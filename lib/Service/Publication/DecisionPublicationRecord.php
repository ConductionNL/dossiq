<?php

/**
 * Dossiq Decision Publication Record
 *
 * The publication record a decision keeps (`wooPublication`): written when the
 * decision is published, marked when it is withdrawn, and saved on the decision
 * in the register it was read from.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Publication
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Publication;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Builds, marks and saves the publication record on a decision.
 *
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */
class DecisionPublicationRecord {

	/**
	 * The decision with its publication record, published now.
	 *
	 * @param array<string, mixed> $decision  The decision.
	 * @param array<string, mixed> $published The publication id (`publicationId`) and URL (`publicationUrl`).
	 * @param mixed                $category  The Woo category.
	 *
	 * @return array<string, mixed> The decision.
	 *
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function published(array $decision, array $published, mixed $category): array {
		$decision['wooPublication'] = [
			'publicationId' => $published['publicationId'],
			'publicationUrl' => $published['publicationUrl'],
			'status' => OutcomePublisher::STATUS_PUBLISHED,
			'category' => $category,
			'publishedAt' => date('c'),
		];

		return $decision;
	}//end published()

	/**
	 * The decision with its publication marked withdrawn, now.
	 *
	 * @param array<string, mixed> $decision The decision.
	 *
	 * @return array<string, mixed> The decision.
	 *
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function withdrawn(array $decision): array {
		$decision['wooPublication']['status'] = OutcomePublisher::STATUS_WITHDRAWN;
		$decision['wooPublication']['withdrawnAt'] = date('c');

		return $decision;
	}//end withdrawn()

	/**
	 * Save the decision in its register and schema.
	 *
	 * @param object               $objectService  OpenRegister's object service.
	 * @param array<string, mixed> $target         The `register`, `decisionSchema` and `decisionId`.
	 * @param array<string, mixed> $decision       The decision to save.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function save(object $objectService, array $target, array $decision): void {
		$objectService->saveObject(
			object: $decision,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $target['register'], schema: $target['decisionSchema']),
				uuid: $target['decisionId']
			)
		);
	}//end save()
}//end class
