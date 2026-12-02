<?php

/**
 * JointFilingCaseTypes unit tests: which case types offer a joint filing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/a-resident-starts-a-joint-case/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\JointFilingCaseTypes;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Service\Intake\JointFilingCaseTypes
 * @uses \OCA\Dossiq\Service\Support\ReferenceId
 */
class JointFilingCaseTypesTest extends TestCase {

	/**
	 * A declaration with every key.
	 */
	private const FILING = [
		'label' => ' Samen een vergunning aanvragen ',
		'summary' => 'Vraag de vergunning aan met uw partner.',
		'nameLabel' => 'Naam van uw partner',
	];

	/**
	 * The current version of a declaring case type is offered once, with its words trimmed.
	 *
	 * @return void
	 */
	public function testTheCurrentDeclaringCaseTypeIsOffered(): void {
		$store = new InMemoryRegister();
		$store->seed(schema: 'caseType', uuid: 'ct-v1', row: ['identifier' => 'regulier', 'supersededBy' => 'ct-v2', 'portalJointFiling' => self::FILING]);
		$store->seed(schema: 'caseType', uuid: 'ct-v2', row: ['identifier' => 'regulier', 'portalJointFiling' => self::FILING]);
		$store->seed(schema: 'caseType', uuid: 'ct-v2b', row: ['identifier' => 'regulier', 'portalJointFiling' => self::FILING]);
		$store->seed(schema: 'caseType', uuid: 'ct-draft', row: ['identifier' => 'concept', 'isDraft' => true, 'portalJointFiling' => self::FILING]);
		$store->seed(schema: 'caseType', uuid: 'ct-plain', row: ['identifier' => 'melding']);
		$store->seed(schema: 'caseType', uuid: 'ct-nolabel', row: ['identifier' => 'leeg', 'portalJointFiling' => ['label' => '  ']]);
		$store->seed(schema: 'caseType', uuid: 'ct-text', row: ['identifier' => 'tekst', 'portalJointFiling' => 'yes']);

		self::assertSame(
			[
				[
					'caseType' => 'ct-v2',
					'identifier' => 'regulier',
					'label' => 'Samen een vergunning aanvragen',
					'summary' => 'Vraag de vergunning aan met uw partner.',
					'nameLabel' => 'Naam van uw partner',
				],
			],
			$this->reader(objectService: $store)->filings()
		);
	}//end testTheCurrentDeclaringCaseTypeIsOffered()

	/**
	 * A case type without an identifier is offered by its id, with empty optional words.
	 *
	 * @return void
	 */
	public function testACaseTypeWithoutAnIdentifierIsOfferedByItsId(): void {
		$store = new InMemoryRegister();
		$store->seed(schema: 'caseType', uuid: 'ct-a', row: ['portalJointFiling' => ['label' => 'Samen aanvragen']]);

		self::assertSame(
			[['caseType' => 'ct-a', 'identifier' => '', 'label' => 'Samen aanvragen', 'summary' => '', 'nameLabel' => '']],
			$this->reader(objectService: $store)->filings()
		);
	}//end testACaseTypeWithoutAnIdentifierIsOfferedByItsId()

	/**
	 * Without a store nothing is offered; a failing read offers nothing and is logged.
	 *
	 * @return void
	 */
	public function testNoStoreOrAFailingReadOffersNothing(): void {
		self::assertSame([], $this->reader(objectService: null)->filings());

		$failing = new class {
			/**
			 * Fail every search.
			 *
			 * @return array<int, mixed>
			 */
			public function searchObjects(): array {
				throw new RuntimeException('store down');
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		self::assertSame([], $this->reader(objectService: $failing, logger: $logger)->filings());
	}//end testNoStoreOrAFailingReadOffersNothing()

	/**
	 * The reader over a store.
	 *
	 * @param object|null          $objectService The object service, or null.
	 * @param LoggerInterface|null $logger        The logger, or a silent one.
	 *
	 * @return JointFilingCaseTypes
	 */
	private function reader(?object $objectService, ?LoggerInterface $logger = null): JointFilingCaseTypes {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'case_type_schema' => 'caseType'][$key] ?? $default)
		);

		return new JointFilingCaseTypes(settingsService: $settings, logger: ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end reader()
}//end class
