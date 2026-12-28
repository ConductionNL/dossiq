<?php

/**
 * IntakeCaseTypes reads the joint filings the current case types declare.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\IntakeCaseTypes;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[UsesClass(\OCA\Dossiq\Service\Intake\JointFilingDeclarations::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[CoversClass(\OCA\Dossiq\Service\Intake\IntakeCaseTypes::class)]
class IntakeCaseTypesJointFilingsTest extends TestCase {

	/**
	 * The declaring case types in the store are read and turned into filings.
	 *
	 * @return void
	 */
	public function testTheDeclaringCaseTypesInTheStoreAreRead(): void {
		$store = new InMemoryRegister();
		$regulier = ['identifier' => 'regulier', 'portalJointFiling' => JointFilingDeclarationsTest::FILING];
		$store->seed(schema: 'caseType', uuid: 'ct-regulier', row: $regulier);
		$store->seed(schema: 'caseType', uuid: 'ct-melding', row: ['identifier' => 'melding']);

		$filings = $this->caseTypes(objectService: $store)->jointFilings();

		self::assertCount(expectedCount: 1, haystack: $filings);
		self::assertSame(expected: 'ct-regulier', actual: $filings[0]['caseType']);
		self::assertSame(expected: 'Samen een vergunning aanvragen', actual: $filings[0]['label']);
	}//end testTheDeclaringCaseTypesInTheStoreAreRead()

	/**
	 * Without a store nothing is offered; a failing read is not hidden as "none".
	 *
	 * @return void
	 */
	public function testNoStoreOffersNothingAndAFailingReadIsNotHidden(): void {
		self::assertSame(expected: [], actual: $this->caseTypes(objectService: null)->jointFilings());

		$failing = new class {
			/**
			 * Fail every search.
			 *
			 * @return array<int, mixed>
			 */
			public function searchObjects(): array {
				throw new RuntimeException('store down');
			}

			/**
			 * Fail every search by slug.
			 *
			 * @param mixed ...$arguments Whatever the bridge passes.
			 *
			 * @return array<int, mixed>
			 */
			public function searchObjectsBySlug(mixed ...$arguments): array {
				throw new RuntimeException('store down');
			}
		};

		$this->expectException(exception: RuntimeException::class);
		$this->caseTypes(objectService: $failing)->jointFilings();
	}//end testNoStoreOffersNothingAndAFailingReadIsNotHidden()

	/**
	 * The service over a store.
	 *
	 * @param object|null $objectService The object service, or null.
	 *
	 * @return IntakeCaseTypes
	 */
	private function caseTypes(?object $objectService): IntakeCaseTypes {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'case_type_schema' => 'caseType'][$key] ?? $default)
		);

		return new IntakeCaseTypes(settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end caseTypes()
}//end class
