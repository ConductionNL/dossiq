<?php

/**
 * AdviceService: the not-accessible paths, the user-facing reminder and the cron reads.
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
 *
 * @spec openspec/specs/advice-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Advice\AdviceAuthorizationGuard;
use OCA\Dossiq\Service\Advice\AdviceNotifier;
use OCA\Dossiq\Service\Advice\AdviceRepository;
use OCA\Dossiq\Service\Advice\AdviceRequestFiling;
use OCA\Dossiq\Service\AdviceDelegationService;
use OCA\Dossiq\Service\AdviceService;
use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\SettingsService;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * An advice that cannot be found is "not accessible" to the caller, nothing to the system seams.
 *
 * @spec openspec/specs/authz-bypass-fixes/spec.md
 */
#[CoversClass(\OCA\Dossiq\Service\AdviceService::class)]
#[UsesClass(\OCA\Dossiq\Service\Advice\AdviceRequestFiling::class)]
final class AdviceServiceCoverageTest extends TestCase {

	/**
	 * The repository.
	 *
	 * @var AdviceRepository&MockObject
	 */
	private AdviceRepository&MockObject $repository;

	/**
	 * The guard.
	 *
	 * @var AdviceAuthorizationGuard&MockObject
	 */
	private AdviceAuthorizationGuard&MockObject $guard;

	/**
	 * The notifier.
	 *
	 * @var AdviceNotifier&MockObject
	 */
	private AdviceNotifier&MockObject $notifier;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The service under test.
	 *
	 * @var AdviceService
	 */
	private AdviceService $service;

	/**
	 * Build the service over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->repository = $this->createMock(originalClassName: AdviceRepository::class);
		$this->guard      = $this->createMock(originalClassName: AdviceAuthorizationGuard::class);
		$this->notifier   = $this->createMock(originalClassName: AdviceNotifier::class);
		$this->logger     = $this->createMock(originalClassName: LoggerInterface::class);

		$this->service = new AdviceService(
			settingsService: $this->createMock(originalClassName: SettingsService::class),
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $this->logger,
			filing: new AdviceRequestFiling(
				delegation: $this->createMock(originalClassName: AdviceDelegationService::class),
				settingsService: $this->createMock(originalClassName: SettingsService::class),
				logger: $this->createMock(originalClassName: LoggerInterface::class),
			),
			repository: $this->repository,
			guard: $this->guard,
			notifier: $this->notifier,
			dates: $this->createMock(originalClassName: CaseDateNormaliser::class),
		);
	}//end setUp()

	/**
	 * A transition on an advice the caller cannot read is refused before the guard is asked.
	 *
	 * @return void
	 */
	public function testTransitionOnAMissingAdviceIsNotAccessible(): void {
		$this->repository->expects($this->once())->method('find')->with('advice-1')->willReturn(null);
		$this->guard->expects($this->never())->method('assertTransitionAuthorized');
		$this->repository->expects($this->never())->method('save');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Advice request not accessible');
		$this->service->transitionStatus(adviceId: 'advice-1', to: 'received');
	}//end testTransitionOnAMissingAdviceIsNotAccessible()

	/**
	 * The user-facing reminder on a missing advice says "not accessible" and sends nothing.
	 *
	 * @return void
	 */
	public function testReminderAsUserOnAMissingAdviceIsNotAccessible(): void {
		$this->repository->method('find')->willReturn(null);
		$this->guard->expects($this->never())->method('assertReminderAuthorized');
		$this->notifier->expects($this->never())->method('sendUserNotification');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Advice request not accessible');
		$this->service->dispatchReminderAsUser(adviceId: 'advice-1');
	}//end testReminderAsUserOnAMissingAdviceIsNotAccessible()

	/**
	 * The user-facing reminder authorizes the caller, then notifies the adviseur.
	 *
	 * @return void
	 */
	public function testReminderAsUserAuthorizesThenNotifiesTheAdvisor(): void {
		$advice = ['id' => 'advice-1', 'advisor' => 'bob'];
		$this->repository->method('find')->with('advice-1')->willReturn($advice);
		$this->guard->expects($this->once())->method('assertReminderAuthorized')->with($advice);
		$this->notifier->expects($this->once())->method('sendUserNotification')
			->with('bob', 'advies_herinnering', 'advice-1');

		$this->service->dispatchReminderAsUser(adviceId: 'advice-1');
	}//end testReminderAsUserAuthorizesThenNotifiesTheAdvisor()

	/**
	 * A refused caller gets the guard's exception and the adviseur hears nothing.
	 *
	 * @return void
	 */
	public function testReminderAsUserRefusedByTheGuardSendsNothing(): void {
		$this->repository->method('find')->willReturn(['id' => 'advice-1', 'advisor' => 'bob']);
		$this->guard->method('assertReminderAuthorized')->willThrowException(new RuntimeException('denied'));
		$this->notifier->expects($this->never())->method('sendUserNotification');

		$this->expectExceptionMessage('denied');
		$this->service->dispatchReminderAsUser(adviceId: 'advice-1');
	}//end testReminderAsUserRefusedByTheGuardSendsNothing()

	/**
	 * The system reminder on a missing advice is a silent no-op.
	 *
	 * @return void
	 */
	public function testSystemReminderOnAMissingAdviceSendsNothing(): void {
		$this->repository->expects($this->once())->method('find')->willReturn(null);
		$this->notifier->expects($this->never())->method('sendUserNotification');

		$this->service->dispatchReminder(adviceId: 'advice-1');
	}//end testSystemReminderOnAMissingAdviceSendsNothing()

	/**
	 * The open advice the deadline job reads is the repository's answer.
	 *
	 * @return void
	 */
	public function testOpenAdviceIsTheRepositorysAnswer(): void {
		$open = [['id' => 'a'], ['id' => 'b']];
		$this->repository->expects($this->once())->method('findOpen')->willReturn($open);

		$this->assertSame(expected: $open, actual: $this->service->getOpenAdvice());
	}//end testOpenAdviceIsTheRepositorysAnswer()

	/**
	 * Expiring a missing advice logs the failure and answers an empty record, saving nothing.
	 *
	 * @return void
	 */
	public function testExpiringAMissingAdviceLogsAndAnswersEmpty(): void {
		$this->repository->method('find')->willReturn(null);
		$this->repository->expects($this->never())->method('save');
		$this->logger->expects($this->once())->method('error')->with(
			'Dossiq: failed to expire advice: Advice request not accessible',
			['app' => 'dossiq']
		);

		$this->assertSame(expected: [], actual: $this->service->expireAdvice(adviceId: 'advice-1'));
	}//end testExpiringAMissingAdviceLogsAndAnswersEmpty()

	/**
	 * A save failure during expiry is logged too, and the cron gets an empty record.
	 *
	 * @return void
	 */
	public function testExpiringWhenTheSaveFailsLogsAndAnswersEmpty(): void {
		$this->repository->method('find')->willReturn(['id' => 'advice-1', 'status' => 'requested']);
		$this->repository->expects($this->once())->method('save')
			->with(['status' => 'expired'], 'advice-1')
			->willThrowException(new RuntimeException('OpenRegister down'));
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('OpenRegister down'));

		$this->assertSame(expected: [], actual: $this->service->expireAdvice(adviceId: 'advice-1'));
	}//end testExpiringWhenTheSaveFailsLogsAndAnswersEmpty()
}//end class
