<?php

/**
 * The data breach register: the fields the board's columns need, and the page that shows them.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/admin-data-access/spec.md#requirement-the-data-breach-register-shows-the-boards-columns-req-dlk-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped fragment and the manifest, as the app installs and draws them.
 */
#[CoversNothing]
final class DataBreachRegisterTest extends TestCase {

	/**
	 * The avgIncident schema as register.d/50 ships it.
	 *
	 * @return array<string, mixed>
	 */
	private static function schema(): array {
		$fragment = json_decode(
			json: (string)file_get_contents(filename: __DIR__ . '/../../../lib/Settings/register.d/50-sociaal-domein.json'),
			associative: true
		);

		return $fragment['components']['schemas']['avgIncident'];
	}//end schema()

	/**
	 * The AvgIncidents page as the manifest declares it.
	 *
	 * @return array<string, mixed>
	 */
	private static function page(): array {
		$manifest = json_decode(json: (string)file_get_contents(filename: __DIR__ . '/../../../src/manifest.json'), associative: true);
		foreach ($manifest['pages'] as $page) {
			if (($page['id'] ?? '') === 'AvgIncidents') {
				return $page;
			}
		}

		return [];
	}//end page()

	/**
	 * The number is issued by OpenRegister from the register's own counter and cannot be typed.
	 *
	 * @return void
	 */
	public function testTheNumberIsIssuedFromItsOwnCounter(): void {
		$identifier = self::schema()['properties']['identifier'];

		$this->assertSame(
			expected: ['sequence' => 'avgIncident', 'format' => 'DL-{year}-{seq:3}', 'resetOn' => 'year'],
			actual: $identifier['x-openregister-generated']
		);
		$this->assertTrue(condition: $identifier['readOnly']);
	}//end testTheNumberIsIssuedFromItsOwnCounter()

	/**
	 * The count is a whole number of people, and a new breach starts as being assessed.
	 *
	 * @return void
	 */
	public function testTheCountAndTheStatus(): void {
		$properties = self::schema()['properties'];

		$this->assertSame(expected: ['title' => 'People affected', 'type' => 'integer', 'minimum' => 0], actual: array_intersect_key(
			$properties['affectedCount'],
			['title' => 1, 'type' => 1, 'minimum' => 1]
		));
		$this->assertSame(expected: ['assessing', 'closed-no-notification', 'reported-to-ap'], actual: $properties['status']['enum']);
		$this->assertSame(expected: 'assessing', actual: $properties['status']['default']);
		$this->assertSame(expected: $properties['status']['enum'], actual: array_keys($properties['status']['x-enum-labels']));
		$this->assertSame(expected: '1.2.0', actual: self::schema()['version']);
	}//end testTheCountAndTheStatus()

	/**
	 * The page lists the board's columns, exports and reports, and stays for the privacy permission.
	 *
	 * @return void
	 */
	public function testThePageShowsTheBoardsColumns(): void {
		$page = self::page();
		$config = $page['config'];

		$this->assertSame(expected: 'privacy', actual: $page['permission']);
		$this->assertSame(expected: ['identifier', 'incidentDate', 'cause', 'affectedCount', 'status'], actual: $config['columns']);
		$this->assertTrue(condition: $config['showViewAction']);
		$this->assertTrue(condition: $config['allowExport']);
		$this->assertTrue(condition: self::schema()['configuration']['exportable']);
		$this->assertSame(expected: ['export', 'add'], actual: array_column($config['headerButtons'], 'action'));
		foreach ($config['columns'] as $column) {
			$this->assertArrayHasKey(key: $column, array: self::schema()['properties']);
		}
	}//end testThePageShowsTheBoardsColumns()

	/**
	 * The page draws the board's header: the title shown, the count line, and no view toggle
	 * (board DqDataBreaches).
	 *
	 * @return void
	 */
	public function testThePageDrawsTheBoardsHeader(): void {
		$config = self::page()['config'];

		$this->assertTrue(condition: $config['showTitle']);
		$this->assertStringContainsString(needle: '{total}', haystack: $config['headerMeta']);
		$this->assertFalse(condition: $config['showViewToggle']);
		$this->assertFalse(condition: $config['selectable']);
		$this->assertSame(expected: 'Reported on', actual: $config['columnOverrides']['incidentDate']['label']);
		$this->assertSame(expected: 'What', actual: $config['columnOverrides']['cause']['label']);
	}//end testThePageDrawsTheBoardsHeader()

	/**
	 * The privacy officers hold the export grant, so 'Export for the AP' is theirs and not admin's alone;
	 * an ordinary member of staff may report a breach but neither read nor export one.
	 *
	 * @return void
	 */
	public function testThePrivacyOfficerMayExport(): void {
		$block = json_decode(
			json: (string)file_get_contents(filename: __DIR__ . '/../../../lib/Settings/register.d/92-admin-data-access.json'),
			associative: true,
			flags: JSON_THROW_ON_ERROR
		)['components']['schemas']['avgIncident']['authorization'];

		$this->assertContains(needle: 'dossiq-privacy', haystack: $block['export']);
		$this->assertNotContains(needle: 'dossiq-medewerkers', haystack: $block['export']);
		$this->assertNotContains(needle: 'dossiq-medewerkers', haystack: $block['read']);
		$this->assertContains(needle: 'dossiq-medewerkers', haystack: $block['create']);
	}//end testThePrivacyOfficerMayExport()
}//end class
