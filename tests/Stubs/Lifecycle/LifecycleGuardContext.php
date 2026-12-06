<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * What a transition guard judges (stub of OpenRegister's).
 */
final class LifecycleGuardContext {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $object The incoming data.
	 * @param ObjectEntity         $stored The object as stored.
	 * @param string               $action The transition action.
	 * @param string               $userId The caller.
	 */
	public function __construct(
		public readonly array $object,
		public readonly ObjectEntity $stored,
		public readonly string $action,
		public readonly string $userId,
	) {
	}//end __construct()

	/**
	 * The stored object's uuid.
	 *
	 * @return string
	 */
	public function uuid(): string {
		return (string)$this->stored->getUuid();
	}//end uuid()

	/**
	 * The stored object's data.
	 *
	 * @return array<string, mixed>
	 */
	public function storedData(): array {
		return ($this->stored->getObject() ?? []);
	}//end storedData()
}//end class
