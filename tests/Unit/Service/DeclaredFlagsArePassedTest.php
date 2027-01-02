<?php

/**
 * The declared boolean arguments of a handover, a caseload release and a delivery status have no default.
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

use OCA\Dossiq\Kernel\Contracts\BerichtenboxServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseReassignmentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTransferServiceInterface;
use OCA\Dossiq\Service\BerichtenboxService;
use OCA\Dossiq\Service\CaseReassignmentService;
use OCA\Dossiq\Service\CaseTransferService;
use OCA\Dossiq\Service\Transfer\InternalHandover;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionParameter;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * A defaulted flag lets a plain call commit a caseload release, drop the Awb
 * 2:3 doorzending declaration or record a simulated letter as real without
 * saying so; with no default, every caller says which.
 *
 */
#[CoversNothing]
class DeclaredFlagsArePassedTest extends TestCase {

	/**
	 * Each argument, on the contract and on the class behind it.
	 *
	 * @return array<string, array{0: class-string, 1: string, 2: string}>
	 */
	public static function arguments(): array {
		return [
			'handToTeam doorzending, contract' => [CaseTransferServiceInterface::class, 'handToTeam', 'doorzending'],
			'handToTeam doorzending, service' => [CaseTransferService::class, 'handToTeam', 'doorzending'],
			'initiate doorzending, handover' => [InternalHandover::class, 'initiate', 'doorzending'],
			'releaseCaseload commit, contract' => [CaseReassignmentServiceInterface::class, 'releaseCaseload', 'commit'],
			'releaseCaseload commit, service' => [CaseReassignmentService::class, 'releaseCaseload', 'commit'],
			'releaseCaseload filter, service' => [CaseReassignmentService::class, 'releaseCaseload', 'filter'],
			'releaseCaseload actorId, service' => [CaseReassignmentService::class, 'releaseCaseload', 'actorId'],
			'recordDeliveryStatus simulated, contract' => [BerichtenboxServiceInterface::class, 'recordDeliveryStatus', 'simulated'],
			'recordDeliveryStatus simulated, service' => [BerichtenboxService::class, 'recordDeliveryStatus', 'simulated'],
			'recordDeliveryStatus lastError, service' => [BerichtenboxService::class, 'recordDeliveryStatus', 'lastError'],
		];
	}//end arguments()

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
	#[DataProvider('arguments')]
	public function testTheArgumentHasNoDefault(string $class, string $method, string $name): void {
		$parameter = new ReflectionParameter(function: [$class, $method], param: $name);

		$this->assertFalse(condition: $parameter->isOptional(), message: "$class::$method() \$$name must be passed");
	}//end testTheArgumentHasNoDefault()
}//end class
