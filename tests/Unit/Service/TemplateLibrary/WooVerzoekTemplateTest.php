<?php

/**
 * The shipped WOO Verzoek template: a JSON seed file the template library
 * lists next to the other templates, with a version and its eight stages in
 * order.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\TemplateLibrary
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/woo-case-type/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\TemplateLibrary;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TemplateLibraryService;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;

/**
 * The WOO Verzoek template as shipped.
 */
class WooVerzoekTemplateTest extends TestCase {

	/**
	 * The library, reading the shipped directory.
	 *
	 * @return TemplateLibraryService The service
	 */
	private function library(): TemplateLibraryService {
		return new TemplateLibraryService(
			settingsService: $this->createMock(originalClassName: SettingsService::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end library()

	/**
	 * The template is a JSON file in the templates directory, listed by the library with its version and the same shape as the other zaaktype templates.
	 *
	 * @return void
	 */
	public function testTheTemplateShipsAsAJsonFileTheLibraryLists(): void {
		$file = dirname(__DIR__, 4) . '/lib/Settings/templates/woo-verzoek.json';
		self::assertFileExists(filename: $file);

		$listed = array_column($this->library()->listTemplates(), null, 'id');
		self::assertArrayHasKey(key: 'woo-verzoek', array: $listed);
		self::assertSame(expected: 'WOO Verzoek', actual: $listed['woo-verzoek']['title']);
		self::assertMatchesRegularExpression(pattern: '/^\d+\.\d+\.\d+$/', string: (string) $listed['woo-verzoek']['version']);

		$loaded = $this->library()->loadTemplate(templateId: 'woo-verzoek');
		self::assertIsArray(actual: $loaded);
		foreach (['caseType', 'statusTypes', 'propertyDefinitions', 'documentTypes'] as $key) {
			self::assertNotEmpty(actual: $loaded[$key] ?? null, message: $key);
		}
	}//end testTheTemplateShipsAsAJsonFileTheLibraryLists()

	/**
	 * The eight stages come in the statutory order, and only the last one is final.
	 *
	 * @return void
	 */
	public function testTheEightStagesComeInTheStatutoryOrder(): void {
		$loaded = $this->library()->loadTemplate(templateId: 'woo-verzoek');
		self::assertIsArray(actual: $loaded);
		$stages = $loaded['statusTypes'];
		usort($stages, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);

		self::assertSame(
			expected: [
				'Ontvangst',
				'Beoordeling ontvankelijkheid',
				'Zoeken documenten',
				'Beoordelen documenten',
				'Lakken / Anonimiseren',
				'Besluit',
				'Publicatie',
				'Afgehandeld',
			],
			actual: array_column($stages, 'name')
		);
		self::assertSame(expected: range(1, 8), actual: array_column($stages, 'order'));
		$final = array_filter($stages, static fn (array $s): bool => $s['isFinal'] === true);
		self::assertSame(expected: ['Afgehandeld'], actual: array_column($final, 'name'));
	}//end testTheEightStagesComeInTheStatutoryOrder()

	/**
	 * The intake asks for the requester's name and email and the subject.
	 *
	 * The receipt date is answered on creation; the wanted form defaults to digital.
	 *
	 * @return void
	 */
	public function testTheIntakeRequiresTheRequesterAndTheSubjectAndHidesTheReceiptDate(): void {
		$loaded = $this->library()->loadTemplate(templateId: 'woo-verzoek');
		self::assertIsArray(actual: $loaded);
		$properties = array_column($loaded['propertyDefinitions'], null, 'name');

		$required = array_keys(array_filter($properties, static fn (array $p): bool => $p['isRequired'] === true));
		sort($required);
		self::assertSame(expected: ['onderwerp', 'verzoekerEmail', 'verzoekerNaam'], actual: $required);
		self::assertSame(expected: 'email', actual: $properties['verzoekerEmail']['propertyType']);
		self::assertSame(expected: ['burger', 'journalist', 'organisatie'], actual: $properties['verzoekerType']['enumValues']);
		self::assertSame(expected: 'date', actual: $properties['periodeVan']['propertyType']);
		self::assertSame(expected: 'date', actual: $properties['periodeTot']['propertyType']);
		self::assertArrayHasKey(key: 'bestuurlijkeAangelegenheid', array: $properties);
		self::assertSame(expected: ['papier', 'digitaal', 'inzage'], actual: $properties['gewensteVorm']['enumValues']);
		self::assertSame(expected: 'digitaal', actual: $properties['gewensteVorm']['defaultValue']);
		self::assertFalse(condition: $properties['receiptDate']['isRequired']);
		self::assertTrue(condition: $properties['receiptDate']['hideOnCreate']);
	}//end testTheIntakeRequiresTheRequesterAndTheSubjectAndHidesTheReceiptDate()
	/**
	 * Activating WOO Verzoek twice beside another template gives every activation its own case type and its own statuses.
	 *
	 * Nothing an earlier activation saved is written again, and the template itself is unchanged after activating it.
	 *
	 * @return void
	 */
	public function testEachActivationCreatesItsOwnIndependentSet(): void {
		$saves = [];
		$objects = new class ($saves) {
			/**
			 * @param array<int, array<string, mixed>> $saves The save log, written in place.
			 */
			public function __construct(private array &$saves) {
			}

			/**
			 * @param array<string, mixed> $object  The object.
			 * @param ObjectSaveOptions    $options Where it goes.
			 * @param bool                 $_rbac   Unused.
			 * @param bool                 $_multi  Unused.
			 *
			 * @return object The saved object.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multi = true): object {
				$uuid = 'uuid-' . (count($this->saves) + 1);
				$this->saves[] = ['object' => $object, 'schema' => $options->target->schema, 'uuid' => $uuid];

				return new class ($uuid) {
					/**
					 * @param string $uuid The uuid.
					 */
					public function __construct(private string $uuid) {
					}

					/**
					 * @return string The uuid.
					 */
					public function getUuid(): string {
						return $this->uuid;
					}
				};
			}
		};
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				default => $key,
			}
		);
		$library = new TemplateLibraryService(settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$before = $library->loadTemplate(templateId: 'woo-verzoek');

		$first = $library->activateTemplate(templateId: 'woo-verzoek');
		$other = $library->activateTemplate(templateId: 'avg-verzoek');
		$second = $library->activateTemplate(templateId: 'woo-verzoek');

		$caseTypes = [$first['caseType'], $other['caseType'], $second['caseType']];
		self::assertCount(expectedCount: 3, haystack: array_unique($caseTypes));
		self::assertCount(expectedCount: 8, haystack: $first['statuses']);
		self::assertCount(expectedCount: 8, haystack: $second['statuses']);
		self::assertSame(expected: [], actual: array_intersect($first['statuses'], $second['statuses']));
		self::assertSame(expected: [], actual: array_intersect($first['properties'], $second['properties']));

		$byUuid = array_column($saves, null, 'uuid');
		foreach ([[$first, $first['caseType']], [$second, $second['caseType']]] as [$activation, $caseType]) {
			foreach ($activation['statuses'] as $uuid) {
				self::assertSame(expected: $caseType, actual: $byUuid[$uuid]['object']['caseType']);
			}
		}

		foreach ($saves as $save) {
			self::assertArrayNotHasKey(key: 'id', array: $save['object'], message: 'an activation creates, it never updates');
		}

		self::assertSame(expected: $before, actual: $library->loadTemplate(templateId: 'woo-verzoek'));
	}//end testEachActivationCreatesItsOwnIndependentSet()
}//end class
