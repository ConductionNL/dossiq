<?php
/**
 * Seeded Case Type Categories Unit Tests
 *
 * Every case type dossiq ships carries a category, so the Case types index
 * has folders to show from the first install.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\AuthoredText;

/**
 * The Case types index groups by `category` (REQ-PDM-01). A category is a
 * free word, so nothing but the shipped data can make the folder pane show
 * anything on a fresh install; a seeded type without one lands under "All"
 * and the pane stands empty beside the table.
 */
#[CoversClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
class SeededCaseTypeCategoriesTest extends TestCase {

	private const SETTINGS = __DIR__ . '/../../../lib/Settings';


	/**
	 * Every case type object in the register and its fragments names a category.
	 *
	 * @return void
	 */
	public function testEveryRegisterSeededCaseTypeHasACategory(): void {
		$base = json_decode((string)file_get_contents(self::SETTINGS . '/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: self::SETTINGS . '/register.d');

		$caseTypes = array_filter(
			$merged['components']['objects'],
			static fn (array $object): bool => ($object['@self']['schema'] ?? null) === 'caseType'
		);

		$this->assertNotEmpty(actual: $caseTypes);
		foreach ($caseTypes as $caseType) {
			$this->assertCategory(caseType: $caseType, where: 'register object');
			// A changed seed reaches an existing install only when its version
			// moves: the import updates an object whose imported version is
			// newer than the stored one, and skips it otherwise.
			$this->assertTrue(
				condition: version_compare((string)($caseType['@self']['version'] ?? '1.0.0'), '1.0.0', '>'),
				message: 'case type "' . AuthoredText::plain($caseType['title'] ?? '') . '" needs a version above 1.0.0 so an existing install picks up its category'
			);
		}
	}//end testEveryRegisterSeededCaseTypeHasACategory()


	/**
	 * The case-flow seed file, read by its repair step, names one too, and so
	 * does every case type the VTH package carries.
	 *
	 * @return void
	 */
	public function testEveryRepairStepSeededCaseTypeHasACategory(): void {
		foreach (['case_flow_seed_data.json'] as $file) {
			$data = json_decode((string)file_get_contents(self::SETTINGS . '/' . $file), true);
			$this->assertNotEmpty(actual: $data['caseTypes'], message: $file);
			foreach ($data['caseTypes'] as $caseType) {
				$this->assertCategory(caseType: $caseType, where: $file);
			}
		}

		$packaged = ShippedPackageCaseTypes::nested();
		$this->assertNotEmpty(actual: $packaged, message: 'packages');
		foreach ($packaged as $caseType) {
			$this->assertCategory(caseType: $caseType, where: 'package case type ' . $caseType['slug']);
		}
	}//end testEveryRepairStepSeededCaseTypeHasACategory()


	/**
	 * Every case type a shipped package carries names one.
	 *
	 * @return void
	 */
	public function testEveryPackageCaseTypeHasACategory(): void {
		$packages = glob(self::SETTINGS . '/packages/*/case-type.json');
		$this->assertNotEmpty(actual: $packages);
		foreach ($packages as $path) {
			$caseTypes = (array)(json_decode((string)file_get_contents($path), true)['caseType'] ?? []);
			if (array_is_list($caseTypes) === false) {
				$caseTypes = [$caseTypes];
			}

			foreach ($caseTypes as $caseType) {
				$this->assertCategory(caseType: (array)$caseType, where: basename(dirname($path)));
			}
		}
	}//end testEveryPackageCaseTypeHasACategory()


	/**
	 * A category is a short free word, never an empty one.
	 *
	 * @param array<string, mixed> $caseType The seeded case type.
	 * @param string               $where    Which file it came from, for the message.
	 *
	 * @return void
	 */
	private function assertCategory(array $caseType, string $where): void {
		$title = AuthoredText::plain($caseType['title'] ?? '?');
		$category = $caseType['category'] ?? null;
		$this->assertIsString(actual: $category, message: "case type \"{$title}\" in {$where} has no category");
		$this->assertNotSame(expected: '', actual: trim($category), message: "case type \"{$title}\" in {$where} has an empty category");
		$this->assertLessThanOrEqual(expected: 255, actual: mb_strlen($category), message: "case type \"{$title}\" in {$where}");
	}//end assertCategory()
}//end class
