<?php

/**
 * A calculation is declared after the calculations it reads.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * OpenRegister materialises a schema's calculations in declaration order
 * (computed-fields: a later calculation may read an earlier one), so one that
 * reads a calculation declared after it reads the stored value of the previous
 * save. The register fragments merge in filename order, so a fragment that
 * adds a calculation can land it before the one it reads: the publication
 * notice's materialChangeOpen came before isMaterialChange and stayed false on
 * every first save.
 *
 * @spec openspec/changes/tenders-run-on-the-tender-case-type/specs/public-procurement-publications/spec.md
 */
class CalculationDeclarationOrderTest extends TestCase {
	/**
	 * Every calculation of every merged schema reads only calculations declared before it.
	 *
	 * @return void
	 */
	public function testACalculationIsDeclaredAfterTheCalculationsItReads(): void {
		$settings = dirname(__DIR__, 3) . '/lib/Settings';
		$base = json_decode((string)file_get_contents($settings . '/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $settings . '/register.d');

		$late = [];
		$checked = 0;
		foreach ($merged['components']['schemas'] as $slug => $schema) {
			$calcs = ($schema['configuration']['x-openregister-calculations'] ?? []);
			if (is_array($calcs) === false) {
				continue;
			}

			$names = array_keys($calcs);
			foreach ($names as $position => $name) {
				$reads = $this->propsReadBy(expression: ($calcs[$name]['expression'] ?? null));
				foreach ($reads as $read) {
					$at = array_search($read, $names, true);
					if ($at !== false && $at > $position) {
						$late[] = $slug . '.' . $name . ' reads ' . $read . ', declared after it';
					}
				}

				$checked++;
			}
		}

		$this->assertGreaterThan(expected: 0, actual: $checked);
		$this->assertSame(expected: [], actual: $late);
	}//end testACalculationIsDeclaredAfterTheCalculationsItReads()

	/**
	 * The publication notice's open flag is declared after the flag it reads.
	 *
	 * @return void
	 */
	public function testMaterialChangeOpenFollowsIsMaterialChange(): void {
		$settings = dirname(__DIR__, 3) . '/lib/Settings';
		$base = json_decode((string)file_get_contents($settings . '/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $settings . '/register.d');

		$names = array_keys($merged['components']['schemas']['publicationNotice']['configuration']['x-openregister-calculations']);
		$open = array_search('materialChangeOpen', $names, true);
		$this->assertLessThan(expected: $open, actual: array_search('isMaterialChange', $names, true));
		$this->assertLessThan(expected: $open, actual: array_search('materialChangeSummary', $names, true));
	}//end testMaterialChangeOpenFollowsIsMaterialChange()

	/**
	 * The first segment of every `prop` an expression reads.
	 *
	 * @param mixed $expression The expression tree.
	 *
	 * @return array<int, string>
	 */
	private function propsReadBy(mixed $expression): array {
		if (is_array($expression) === false) {
			return [];
		}

		$found = [];
		if (array_key_exists('prop', $expression) === true && is_string($expression['prop']) === true) {
			$found[] = explode('.', $expression['prop'])[0];
		}

		foreach ($expression as $value) {
			$found = array_merge($found, $this->propsReadBy(expression: $value));
		}

		return array_values(array_unique($found));
	}//end propsReadBy()
}//end class
