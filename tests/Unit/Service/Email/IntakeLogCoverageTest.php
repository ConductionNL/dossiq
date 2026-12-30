<?php

/**
 * IntakeLog coverage tests
 *
 * The sweep's lookup of a mail message it already logged.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Email
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\Email\IntakeLog;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Coverage tests for IntakeLog::findMailEntry().
 */
#[CoversClass(\OCA\Dossiq\Service\Email\IntakeLog::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\IntakeLogStore::class)]
class IntakeLogCoverageTest extends TestCase {

	/**
	 * An intake log whose search() is stubbed.
	 *
	 * @return IntakeLog&MockObject
	 */
	private function log(): IntakeLog {
		return $this->getMockBuilder(className: IntakeLog::class)
			->setConstructorArgs(
				[
					'settingsService' => $this->createMock(SettingsService::class),
					'time' => $this->createMock(ITimeFactory::class),
					'logger' => $this->createMock(LoggerInterface::class),
					'timeline' => $this->createMock(CaseTimeline::class),
				]
			)
			->onlyMethods(['search'])
			->getMock();
	}//end log()

	/**
	 * A known message is found by its account, folder and uid; non-array rows are skipped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function testFindsTheFirstRowForTheMessage(): void {
		$log = $this->log();
		$log->expects($this->once())
			->method('search')
			->with(['accountId' => 7, 'mailbox' => 'INBOX', 'uid' => 42, '_limit' => 1])
			->willReturn(['not-a-row', ['id' => 'entry-1'], ['id' => 'entry-2']]);

		$this->assertSame(expected: ['id' => 'entry-1'], actual: $log->findMailEntry(accountId: 7, mailbox: 'INBOX', uid: 42));
	}//end testFindsTheFirstRowForTheMessage()

	/**
	 * A message the log has not seen is null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function testANewMessageIsNull(): void {
		$log = $this->log();
		$log->method('search')->willReturn(['scalar']);

		$this->assertNull(actual: $log->findMailEntry(accountId: 7, mailbox: 'INBOX', uid: 42));
	}//end testANewMessageIsNull()

	/**
	 * An incomplete key is null and searches nothing.
	 *
	 * @param integer $accountId The account.
	 * @param string  $mailbox   The folder.
	 * @param integer $uid       The uid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	#[DataProvider('incompleteKeys')]
	public function testAnIncompleteKeySearchesNothing(int $accountId, string $mailbox, int $uid): void {
		$log = $this->log();
		$log->expects($this->never())->method('search');

		$this->assertNull(actual: $log->findMailEntry(accountId: $accountId, mailbox: $mailbox, uid: $uid));
	}//end testAnIncompleteKeySearchesNothing()

	/**
	 * Keys missing one part.
	 *
	 * @return array<string, array{int, string, int}>
	 */
	public static function incompleteKeys(): array {
		return [
			'no account' => [0, 'INBOX', 42],
			'no uid' => [7, 'INBOX', 0],
			'blank folder' => [7, '  ', 42],
		];
	}//end incompleteKeys()
}//end class
