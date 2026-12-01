<?php

/**
 * The ZGW scope flags of a write and of its business rules have no default.
 *
 * @category Test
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
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Kernel\Contracts\ZgwBusinessRulesServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Service\ZgwService;
use PHPUnit\Framework\TestCase;
use ReflectionParameter;

/**
 * A defaulted geforceerd-bijwerken flag let a plain call write into a closed
 * case as if the consumer held the scope, and a defaulted partial flag made a
 * PUT of every call that forgot it; with no default, every caller says which.
 *
 * @coversNothing
 */
class ZgwScopeFlagsArePassedTest extends TestCase {

	/**
	 * Each argument, on the contract and on the class behind it.
	 *
	 * @return array<string, array{0: class-string, 1: string, 2: string}>
	 */
	public static function arguments(): array {
		$rows = [];
		$flags = [
			'handleCreate' => ['caseClosed', 'hasForceer'],
			'handleUpdate' => ['partial', 'parentZtDraft', 'caseClosed', 'hasForceer'],
			'handleDestroy' => ['parentZtDraft', 'caseClosed', 'hasForceer'],
		];
		foreach ($flags as $method => $names) {
			foreach ($names as $name) {
				$rows["$method $name, contract"] = [ZgwServiceInterface::class, $method, $name];
				$rows["$method $name, service"] = [ZgwService::class, $method, $name];
			}
		}

		$validate = ['existingObject', 'objectService', 'mappingConfig', 'parentCaseTypeDraft', 'caseClosed', 'hasGeforceerd'];
		foreach ($validate as $name) {
			$rows["validate $name, contract"] = [ZgwBusinessRulesServiceInterface::class, 'validate', $name];
			$rows["validate $name, service"] = [ZgwBusinessRulesService::class, 'validate', $name];
		}

		return $rows;
	}//end arguments()

	/**
	 * The argument is required.
	 *
	 * @param class-string $class  The class or contract.
	 * @param string       $method The method.
	 * @param string       $name   The argument.
	 *
	 * @return void
	 *
	 * @dataProvider arguments
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function testTheArgumentHasNoDefault(string $class, string $method, string $name): void {
		$parameter = new ReflectionParameter(function: [$class, $method], param: $name);

		$this->assertFalse(condition: $parameter->isOptional(), message: "$class::$method() \$$name must be passed");
	}//end testTheArgumentHasNoDefault()
}//end class
