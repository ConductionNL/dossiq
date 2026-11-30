<?php

/**
 * Example data for portaliq's theme page Parkeren: Sanne de Vries's two
 * parking permits, as the ThemaOverzicht board draws them.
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
 * Sanne's resident and visitor permits.
 */
class ZuiddrechtSanneParkingPermitsTest extends TestCase {

	private const FRAGMENT = __DIR__.'/../../../lib/Settings/example-sets/zuiddrecht.d/69-sanne-parking-permits.json';

	private const SCHEMA = __DIR__.'/../../../lib/Settings/register.d/85-permits.json';

	/**
	 * The fragment's objects by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function objects(): array {
		$part = json_decode((string)file_get_contents(self::FRAGMENT), true);
		$this->assertIsArray(actual: $part);

		return array_column($part['objects'], null, 'key');
	}//end objects()

	/**
	 * Both permits are Sanne's, in force, and shown under the theme Parkeren.
	 *
	 * @return void
	 */
	public function testBothPermitsAreSannesAndInForce(): void {
		$objects = $this->objects();
		$this->assertSame(expected: ['vergunning-sanne-bewoner', 'vergunning-sanne-bezoeker'], actual: array_keys($objects));

		foreach ($objects as $object) {
			$this->assertSame(expected: 'dossiq', actual: $object['register']);
			$this->assertSame(expected: 'permit', actual: $object['schema']);
			$this->assertSame(expected: '{{cast:sanne.uid}}', actual: $object['data']['portalSubject']);
			$this->assertSame(expected: 'parkeren', actual: $object['data']['theme']);
			$this->assertSame(expected: 'active', actual: $object['data']['status']);
			$this->assertSame(expected: '{{date:-300}}', actual: $object['data']['validFrom']);
			$this->assertSame(expected: '{{date:65}}', actual: $object['data']['validUntil']);
		}
	}//end testBothPermitsAreSannesAndInForce()

	/**
	 * The resident permit carries the plate and the address and is the kind the
	 * 'Kenteken wijzigen' row action is offered on; the visitor permit has no plate.
	 *
	 * @return void
	 */
	public function testTheResidentPermitCarriesThePlateTheBoardDraws(): void {
		$objects  = $this->objects();
		$resident = $objects['vergunning-sanne-bewoner']['data'];
		$visitor  = $objects['vergunning-sanne-bezoeker']['data'];

		$this->assertSame(expected: 'Bewonersvergunning binnenstad', actual: $resident['title']);
		$this->assertSame(expected: 'parkeren-bewoner', actual: $resident['kind']);
		$this->assertSame(expected: 'GZ482K', actual: $resident['kenteken']);
		$this->assertSame(expected: '{{cast:sanne.address.street}} {{cast:sanne.address.number}}', actual: $resident['adres']);

		$this->assertSame(expected: 'Bezoekersvergunning binnenstad', actual: $visitor['title']);
		$this->assertSame(expected: 'parkeren-bezoeker', actual: $visitor['kind']);
		$this->assertArrayNotHasKey(key: 'kenteken', array: $visitor);
	}//end testTheResidentPermitCarriesThePlateTheBoardDraws()

	/**
	 * Every field is one the permit schema declares, every required field is
	 * there, and enum values and the plate pattern hold.
	 *
	 * @return void
	 */
	public function testTheRowsMatchThePermitSchema(): void {
		$register = json_decode((string)file_get_contents(self::SCHEMA), true);
		$schema   = $register['components']['schemas']['permit'];

		foreach ($this->objects() as $key => $object) {
			$data = $object['data'];
			foreach (array_keys($data) as $field) {
				$this->assertArrayHasKey(key: $field, array: $schema['properties'], message: $key.': '.$field);
			}

			foreach ($schema['required'] as $field) {
				$this->assertArrayHasKey(key: $field, array: $data, message: $key.': '.$field);
			}

			$this->assertContains(needle: $data['kind'], haystack: $schema['properties']['kind']['enum']);
			$this->assertContains(needle: $data['status'], haystack: $schema['properties']['status']['enum']);
			if (isset($data['kenteken']) === true) {
				$this->assertMatchesRegularExpression(pattern: '/'.$schema['properties']['kenteken']['pattern'].'/', string: $data['kenteken']);
			}
		}
	}//end testTheRowsMatchThePermitSchema()
}//end class
