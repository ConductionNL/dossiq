<?php

/**
 * Unit tests for ReportGroupingConsumer's edges: an unconfigured or failing
 * store, a case with no case type, a report with no id, a refused group read,
 * a malformed near-duplicate and a store that vanishes before the write.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Ai
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/ai-features-on-the-case/spec.md#requirement-identical-reports-collapse-on-the-case-and-dossiq-decides-what-a-group-means-req-aic-04
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Ai;

use OCA\Dossiq\Service\Ai\CaseTypeAiFeatures;
use OCA\Dossiq\Service\Ai\ReportGroupingConsumer;
use OCA\Dossiq\Service\Assistant\HermiqAiFeatureClient;
use OCA\Dossiq\Service\Assistant\HermiqAssistantException;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\AnonymousRefusingRegister;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Ai\ReportGroupingConsumer::class)]
#[UsesClass(\OCA\Dossiq\Service\Ai\CaseTypeAiFeatures::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Assistant\HermiqAssistantException::class)]
#[UsesClass(\OCA\Dossiq\Repair\RetiredActionReport::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
class ReportGroupingConsumerCoverageTest extends TestCase {

	/**
	 * The register double, reading as a signed-in handler.
	 *
	 * @var AnonymousRefusingRegister
	 */
	private AnonymousRefusingRegister $register;

	/**
	 * The hermiq client double.
	 *
	 * @var HermiqAiFeatureClient&MockObject
	 */
	private HermiqAiFeatureClient&MockObject $client;

	/**
	 * Seed a case type that groups reports and a case of it.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->register = new AnonymousRefusingRegister(actor: static fn (): string => 'handler');
		$this->client = $this->createMock(HermiqAiFeatureClient::class);

		$this->register->seed(
			schema: 'caseType',
			id: 'ct-grouping',
			row: ['title' => 'Melding openbare ruimte', 'aiFeatures' => [ReportGroupingConsumer::FEATURE_SLUG => 'case']]
		);
		$this->register->seed(
			schema: 'case',
			id: 'case-1',
			row: ['caseType' => 'ct-grouping', 'title' => 'Stroomstoring', 'description' => 'Geen stroom']
		);
	}//end setUp()

	/**
	 * Build the consumer over an object service.
	 *
	 * @param \Closure|null       $objectService Answers the object service per call; null reads the register double.
	 * @param string              $register      The configured register id.
	 * @param LoggerInterface|null $logger       The logger.
	 *
	 * @return ReportGroupingConsumer The consumer.
	 */
	private function consumer(?\Closure $objectService = null, string $register = 'dossiq', ?LoggerInterface $logger = null): ReportGroupingConsumer {
		$objectService ??= fn (): ?object => $this->register;
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturnCallback($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => match ($key) {
				'register' => $register,
				'case_schema' => 'case',
				'case_type_schema' => 'caseType',
				default => $default,
			}
		);

		return new ReportGroupingConsumer(
			aiFeatures: new CaseTypeAiFeatures(),
			client: $this->client,
			caseTypes: new CaseTypeStore(settingsService: $settings),
			settingsService: $settings,
			logger: ($logger ?? new NullLogger()),
		);
	}//end consumer()

	/**
	 * With no register configured nothing is read and nothing is asked.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredStoreReadsNoCase(): void {
		$this->client->expects($this->never())->method('groupFor');
		$this->client->expects($this->never())->method('group');

		self::assertNull(actual: $this->consumer(register: '')->placeCase(caseId: 'case-1'));
		self::assertNull(actual: $this->consumer(register: '')->currentGroup(caseId: 'case-1'));
	}//end testAnUnconfiguredStoreReadsNoCase()

	/**
	 * A find that throws is logged at info and reads as an unreadable case.
	 *
	 * @return void
	 */
	public function testAThrowingFindIsLoggedAndAnswersNull(): void {
		$failing = new class {
			/**
			 * Always fails.
			 *
			 * @param mixed ...$args Ignored.
			 *
			 * @return never
			 */
			public function find(mixed ...$args): never {
				throw new RuntimeException('denied');
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'ReportGroupingConsumer: case not readable',
			['app' => 'dossiq', 'caseId' => 'case-1', 'error' => 'denied']
		);

		self::assertNull(actual: $this->consumer(objectService: static fn (): object => $failing, logger: $logger)->placeCase(caseId: 'case-1'));
	}//end testAThrowingFindIsLoggedAndAnswersNull()

	/**
	 * A find answering something that reads as no row is an unreadable case.
	 *
	 * @return void
	 */
	public function testAFindThatReadsAsNoRowAnswersNull(): void {
		$empty = new class {
			/**
			 * Answers an empty record.
			 *
			 * @param mixed ...$args Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function find(mixed ...$args): array {
				return [];
			}
		};
		$this->client->expects($this->never())->method('groupFor');

		self::assertNull(actual: $this->consumer(objectService: static fn (): object => $empty)->currentGroup(caseId: 'case-1'));
	}//end testAFindThatReadsAsNoRowAnswersNull()

	/**
	 * A case pointing at no case type is not declared and asks nothing.
	 *
	 * @return void
	 */
	public function testACaseWithoutACaseTypeIsNotDeclared(): void {
		$this->register->seed(schema: 'case', id: 'case-bare', row: ['title' => 'Losse melding']);
		$this->client->expects($this->never())->method('groupFor');

		self::assertSame(
			expected: ['declared' => false, 'available' => false, 'group' => null],
			actual: $this->consumer()->currentGroup(caseId: 'case-bare')
		);
	}//end testACaseWithoutACaseTypeIsNotDeclared()

	/**
	 * A report without an id cannot be asked about.
	 *
	 * @return void
	 */
	public function testAReportWithoutAnIdIsUnavailable(): void {
		$this->client->expects($this->never())->method('groupFor');
		$caseType = ['id' => 'ct-grouping', 'aiFeatures' => [ReportGroupingConsumer::FEATURE_SLUG => 'case']];

		self::assertSame(
			expected: [
				'declared' => true,
				'available' => false,
				'group' => null,
				'reason' => 'A grouping question needs the report and its case type.',
				'gate' => null,
			],
			actual: $this->consumer()->groupFor(report: ['id' => '  ', 'title' => 'x'], caseType: $caseType)
		);
	}//end testAReportWithoutAnIdIsUnavailable()

	/**
	 * A refused group read carries hermiq's reason and gate.
	 *
	 * @return void
	 */
	public function testARefusedGroupReadCarriesItsGate(): void {
		$this->register->seed(
			schema: 'case',
			id: 'case-1',
			row: ['caseType' => 'ct-grouping', 'title' => 'Stroomstoring', 'reportGroupId' => 'g-7']
		);
		$this->client->method('group')->with('g-7')->willThrowException(
			new HermiqAssistantException(message: 'Quota exhausted', statusCode: 429, errorCode: 'quota')
		);

		$answer = $this->consumer()->currentGroup(caseId: 'case-1');

		self::assertFalse(condition: $answer['available']);
		self::assertSame(expected: 'Quota exhausted', actual: $answer['reason']);
		self::assertSame(expected: 'quota', actual: $answer['gate']);
	}//end testARefusedGroupReadCarriesItsGate()

	/**
	 * A near-duplicate that is not a record is skipped; the count falls back to the members.
	 *
	 * @return void
	 */
	public function testAMalformedNearDuplicateIsSkipped(): void {
		$this->register->seed(
			schema: 'case',
			id: 'case-1',
			row: ['caseType' => 'ct-grouping', 'title' => 'Stroomstoring', 'reportGroupId' => 'g-7']
		);
		$this->client->method('group')->willReturn(
			[
				'groupId' => 'g-7',
				'members' => ['a', 'b', 'c'],
				'nearDuplicates' => ['case-9', ['reportId' => 'case-8', 'score' => 0.7, 'decidedBy' => 'model']],
				'newGroup' => true,
			]
		);

		$group = $this->consumer()->currentGroup(caseId: 'case-1')['group'];

		self::assertSame(expected: [['reportId' => 'case-8', 'score' => 0.7, 'decidedBy' => 'model']], actual: $group['nearDuplicates']);
		self::assertSame(expected: 3, actual: $group['count']);
		self::assertTrue(condition: $group['newGroup']);
	}//end testAMalformedNearDuplicateIsSkipped()

	/**
	 * When the store is gone by the time the group id would be written, nothing is written.
	 *
	 * @return void
	 */
	public function testAStoreGoneBeforeTheWriteWritesNothing(): void {
		$gone = false;
		$this->client->method('groupFor')->willReturnCallback(
			static function () use (&$gone): array {
				$gone = true;
				return ['groupId' => 'g-7', 'count' => 2];
			}
		);

		$register = $this->register;
		$answer   = $this->consumer(
			objectService: static function () use (&$gone, $register): ?object {
				if ($gone === true) {
					return null;
				}

				return $register;
			}
		)->placeCase(caseId: 'case-1');

		self::assertSame(expected: 'g-7', actual: $answer['group']['groupId']);
		self::assertSame(expected: [], actual: $this->register->writes);
	}//end testAStoreGoneBeforeTheWriteWritesNothing()

	/**
	 * A report reference that names nothing owes no confirmation.
	 *
	 * @return void
	 */
	public function testAnEmptyReferenceOwesNoConfirmation(): void {
		self::assertSame(expected: 1, actual: $this->consumer()->confirmationsOwed(reports: ['', ['title' => 'no id'], 'case-1']));
	}//end testAnEmptyReferenceOwesNoConfirmation()
}//end class
