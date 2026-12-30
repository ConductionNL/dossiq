<?php

/**
 * SubstitutionAuditService Unit Tests.
 *
 * Covers capacity stamping (substituted action -> stamped; own action -> not
 * stamped) and the per-substitution action query.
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
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\SubstitutionAuditService;
use OCA\Dossiq\Service\SubstitutionService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

if (interface_exists(SubstitutionObjectServiceStub::class) === false) {
	/**
	 * Mockable ObjectService surface used by the substitution services.
	 */
	interface SubstitutionObjectServiceStub {
		/** @param int|string $id @param mixed ...$args @return mixed */
		public function find(int|string $id, ...$args): mixed;

		/** @param array<string,mixed> $query @return array<int,mixed>|int */
		public function searchObjects(array $query = []): array|int;

		/** @param string $r @param string $s @param array<string,mixed> $f @return array<int,mixed>|int */
		public function searchObjectsBySlug(string $r, string $s, array $f = []): array|int;

		/** @param mixed ...$args @return mixed */
		public function saveObject(...$args): mixed;

		/**
		 * Replace an object, in openregister's shape.
		 *
		 * @param string               $objectId      The object id.
		 * @param array<string, mixed> $data          The object's complete new data.
		 * @param bool                 $_rbac         Apply register RBAC.
		 * @param bool                 $_multitenancy Apply organisation scoping.
		 *
		 * @return mixed
		 */
		public function updateObject(string $objectId, array $data, bool $_rbac = true, bool $_multitenancy = true): mixed;
	}//end interface
}//end if

