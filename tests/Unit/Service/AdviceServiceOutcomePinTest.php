<?php

/**
 * AdviceService: the outcome a received advice stores and carries, and who a reminder reaches.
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
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Advice\AdviceAuthorizationGuard;
use OCA\Dossiq\Service\Advice\AdviceNotifier;
use OCA\Dossiq\Service\Advice\AdviceRepository;
use OCA\Dossiq\Service\Advice\AdviceRequestFiling;
use OCA\Dossiq\Service\AdviceDelegationService;
use OCA\Dossiq\Service\AdviceService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins (advice-onto-task 1.1): three comparisons in AdviceService that no test held before.
 */
final class AdviceServiceOutcomePinTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * The repository the service reads and writes.
	 *
	 * @var AdviceRepository&MockObject
	 */
	private AdviceRepository&MockObject $repository;

	/**
	 * The notifier the service tells.
	 *
	 * @var AdviceNotifier&MockObject
	 */
	private AdviceNotifier&MockObject $notifier;

	/**
	 * A service over the given stored advice request.
	 *
	 * @param array<string, mixed> $current The stored request.
	 *
	 * @return AdviceService
	 */
	private function service(array $current): AdviceService {
		$settings         = $this->createMock(originalClassName: SettingsService::class);
		$this->repository = $this->createMock(originalClassName: AdviceRepository::class);
		$this->repository->method('find')->willReturn($current);
		$this->notifier = $this->createMock(originalClassName: AdviceNotifier::class);

		return new AdviceService(
			settingsService: $settings,
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			filing: new AdviceRequestFiling(
				delegation: $this->createMock(originalClassName: AdviceDelegationService::class),
				settingsService: $settings,
				logger: $this->createMock(originalClassName: LoggerInterface::class),
			),
			repository: $this->repository,
			guard: $this->createMock(originalClassName: AdviceAuthorizationGuard::class),
			notifier: $this->notifier,
			dates: $this->caseDates(),
		);
	}//end service()

	/**
	 * A received advice stores the document it came with, and a received advice without one stores none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testAReceivedAdviceStoresItsDocumentOnlyWhenItHasOne(): void {
		$service = $this->service(current: ['id' => 'a-1', 'status' => 'requested']);
		$updates = [];
		$this->repository->method('save')->willReturnCallback(
			static function (array $update, string $adviceId) use (&$updates): array {
				$updates[] = $update;
				return ['id' => $adviceId] + $update;
			}
		);

		$service->transitionStatus(adviceId: 'a-1', to: 'received', payload: ['adviceDocument' => 'file-9']);
		$service->transitionStatus(adviceId: 'a-1', to: 'received', payload: []);

		$this->assertSame(expected: 'file-9', actual: $updates[0]['adviceDocument'] ?? null);
		$this->assertArrayNotHasKey(key: 'adviceDocument', array: $updates[1]);
	}//end testAReceivedAdviceStoresItsDocumentOnlyWhenItHasOne()

	/**
	 * The received notification carries the conclusion and the start of the advice text; no text, no text part.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testTheReceivedNotificationCarriesTheAdviceText(): void {
		$service = $this->service(current: ['id' => 'a-1', 'status' => 'requested']);
		$this->repository->method('save')->willReturn(['id' => 'a-1']);
		$summaries = [];
		$this->notifier->method('fireTransitionNotification')->willReturnCallback(
			static function (...$args) use (&$summaries): void {
				$summaries[] = $args[4];
			}
		);

		$service->transitionStatus(adviceId: 'a-1', to: 'received', payload: ['adviceText' => '  De gevel past in de straat.  ']);
		$service->transitionStatus(adviceId: 'a-1', to: 'received', payload: ['adviceText' => '   ']);

		$this->assertSame(expected: ['De gevel past in de straat.', ''], actual: $summaries);
	}//end testTheReceivedNotificationCarriesTheAdviceText()

	/**
	 * A reminder reaches the advisor, and a request without an advisor reminds nobody.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testAReminderReachesTheAdvisorOnly(): void {
		$service = $this->service(current: ['id' => 'a-1', 'advisor' => 'lars']);
		$this->notifier->expects($this->once())->method('sendUserNotification')->with('lars', 'advies_herinnering', 'a-1');
		$service->dispatchReminder(adviceId: 'a-1');

		$service = $this->service(current: ['id' => 'a-2', 'advisor' => '']);
		$this->notifier->expects($this->never())->method('sendUserNotification');
		$service->dispatchReminder(adviceId: 'a-2');
	}//end testAReminderReachesTheAdvisorOnly()
}//end class
