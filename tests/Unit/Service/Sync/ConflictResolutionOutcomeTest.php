<?php

/**
 * Tests for ConflictResolutionOutcome: a refusal is built with the constructor and carries its message.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Sync;

use OCA\Dossiq\Service\Sync\ConflictResolutionOutcome;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Tests for ConflictResolutionOutcome.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ConflictResolutionOutcomeTest extends TestCase {

	/**
	 * A refusal reads back its status and its message under `message`.
	 *
	 * @return void
	 */
	public function testARefusalCarriesItsStatusAndMessage(): void {
		$outcome = new ConflictResolutionOutcome(status: 409, body: ['message' => 'Dit conflict is al opgelost.']);

		$this->assertSame(expected: 409, actual: $outcome->status);
		$this->assertSame(expected: ['message' => 'Dit conflict is al opgelost.'], actual: $outcome->body);
	}//end testARefusalCarriesItsStatusAndMessage()

	/**
	 * The outcome has no static method, so no caller reaches it statically.
	 *
	 * @return void
	 */
	public function testTheOutcomeHasNoStaticMethod(): void {
		$static = array_map(
			static fn (ReflectionMethod $method): string => $method->getName(),
			(new ReflectionClass(ConflictResolutionOutcome::class))->getMethods(ReflectionMethod::IS_STATIC)
		);

		$this->assertSame(expected: [], actual: $static);
	}//end testTheOutcomeHasNoStaticMethod()
}//end class
