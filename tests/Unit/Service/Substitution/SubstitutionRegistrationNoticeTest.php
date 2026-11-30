<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit tests for SubstitutionRegistrationNotice: who hears about a new
 * substitution, with which wording key, and that a failed send never throws.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Substitution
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

namespace OCA\Dossiq\Tests\Unit\Service\Substitution;

use OCA\Dossiq\Kernel\Contracts\NotifierInterface;
use OCA\Dossiq\Service\Substitution\SubstitutionRegistrationNotice;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for SubstitutionRegistrationNotice.
 */
class SubstitutionRegistrationNoticeTest extends TestCase {

	/**
	 * The notices sent, as [recipient, object id, subject, parameters].
	 *
	 * @var array<int, array{0: string, 1: string, 2: string, 3: array<string, mixed>}>
	 */
	private array $sent = [];

	/**
	 * A notification manager that records what is sent.
	 *
	 * @return IManager
	 */
	private function recordingManager(): IManager {
		$manager = $this->createMock(IManager::class);
		$manager->method('createNotification')->willReturnCallback(
			function (): INotification {
				$state = ['user' => '', 'object' => '', 'subject' => '', 'parameters' => []];
				$notification = $this->createMock(INotification::class);
				$notification->method('setApp')->willReturnSelf();
				$notification->method('setDateTime')->willReturnSelf();
				$notification->method('setUser')->willReturnCallback(
					function (string $user) use (&$state, $notification) {
						$state['user'] = $user;
						return $notification;
					}
				);
				$notification->method('setObject')->willReturnCallback(
					function (string $type, string $id) use (&$state, $notification) {
						$state['object'] = $id;
						return $notification;
					}
				);
				$notification->method('setSubject')->willReturnCallback(
					function (string $subject, array $parameters = []) use (&$state, $notification) {
						$state['subject'] = $subject;
						$state['parameters'] = $parameters;
						return $notification;
					}
				);
				$notification->method('getUser')->willReturnCallback(function () use (&$state) {
					return $state['user'];
				});
				$notification->method('getObjectId')->willReturnCallback(function () use (&$state) {
					return $state['object'];
				});
				$notification->method('getSubject')->willReturnCallback(function () use (&$state) {
					return $state['subject'];
				});
				$notification->method('getSubjectParameters')->willReturnCallback(function () use (&$state) {
					return $state['parameters'];
				});
				return $notification;
			}
		);
		$manager->method('notify')->willReturnCallback(
			function (INotification $notification): void {
				$this->sent[] = [
					$notification->getUser(),
					$notification->getObjectId(),
					$notification->getSubject(),
					$notification->getSubjectParameters(),
				];
			}
		);

		return $manager;
	}//end recordingManager()

	/**
	 * A substitution row.
	 *
	 * @param string $createdBy Who registered it.
	 *
	 * @return array<string, mixed>
	 */
	private function row(string $createdBy): array {
		return [
			'id' => 'sub-1',
			'absentee' => 'jan',
			'substitute' => 'marieke',
			'startDate' => '2026-07-01',
			'endDate' => '2026-07-21',
			'createdBy' => $createdBy,
		];
	}//end row()

	/**
	 * A handler who registers their own substitution: only the substitute hears of it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#handler-registers-their-own-substitution
	 */
	public function testAnOwnRegistrationNotifiesTheSubstituteOnly(): void {
		$notice = new SubstitutionRegistrationNotice($this->recordingManager(), $this->createMock(LoggerInterface::class));

		$notice->send(row: $this->row(createdBy: 'jan'));

		self::assertCount(1, $this->sent);
		[$recipient, $objectId, $subject, $parameters] = $this->sent[0];
		self::assertSame('marieke', $recipient);
		self::assertSame('sub-1', $objectId);
		self::assertSame(NotifierInterface::SUBJECT_SUBSTITUTION_REGISTERED, $subject);
		self::assertSame(
			['role' => 'substitute', 'absentee' => 'jan', 'substitute' => 'marieke', 'startDate' => '2026-07-01', 'endDate' => '2026-07-21'],
			$parameters
		);
	}//end testAnOwnRegistrationNotifiesTheSubstituteOnly()

	/**
	 * A coordinator who registers for an absent handler: both parties hear of it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#coordinator-registers-a-substitution-on-behalf-of-an-absent-handler
	 */
	public function testARegistrationOnBehalfNotifiesBothParties(): void {
		$notice = new SubstitutionRegistrationNotice($this->recordingManager(), $this->createMock(LoggerInterface::class));

		$notice->send(row: $this->row(createdBy: 'coordinator'));

		self::assertSame(
			[['marieke', 'substitute'], ['jan', 'absentee']],
			array_map(static fn (array $sent): array => [$sent[0], $sent[3]['role']], $this->sent)
		);
	}//end testARegistrationOnBehalfNotifiesBothParties()

	/**
	 * A row read back without an id still gets its notice.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#handler-registers-their-own-substitution
	 */
	public function testARowWithoutAnIdStillNotifies(): void {
		$notice = new SubstitutionRegistrationNotice($this->recordingManager(), $this->createMock(LoggerInterface::class));
		$row = $this->row(createdBy: 'jan');
		unset($row['id']);

		$notice->send(row: $row);

		self::assertSame('registration', $this->sent[0][1]);
	}//end testARowWithoutAnIdStillNotifies()

	/**
	 * A notice that cannot be sent is logged, never thrown.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#handler-registers-their-own-substitution
	 */
	public function testAFailedSendIsLoggedNotThrown(): void {
		$manager = $this->createMock(IManager::class);
		$manager->method('createNotification')->willThrowException(new RuntimeException('no notifications app'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning');
		$notice = new SubstitutionRegistrationNotice($manager, $logger);

		$notice->send(row: $this->row(createdBy: 'coordinator'));
	}//end testAFailedSendIsLoggedNotThrown()
}//end class
