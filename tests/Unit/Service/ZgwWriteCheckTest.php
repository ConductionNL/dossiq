<?php

/**
 * A ZGW write check is built with the four facts every write has, and the rules take it whole.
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Kernel\Contracts\ZgwBusinessRulesServiceInterface;
use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Service\ZgwWriteCheck;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The check carries the write; the scope flags are facts on it, not arguments with a default.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\ZgwWriteCheck::class)]
class ZgwWriteCheckTest extends TestCase {

	/**
	 * The constructor sets the API group, the resource, the action and the body; the rest keeps its unset value.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testTheConstructorSetsTheFourFactsOfAWrite(): void {
		$write = new ZgwWriteCheck(zgwApi: 'zaken', resource: 'statussen', action: 'create', body: ['zaak' => 'z-1']);

		$this->assertSame(
			expected: ['zaken', 'statussen', 'create', ['zaak' => 'z-1'], null, null, null, null, null, true],
			actual: [
				$write->zgwApi,
				$write->resource,
				$write->action,
				$write->body,
				$write->existingObject,
				$write->objectService,
				$write->mappingConfig,
				$write->parentCaseTypeDraft,
				$write->caseClosed,
				$write->hasGeforceerd,
			]
		);
	}//end testTheConstructorSetsTheFourFactsOfAWrite()

	/**
	 * The contract and the service take the check as their one argument.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testValidateTakesTheCheckWhole(): void {
		foreach ([ZgwBusinessRulesServiceInterface::class, ZgwBusinessRulesService::class] as $class) {
			$parameters = (new ReflectionMethod(objectOrMethod: $class, method: 'validate'))->getParameters();

			$this->assertCount(expectedCount: 1, haystack: $parameters, message: $class);
			$this->assertSame(expected: ZgwWriteCheck::class, actual: (string) $parameters[0]->getType(), message: $class);
		}
	}//end testValidateTakesTheCheckWhole()
}//end class
