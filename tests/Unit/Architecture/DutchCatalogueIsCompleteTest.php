<?php

/**
 * Every English catalogue key has a Dutch translation.
 *
 * A key missing from the Dutch catalogue renders its English source text to a
 * Dutch reader. This pins the source catalogues, from which `npm run l10n:build`
 * writes the browser and server files.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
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
 * @spec openspec/specs/frontend-locale-completeness/spec.md#scenario-no-missing-dutch-translation
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Compares the English and Dutch source catalogues key for key.
 */
class DutchCatalogueIsCompleteTest extends TestCase {

	/**
	 * The source catalogues.
	 *
	 * @var string
	 */
	private const SOURCE = __DIR__.'/../../../l10n/source/';

	/**
	 * Every key of the English catalogue is in the Dutch one, with a non-empty value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/frontend-locale-completeness/spec.md#scenario-no-missing-dutch-translation
	 */
	public function testEveryEnglishKeyHasADutchTranslation(): void {
		$english = $this->translations(locale: 'en');
		$dutch   = $this->translations(locale: 'nl');

		$this->assertNotEmpty(actual: $english);
		$missing = [];
		foreach (array_keys($english) as $key) {
			$value = ($dutch[$key] ?? null);
			if ($this->isFilled(value: $value) === false) {
				$missing[] = $key;
			}
		}

		$this->assertSame(expected: [], actual: $missing, message: 'keys with no Dutch translation in l10n/source/nl.json');
	}//end testEveryEnglishKeyHasADutchTranslation()

	/**
	 * The translations of one source catalogue.
	 *
	 * @param string $locale The locale.
	 *
	 * @return array<string, mixed>
	 */
	private function translations(string $locale): array {
		$catalogue = json_decode(json: (string)file_get_contents(filename: self::SOURCE.$locale.'.json'), associative: true);

		return (array)($catalogue['translations'] ?? []);
	}//end translations()

	/**
	 * Whether a value is a non-empty string, or a plural array of non-empty forms.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isFilled(mixed $value): bool {
		if (is_array(value: $value) === true) {
			return $value !== [] && in_array(needle: '', haystack: $value, strict: true) === false;
		}

		return is_string(value: $value) === true && trim(string: $value) !== '';
	}//end isFilled()
}//end class
