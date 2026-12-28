<?php

/**
 * Unit tests for CaseAssignmentService: state, claim and release refusals,
 * and a reassignment whose notification is absent or fails.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseAssignmentService;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCP\Notification\IManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Who holds a case, claimed, released and handed over.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseAssignmentService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\CaseReadAndPatch::class)]
class CaseAssignmentServiceCoverageTest extends TestCase {

	/**
	 * The fake OpenRegister object service.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * Set up one case held by henk.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = new class {
			/** @var array<string, array<string, mixed>> */
			public array $cases = ['case-1' => ['id' => 'case-1', 'assignee' => 'henk']];

			/** @var array<int, array<string, mixed>> */
			public array $patches = [];

			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				return ($this->cases[$id] ?? null);
			}

			public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->patches[] = $patch->data;
				$this->cases[$patch->objectId] = array_merge($this->cases[$patch->objectId], $patch->data);

				return $this->cases[$patch->objectId];
			}
		};
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @param IManager|null        $notifications The notification manager.
	 * @param LoggerInterface|null $logger        The logger.
	 *
	 * @return CaseAssignmentService
	 */
	private function service(?IManager $notifications = null, ?LoggerInterface $logger = null): CaseAssignmentService {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? '');

		return new CaseAssignmentService(
			settingsService: $settings,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)),
			notificationManager: $notifications,
		);
	}//end service()

	/**
	 * The state says who holds the case and what the viewer may do.
	 *
	 * @return void
	 */
	public function testStateDescribesTheHolder(): void {
		$this->assertSame(
			expected: ['caseId' => 'case-1', 'assignee' => 'henk', 'mine' => true, 'claimable' => false, 'releasable' => true],
			actual: $this->service()->state(caseId: 'case-1', userId: 'henk')
		);
		$this->assertSame(
			expected: ['caseId' => 'case-1', 'assignee' => 'henk', 'mine' => false, 'claimable' => false, 'releasable' => false],
			actual: $this->service()->state(caseId: 'case-1', userId: 'fatima')
		);
	}//end testStateDescribesTheHolder()

	/**
	 * Claiming a case one already holds is refused.
	 *
	 * @return void
	 */
	public function testClaimingYourOwnCaseIsRefused(): void {
		$this->expectExceptionObject(new RuntimeException('already_yours'));
		$this->service()->claim(caseId: 'case-1', userId: 'henk');
	}//end testClaimingYourOwnCaseIsRefused()

	/**
	 * Claiming a case someone else holds is refused and writes nothing.
	 *
	 * @return void
	 */
	public function testClaimingAnotherHandlersCaseIsRefused(): void {
		try {
			$this->service()->claim(caseId: 'case-1', userId: 'fatima');
			$this->fail('Expected already_assigned');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'already_assigned', actual: $e->getMessage());
		}

		$this->assertSame(expected: [], actual: $this->objects->patches);
	}//end testClaimingAnotherHandlersCaseIsRefused()

	/**
	 * Claiming an unheld case returns the claimer as holder.
	 *
	 * @return void
	 */
	public function testClaimingAnUnheldCaseDescribesTheClaimer(): void {
		$this->objects->cases['case-1']['assignee'] = '';

		$this->assertSame(
			expected: ['caseId' => 'case-1', 'assignee' => 'fatima', 'mine' => true, 'claimable' => false, 'releasable' => true],
			actual: $this->service()->claim(caseId: 'case-1', userId: 'fatima')
		);
	}//end testClaimingAnUnheldCaseDescribesTheClaimer()

	/**
	 * The holder releases a case: the assignee is cleared.
	 *
	 * @return void
	 */
	public function testTheHolderReleasesTheCase(): void {
		$result = $this->service()->release(caseId: 'case-1', userId: 'henk');

		$this->assertSame(expected: [['assignee' => null]], actual: $this->objects->patches);
		$this->assertSame(
			expected: ['caseId' => 'case-1', 'assignee' => '', 'mine' => false, 'claimable' => true, 'releasable' => false],
			actual: $result
		);
	}//end testTheHolderReleasesTheCase()

	/**
	 * Releasing an unheld case is refused.
	 *
	 * @return void
	 */
	public function testReleasingAnUnheldCaseIsRefused(): void {
		$this->objects->cases['case-1']['assignee'] = '  ';
		$this->expectExceptionObject(new RuntimeException('not_assigned'));
		$this->service()->release(caseId: 'case-1', userId: 'henk');
	}//end testReleasingAnUnheldCaseIsRefused()

	/**
	 * Releasing someone else's case is refused and writes nothing.
	 *
	 * @return void
	 */
	public function testReleasingAnotherHandlersCaseIsRefused(): void {
		try {
			$this->service()->release(caseId: 'case-1', userId: 'fatima');
			$this->fail('Expected not_yours');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'not_yours', actual: $e->getMessage());
		}

		$this->assertSame(expected: [], actual: $this->objects->patches);
	}//end testReleasingAnotherHandlersCaseIsRefused()

	/**
	 * Without a notification manager a reassignment still writes.
	 *
	 * @return void
	 */
	public function testReassignWithoutNotificationsStillWrites(): void {
		$result = $this->service()->reassign(caseId: 'case-1', toUser: 'fatima', actorId: 'coordinator');

		$this->assertSame(expected: [['assignee' => 'fatima']], actual: $this->objects->patches);
		$this->assertSame(expected: 'henk', actual: $result['previousAssignee']);
		$this->assertFalse($result['mine']);
	}//end testReassignWithoutNotificationsStillWrites()

	/**
	 * A failed notification is logged and the reassignment kept.
	 *
	 * @return void
	 */
	public function testAFailedNotificationIsLoggedAndTheMoveKept(): void {
		$notifications = $this->createMock(originalClassName: IManager::class);
		$notifications->method('createNotification')->willThrowException(new RuntimeException('bus down'));

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq CaseAssignmentService: reassignment notification failed: bus down',
			['app' => 'dossiq', 'caseId' => 'case-1', 'toUser' => 'fatima']
		);

		$result = $this->service(notifications: $notifications, logger: $logger)->reassign(caseId: 'case-1', toUser: 'fatima', actorId: 'coordinator');

		$this->assertSame(expected: 'fatima', actual: $result['assignee']);
		$this->assertSame(expected: [['assignee' => 'fatima']], actual: $this->objects->patches);
	}//end testAFailedNotificationIsLoggedAndTheMoveKept()
}//end class
