<?php

/**
 * ConnectedMessageReader header and attachment tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Email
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
 *
 * @spec openspec/specs/case-email-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\Email\ConnectedMessageReader;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Headers read from a mail's source, the first of a repeated one; attachments only from objects with content.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Email\ConnectedMessageReader::class)]
class ConnectedMessageReaderCoverageTest extends TestCase {

	/**
	 * A repeated header answers its first value; the date is normalised to UTC and the message id unwrapped.
	 *
	 * @return void
	 */
	public function testHeadersTakeTheFirstOfARepeatedHeader(): void {
		$source = "Subject: Bezwaar\r\nFrom: a@example.org\r\nTo: b@example.org\r\nTo: c@example.org\r\n"
			."Date: Mon, 07 Dec 2026 10:00:00 +0100\r\nMessage-ID: <m-1@example.org>\r\n\r\nBody";

		self::assertSame(
			expected: [
				'subject' => 'Bezwaar',
				'from' => 'a@example.org',
				'to' => 'b@example.org',
				'sentAt' => '2026-12-07T09:00:00Z',
				'messageId' => 'm-1@example.org',
			],
			actual: ConnectedMessageReader::headers(source: $source)
		);
	}//end testHeadersTakeTheFirstOfARepeatedHeader()

	/**
	 * No list of attachments gives none; entries that are not attachments are skipped.
	 *
	 * @return void
	 */
	public function testAttachmentFilesSkipWhatIsNotAnAttachment(): void {
		self::assertSame(expected: [], actual: ConnectedMessageReader::attachmentFiles(found: null));
		self::assertSame(expected: [], actual: ConnectedMessageReader::attachmentFiles(found: ['not an attachment', new \stdClass()]));
	}//end testAttachmentFilesSkipWhatIsNotAnAttachment()

	/**
	 * An attachment without a name or type getter still gives its content, with an empty name and type.
	 *
	 * @return void
	 */
	public function testAnAttachmentWithoutNameOrTypeGettersStillGivesItsContent(): void {
		$attachment = new class() {
			public function getContent(): string {
				return 'bytes';
			}
		};

		self::assertSame(
			expected: [['name' => '', 'mimeType' => '', 'content' => 'bytes']],
			actual: ConnectedMessageReader::attachmentFiles(found: [$attachment])
		);
	}//end testAnAttachmentWithoutNameOrTypeGettersStillGivesItsContent()
}//end class
