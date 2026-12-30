<?php

/**
 * The recycle bin's two boolean arguments have no default, so every caller says what it means.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Recycle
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Recycle;

use OCA\Dossiq\Kernel\Contracts\CaseDestructionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRecycleServiceInterface;
use OCA\Dossiq\Service\Recycle\CaseDestructionService;
use OCA\Dossiq\Service\Recycle\CaseRecycleService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionParameter;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * A defaulted flag lets a plain call waive the recovery window or widen the
 * deleted-case lens without saying so; with no default, it cannot.
 *
 */
#[CoversNothing]
class RecycleFlagsArePassedTest extends TestCase {

	/**
	 * Each flag, on the contract and on the service behind it.
	 *
	 * @return array<string, array{0: class-string, 1: string, 2: string}>
	 */
	public static function flags(): array {
		return [
			'destroy waiveWindow, contract' => [CaseDestructionServiceInterface::class, 'destroy', 'waiveWindow'],
			'destroy waiveWindow, service' => [CaseDestructionService::class, 'destroy', 'waiveWindow'],
			'deletedCases isAdmin, contract' => [CaseRecycleServiceInterface::class, 'deletedCases', 'isAdmin'],
			'deletedCases isAdmin, service' => [CaseRecycleService::class, 'deletedCases', 'isAdmin'],
			'deletedCases forUser, contract' => [CaseRecycleServiceInterface::class, 'deletedCases', 'forUser'],
			'deletedCases forUser, service' => [CaseRecycleService::class, 'deletedCases', 'forUser'],
		];
	}//end flags()

	/**
	 * The argument is required.
	 *
	 * @param class-string $class The class or contract.
	 * @param string $method The method.
	 * @param string $name The argument.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[DataProvider('flags')]
	public function testTheArgumentHasNoDefault(string $class, string $method, string $name): void {
		$parameter = new ReflectionParameter(function: [$class, $method], param: $name);

		$this->assertFalse(condition: $parameter->isOptional(), message: "$class::$method() \$$name must be passed");
	}//end testTheArgumentHasNoDefault()
}//end class
