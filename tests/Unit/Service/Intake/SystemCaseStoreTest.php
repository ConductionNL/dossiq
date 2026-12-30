<?php

/**
 * Cases and case types are read and written as the system, and a failure reads as absent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Intake
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/woo-request-intake/spec.md#requirement-one-service-creates-every-woo-request-req-wri-002
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\SystemCaseStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Intake\SystemCaseStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\UnscopedObjectReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\WrittenCase::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\CaseOpeningDefaults::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReadableDay::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeHandling::class)]
class SystemCaseStoreTest extends TestCase {

	/**
	 * The logger, to see failures reported.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The store under test, on the configured case and case type schemas.
	 *
	 * @return SystemCaseStore
	 */
	private function store(): SystemCaseStore {
		/** @var SettingsService&MockObject $settings */
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			fn (string $key, string $default = ''): string => ['case_schema' => 'case', 'case_type_schema' => 'caseType'][$key] ?? $default
		);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new SystemCaseStore(settingsService: $settings, logger: $this->logger);
	}//end store()

	/**
	 * The case type and the case are read from their configured schemas.
	 *
	 * @return void
	 */
	public function testTheCaseTypeAndTheCaseAreReadFromTheirSchemas(): void {
		$register = new InMemoryRegister();
		$register->seed(schema: 'caseType', uuid: 'type-1', row: ['title' => 'Request']);
		$register->seed(schema: 'case', uuid: 'case-1', row: ['title' => 'A case']);
		$store = $this->store();

		self::assertSame('Request', $store->caseType(objectService: $register, register: 'dossiq', caseTypeId: 'type-1')['title']);
		self::assertNull($store->caseType(objectService: $register, register: 'dossiq', caseTypeId: 'case-1'));
		self::assertSame('A case', $store->readCase(objectService: $register, register: 'dossiq', caseId: 'case-1')['title']);
		self::assertSame([], $store->readCase(objectService: $register, register: 'dossiq', caseId: 'missing'));
	}//end testTheCaseTypeAndTheCaseAreReadFromTheirSchemas()

	/**
	 * A read that fails is logged and reads as absent.
	 *
	 * @return void
	 */
	public function testAFailedReadIsLoggedAndReadsAsAbsent(): void {
		$broken = new class {
			public function find(int|string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options?->register;
				$schema = $options?->schema;
				throw new RuntimeException('down');
			}
		};
		$store = $this->store();
		$this->logger->expects(self::once())->method('error');
		$this->logger->expects(self::once())->method('warning');

		self::assertNull($store->caseType(objectService: $broken, register: 'dossiq', caseTypeId: 'type-1'));
		self::assertSame([], $store->readCase(objectService: $broken, register: 'dossiq', caseId: 'case-1'));
	}//end testAFailedReadIsLoggedAndReadsAsAbsent()

	/**
	 * A written case answers its id, and the number and deadline it carries.
	 *
	 * @return void
	 */
	public function testAWrittenCaseAnswersItsIdNumberAndDeadline(): void {
		$register = new InMemoryRegister();

		$written = $this->store()->write(
			objectService: $register,
			register: 'dossiq',
			case: ['title' => 'A case', 'identifier' => 'Z-2026-1', 'deadline' => '2026-11-08']
		);

		self::assertNotNull($written);
		self::assertSame('generated-1', $written['id']);
		// The stored deadline, and the same day as the confirmation names it
		// (portal-woo-request-form-takes-dutch-input REQ-WDI-003).
		self::assertSame(
			['identifier' => 'Z-2026-1', 'deadline' => '2026-11-08', 'deadlineDay' => '8 november 2026'],
			$written['answer']
		);
		self::assertSame('A case', $register->row(schema: 'case', uuid: 'generated-1')['title']);
	}//end testAWrittenCaseAnswersItsIdNumberAndDeadline()

	/**
	 * A write that fails is logged and answers null.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsLoggedAndAnswersNull(): void {
		$broken = new class {
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				throw new RuntimeException('down');
			}
		};
		$store = $this->store();
		$this->logger->expects(self::once())->method('error');

		self::assertNull($store->write(objectService: $broken, register: 'dossiq', case: ['title' => 'A case']));
	}//end testAFailedWriteIsLoggedAndAnswersNull()

	/**
	 * An id that names no case type has no current version.
	 *
	 * @return void
	 */
	public function testAnUnknownCaseTypeHasNoCurrentVersion(): void {
		$register = new InMemoryRegister();

		self::assertNull($this->store()->currentCaseType(objectService: $register, register: 'dossiq', caseTypeId: 'missing'));
	}//end testAnUnknownCaseTypeHasNoCurrentVersion()

	/**
	 * The current version follows supersededBy, and a broken link ends on the last readable version.
	 *
	 * @return void
	 */
	public function testTheCurrentVersionFollowsTheChainToTheLastReadableVersion(): void {
		$register = new InMemoryRegister();
		$register->seed(schema: 'caseType', uuid: 'v1', row: ['title' => 'First', 'supersededBy' => 'v2']);
		$register->seed(schema: 'caseType', uuid: 'v2', row: ['title' => 'Second', 'supersededBy' => ' v3 ']);
		$register->seed(schema: 'caseType', uuid: 'v3', row: ['title' => 'Third', 'supersededBy' => 'v4']);

		$current = $this->store()->currentCaseType(objectService: $register, register: 'dossiq', caseTypeId: 'v1');

		self::assertSame('Third', $current['title']);
		self::assertSame('v3', $current['id']);
	}//end testTheCurrentVersionFollowsTheChainToTheLastReadableVersion()

	/**
	 * A chain that loops back ends where it would repeat.
	 *
	 * @return void
	 */
	public function testALoopingChainEndsWhereItWouldRepeat(): void {
		$register = new InMemoryRegister();
		$register->seed(schema: 'caseType', uuid: 'a', row: ['title' => 'A', 'supersededBy' => 'b']);
		$register->seed(schema: 'caseType', uuid: 'b', row: ['title' => 'B', 'supersededBy' => 'a']);

		$current = $this->store()->currentCaseType(objectService: $register, register: 'dossiq', caseTypeId: 'a');

		self::assertSame('B', $current['title']);
		self::assertSame('b', $current['id']);
	}//end testALoopingChainEndsWhereItWouldRepeat()

	/**
	 * A case without its case type passed reads it, and opens on the type's first status and confidentiality.
	 *
	 * @return void
	 */
	public function testAWriteReadsTheCaseTypeItNamesForTheOpeningFields(): void {
		$register = new InMemoryRegister();
		$register->seed(schema: 'caseType', uuid: 'type-1', row: ['initialStatus' => 'status-received', 'confidentiality' => 'internal']);

		$written = $this->store()->write(
			objectService: $register,
			register: 'dossiq',
			case: ['title' => 'A case', 'caseType' => 'type-1', 'confidentiality' => 'secret']
		);

		self::assertNotNull($written);
		$row = $register->row(schema: 'case', uuid: 'generated-1');
		self::assertSame('status-received', $row['status']);
		// What the case already carries is kept.
		self::assertSame('secret', $row['confidentiality']);
		self::assertNotEmpty($row['currentStatusEnteredAt']);
		self::assertSame(['caseType/type-1'], $register->unscopedReads);
	}//end testAWriteReadsTheCaseTypeItNamesForTheOpeningFields()
}//end class
