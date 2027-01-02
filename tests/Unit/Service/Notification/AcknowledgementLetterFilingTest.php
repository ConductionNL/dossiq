<?php

/**
 * Unit tests for AcknowledgementLetterFiling: the sent acknowledgement filed on its case.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Kernel\Contracts\CaseFileCollectorInterface;
use OCA\Dossiq\Service\CaseDocuments\CollectedFile;
use OCA\Dossiq\Service\Notification\AcknowledgementLetterFiling;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The letter's file name, content and provenance, and when nothing is filed.
 *
 * @covers \OCA\Dossiq\Service\Notification\AcknowledgementLetterFiling
 */
class AcknowledgementLetterFilingTest extends TestCase {

	/**
	 * The filing over a collector that records what it gets and answers a file id.
	 *
	 * @param array<int, array<string, mixed>> $calls  Receives the collect calls.
	 * @param ?LoggerInterface                 $logger The logger.
	 * @param bool                             $fails  Whether collect throws.
	 *
	 * @return AcknowledgementLetterFiling
	 */
	private function filing(?array &$calls, ?LoggerInterface $logger=null, bool $fails=false): AcknowledgementLetterFiling {
		$calls = [];
		$collector = $this->createMock(CaseFileCollectorInterface::class);
		$collector->method('collect')->willReturnCallback(
			function (string $caseId, CollectedFile $file) use (&$calls, $fails): string {
				if ($fails === true) {
					throw new RuntimeException('disk full');
				}
				$calls[] = ['caseId' => $caseId, 'fileName' => $file->fileName, 'content' => $file->content, 'provenance' => $file->provenance, 'mimeType' => $file->mimeType];
				return 'file-42';
			}
		);

		return new AcknowledgementLetterFiling($collector, ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end filing()

	/**
	 * The letter is filed as plain text named after its subject, with subject, blank line, body, and its provenance.
	 *
	 * @return void
	 */
	public function testTheLetterIsFiledWithItsProvenance(): void {
		$filing = $this->filing($calls);

		$this->assertSame('file-42', $filing->file('case-1', ['subject' => ' Ontvangst: uw aanvraag 12/34 ', 'body' => " Beste Anna,\n", 'template' => 'ack'], ['channel' => 'email', 'sentAt' => '2026-12-07T10:00:00Z']));
		$this->assertSame(
			[
				'caseId' => 'case-1',
				'fileName' => 'Ontvangst  uw aanvraag 12 34.txt',
				'content' => "Ontvangst: uw aanvraag 12/34\n\nBeste Anna,\n",
				'provenance' => ['kind' => 'sent-notice', 'template' => 'ack', 'channel' => 'email', 'at' => '2026-12-07T10:00:00Z'],
				'mimeType' => 'text/plain',
			],
			$calls[0]
		);
	}//end testTheLetterIsFiledWithItsProvenance()

	/**
	 * Without a usable subject the file is Ontvangstbevestiging.txt and the content is the body alone.
	 *
	 * @return void
	 */
	public function testWithoutASubjectTheNameIsOntvangstbevestiging(): void {
		$filing = $this->filing($calls);
		$filing->file('c', ['body' => 'Tekst'], []);
		$filing->file('c', ['subject' => '???', 'body' => 'Tekst'], []);

		$this->assertSame(['Ontvangstbevestiging.txt', "Tekst\n"], [$calls[0]['fileName'], $calls[0]['content']]);
		$this->assertSame(['kind' => 'sent-notice', 'template' => '', 'channel' => '', 'at' => ''], $calls[0]['provenance']);
		$this->assertSame('Ontvangstbevestiging.txt', $calls[1]['fileName']);
		$this->assertSame("???\n\nTekst\n", $calls[1]['content']);
	}//end testWithoutASubjectTheNameIsOntvangstbevestiging()

	/**
	 * An empty body files nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyBodyFilesNothing(): void {
		$filing = $this->filing($calls);

		$this->assertSame('', $filing->file('c', ['subject' => 'S', 'body' => "  \n"], []));
		$this->assertSame([], $calls);
	}//end testAnEmptyBodyFilesNothing()

	/**
	 * A collector that fails files nothing, and says so.
	 *
	 * @return void
	 */
	public function testAFailedFilingIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('could not be filed'), ['case' => 'case-1', 'reason' => 'disk full']);

		$this->assertSame('', $this->filing($calls, $logger, true)->file('case-1', ['body' => 'x'], []));
	}//end testAFailedFilingIsLogged()
}//end class
