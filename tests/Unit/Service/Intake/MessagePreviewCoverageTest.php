<?php

/**
 * MessagePreview edge tests: deep nesting, malformed parts, encoded names and bodies.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Intake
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

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\MessagePreview;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The preview of messages a mailbox delivers in odd shapes.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Intake\MessagePreview::class)]
class MessagePreviewCoverageTest extends TestCase {

	/**
	 * A multipart message nested deeper than the walk goes yields no text from the deep part.
	 *
	 * @return void
	 */
	public function testNestingBeyondTheLimitIsNotRead(): void {
		$inner = "Content-Type: text/plain\n\nToo deep";
		for ($level = 5; $level >= 1; $level--) {
			$inner = "Content-Type: multipart/mixed; boundary=\"b{$level}\"\n\n--b{$level}\n{$inner}\n--b{$level}--\n";
		}

		$message = "From: A <a@example.org>\n".$inner;

		self::assertSame(expected: '', actual: (new MessagePreview())->read(original: $message)['preview']);

		$shallow = "Content-Type: multipart/mixed; boundary=\"b1\"\n\n--b1\nContent-Type: text/plain\n\nShallow\n--b1--\n";
		self::assertSame(expected: 'Shallow', actual: (new MessagePreview())->read(original: $shallow)['preview']);
	}//end testNestingBeyondTheLimitIsNotRead()

	/**
	 * A header line without a colon is skipped, and a multipart without a boundary has no parts.
	 *
	 * @return void
	 */
	public function testMalformedHeadersAndBoundarylessMultipart(): void {
		$read = (new MessagePreview())->read(original: "From: \"Jan Jansen\" <jan@example.org>\nnot a header\nContent-Type: multipart/mixed\n\nbody");

		self::assertSame(expected: ['senderName' => 'Jan Jansen', 'preview' => '', 'attachments' => []], actual: $read);
	}//end testMalformedHeadersAndBoundarylessMultipart()

	/**
	 * An inline text part with a name is read as text; an RFC 2231 encoded name is decoded.
	 *
	 * @return void
	 */
	public function testInlineTextIsTextAndEncodedNamesAreDecoded(): void {
		$message = "Content-Type: multipart/mixed; boundary=\"x\"\n\n"
			."--x\nContent-Type: text/plain; name=\"note.txt\"\nContent-Disposition: inline; filename=\"note.txt\"\n\nInline note\n"
			."--x\nContent-Type: application/pdf\nContent-Disposition: attachment; filename*=UTF-8''besluit%20v2.pdf\n\n%PDF\n"
			."--x--\n";

		$read = (new MessagePreview())->read(original: $message);

		self::assertSame(expected: 'Inline note', actual: $read['preview']);
		self::assertSame(expected: ['besluit v2.pdf'], actual: $read['attachments']);
	}//end testInlineTextIsTextAndEncodedNamesAreDecoded()

	/**
	 * A base64 text body is decoded for the preview.
	 *
	 * @return void
	 */
	public function testABase64BodyIsDecoded(): void {
		$message = "Content-Type: text/plain\nContent-Transfer-Encoding: base64\n\n".chunk_split(base64_encode('Goedemorgen, mijn aanvraag'), 12, "\n");

		self::assertSame(expected: 'Goedemorgen, mijn aanvraag', actual: (new MessagePreview())->read(original: $message)['preview']);
	}//end testABase64BodyIsDecoded()
}//end class
