<?php

/**
 * MilestoneStallActs notification-failure test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Milestone
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Milestone;

use OCA\Dossiq\Service\Milestone\MilestoneStallActs;
use OCA\Dossiq\Service\Milestone\StalledCaseDetector;
use OCA\Dossiq\Service\SettingsService;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A stall notification that cannot be sent.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Milestone\MilestoneStallActs::class)]
class MilestoneStallActsCoverageTest extends TestCase {

	/**
	 * A failing notification answers false and is logged with the case.
	 *
	 * @return void
	 */
	public function testAFailingNotificationIsLogged(): void {
		$detector = $this->createMock(originalClassName: StalledCaseDetector::class);
		$detector->method('waitingOn')->willReturn(
			['caseId' => 'case-1', 'milestoneIdentifier' => 'besluit', 'milestoneLabel' => 'Besluit', 'daysOverdue' => 2, 'assignee' => 'pjansen']
		);
		$notification = $this->createMock(originalClassName: INotification::class);
		foreach (['setApp', 'setUser', 'setDateTime', 'setObject', 'setSubject', 'setMessage'] as $setter) {
			$notification->method($setter)->willReturnSelf();
		}

		$manager = $this->createMock(originalClassName: IManager::class);
		$manager->method('createNotification')->willReturn($notification);
		$manager->expects($this->once())->method('notify')->willThrowException(new RuntimeException('push down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('Dossiq milestone: the stall notification failed: push down', ['case' => 'case-1']);

		$acts = new MilestoneStallActs(
			settingsService: $this->createMock(originalClassName: SettingsService::class),
			detector: $detector,
			notifications: $manager,
			logger: $logger,
		);

		$this->assertFalse(condition: $acts->notifyIfStalled(case: ['id' => 'case-1'], identifier: 'besluit'));
	}//end testAFailingNotificationIsLogged()
}//end class
