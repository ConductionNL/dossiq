<?php

/**
 * IntakeCaseTypes offers the case types that take a report filed without an account.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\IntakeCaseTypes;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Intake\IntakeCaseTypes::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\JointFilingDeclarations::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class IntakeCaseTypesReportableTest extends TestCase {

	/**
	 * A declaration that names a custodian group.
	 *
	 * @var array<string, mixed>
	 */
	private const DECLARATION = [
		'custodianGroup' => 'vertrouwenspersonen',
		'handlerGroup' => 'integriteit',
		'acknowledgementDays' => 7,
		'feedbackDays' => 91,
	];

	/**
	 * Only the current version of a declaring case type is offered, with the register and schema it lives in.
	 *
	 * @return void
	 */
	public function testOnlyTheCurrentDeclaringVersionIsOffered(): void {
		$store = new InMemoryRegister();
		$title = 'Melding van een vermoeden van een misstand';
		$melding = ['identifier' => 'melding-misstand', 'title' => $title, 'portalReportDeclaration' => self::DECLARATION];
		$store->seed(schema: 'caseType', uuid: 'ct-melding-1', row: ($melding + ['supersededBy' => 'ct-melding-2']));
		$store->seed(schema: 'caseType', uuid: 'ct-melding-2', row: $melding);
		$store->seed(schema: 'caseType', uuid: 'ct-omgeving', row: ['identifier' => 'omgevingsvergunning', 'title' => 'Omgevingsvergunning']);
		$zonder = ['identifier' => 'zonder', 'title' => 'Zonder bewaarder', 'portalReportDeclaration' => ['handlerGroup' => 'integriteit']];
		$store->seed(schema: 'caseType', uuid: 'ct-zonder', row: $zonder);

		self::assertSame(
			expected: [['id' => 'ct-melding-2', 'label' => $title, 'register' => 'dossiq', 'schema' => 'caseType']],
			actual: $this->caseTypes(objectService: $store)->reportable()
		);
	}//end testOnlyTheCurrentDeclaringVersionIsOffered()

	/**
	 * A case type without a title is offered under its id; without a store nothing is offered.
	 *
	 * @return void
	 */
	public function testAnUntitledCaseTypeReadsAsItsIdAndNoStoreOffersNothing(): void {
		$store = new InMemoryRegister();
		$store->seed(schema: 'caseType', uuid: 'ct-1', row: ['identifier' => 'x', 'portalReportDeclaration' => self::DECLARATION]);

		self::assertSame(expected: 'ct-1', actual: $this->caseTypes(objectService: $store)->reportable()[0]['label']);
		self::assertSame(expected: [], actual: $this->caseTypes(objectService: null)->reportable());
	}//end testAnUntitledCaseTypeReadsAsItsIdAndNoStoreOffersNothing()

	/**
	 * A title stored as a language map, as an installed package stores it, is offered as its Dutch text.
	 *
	 * @return void
	 */
	public function testALanguageMapTitleIsOfferedAsText(): void {
		$store = new InMemoryRegister();
		$title = ['nl' => 'Melding van een vermoeden van een misstand'];
		$store->seed(schema: 'caseType', uuid: 'ct-1', row: ['identifier' => 'x', 'title' => $title, 'portalReportDeclaration' => self::DECLARATION]);

		self::assertSame(expected: 'Melding van een vermoeden van een misstand', actual: $this->caseTypes(objectService: $store)->reportable()[0]['label']);
	}//end testALanguageMapTitleIsOfferedAsText()

	/**
	 * The startable case types, the joint filings and the report case types share one read of the catalogue.
	 *
	 * @return void
	 */
	public function testTheCatalogueIsReadOncePerRequest(): void {
		$store = new class extends InMemoryRegister {
			/**
			 * Searches made.
			 *
			 * @var int
			 */
			public int $searches = 0;

			/**
			 * Count, then search.
			 *
			 * @param string               $register      The register.
			 * @param string               $schema        The schema.
			 * @param array<string, mixed> $filters       The filters.
			 * @param bool                 $_rbac         Ignored.
			 * @param bool                 $_multitenancy Ignored.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjectsBySlug(
				string $register,
				string $schema,
				array $filters = [],
				bool $_rbac = true,
				bool $_multitenancy = true,
			): array {
				$this->searches++;
				return parent::searchObjectsBySlug(
					register: $register,
					schema: $schema,
					filters: $filters,
					_rbac: $_rbac,
					_multitenancy: $_multitenancy
				);
			}
		};
		$store->seed(schema: 'caseType', uuid: 'ct-1', row: ['identifier' => 'x', 'title' => 'X', 'portalReportDeclaration' => self::DECLARATION]);

		$caseTypes = $this->caseTypes(objectService: $store);
		$caseTypes->startable();
		$caseTypes->jointFilings();
		self::assertCount(expectedCount: 1, haystack: $caseTypes->reportable());
		self::assertSame(expected: 1, actual: $store->searches);
	}//end testTheCatalogueIsReadOncePerRequest()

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
