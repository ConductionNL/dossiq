<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Starter;

/**
 * The seeded object a newer shipped version is offered for: where it lives and what the set now ships.
 *
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */
final class ShippedAdoptionTarget {
	/**
	 * Constructor.
	 *
	 * @param string               $targetSchema The object's schema slug.
	 * @param string               $objectsKey   The app config key naming that schema.
	 * @param string               $targetObject The object's id.
	 * @param string               $set          The set the newer version comes from.
	 * @param array<string, mixed> $newShipped   The object as the newer set ships it.
	 */
	public function __construct(
		public readonly string $targetSchema,
		public readonly string $objectsKey,
		public readonly string $targetObject,
		public readonly string $set,
		public readonly array $newShipped,
	) {
	}//end __construct()

	/**
	 * The row the adopter takes, keyed as it reads it.
	 *
	 * @return array{targetSchema: string, objectsKey: string, targetObject: string, set: string, newShipped: array<string, mixed>}
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	public function toRow(): array {
		return [
			'targetSchema' => $this->targetSchema,
			'objectsKey' => $this->objectsKey,
			'targetObject' => $this->targetObject,
			'set' => $this->set,
			'newShipped' => $this->newShipped,
		];
	}//end toRow()
}//end class
