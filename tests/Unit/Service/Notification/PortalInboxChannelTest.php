<?php

/**
 * Unit tests for the portal inbox channel.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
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
 * @spec openspec/specs/burger-notifications/spec.md#requirement-every-requester-notice-is-stored-on-the-case-with-its-result-req-wrn-006
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Service\Notification\PortalInboxChannel;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Notification\PortalInboxChannel::class)]
class PortalInboxChannelTest extends TestCase {

	/**
	 * Without a portal subject or without portaliq the channel is not offered; without a store it refuses.
	 *
	 * @return void
	 */
	public function testTheChannelIsOfferedOnlyWithASubjectAndPortaliq(): void {
		$installed = $this->createMock(originalClassName: IAppManager::class);
		$installed->method('isInstalled')->willReturn(value: true);
		$absent = $this->createMock(originalClassName: IAppManager::class);
		$absent->method('isInstalled')->willReturn(value: false);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$notice = ['subject' => 'Verlenging', 'body' => 'Uw termijn is verlengd.'];

		$channel = new PortalInboxChannel(appManager: $installed, logger: $logger);

		self::assertNull(actual: $channel->deliver(case: ['id' => 'case-1'], notice: $notice, store: null));
		self::assertNull(
			actual: (new PortalInboxChannel(appManager: $absent, logger: $logger))->deliver(case: ['portalSubject' => 'ps-1'], notice: $notice, store: null)
		);
		self::assertSame(
			expected: 'portal-inbox-unavailable',
			actual: $channel->deliver(case: ['portalSubject' => 'ps-1'], notice: $notice, store: null)['reasonCode'] ?? ''
		);
	}//end testTheChannelIsOfferedOnlyWithASubjectAndPortaliq()

	/**
	 * A store double: saveObject answers $answer (or throws it) and records the message; runAsSystem when $system.
	 *
	 * @param mixed $answer What a save answers, or a Throwable to throw.
	 * @param bool  $system Whether the store offers runAsSystem.
	 *
	 * @return object
	 */
	private function store(mixed $answer, bool $system=true): object {
		if ($system === false) {
			return new class($answer) {
				public array $saved = [];
				public function __construct(private mixed $answer) {
				}
				public function saveObject(array $object, object $options): mixed {
					$this->saved[] = [$object, $options->target->register, $options->target->schema];
					return $this->answer;
				}
			};
		}

		return new class($answer) {
			public array $saved = [];
			public int $asSystem = 0;
			public function __construct(private mixed $answer) {
			}
			public function runAsSystem(callable $operation): mixed {
				$this->asSystem++;
				return $operation();
			}
			public function saveObject(array $object, object $options): mixed {
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}
				$this->saved[] = [$object, $options->target->register, $options->target->schema];
				return $this->answer;
			}
		};
	}//end store()

	/**
	 * The channel with portaliq installed.
	 *
	 * @param ?LoggerInterface $logger The logger.
	 *
	 * @return PortalInboxChannel
	 */
	private function channel(?LoggerInterface $logger=null): PortalInboxChannel {
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(static fn (string $app): bool => $app === 'portaliq');

		return new PortalInboxChannel(appManager: $apps, logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)));
	}//end channel()

	/**
	 * The notice is saved as the system into the requester's inbox as a handler-to-citizen message; the answer carries its id.
	 *
	 * @return void
	 */
	public function testTheNoticeLandsInTheRequestersInbox(): void {
		$store = $this->store(['id' => 'msg-1']);

		$answer = $this->channel()->deliver(
			case: ['id' => 'case-1', 'identifier' => 'ZAAK-2026-1', 'title' => 'Verhuizing doorgeven', 'portalSubject' => ' ps-1 '],
			notice: ['subject' => 'Verlenging', 'body' => 'Uw termijn is verlengd.'],
			store: [$store, 'reg', 'msgs']
		);

		self::assertSame(1, $store->asSystem);
		[$message, $register, $schema] = $store->saved[0];
		self::assertSame(['reg', 'msgs'], [$register, $schema]);
		self::assertSame($answer['sentAt'], $message['sentAt']);
		self::assertNotFalse(\DateTimeImmutable::createFromFormat(DATE_ATOM, $message['sentAt']));
		unset($message['sentAt']);
		self::assertSame(
			[
				'caseId' => 'case-1', 'caseReference' => 'ZAAK-2026-1', 'caseTitle' => 'Verhuizing doorgeven', 'recipientRef' => 'ps-1', 'senderRef' => 'dossiq', 'senderType' => 'medewerker',
				'senderName' => 'Gemeente', 'subject' => 'Verlenging', 'content' => 'Uw termijn is verlengd.', 'direction' => 'handler_to_citizen',
			],
			$message
		);
		self::assertSame(['sent' => true, 'messageId' => 'msg-1'], array_slice($answer, 0, 2));
	}//end testTheNoticeLandsInTheRequestersInbox()

	/**
	 * The message id is the row's id, else its uuid, else its @self id; a store without runAsSystem saves directly.
	 *
	 * @return void
	 */
	public function testTheMessageIdIsReadFromTheSavedRow(): void {
		$case = ['id' => 'c', 'portalSubject' => 'ps'];
		$notice = ['subject' => 's', 'body' => 'b'];

		self::assertSame('u-1', $this->channel()->deliver(case: $case, notice: $notice, store: [$this->store(['uuid' => 'u-1']), 1, 2])['messageId']);
		self::assertSame('s-1', $this->channel()->deliver(case: $case, notice: $notice, store: [$this->store(['@self' => ['id' => ' s-1 ']]), 1, 2])['messageId']);
		$direct = $this->store(['id' => 'd-1'], false);
		self::assertSame('d-1', $this->channel()->deliver(case: $case, notice: $notice, store: [$direct, 1, 2])['messageId']);
		self::assertCount(1, $direct->saved);
	}//end testTheMessageIdIsReadFromTheSavedRow()

	/**
	 * A save that answers no id or no row, or throws, is a failed delivery; the throw is logged.
	 *
	 * @return void
	 */
	public function testAnInboxThatTakesNothingIsAFailedDelivery(): void {
		$case = ['id' => 'c', 'portalSubject' => 'ps'];
		$notice = ['subject' => 's', 'body' => 'b'];
		$failed = ['sent' => false, 'reasonCode' => 'portal-inbox-failed', 'reason' => 'The portal inbox did not accept the notice.'];

		self::assertSame($failed, $this->channel()->deliver(case: $case, notice: $notice, store: [$this->store(['id' => '  ']), 1, 2]));
		self::assertSame($failed, $this->channel()->deliver(case: $case, notice: $notice, store: [$this->store(null), 1, 2]));

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Dossiq requester notice: the portal inbox refused it');
		self::assertSame($failed, $this->channel($logger)->deliver(case: $case, notice: $notice, store: [$this->store(new \RuntimeException('down')), 1, 2]));
	}//end testAnInboxThatTakesNothingIsAFailedDelivery()
}//end class
