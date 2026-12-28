<?php

/**
 * CaseRecycleService missing-collaborator and failed-record tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Recycle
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Recycle;

use OCA\Dossiq\Service\Recycle\CaseRecycleService;
use OCA\Dossiq\Service\Recycle\DeletionWindowReader;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Recycle\CaseRecycleService::class)]
#[UsesClass(\OCA\Dossiq\Service\Recycle\DeletedCaseVisibility::class)]
#[UsesClass(\OCA\Dossiq\Service\Recycle\DeletionWindowReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Recycle\LiveCaseReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectAuditEvents::class)]
#[UsesClass(\OCA\Dossiq\Service\Recycle\CaseStoreLocation::class)]
class CaseRecycleServiceCoverageTest extends TestCase {

	/**
	 * A soft-deleted case row.
	 *
	 * @return ObjectEntity The entity.
	 */
	private static function deletedCase(): ObjectEntity {
		$entity = new class extends ObjectEntity {
			/**
			 * Whether the row is in the recycle state.
			 *
			 * @return bool True when soft-deleted.
			 */
			public function isSoftDeleted(): bool {
				return (($this->getDeleted() ?? []) !== []);
			}//end isSoftDeleted()
		};
		$entity->setUuid('case-9');
		$entity->setSchema('case');
		$entity->setObject(['identifier' => 'ZAAK-9']);
		$entity->setDeleted(['deletedAt' => '2026-01-02T10:00:00+00:00', 'deletedBy' => 'anna', 'retentionPeriod' => 30]);

		return $entity;
	}//end deletedCase()

	/**
	 * A magic mapper that finds the given row and records restores.
	 *
	 * @param mixed $row The row find() answers.
	 *
	 * @return object The mapper.
	 */
	private function mapper(mixed $row): object {
		return new class($row) {
			/**
			 * The restored uuid.
			 *
			 * @var string
			 */
			public string $restored = '';

			/**
			 * Constructor.
			 *
			 * @param mixed $row The row.
			 */
			public function __construct(private readonly mixed $row) {
			}//end __construct()

			/**
			 * The row.
			 *
			 * @param string $identifier     The uuid.
			 * @param mixed  $register       Unused.
			 * @param mixed  $schema         Unused.
			 * @param bool   $includeDeleted Unused.
			 *
			 * @return mixed The row.
			 */
			public function find(string $identifier, mixed $register = null, mixed $schema = null, bool $includeDeleted = false): mixed {
				return $this->row;
			}//end find()

			/**
			 * Records the restore.
			 *
			 * @param string $uuid The uuid.
			 *
			 * @return bool True.
			 */
			public function restoreObject(string $uuid): bool {
				$this->restored = $uuid;
				return true;
			}//end restoreObject()
		};
	}//end mapper()

	/**
	 * The service over the given mappers and case schema.
	 *
	 * @param object|null     $mapper     The magic mapper.
	 * @param object|null     $audit      The audit mapper.
	 * @param LoggerInterface $logger     The logger.
	 * @param string          $caseSchema The configured case schema.
	 *
	 * @return CaseRecycleService The service.
	 */
	private function service(?object $mapper, ?object $audit, LoggerInterface $logger, string $caseSchema = 'case'): CaseRecycleService {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => $caseSchema,
				default => $default,
			}
		);
		$settings->method('getOpenRegisterClass')->willReturnCallback(
			static fn (string $class): ?object => match ($class) {
				CaseRecycleService::MAGIC_MAPPER => $mapper,
				CaseRecycleService::AUDIT_MAPPER => $audit,
				default => null,
			}
		);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('anna');
		$user->method('getDisplayName')->willReturn('Anna');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new CaseRecycleService(
			settingsService: $settings,
			windowReader: new DeletionWindowReader(settingsService: $settings, logger: $logger),
			userSession: $session,
			logger: $logger,
		);
	}//end service()

	/**
	 * Without OpenRegister's mapper the trash lists nothing.
	 *
	 * @return void
	 */
	public function testNoMapperListsNothing(): void {
		$result = $this->service(mapper: null, audit: null, logger: $this->createMock(originalClassName: LoggerInterface::class))
			->deletedCases(forUser: 'anna', isAdmin: true);

		$this->assertSame(expected: ['results' => [], 'total' => 0], actual: $result);
	}//end testNoMapperListsNothing()

	/**
	 * Without the audit mapper a restore still succeeds, unrecorded.
	 *
	 * @return void
	 */
	public function testRestoreWithoutAuditMapper(): void {
		$mapper = $this->mapper(row: self::deletedCase());
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$result = $this->service(mapper: $mapper, audit: null, logger: $logger)->restore(caseId: 'case-9');

		$this->assertTrue(condition: $result['success']);
		$this->assertSame(expected: 'case-9', actual: $mapper->restored);
	}//end testRestoreWithoutAuditMapper()

	/**
	 * A restore whose record cannot be written still succeeds and warns.
	 *
	 * @return void
	 */
	public function testFailingRecordIsWarned(): void {
		$audit = new class extends AuditTrailMapper {
			/**
			 * Fails.
			 *
			 * @param ObjectAuditEvent $event The event.
			 *
			 * @return AuditTrail Never.
			 */
			public function recordObjectEvent(ObjectAuditEvent $event): AuditTrail {
				throw new RuntimeException('audit down');
			}//end recordObjectEvent()
		};
		$mapper = $this->mapper(row: self::deletedCase());
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Dossiq: the case was restored but the record could not be written: audit down');

		$result = $this->service(mapper: $mapper, audit: $audit, logger: $logger)->restore(caseId: 'case-9');

		$this->assertTrue(condition: $result['success']);
		$this->assertSame(expected: 'case-9', actual: $mapper->restored);
	}//end testFailingRecordIsWarned()

	/**
	 * Without a configured case schema no row is a case, so nothing is found deleted.
	 *
	 * @return void
	 */
	public function testNoCaseSchemaFindsNothing(): void {
		$service = $this->service(
			mapper: $this->mapper(row: self::deletedCase()),
			audit: null,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			caseSchema: ''
		);

		$this->assertNull(actual: $service->findDeleted(caseId: 'case-9'));
	}//end testNoCaseSchemaFindsNothing()

	/**
	 * A row without a schema is not a case.
	 *
	 * @return void
	 */
	public function testRowWithoutSchemaIsNotACase(): void {
		$service = $this->service(
			mapper: $this->mapper(row: new \stdClass()),
			audit: null,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$this->assertNull(actual: $service->findDeleted(caseId: 'case-9'));
	}//end testRowWithoutSchemaIsNotACase()

	/**
	 * When OpenRegister's mapper goes away between the lookup and the
	 * restore, the restore refuses with `openregister_unavailable` instead
	 * of calling a missing mapper, and nothing is restored or recorded.
	 *
	 * @return void
	 */
	public function testMapperGoneBeforeRestoreRefuses(): void {
		$mapper = $this->mapper(row: self::deletedCase());
		$magicReads = 0;
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => 'case',
				default => $default,
			}
		);
		$settings->method('getOpenRegisterClass')->willReturnCallback(
			static function (string $class) use ($mapper, &$magicReads): ?object {
				if ($class !== CaseRecycleService::MAGIC_MAPPER) {
					return null;
				}

				$magicReads++;
				return ($magicReads === 1) ? $mapper : null;
			}
		);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$service = new CaseRecycleService(
			settingsService: $settings,
			windowReader: new DeletionWindowReader(settingsService: $settings, logger: $logger),
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $logger,
		);

		try {
			$service->restore(caseId: 'case-9');
			$this->fail(message: 'A restore without a mapper must refuse.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'openregister_unavailable', actual: $e->getMessage());
		}

		$this->assertSame(expected: '', actual: $mapper->restored);
		$this->assertSame(expected: 2, actual: $magicReads);
	}//end testMapperGoneBeforeRestoreRefuses()
}//end class
