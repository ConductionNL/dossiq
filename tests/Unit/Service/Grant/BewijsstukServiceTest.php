<?php

/**
 * BewijsstukService Unit Tests.
 *
 * Exercises evidence-document handling (REQ-SUB-007): the per-phase type
 * whitelist, retention assignment, SHA-256 hashing/verification, retention
 * end-date math and immutability guarding.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Grant
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Grant;

use DateTimeImmutable;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Grant\BewijsstukService;
use OCP\AppFramework\OCS\OCSBadRequestException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 *
 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/tasks.md#TASK-SUB-21
 */
#[CoversClass(\OCA\Dossiq\Service\Grant\BewijsstukService::class)]
#[UsesClass(\OCA\Dossiq\Service\Grant\GrantSchemaLookup::class)]
class BewijsstukServiceTest extends TestCase {

	private BewijsstukService $service;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		$settings = $this->createMock(SettingsService::class);
		$logger = $this->createMock(LoggerInterface::class);
		$this->service = new BewijsstukService($settings, $logger);
	}//end setUp()

	/**
	 * @return void
	 */
	public function testTypeWhitelist(): void {
		$this->assertTrue($this->service->isTypeAllowed('request', 'projectplan'));
		$this->assertTrue($this->service->isTypeAllowed('determination', 'auditorsStatement'));
		// accountantsverklaring is not an aanvraag-phase document.
		$this->assertFalse($this->service->isTypeAllowed('request', 'auditorsStatement'));
		$this->assertFalse($this->service->isTypeAllowed('unknown', 'projectplan'));
	}//end testTypeWhitelist()

	/**
	 * @return void
	 */
	public function testRetentionDefaultsAndOverride(): void {
		$this->assertSame(7, $this->service->bewaartermijnJaren('request'));
		$this->assertSame(10, $this->service->bewaartermijnJaren('determination'));
		// Regeling override wins.
		$this->assertSame(15, $this->service->bewaartermijnJaren('request', 15));
		// Zero/negative override is ignored.
		$this->assertSame(7, $this->service->bewaartermijnJaren('request', 0));
	}//end testRetentionDefaultsAndOverride()

	/**
	 * @return void
	 */
	public function testRetentionEndDate(): void {
		$from = new DateTimeImmutable('2026-06-01');
		$this->assertSame('2033-06-01', $this->service->bewaartermijnEinde($from, 7)->format('Y-m-d'));
	}//end testRetentionEndDate()

	/**
	 * @return void
	 */
	public function testHashRoundTrip(): void {
		$contents = 'projectplan v1';
		$hash = $this->service->computeHash($contents);
		$this->assertSame(64, strlen($hash));
	}//end testHashRoundTrip()

	/**
	 * REQ-SUB-007: immutability guard rejects mutating a vaststelling-linked
	 * bewijsstuk.
	 *
	 * @return void
	 */
	public function testImmutabilityGuard(): void {
		// Mutable document passes.
		$this->service->assertMutable(['immutable' => false]);
		$this->expectException(OCSBadRequestException::class);
		$this->service->assertMutable(['immutable' => true]);
	}//end testImmutabilityGuard()

	/**
	 * Create stores the record with its retention and the hash of the contents.
	 *
	 * @return void
	 */
	public function testCreateStoresTheRecordWithTheContentHash(): void {
		$store = $this->store(fails: false);

		$created = $this->serviceOver(objectService: $store)->create(
			['linkedIn' => 'determination', 'evidenceType' => 'auditorsStatement', 'title' => 'Verklaring'],
			'pdf bytes',
			12
		);

		$this->assertCount(1, $store->saved);
		$this->assertSame(hash('sha256', 'pdf bytes'), $store->saved[0]['fileHashSha256']);
		$this->assertSame(12, $store->saved[0]['retentionPeriodYears']);
		$this->assertTrue($store->saved[0]['immutable']);
		$this->assertSame('Verklaring', $created['title']);
	}//end testCreateStoresTheRecordWithTheContentHash()

	/**
	 * A type not allowed in the phase is refused before anything is stored.
	 *
	 * @return void
	 */
	public function testCreateRefusesATypeNotAllowedInThePhase(): void {
		$store = $this->store(fails: false);

		try {
			$this->serviceOver(objectService: $store)->create(['linkedIn' => 'request', 'evidenceType' => 'auditorsStatement']);
			$this->fail('The type was not refused.');
		} catch (OCSBadRequestException $e) {
			$this->assertSame('Bewijsstuktype "auditorsStatement" is niet toegestaan voor fase "request"', $e->getMessage());
		}

		$this->assertSame([], $store->saved);
	}//end testCreateRefusesATypeNotAllowedInThePhase()

	/**
	 * A failing write is logged and refused with a domain error.
	 *
	 * @return void
	 */
	public function testCreateRefusesAFailingWrite(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains('bewijsstuk create failed: disk full'));

		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage('Kon bewijsstuk niet opslaan');

		$this->serviceOver(objectService: $this->store(fails: true), logger: $logger)->create(['linkedIn' => 'request', 'evidenceType' => 'projectplan']);
	}//end testCreateRefusesAFailingWrite()

	/**
	 * The service over an object service, with the register and schema configured.
	 *
	 * @param object               $objectService The object service.
	 * @param LoggerInterface|null $logger        The logger.
	 *
	 * @return BewijsstukService The service.
	 */
	private function serviceOver(object $objectService, ?LoggerInterface $logger = null): BewijsstukService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['register' => 'dossiq', 'bewijsstuk_schema' => 'bewijsstuk'][$key] ?? ''
		);

		return new BewijsstukService($settings, ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end serviceOver()

	/**
	 * An object service that keeps each save, or fails it.
	 *
	 * @param bool $fails Whether a save throws.
	 *
	 * @return object The object service.
	 */
	private function store(bool $fails): object {
		return new class($fails) {
			/**
			 * The saved objects.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $saved = [];

			/**
			 * Constructor.
			 *
			 * @param bool $fails Whether a save throws.
			 */
			public function __construct(private readonly bool $fails) {
			}

			/**
			 * Keep the save, or fail it.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param mixed                $options Where it is saved.
			 *
			 * @return array<string, mixed> The object as stored.
			 */
			public function saveObject(array $object, mixed $options = null): array {
				if ($this->fails === true) {
					throw new \RuntimeException('disk full');
				}

				$this->saved[] = $object;
				return $object;
			}
		};
	}//end store()
}//end class
