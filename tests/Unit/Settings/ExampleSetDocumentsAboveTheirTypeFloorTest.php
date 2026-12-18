<?php

/**
 * Every example-set document sits at or above its document type's
 * classification. The informatieobject schema declares that floor for
 * OpenRegister (register.d/99-document-clearance.json), so a document seeded
 * below it is refused at install, and every link to it fails with it.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude example-set data integrity; no requirement covers the demo fragment
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The classification floor across the example sets.
 */
class ExampleSetDocumentsAboveTheirTypeFloorTest extends TestCase {

	private const SETS = __DIR__.'/../../../lib/Settings/example-sets';

	/**
	 * The levels and floor the schema declares.
	 *
	 * @return array{levels: array<int, string>, floor: array<string, string>}
	 */
	private function declaredClassification(): array {
		$file  = __DIR__.'/../../../lib/Settings/register.d/99-document-clearance.json';
		$schema = json_decode((string)file_get_contents($file), true)['components']['schemas']['informatieobject'];
		$block  = $schema['configuration']['x-openregister-classification'];

		return ['levels' => $block['levels'], 'floor' => $block['floor']];
	}//end declaredClassification()

	/**
	 * The objects of every example set, by set name, keyed by their key.
	 *
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	private function objectsBySet(): array {
		$sets = [];
		foreach (array_merge(glob(self::SETS.'/*.json'), glob(self::SETS.'/*.d/*.json')) as $file) {
			$set = preg_replace('/(\.d|\.json)$/', '', basename($file));
			if (str_ends_with(dirname($file), '.d') === true) {
				$set = preg_replace('/\.d$/', '', basename(dirname($file)));
			}
			foreach ((json_decode((string)file_get_contents($file), true)['objects'] ?? []) as $object) {
				if (isset($object['key'], $object['schema']) === true) {
					$sets[$set][$object['key']] = $object;
				}
			}
		}

		return $sets;
	}//end objectsBySet()

	/**
	 * The floor rule is the one this test reads: the type's own label behind
	 * the informatieobjecttype reference.
	 *
	 * @return void
	 */
	public function testTheFloorIsReadFromTheDocumentType(): void {
		$this->assertSame(
			expected: ['property' => 'vertrouwelijkheidaanduiding', 'sourceRelation' => 'informatieobjecttype'],
			actual: $this->declaredClassification()['floor']
		);
	}//end testTheFloorIsReadFromTheDocumentType()

	/**
	 * No seeded document ranks below the type it names.
	 *
	 * @return void
	 */
	public function testNoDocumentRanksBelowItsType(): void {
		$levels  = $this->declaredClassification()['levels'];
		$checked = 0;
		$below   = [];
		foreach ($this->objectsBySet() as $set => $objects) {
			foreach ($objects as $key => $object) {
				if ($object['schema'] !== 'informatieobject') {
					continue;
				}

				$type = (string)($object['data']['informatieobjecttype'] ?? '');
				if (preg_match('/^\{\{object:([^.}]+)\.id\}\}$/', $type, $match) !== 1 || isset($objects[$match[1]]) === false) {
					continue;
				}

				$floor = array_search(($objects[$match[1]]['data']['vertrouwelijkheidaanduiding'] ?? null), $levels, true);
				$label = array_search(($object['data']['vertrouwelijkheidaanduiding'] ?? 'intern'), $levels, true);
				$checked++;
				if ($floor !== false && $label !== false && $label < $floor) {
					$below[] = "$set/$key below {$match[1]}";
				}
			}
		}

		$this->assertGreaterThan(expected: 30, actual: $checked);
		$this->assertSame(expected: [], actual: $below);
	}//end testNoDocumentRanksBelowItsType()

	/**
	 * The Parkweg permit's documents stay public, so Henk reads them in his
	 * portal, under a document type that allows it.
	 *
	 * @return void
	 */
	public function testTheParkwegPermitDocumentsStayReadableInThePortal(): void {
		$objects = $this->objectsBySet()['zuiddrecht'];
		$this->assertSame(expected: 'openbaar', actual: $objects['iot-vergunning-document']['data']['vertrouwelijkheidaanduiding']);
		foreach (['parkweg-doc-aanvraag', 'parkweg-doc-advies-groenbeheer', 'parkweg-doc-situatiefotos'] as $key) {
			$this->assertSame(expected: 'openbaar', actual: $objects[$key]['data']['vertrouwelijkheidaanduiding'], message: $key);
			$this->assertSame(expected: '{{object:iot-vergunning-document.id}}', actual: $objects[$key]['data']['informatieobjecttype'], message: $key);
		}
	}//end testTheParkwegPermitDocumentsStayReadableInThePortal()
}//end class
