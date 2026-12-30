<?php

/**
 * BelplanRoutingService Unit Tests
 *
 * Covers the deterministic KCC routing algorithm.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Kcc
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T06
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Kcc;

use OCA\Dossiq\Service\Kcc\BelplanRoutingService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Kcc\BelplanRoutingService::class)]
class BelplanRoutingServiceTest extends TestCase {
	private BelplanRoutingService $service;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = new BelplanRoutingService(
		);
	}//end setUp()

	/**
	 * @return void
	 */
	public function testGetActiveBelplanMatchesByTriggerNummer(): void {
		$belplannen = [
			['triggerNumber' => '+31201234567', 'name' => 'Amsterdam', 'isActive' => true],
			['triggerNumber' => '+31301234567', 'name' => 'Utrecht',   'isActive' => true],
		];

		$matched = $this->service->getActiveBelplan(
			phoneNumber: '+31 30 123 4567',
			belplannen: $belplannen
		);

		self::assertIsArray($matched);
		self::assertSame('Utrecht', $matched['name']);
	}//end testGetActiveBelplanMatchesByTriggerNummer()

	/**
	 * @return void
	 */
	public function testGetActiveBelplanSkipsInactive(): void {
		$belplannen = [
			['triggerNumber' => '+31201234567', 'name' => 'Amsterdam', 'isActive' => false],
			['triggerNumber' => '+31201234567', 'name' => 'Amsterdam-DR', 'isActive' => true],
		];

		$matched = $this->service->getActiveBelplan(
			phoneNumber: '+31201234567',
			belplannen: $belplannen
		);

		self::assertSame('Amsterdam-DR', $matched['name']);
	}//end testGetActiveBelplanSkipsInactive()

	/**
	 * @return void
	 */
	public function testGetActiveBelplanReturnsNullWhenNoMatch(): void {
		$matched = $this->service->getActiveBelplan(
			phoneNumber: '+31501234567',
			belplannen: [['triggerNumber' => '+31201234567', 'isActive' => true]]
		);

		self::assertNull($matched);
	}//end testGetActiveBelplanReturnsNullWhenNoMatch()

	/**
	 * @return void
	 */
	public function testResolveVaardigheidByNumericIndex(): void {
		$belplan = [
			'routingSteps' => [
				['label' => 'Omgevingsvergunning', 'vaardigheid' => 'omgevingsvergunning'],
				['label' => 'Bouwtoezicht',        'vaardigheid' => 'bouwtoezicht'],
			],
		];

		self::assertSame('omgevingsvergunning', $this->service->resolveVaardigheid($belplan, 1));
		self::assertSame('bouwtoezicht', $this->service->resolveVaardigheid($belplan, '2'));
	}//end testResolveVaardigheidByNumericIndex()

	/**
	 * @return void
	 */
	public function testResolveVaardigheidByLabel(): void {
		$belplan = [
			'routingSteps' => [
				['label' => 'Omgevingsvergunning', 'vaardigheid' => 'omgevingsvergunning'],
				['label' => 'Bouwtoezicht',        'vaardigheid' => 'bouwtoezicht'],
			],
		];

		self::assertSame(
			'bouwtoezicht',
			$this->service->resolveVaardigheid($belplan, 'Bouwtoezicht')
		);
	}//end testResolveVaardigheidByLabel()

	/**
	 * @return void
	 */
	public function testRouteCallPicksLowestQueueAvailableSpecialist(): void {
		$pool = [
			[
				'employeeId' => 'sp-1',
				'expertises' => ['bouwtoezicht'],
				'status' => 'beschikbaar',
				'currentQueueLength' => 3,
				'averageHandlingDuration' => 240,
			],
			[
				'employeeId' => 'sp-2',
				'expertises' => ['bouwtoezicht'],
				'status' => 'beschikbaar',
				'currentQueueLength' => 1,
				'averageHandlingDuration' => 300,
			],
		];

		$decision = $this->service->routeCall(vaardigheid: 'bouwtoezicht', pool: $pool);

		self::assertSame('sp-2', $decision['destinationSpecialistId']);
		self::assertFalse($decision['escalatieFlag']);
		self::assertSame(300, $decision['estimatedWaitTime']);
		self::assertSame(2, $decision['candidatePool']);
	}//end testRouteCallPicksLowestQueueAvailableSpecialist()

	/**
	 * @return void
	 */
	public function testRouteCallEscalatesWhenNoCandidates(): void {
		$pool = [
			['employeeId' => 'sp-x', 'expertises' => ['omgevingsvergunning'], 'status' => 'beschikbaar'],
		];

		$decision = $this->service->routeCall(vaardigheid: 'bouwtoezicht', pool: $pool);

		self::assertNull($decision['destinationSpecialistId']);
		self::assertTrue($decision['escalatieFlag']);
		self::assertSame(0, $decision['candidatePool']);
	}//end testRouteCallEscalatesWhenNoCandidates()

	/**
	 * @return void
	 */
	public function testRouteCallOverflowsWhenQueueExceedsThreshold(): void {
		$pool = [
			[
				'employeeId' => 'sp-1',
				'expertises' => ['bouwtoezicht'],
				'status' => 'in_gesprek',
				'currentQueueLength' => 7,
				'averageHandlingDuration' => 60,
			],
		];

		$decision = $this->service->routeCall(
			vaardigheid: 'bouwtoezicht',
			pool: $pool,
			overflowWachttijd: 120,
			maxQueueLengte: 5
		);

		self::assertNull($decision['destinationSpecialistId']);
		self::assertTrue($decision['escalatieFlag']);
		self::assertSame(1, $decision['candidatePool']);
	}//end testRouteCallOverflowsWhenQueueExceedsThreshold()

	/**
	 * @return void
	 */
	public function testRouteCallDoesNotOverflowWhenQueueShortAndWaitLow(): void {
		$pool = [
			[
				'employeeId' => 'sp-1',
				'expertises' => ['bouwtoezicht'],
				'status' => 'in_gesprek',
				'currentQueueLength' => 1,
				'averageHandlingDuration' => 30,
			],
		];

		$decision = $this->service->routeCall(
			vaardigheid: 'bouwtoezicht',
			pool: $pool,
			overflowWachttijd: 120,
			maxQueueLengte: 5
		);

		// Queue is short and est wait < threshold → no overflow.
		self::assertFalse($decision['escalatieFlag']);
	}//end testRouteCallDoesNotOverflowWhenQueueShortAndWaitLow()

	/**
	 * @return void
	 */
	public function testRouteCallReturnsEmptyOnNoVaardigheid(): void {
		$decision = $this->service->routeCall(vaardigheid: '', pool: []);

		self::assertNull($decision['destinationSpecialistId']);
		self::assertFalse($decision['escalatieFlag']);
		self::assertSame(0, $decision['candidatePool']);
	}//end testRouteCallReturnsEmptyOnNoVaardigheid()
	/**
	 * Every route answers the same keys in the same order: no skill, no candidate, overflow on
	 * wait or on queue length, and the pick with its tie-break on handling duration.
	 *
	 * @return void
	 */
	public function testEveryRouteAnswersTheWholeDecision(): void {
		$busy = static fn (int $queue, int $duration, string $id = 'sp-1'): array => ['id' => $id, 'expertises' => ['Bouwtoezicht'], 'status' => 'bezet', 'currentQueueLength' => $queue, 'averageHandlingDuration' => $duration];

		self::assertSame(
			['destinationSpecialistId' => null, 'escalatieFlag' => false, 'estimatedWaitTime' => 0, 'vaardigheid' => '', 'candidatePool' => 0],
			$this->service->routeCall(vaardigheid: '', pool: [$busy(1, 1)])
		);
		self::assertSame(
			['destinationSpecialistId' => null, 'escalatieFlag' => true, 'estimatedWaitTime' => 0, 'vaardigheid' => 'wmo', 'candidatePool' => 0],
			$this->service->routeCall(vaardigheid: 'wmo', pool: [$busy(1, 1), ['vaardigheden' => 'not a list']])
		);
		self::assertSame(
			['destinationSpecialistId' => null, 'escalatieFlag' => true, 'estimatedWaitTime' => 150, 'vaardigheid' => 'bouwtoezicht', 'candidatePool' => 2],
			$this->service->routeCall(vaardigheid: 'bouwtoezicht', pool: [$busy(3, 40), $busy(5, 60, 'sp-2')], overflowWachttijd: 100, maxQueueLengte: 10)
		);
		self::assertSame(
			['destinationSpecialistId' => null, 'escalatieFlag' => true, 'estimatedWaitTime' => 12, 'vaardigheid' => 'bouwtoezicht', 'candidatePool' => 1],
			$this->service->routeCall(vaardigheid: 'bouwtoezicht', pool: [$busy(6, 2)], overflowWachttijd: 100, maxQueueLengte: 5)
		);
		self::assertSame(
			['destinationSpecialistId' => null, 'escalatieFlag' => false, 'estimatedWaitTime' => 0, 'vaardigheid' => 'bouwtoezicht', 'candidatePool' => 1],
			$this->service->routeCall(vaardigheid: 'bouwtoezicht', pool: [$busy(0, 50)], overflowWachttijd: 100, maxQueueLengte: 5)
		);

		$free = [
			['id' => 'sp-a', 'expertises' => ['bouwtoezicht'], 'status' => 'Beschikbaar', 'currentQueueLength' => 2, 'averageHandlingDuration' => 90],
			['id' => 'sp-b', 'employeeId' => 'emp-b', 'expertises' => ['bouwtoezicht'], 'status' => 'beschikbaar', 'currentQueueLength' => 2, 'averageHandlingDuration' => 30],
			$busy(0, 1, 'sp-c'),
		];
		self::assertSame(
			['destinationSpecialistId' => 'emp-b', 'escalatieFlag' => false, 'estimatedWaitTime' => 60, 'vaardigheid' => 'bouwtoezicht', 'candidatePool' => 3],
			$this->service->routeCall(vaardigheid: 'bouwtoezicht', pool: $free)
		);
	}//end testEveryRouteAnswersTheWholeDecision()
}//end class
