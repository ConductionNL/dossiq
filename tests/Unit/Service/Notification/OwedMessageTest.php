<?php

/**
 * Tests for the message a moment owes the applicant.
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
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/besluitvorming-leaf/spec.md#requirement-an-inadmissible-verdict-ends-the-case-at-intake-req-dec-02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Service\Notification\OwedMessage;
use PHPUnit\Framework\TestCase;

/**
 * The owed message keeps what it was given and reads back as data.
 */
class OwedMessageTest extends TestCase {

	/**
	 * Every field reads back, and the data form names all four.
	 *
	 * @return void
	 */
	public function testTheMessageReadsBackAsData(): void {
		$message = new OwedMessage(caseType: ['id' => 'ct-1'], moment: 'case-decided', template: 'niet-ontvankelijk', context: ['reason' => 'late']);

		$this->assertSame(expected: 'case-decided', actual: $message->moment);
		$this->assertSame(
			expected: ['caseType' => ['id' => 'ct-1'], 'moment' => 'case-decided', 'template' => 'niet-ontvankelijk', 'context' => ['reason' => 'late']],
			actual: $message->jsonSerialize()
		);
	}//end testTheMessageReadsBackAsData()

	/**
	 * Without a context the message carries an empty one.
	 *
	 * @return void
	 */
	public function testTheContextDefaultsToEmpty(): void {
		$message = new OwedMessage(caseType: [], moment: 'm', template: 'tpl');

		$this->assertSame(expected: [], actual: $message->context);
		$this->assertSame(expected: [], actual: $message->jsonSerialize()['context']);
	}//end testTheContextDefaultsToEmpty()
}//end class
