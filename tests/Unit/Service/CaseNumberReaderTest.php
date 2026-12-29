<?php

/**
 * CaseNumberReader unit tests
 *
 * A letter names the case by its number: the reader tells a UUID from a case
 * number, and reads the number of a case UUID as the system, answering '' when
 * the store is not configured, the case is unknown or the read fails.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/burger-notifications/spec.md#requirement-every-requester-letter-names-the-case-by-its-number
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseNumberReader;
use OCA\Dossiq\Service\SettingsService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests for CaseNumberReader.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseNumberReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
class CaseNumberReaderTest extends TestCase {

	/**
	 * A case UUID.
	 */
	private const CASE_ID = 'cecc92cc-1234-4abc-8def-0123456789ab';

	/**
	 * The settings mock.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settings;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings = $this->createMock(SettingsService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The reader under test, with the given object service and configuration.
	 *
	 * @param object|null $objectService The object service.
	 * @param string      $register      The configured register.
	 * @param string      $schema        The configured case schema.
	 *
	 * @return CaseNumberReader
	 */
	private function reader(?object $objectService, string $register = '5', string $schema = '7'): CaseNumberReader {
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => $register,
				'case_schema' => $schema,
				default => '',
			}
		);

		return new CaseNumberReader(settings: $this->settings, logger: $this->logger);
	}//end reader()

	/**
	 * An object service that answers one row (or throws), and records how it was asked.
	 *
	 * @param mixed $answer The row, or a Throwable to throw.
	 *
	 * @return object
	 */
	private function objectService(mixed $answer): object {
		return new class($answer) {
			/**
			 * Whether the read ran as the system.
			 *
			 * @var bool
			 */
			public bool $asSystem = false;

			/**
			 * The id asked for.
			 *
			 * @var string|null
			 */
			public ?string $askedId = null;

			/**
			 * Constructor.
			 *
			 * @param mixed $answer The answer.
			 */
			public function __construct(private mixed $answer) {
			}

			/**
			 * Run as the system.
			 *
			 * @param callable $operation The operation.
			 *
			 * @return mixed
			 */
			public function runAsSystem(callable $operation): mixed {
				$this->asSystem = true;
				return $operation();
			}

			/**
			 * Find one object.
			 *
			 * @param string $id      The id.
			 * @param mixed  $options The options.
			 *
			 * @return mixed
			 */
			public function find(string $id, mixed $options = null): mixed {
				$this->askedId = $id;
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};
	}//end objectService()

	/**
	 * A UUID, in any case and with surrounding space, is a case id; a case number is not.
	 *
	 * @return void
	 */
	public function testIsCaseIdTellsAUuidFromACaseNumber(): void {
		$reader = $this->reader(objectService: null);

		$this->assertTrue($reader->isCaseId(self::CASE_ID));
		$this->assertTrue($reader->isCaseId('  '.strtoupper(self::CASE_ID).' '));
		$this->assertFalse($reader->isCaseId('2026-0123'));
		$this->assertFalse($reader->isCaseId(self::CASE_ID.'0'));
		$this->assertFalse($reader->isCaseId(''));
	}//end testIsCaseIdTellsAUuidFromACaseNumber()

	/**
	 * The number is read as the system for the trimmed id, and trimmed.
	 *
	 * @return void
	 */
	public function testNumberOfReadsTheIdentifierAsTheSystem(): void {
		$service = $this->objectService(answer: ['id' => self::CASE_ID, 'identifier' => ' 2026-0123 ']);

		$this->assertSame('2026-0123', $this->reader(objectService: $service)->numberOf(' '.self::CASE_ID.' '));
		$this->assertTrue($service->asSystem);
		$this->assertSame(self::CASE_ID, $service->askedId);
	}//end testNumberOfReadsTheIdentifierAsTheSystem()

	/**
	 * A case without an identifier, or an unknown case, has no number.
	 *
	 * @return void
	 */
	public function testNumberOfAnswersEmptyForACaseWithoutNumberOrAnUnknownCase(): void {
		$this->assertSame('', $this->reader(objectService: $this->objectService(answer: ['id' => self::CASE_ID]))->numberOf(self::CASE_ID));

		$this->setUp();
		$this->assertSame('', $this->reader(objectService: $this->objectService(answer: new DoesNotExistException('gone')))->numberOf(self::CASE_ID));

		$this->setUp();
		$this->assertSame('', $this->reader(objectService: $this->objectService(answer: 'not a row'))->numberOf(self::CASE_ID));
	}//end testNumberOfAnswersEmptyForACaseWithoutNumberOrAnUnknownCase()

	/**
	 * Without an object service, a register, a schema or an id, nothing is read.
	 *
	 * @return void
	 */
	public function testNumberOfAnswersEmptyWhenNotConfigured(): void {
		$this->assertSame('', $this->reader(objectService: null)->numberOf(self::CASE_ID));

		foreach ([['', '7', self::CASE_ID], ['5', '', self::CASE_ID], ['5', '7', '  ']] as [$register, $schema, $id]) {
			$this->setUp();
			$service = $this->objectService(answer: ['identifier' => '2026-0001']);
			$this->assertSame('', $this->reader(objectService: $service, register: $register, schema: $schema)->numberOf($id));
			$this->assertNull($service->askedId);
		}
	}//end testNumberOfAnswersEmptyWhenNotConfigured()

	/**
	 * A failing read is logged as a warning and answers no number.
	 *
	 * @return void
	 */
	public function testNumberOfLogsAndAnswersEmptyWhenTheReadFails(): void {
		$reader = $this->reader(objectService: $this->objectService(answer: new RuntimeException('database away')));
		$this->logger->expects($this->once())->method('warning')->with(
			'Dossiq: the case number for a letter could not be read',
			['case' => self::CASE_ID, 'error' => 'database away']
		);

		$this->assertSame('', $reader->numberOf(self::CASE_ID));
	}//end testNumberOfLogsAndAnswersEmptyWhenTheReadFails()
}//end class
