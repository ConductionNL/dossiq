<?php

/**
 * Unit tests for IntakeSourceRecords.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Intake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\IntakeSourceRecords;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The case and source record reads of a status act, and the record's status sync.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Intake\IntakeSourceRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
class IntakeSourceRecordsTest extends TestCase {

	/**
	 * What saveObject() was given, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * An entity serialising to this array; anything else is returned as it is.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed The entity, or the value.
	 */
	private function asEntity(mixed $value): mixed {
		if (is_array($value) === false) {
			return $value;
		}

		$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($value);

		return $entity;
	}//end asEntity()

	/**
	 * Records over an object service that answers from a fixed list.
	 *
	 * @param array<string, mixed>  $objects  Per id: an array, an entity, or absent.
	 * @param array<string, string> $config   The app config values.
	 * @param LoggerInterface|null  $logger   The logger, a mock when null.
	 * @param bool                  $saveFail Whether saveObject() throws.
	 *
	 * @return IntakeSourceRecords The records.
	 */
	private function records(
		array $objects,
		array $config = ['dso_vergunningaanvraag_schema' => 'aanvraag'],
		?LoggerInterface $logger = null,
		bool $saveFail = false,
	): IntakeSourceRecords {
		$objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objectService->method('find')->willReturnCallback(
			fn (int|string $id, mixed ...$rest): mixed => $this->asEntity(value: ($objects[$id] ?? null))
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object, mixed ...$rest) use ($saveFail): mixed {
				if ($saveFail === true) {
					throw new RuntimeException('saveObject failed');
				}

				$this->saved[] = $object;
				return $this->asEntity(value: $object);
			}
		);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		return new IntakeSourceRecords(
			objectService: $objectService,
			appConfig: $appConfig,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end records()

	/**
	 * A case read through an entity comes back as its array.
	 *
	 * @return void
	 */
	public function testRequireCaseNormalisesAnEntity(): void {
		$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn(['id' => 'case-1', 'dsoStatus' => 'submitted']);

		$case = $this->records(objects: ['case-1' => $entity])->requireCase(
			caseId: 'case-1',
			where: ['register' => 'dossiq', 'schema' => 'case']
		);

		self::assertSame(expected: ['id' => 'case-1', 'dsoStatus' => 'submitted'], actual: $case);
	}//end testRequireCaseNormalisesAnEntity()

	/**
	 * A case that is not there is refused with its id.
	 *
	 * @return void
	 */
	public function testRequireCaseRefusesAMissingCase(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Zaak not found: case-9');

		$this->records(objects: [])->requireCase(caseId: 'case-9', where: ['register' => 'dossiq', 'schema' => 'case']);
	}//end testRequireCaseRefusesAMissingCase()

	/**
	 * The intake record is read, and a missing one is refused with its id.
	 *
	 * @return void
	 */
	public function testRequirePermitApplicationReadsOrRefuses(): void {
		$records = $this->records(objects: ['req-1' => ['id' => 'req-1', 'title' => 'Dakkapel']]);

		self::assertSame(
			expected: ['id' => 'req-1', 'title' => 'Dakkapel'],
			actual: $records->requirePermitApplication(permitApplicationId: 'req-1')
		);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Vergunningaanvraag not found: req-2');
		$records->requirePermitApplication(permitApplicationId: 'req-2');
	}//end testRequirePermitApplicationReadsOrRefuses()

	/**
	 * The record takes the new status and the decision date.
	 *
	 * @return void
	 */
	public function testSyncWritesTheStatusAndTheDecisionDate(): void {
		$this->records(objects: ['req-1' => ['id' => 'req-1', 'status' => 'submitted']])->syncPermitApplicationStatus(
			change: ['requestRef' => 'req-1', 'newStatus' => 'granted', 'besluitdatum' => '2026-11-28']
		);

		self::assertSame(expected: [['id' => 'req-1', 'status' => 'granted', 'besluitdatum' => '2026-11-28']], actual: $this->saved);
	}//end testSyncWritesTheStatusAndTheDecisionDate()

	/**
	 * Without the schema configured, or without the record, nothing is written.
	 *
	 * @return void
	 */
	public function testSyncWritesNothingWithoutSchemaOrRecord(): void {
		$change = ['requestRef' => 'req-1', 'newStatus' => 'granted', 'besluitdatum' => null];

		$this->records(objects: ['req-1' => ['id' => 'req-1']], config: [])->syncPermitApplicationStatus(change: $change);
		$this->records(objects: [])->syncPermitApplicationStatus(change: $change);

		self::assertSame(expected: [], actual: $this->saved);
	}//end testSyncWritesNothingWithoutSchemaOrRecord()

	/**
	 * A failing save is logged with the record's id and does not reach the caller.
	 *
	 * @return void
	 */
	public function testSyncLogsAFailedSave(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'Dossiq DsoCaseService: could not sync vergunningaanvraag status: saveObject failed',
			['app' => 'dossiq', 'permitApplicationRef' => 'req-1']
		);

		$this->records(objects: ['req-1' => ['id' => 'req-1']], logger: $logger, saveFail: true)->syncPermitApplicationStatus(
			change: ['requestRef' => 'req-1', 'newStatus' => 'refused', 'besluitdatum' => null]
		);
	}//end testSyncLogsAFailedSave()
}//end class
