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
}//end class