/**
 * Unit tests for SubstitutionAuditService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\SubstitutionAuditService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class SubstitutionAuditServiceTest extends TestCase {

	/**
	 * @var SettingsService|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $settingsService;

	/**
	 * @var SubstitutionService|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $substitutionService;

	/**
	 * @var LoggerInterface|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $logger;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->substitutionService = $this->createMock(SubstitutionService::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->settingsService->method('getConfigValue')->willReturnCallback(
			static function (string $key, string $default = ''): string {
				$map = [
					'register' => 'dossiq',
					'case_schema' => 'case',
					'substitution_schema' => 'substitution',
				];
				return ($map[$key] ?? $default);
			}
		);
	}//end setUp()

	/**
	 * Build a slug-aware ObjectService mock.
	 *
	 * @return \PHPUnit\Framework\MockObject\MockObject
	 */
	private function objectServiceMock() {
		return $this->createMock(SubstitutionObjectServiceStub::class);
	}//end objectServiceMock()

	/**
	 * A substitute's action on the absentee's case is capacity-stamped.
	 *
	 * @return void
	 */
	public function testStampsSubstitutedAction(): void {
		$os = $this->objectServiceMock();
		$os->method('find')->willReturn(['id' => 'case-1', 'assignee' => 'jan', 'caseType' => 'objectionProceeding', 'activity' => '[]']);
		$captured = null;
		$os->expects($this->once())->method('updateObject')->willReturnCallback(
			function (string $id, array $payload) use (&$captured) {
				$captured = $payload;
				return $payload;
			}
		);
		$this->settingsService->method('getObjectService')->willReturn($os);
		$this->substitutionService->method('resolveActingCapacity')->willReturn(['id' => 'sub-1']);

		$service = new SubstitutionAuditService($this->settingsService, $this->substitutionService, $this->logger);
		$entry = $service->stampIfSubstituted('case-1', 'marieke', 'task-completed');

		$this->assertNotNull($entry);
		$this->assertSame('jan', $entry['actedOnBehalfOf']);
		$this->assertSame('sub-1', $entry['substitutionId']);
		$activity = json_decode($captured['activity'], true);
		$this->assertSame('substitution-action', $activity[0]['type']);
	}//end testStampsSubstitutedAction()

	/**
	 * An action on the actor's own case is NOT stamped.
	 *
	 * @return void
	 */
	public function testOwnWorkNotStamped(): void {
		$os = $this->objectServiceMock();
		$os->method('find')->willReturn(['id' => 'case-2', 'assignee' => 'marieke', 'activity' => '[]']);
		$os->expects($this->never())->method('updateObject');
		$this->settingsService->method('getObjectService')->willReturn($os);

		$service = new SubstitutionAuditService($this->settingsService, $this->substitutionService, $this->logger);
		$this->assertNull($service->stampIfSubstituted('case-2', 'marieke', 'edit'));
	}//end testOwnWorkNotStamped()

	/**
	 * No covering substitution -> not stamped even on a third-party case.
	 *
	 * @return void
	 */
	public function testNoCapacityNotStamped(): void {
		$os = $this->objectServiceMock();
		$os->method('find')->willReturn(['id' => 'case-3', 'assignee' => 'jan', 'activity' => '[]']);
		$os->expects($this->never())->method('updateObject');
		$this->settingsService->method('getObjectService')->willReturn($os);
		$this->substitutionService->method('resolveActingCapacity')->willReturn(null);

		$service = new SubstitutionAuditService($this->settingsService, $this->substitutionService, $this->logger);
		$this->assertNull($service->stampIfSubstituted('case-3', 'marieke', 'edit'));
	}//end testNoCapacityNotStamped()

	/**
	 * Actions for a substitution are collected from the absentee's cases and
	 * sorted chronologically.
	 *
	 * @return void
	 */
	public function testGetActionsForSubstitution(): void {
		$os = $this->objectServiceMock();
		$os->method('find')->willReturn(['id' => 'sub-7', 'absentee' => 'jan']);
		$os->method('searchObjectsBySlug')->willReturn(
			[
				[
					'id' => 'case-a',
					'title' => 'Case A',
					'activity' => json_encode(
						[
							['type' => 'substitution-action', 'substitutionId' => 'sub-7', 'timestamp' => '2026-07-10T09:00:00+00:00', 'action' => 'a'],
							['type' => 'substitution-action', 'substitutionId' => 'other', 'timestamp' => '2026-07-11T09:00:00+00:00', 'action' => 'x'],
							['type' => 'substitution-action', 'substitutionId' => 'sub-7', 'timestamp' => '2026-07-05T09:00:00+00:00', 'action' => 'b'],
						]
					),
				],
			]
		);
		$this->settingsService->method('getObjectService')->willReturn($os);

		$service = new SubstitutionAuditService($this->settingsService, $this->substitutionService, $this->logger);
		$actions = $service->getActionsForSubstitution('sub-7');

		// Two matching entries, chronologically sorted (b before a).
		$this->assertCount(2, $actions);
		$this->assertSame('b', $actions[0]['action']);
		$this->assertSame('a', $actions[1]['action']);
		$this->assertSame('case-a', $actions[0]['caseId']);
	}//end testGetActionsForSubstitution()
	/**
	 * Allowed and refused stamps: the whole entry and what capacity was asked for, and no stamp for
	 * an unassigned case, a missing case, an empty actor, or a write that failed.
	 *
	 * @return void
	 */
	public function testTheWholeStampAndEveryRefusal(): void {
		$os = $this->objectServiceMock();
		$os->method('find')->willReturnCallback(
			static fn (...$args): ?array => ['case-1' => ['id' => 'case-1', 'assignee' => 'jan', 'caseType' => 'permit'], 'case-free' => ['id' => 'case-free']][$args['id'] ?? $args[0]] ?? null
		);
		$writes = 0;
		$os->method('updateObject')->willReturnCallback(
			static function (...$args) use (&$writes): array {
				$writes++;
				if ($writes > 1) {
					throw new \RuntimeException('store down');
				}

				return ($args['data'] ?? []);
			}
		);
		$this->settingsService->method('getObjectService')->willReturn($os);
		$this->substitutionService->expects($this->exactly(2))->method('resolveActingCapacity')
			->with('marieke', 'jan', ['id' => 'case-1', 'caseType' => 'permit'])->willReturn(['uuid' => 'sub-u']);

		$service = new SubstitutionAuditService($this->settingsService, $this->substitutionService, $this->logger);
		$entry = $service->stampIfSubstituted('case-1', 'marieke', 'edit');
		$this->assertSame(['type', 'action', 'actor', 'actedOnBehalfOf', 'substitutionId', 'timestamp'], array_keys($entry));
		$this->assertSame(['substitution-action', 'edit', 'marieke', 'jan', 'sub-u'], array_slice(array_values($entry), 0, 5));

		$this->assertNull($service->stampIfSubstituted('case-free', 'marieke', 'edit'));
		$this->assertNull($service->stampIfSubstituted('case-gone', 'marieke', 'edit'));
		$this->assertNull($service->stampIfSubstituted('case-1', '', 'edit'));
		$this->assertNull($service->stampIfSubstituted('case-1', 'marieke', 'edit'), 'a failed write stamps nothing');
	}//end testTheWholeStampAndEveryRefusal()
	/**
	 * Own work and an unassigned case never ask for a capacity at all.
	 *
	 * @return void
	 */
	public function testOwnWorkNeverAsksForACapacity(): void {
		$os = $this->objectServiceMock();
		$os->method('find')->willReturnCallback(
			static fn (...$args): array => ['id' => (string)($args['id'] ?? $args[0]), 'assignee' => (($args['id'] ?? $args[0]) === 'case-own' ? 'marieke' : '')]
		);
		$this->settingsService->method('getObjectService')->willReturn($os);
		$this->substitutionService->expects($this->never())->method('resolveActingCapacity');

		$service = new SubstitutionAuditService($this->settingsService, $this->substitutionService, $this->logger);
		$this->assertNull($service->stampIfSubstituted('case-own', 'marieke', 'edit'));
		$this->assertNull($service->stampIfSubstituted('case-free', 'marieke', 'edit'));
	}//end testOwnWorkNeverAsksForACapacity()
}//end class
