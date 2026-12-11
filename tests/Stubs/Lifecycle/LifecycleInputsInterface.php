<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Lifecycle;

/**
 * What a listed edges-mode move asks for, per object (stub of OpenRegister's).
 */
interface LifecycleInputsInterface {

	/**
	 * The inputs the listed move asks for, or null to keep the declared ones.
	 *
	 * @param array<string, mixed> $object The object payload at its current state.
	 * @param string               $action The edge id.
	 * @param string               $userId The reader, '' when no user is signed in.
	 *
	 * @return list<array{field: string, required?: bool, label?: string, options?: list<array{value: string, label: string}>}>|null
	 */
	public function inputsFor(array $object, string $action, string $userId): ?array;
}//end interface
