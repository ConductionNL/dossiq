<?php

/**
 * Unit tests for the case row an information request is sent on.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\AanvullingsverzoekService;
use OCA\Dossiq\Service\InformationRequestService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\EntityAnsweringRegister;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The case row is read when there is one, empty when there is none, and a failing store is not hidden.
 *
 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
 */
#[CoversClass(\OCA\Dossiq\Service\AanvullingsverzoekService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\PortalTaskOfRequest::class)]
final class AanvullingsverzoekCaseRowTest extends TestCase {

	/**
	 * The service over the given object service and configuration, with its case-row read opened up.
	 *
	 * @param object|null           $objectService The OpenRegister object service, or null when absent.
	 * @param array<string, string> $config        The configuration values.
	 *
	 * @return AanvullingsverzoekService The service.
	 */
	private function service(?object $objectService, array $config = ['register' => 'dossiq', 'case_schema' => 'case']): AanvullingsverzoekService {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		return new class(
			act: $this->createMock(originalClassName: InformationRequestService::class),
			settingsService: $settings,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		) extends AanvullingsverzoekService {

			/**
			 * The case row, opened up for the test.
			 *
			 * @param string $caseId The case UUID.
			 *
			 * @return array<string, mixed> The case row.
			 */
			public function rowOf(string $caseId): array {
				return $this->caseRowOf(caseId: $caseId);
			}//end rowOf()
		};
	}//end service()

	/**
	 * A case that exists is read with its portal subject.
	 *
	 * @return void
	 */
	public function testTheCaseRowIsRead(): void {
		$store = new InMemoryRegister();
		$store->seed(schema: 'case', uuid: 'case-1', row: ['title' => 'Dakkapel', 'portalSubject' => 'subject:abc']);

		$row = $this->service(objectService: new EntityAnsweringRegister(register: $store))->rowOf(caseId: 'case-1');

		$this->assertSame(expected: 'subject:abc', actual: $row['portalSubject']);
	}//end testTheCaseRowIsRead()

	/**
	 * No register, no case schema, or no such case: there is no row, and nothing is refused.
	 *
	 * @return void
	 */
	public function testNoRegisterNoSchemaOrNoCaseIsAnEmptyRow(): void {
		$store = new EntityAnsweringRegister(register: new InMemoryRegister());

		$this->assertSame(expected: [], actual: $this->service(objectService: null)->rowOf(caseId: 'case-1'));
		$this->assertSame(expected: [], actual: $this->service(objectService: $store, config: ['register' => 'dossiq'])->rowOf(caseId: 'case-1'));
		$this->assertSame(expected: [], actual: $this->service(objectService: $store)->rowOf(caseId: 'case-gone'));
	}//end testNoRegisterNoSchemaOrNoCaseIsAnEmptyRow()

	/**
	 * A store that is there but fails is not a missing row: the failure reaches the caller.
	 *
	 * @return void
	 */
	public function testAFailingStoreIsNotHidden(): void {
		$failing = new class {

			/**
			 * Every read fails.
			 *
			 * @param mixed ...$arguments The read.
			 *
			 * @return never
			 */
			public function find(mixed ...$arguments): never {
				throw new RuntimeException(message: 'register down');
			}//end find()
		};

		$this->expectException(exception: RuntimeException::class);

		$this->service(objectService: $failing)->rowOf(caseId: 'case-1');
	}//end testAFailingStoreIsNotHidden()
}//end class
