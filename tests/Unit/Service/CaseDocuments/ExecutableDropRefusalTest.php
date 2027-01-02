<?php

/**
 * Tests for ExecutableDropRefusal: an executable dropped into a case folder is removed and its dropper told.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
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

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Notification\Notifier;
use OCA\Dossiq\Service\CaseDocuments\ExecutableContentCheck;
use OCA\Dossiq\Service\CaseDocuments\ExecutableDropRefusal;
use OCP\Files\File;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(ExecutableDropRefusal::class)]
#[UsesClass(ExecutableContentCheck::class)]
class ExecutableDropRefusalTest extends TestCase {
	private const CASE_ID = '11111111-1111-4111-8111-111111111111';

	private INotificationManager&MockObject $notifications;

	private INotification&MockObject $notification;

	private IUserSession&MockObject $session;

	protected function setUp(): void {
		$this->notification = $this->createMock(INotification::class);
		foreach (['setApp', 'setUser', 'setDateTime', 'setObject', 'setSubject'] as $setter) {
			$this->notification->method($setter)->willReturnSelf();
		}

		$this->notifications = $this->createMock(INotificationManager::class);
		$this->notifications->method('createNotification')->willReturn($this->notification);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jan');
		$this->session = $this->createMock(IUserSession::class);
		$this->session->method('getUser')->willReturn($user);
	}//end setUp()

	public function testAnExecutableIsRemovedAndItsDropperToldWhy(): void {
		$node = $this->node(name: 'setup.exe', content: 'MZ..');
		$node->expects($this->once())->method('delete');
		$this->notification->expects($this->once())->method('setUser')->with('jan')->willReturnSelf();
		$this->notification->expects($this->once())->method('setSubject')->with(
			Notifier::SUBJECT_EXECUTABLE_REFUSED,
			['caseId' => self::CASE_ID, 'fileName' => 'setup.exe']
		)->willReturnSelf();
		$this->notifications->expects($this->once())->method('notify')->with($this->notification);

		$this->assertTrue(condition: $this->refusal()->refuses(node: $node, caseId: self::CASE_ID));
	}//end testAnExecutableIsRemovedAndItsDropperToldWhy()

	public function testARenamedBinaryIsRefusedByItsBytes(): void {
		$node = $this->node(name: 'report.pdf', content: "\x7fELF");
		$node->expects($this->once())->method('delete');

		$this->assertTrue(condition: $this->refusal()->refuses(node: $node, caseId: self::CASE_ID));
	}//end testARenamedBinaryIsRefusedByItsBytes()

	public function testATextFileThatStartsWithMzIsKept(): void {
		$node = $this->node(name: 'notes.txt', content: 'MZ-2024 meeting notes', mimeType: 'text/plain');
		$node->expects($this->never())->method('delete');
		$this->notifications->expects($this->never())->method('notify');

		$this->assertFalse(condition: $this->refusal()->refuses(node: $node, caseId: self::CASE_ID));
	}//end testATextFileThatStartsWithMzIsKept()

	public function testAnOrdinaryDocumentIsLeftAlone(): void {
		$node = $this->node(name: 'report.pdf', content: '%PDF-1.7');
		$node->expects($this->never())->method('delete');
		$this->notifications->expects($this->never())->method('notify');

		$this->assertFalse(condition: $this->refusal()->refuses(node: $node, caseId: self::CASE_ID));
	}//end testAnOrdinaryDocumentIsLeftAlone()

	public function testWithoutASignedInUserTheFileIsStillRemoved(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$node = $this->node(name: 'setup.exe', content: '');
		$node->expects($this->once())->method('delete');
		$this->notifications->expects($this->never())->method('notify');

		$refusal = new ExecutableDropRefusal(
			executables: new ExecutableContentCheck(),
			notifications: $this->notifications,
			userSession: $session,
			logger: $this->createMock(LoggerInterface::class),
		);

		$this->assertTrue(condition: $refusal->refuses(node: $node, caseId: self::CASE_ID));
	}//end testWithoutASignedInUserTheFileIsStillRemoved()

	public function testAFailedNoticeDoesNotUndoTheRemoval(): void {
		$node = $this->node(name: 'setup.exe', content: '');
		$node->expects($this->once())->method('delete');
		$this->notifications->method('notify')->willThrowException(new RuntimeException('bell is down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$refusal = new ExecutableDropRefusal(
			executables: new ExecutableContentCheck(),
			notifications: $this->notifications,
			userSession: $this->session,
			logger: $logger,
		);

		$this->assertTrue(condition: $refusal->refuses(node: $node, caseId: self::CASE_ID));
	}//end testAFailedNoticeDoesNotUndoTheRemoval()

	/**
	 * The refusal with the real executable check.
	 *
	 * @return ExecutableDropRefusal The refusal.
	 */
	private function refusal(): ExecutableDropRefusal {
		return new ExecutableDropRefusal(
			executables: new ExecutableContentCheck(),
			notifications: $this->notifications,
			userSession: $this->session,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end refusal()

	/**
	 * A file node with this name and content.
	 *
	 * @param string $name The file name.
	 * @param string $content The content.
	 * @param string $mimeType The stored mime type.
	 *
	 * @return File&MockObject The node.
	 */
	private function node(string $name, string $content, string $mimeType = 'application/octet-stream'): File&MockObject {
		$node = $this->createMock(File::class);
		$node->method('getName')->willReturn($name);
		$node->method('getMimeType')->willReturn($mimeType);
		$node->method('fopen')->willReturnCallback(
			static function () use ($content) {
				$stream = fopen('php://memory', 'r+');
				fwrite($stream, $content);
				rewind($stream);
				return $stream;
			}
		);

		return $node;
	}//end node()
}//end class
