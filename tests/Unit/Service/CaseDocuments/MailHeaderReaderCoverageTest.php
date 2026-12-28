<?php

/**
 * MailHeaderReader parser-shape tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\MailHeaderReader;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Parsers that answer in shapes the reader cannot use.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseDocuments\MailHeaderReader::class)]
class MailHeaderReaderCoverageTest extends TestCase {

	/**
	 * Read an .eml through the given extraction service.
	 *
	 * @param mixed $extraction The service the container answers.
	 *
	 * @return array<string, mixed>
	 */
	private function read(mixed $extraction): array {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->willReturn($extraction);
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getName')->willReturn('mail.eml');

		return (new MailHeaderReader(container: $container, logger: $this->createMock(originalClassName: LoggerInterface::class)))->read(file: $file);
	}//end read()

	/**
	 * An extraction service without the structured parser reads as unreadable.
	 *
	 * @return void
	 */
	public function testAServiceWithoutTheParserIsUnreadable(): void {
		$this->assertSame(expected: ['unreadable' => true], actual: $this->read(extraction: new \stdClass()));
	}//end testAServiceWithoutTheParserIsUnreadable()

	/**
	 * A parse without a header list reads as unreadable.
	 *
	 * @return void
	 */
	public function testAParseWithoutHeadersIsUnreadable(): void {
		$this->assertSame(expected: ['unreadable' => true], actual: $this->read(extraction: $this->parser(headers: 'garbage')));
	}//end testAParseWithoutHeadersIsUnreadable()

	/**
	 * Non-text address tokens are skipped and the rest are kept.
	 *
	 * @return void
	 */
	public function testNonTextAddressTokensAreSkipped(): void {
		$mail = $this->read(extraction: $this->parser(headers: ['from' => [42, 'Jan <JAN@example.nl>'], 'to' => ['a@example.nl', ['x']]]));

		$this->assertSame(expected: 'jan@example.nl', actual: $mail['from']);
		$this->assertSame(expected: ['a@example.nl'], actual: $mail['to']);
	}//end testNonTextAddressTokensAreSkipped()

	/**
	 * A structured parser answering the given headers.
	 *
	 * @param mixed $headers The headers it answers.
	 *
	 * @return object
	 */
	private function parser(mixed $headers): object {
		return new class ($headers) {
			/**
			 * @param mixed $headers The headers.
			 */
			public function __construct(private readonly mixed $headers) {
			}

			/**
			 * Parse a mail.
			 *
			 * @param File $file The file.
			 *
			 * @return object
			 */
			public function parseEmlStructured(File $file): object {
				return (object)['headers' => $this->headers];
			}
		};
	}//end parser()
}//end class
