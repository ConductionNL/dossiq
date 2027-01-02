<?php

/**
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Kernel\Contracts\CaseDocumentProvenanceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\CarryMailPartiesIntoRegister;
use OCA\Dossiq\Service\CaseDocuments\MailPartyRecords;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The parties of mail collected before the mailParty schema existed are carried into the register once.
 *
 * @spec openspec/changes/mail-parties-in-register/specs/woo-review-reports/spec.md#requirement-the-parties-of-collected-mail-are-register-objects-req-wrr-005
 */
#[CoversClass(CarryMailPartiesIntoRegister::class)]
#[UsesClass(MailPartyRecords::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\RepairSchema::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\RepairSchemas::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class CarryMailPartiesIntoRegisterTest extends TestCase {

	/**
	 * The fake object service holding the joins and the written parties.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * The app config as stored.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * Set up the joins: two mails and a document that is no mail.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new class {
			/** @var list<array<string, mixed>> */
			public array $joins = [
				['id' => 'j-1', 'case' => 'case-1', 'informatieobject' => 'doc-1'],
				['id' => 'j-2', 'case' => 'case-1', 'informatieobject' => 'doc-2'],
				['id' => 'j-3', 'case' => 'case-2', 'informatieobject' => 'doc-3'],
				['id' => 'j-4', 'case' => '', 'informatieobject' => 'doc-4'],
			];

			/** @var list<array<string, mixed>> */
			public array $parties = [];

			public bool $asSystem = false;

			/** The document whose parties cannot be saved, or empty. */
			public string $failOn = '';

			public bool $wroteAsCaller = false;

			/**
			 * @param string               $register The register slug.
			 * @param string               $schema   The schema slug.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				if ($schema === 'mailParty') {
					return array_values(array_filter(
						$this->parties,
						static fn (array $row): bool => $row['case'] === $filters['case'] && $row['document'] === $filters['document']
					));
				}

				if ((int)($filters['_page'] ?? 1) > 1) {
					return [];
				}

				return $this->joins;
			}

			/**
			 * @param array<string, mixed> $object  The object.
			 * @param ObjectSaveOptions    $options Where it goes.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options): array {
				if ($this->asSystem === false) {
					$this->wroteAsCaller = true;
				}

				if ($this->failOn !== '' && ($object['document'] ?? '') === $this->failOn) {
					throw new \RuntimeException('register unavailable');
				}

				$this->parties[] = $object;
				return $object;
			}

			/**
			 * @param callable $work The work.
			 *
			 * @return void
			 */
			public function runAsSystem(callable $work): void {
				$this->asSystem = true;
				$work();
				$this->asSystem = false;
			}
		};
	}//end setUp()

	/**
	 * The step under test.
	 *
	 * @param array<string, string> $schemas The configured schema keys.
	 *
	 * @return CarryMailPartiesIntoRegister
	 */
	private function step(array $schemas = ['dossier_zaakinformatieobject_schema' => 'zaakinformatieobject', 'mail_party_schema' => 'mailParty']): CarryMailPartiesIntoRegister {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ((['register' => 'dossiq'] + $schemas)[$key] ?? $default)
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$provenance = $this->createMock(CaseDocumentProvenanceInterface::class);
		$provenance->method('mailOf')->willReturnCallback(
			static fn (string $caseId, string $documentId): array => [
				'doc-1' => ['known' => true, 'unreadable' => false, 'from' => 'anna@gemeente.nl', 'to' => ['bob@example.org'], 'cc' => [], 'date' => 'd1', 'messageId' => 'm1'],
				'doc-2' => ['known' => true, 'unreadable' => true, 'from' => '', 'to' => [], 'cc' => [], 'date' => '', 'messageId' => ''],
				'doc-3' => ['known' => false, 'unreadable' => false, 'from' => '', 'to' => [], 'cc' => [], 'date' => '', 'messageId' => ''],
			][$documentId] ?? ['known' => false]
		);
		$logger = $this->createMock(LoggerInterface::class);

		return new CarryMailPartiesIntoRegister(
			settingsService: $settings,
			appConfig: $appConfig,
			logger: $logger,
			provenance: $provenance,
			mailParties: new MailPartyRecords(settingsService: $settings, logger: $logger),
		);
	}//end step()

	/**
	 * The first run writes the parties of each mail as the system; the second run changes nothing.
	 *
	 * @return void
	 */
	public function testTheFirstRunCarriesEachMailAndTheSecondChangesNothing(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains(string: 'the parties of 2 mail(s)'));

		$this->step()->run(output: $output);
		$first = $this->objects->parties;
		$this->step()->run(output: $output);

		self::assertSame(
			[
				['case' => 'case-1', 'document' => 'doc-1', 'sentAt' => 'd1', 'role' => 'sender', 'address' => 'anna@gemeente.nl', 'domain' => 'gemeente.nl'],
				['case' => 'case-1', 'document' => 'doc-1', 'sentAt' => 'd1', 'role' => 'recipient', 'address' => 'bob@example.org', 'domain' => 'example.org'],
				['case' => 'case-1', 'document' => 'doc-2', 'sentAt' => '', 'role' => 'unreadable', 'address' => '', 'domain' => ''],
			],
			$first
		);
		self::assertSame($first, $this->objects->parties, 'the second run writes nothing');
		self::assertFalse($this->objects->wroteAsCaller);
		self::assertSame(CarryMailPartiesIntoRegister::DONE_VERSION, $this->config[CarryMailPartiesIntoRegister::DONE_KEY]);
	}//end testTheFirstRunCarriesEachMailAndTheSecondChangesNothing()

	/**
	 * A mail whose parties cannot be written leaves the key unset, so the next run carries the rest.
	 *
	 * @return void
	 */
	public function testAFailedWriteLeavesTheKeyUnsetAndTheNextRunCarriesTheRest(): void {
		$this->objects->failOn = 'doc-1';
		$output = $this->createMock(IOutput::class);
		$output->expects($this->exactly(2))->method('info')->with($this->logicalOr(
			$this->stringContains(string: '1 could not be carried'),
			$this->stringContains(string: 'the parties of 1 mail(s) are now in the register')
		));

		$this->step()->run(output: $output);

		self::assertArrayNotHasKey(CarryMailPartiesIntoRegister::DONE_KEY, $this->config);
		self::assertSame(['doc-2'], array_values(array_unique(array_column($this->objects->parties, 'document'))));

		$this->objects->failOn = '';
		$this->step()->run(output: $output);

		self::assertSame(CarryMailPartiesIntoRegister::DONE_VERSION, $this->config[CarryMailPartiesIntoRegister::DONE_KEY]);
		self::assertSame(['doc-2', 'doc-1'], array_values(array_unique(array_column($this->objects->parties, 'document'))));
	}//end testAFailedWriteLeavesTheKeyUnsetAndTheNextRunCarriesTheRest()

	/**
	 * A run with the key cleared again skips every mail whose parties are already stored.
	 *
	 * @return void
	 */
	public function testARepeatedRunSkipsMailAlreadyCarried(): void {
		$output = $this->createMock(IOutput::class);
		$this->step()->run(output: $output);
		$this->config = [];
		$count = count($this->objects->parties);

		$this->step()->run(output: $output);

		self::assertCount($count, $this->objects->parties);
	}//end testARepeatedRunSkipsMailAlreadyCarried()

	/**
	 * Without the mailParty schema the step writes nothing and stays due, so the next upgrade runs it.
	 *
	 * @return void
	 */
	public function testWithoutTheSchemaNothingRunsAndTheStepStaysDue(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains(string: 'not configured'));

		$this->step(schemas: ['dossier_zaakinformatieobject_schema' => 'zaakinformatieobject'])->run(output: $output);

		self::assertSame([], $this->objects->parties);
		self::assertArrayNotHasKey(CarryMailPartiesIntoRegister::DONE_KEY, $this->config);
	}//end testWithoutTheSchemaNothingRunsAndTheStepStaysDue()
}//end class
