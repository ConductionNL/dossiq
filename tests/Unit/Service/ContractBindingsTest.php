<?php

/**
 * Unit test for ContractBindings.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\ContractBindings;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * Every Kernel contract is aliased once, to a class that implements it.
 *
 * @covers \OCA\Dossiq\Service\ContractBindings
 */
class ContractBindingsTest extends TestCase {

	/**
	 * One registration pass aliases every contract exactly once, to its implementation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function testEveryContractIsAliasedOnceToItsImplementation(): void {
		$aliases = [];
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			callback: function (string $alias, string $target) use (&$aliases): void {
				$aliases[] = [$alias, $target];
			}
		);

		(new ContractBindings())->register(context: $context);

		$this->assertCount(
			expectedCount: 464,
			haystack: $aliases,
			message: 'every contract of the former call list is still bound'
		);

		$contracts = array_column(array: $aliases, column_key: 0);
		$this->assertSame(
			expected: array_values(array: array_unique(array: $contracts)),
			actual: $contracts,
			message: 'no contract is bound twice'
		);

		foreach ($aliases as [$contract, $implementation]) {
			$this->assertTrue(
				condition: interface_exists(interface: $contract),
				message: $contract . ' is an interface'
			);
			$this->assertTrue(
				condition: is_a(object_or_class: $implementation, class: $contract, allow_string: true),
				message: $implementation . ' implements ' . $contract
			);
		}
	}//end testEveryContractIsAliasedOnceToItsImplementation()
}//end class
