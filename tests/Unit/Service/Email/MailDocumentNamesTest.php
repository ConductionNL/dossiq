<?php

/**
 * Tests for MailDocumentNames: how a filed mail is named and dated.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Email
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
 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\Email\MailDocumentNames;
use PHPUnit\Framework\TestCase;

/**
 * File names a folder can hold, and the day a message was sent.
 *
 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
 */
class MailDocumentNamesTest extends TestCase {

	/**
	 * A subject is cleaned of what a file name cannot hold, never empty and kept short.
	 *
	 * @return void
	 */
	public function testTheFileNameIsSafe(): void {
		$names = new MailDocumentNames();

		self::assertSame(expected: 'Re a b c.eml', actual: $names->fileName(name: 'Re: a/b\\c', fallback: 'mail', extension: 'eml'));
		self::assertSame(expected: 'mail.eml', actual: $names->fileName(name: ' ... ', fallback: 'mail', extension: 'eml'));
		self::assertSame(expected: 'plan.pdf', actual: $names->fileName(name: 'plan.pdf', fallback: 'x', extension: ''));
		self::assertSame(expected: 124, actual: mb_strlen($names->fileName(name: str_repeat('x', 300), fallback: 'mail', extension: 'eml')));
	}//end testTheFileNameIsSafe()

	/**
	 * The day comes from the sent time in UTC; without one it is today.
	 *
	 * @return void
	 */
	public function testTheDayIsTheSentDay(): void {
		$names = new MailDocumentNames();

		self::assertSame(expected: '2026-11-30', actual: $names->day(sentAt: 'Tue, 01 Dec 2026 00:30:00 +0100'));
		self::assertSame(expected: date('Y-m-d'), actual: $names->day(sentAt: ''));
		self::assertSame(expected: date('Y-m-d'), actual: $names->day(sentAt: 'not a date'));
	}//end testTheDayIsTheSentDay()
}//end class
