<?php

/**
 * IntakeCaseTypes unconfigured and id-less catalogue tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Intake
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
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\IntakeCaseTypes;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Without a store nothing is startable; a declaring case type without an id is never offered.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Intake\IntakeCaseTypes::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
class IntakeCaseTypesCoverageTest extends TestCase {

	/**
	 * The case types over `$objectService`.
	 *
	 * @param object|null $objectService The store.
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

	/**
	 * Without an object store no case type is startable.
	 *
	 * @return void
	 */
	public function testNothingIsStartableWithoutAStore(): void {
		$this->assertSame(expected: [], actual: $this->caseTypes(objectService: null)->startable());
	}//end testNothingIsStartableWithoutAStore()

	/**
	 * A declaring row that carries no id is skipped; one with an id beside it is offered.
	 *
	 * @return void
	 */
	public function testADeclaringRowWithoutAnIdIsNotOffered(): void {
		$declaration = ['custodianGroup' => 'vertrouwenspersonen'];
		$store = new class($declaration) {
			/**
			 * Constructor.
			 *
			 * @param array $declaration The report declaration.
			 */
			public function __construct(private readonly array $declaration) {
			}

			/**
			 * The catalogue.
			 *
			 * @param mixed ...$query The query.
			 *
			 * @return array
			 */
			public function searchObjectsBySlug(mixed ...$query): array {
				return [
					['identifier' => 'anonymous', 'title' => 'Zonder id', 'portalReportDeclaration' => $this->declaration],
					['identifier' => 'melding', 'id' => 'ct-1', 'title' => 'Melding', 'portalReportDeclaration' => $this->declaration],
				];
			}
		};

		$this->assertSame(
			expected: [['id' => 'ct-1', 'label' => 'Melding', 'register' => 'dossiq', 'schema' => 'caseType']],
			actual: $this->caseTypes(objectService: $store)->reportable()
		);
	}//end testADeclaringRowWithoutAnIdIsNotOffered()
}//end class
