<?php
/**
 * A gateway row read into an inbound message.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Email
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\Email\InboundMessageRow;
use PHPUnit\Framework\TestCase;

/**
 * The row's own account, folder and message id win; header names are lower-cased.
 */
class InboundMessageRowTest extends TestCase {

	/**
	 * The caller's account and folder fill only what the row leaves out.
	 *
	 * @return void
	 */
	public function testTheCallersAccountAndFolderFillTheGaps(): void {
		$message = (new InboundMessageRow())->message(row: ['uid' => '3', 'to' => 'zaken@zuiddrecht.example'], accountId: 4, mailbox: 'INBOX');

		$this->assertSame(expected: 4, actual: $message->accountId);
		$this->assertSame(expected: 'INBOX', actual: $message->mailbox);
		$this->assertSame(expected: 3, actual: $message->uid);
		$this->assertSame(expected: 'zaken@zuiddrecht.example', actual: $message->to);
		$this->assertSame(expected: [], actual: $message->headers);
	}//end testTheCallersAccountAndFolderFillTheGaps()

	/**
	 * Header names are lower-cased and values become text.
	 *
	 * @return void
	 */
	public function testHeaderNamesAreLowerCased(): void {
		$message = (new InboundMessageRow())->message(row: ['headers' => ['Auto-Submitted' => 'auto-replied', 'X-Count' => 2]]);

		$this->assertSame(expected: ['auto-submitted' => 'auto-replied', 'x-count' => '2'], actual: $message->headers);
	}//end testHeaderNamesAreLowerCased()
}//end class
