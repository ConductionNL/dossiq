<?php

/**
 * Reads an authored text that may be translated.
 *
 * Shipped titles, labels and names are either a plain string or an object of
 * languages (`{"nl": ..., "en": ...}`). A test that builds a message or a key
 * from one casts it with `(string)`, which reads an object of languages as
 * "Array" and raises a warning. This reads the Dutch text, else the English,
 * else the first language.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

/**
 * Plain text from a string or an object of languages.
 */
final class AuthoredText {
	/**
	 * The text in Dutch, else English, else the first language; a scalar as a string.
	 *
	 * @param mixed $value The authored value.
	 *
	 * @return string The text.
	 */
	public static function plain(mixed $value): string {
		$text = $value;
		if (is_array($value) === true) {
			$text = ($value['nl'] ?? $value['en'] ?? reset($value));
		}

		if (is_scalar($text) === false) {
			return '';
		}

		return (string)$text;
	}//end plain()
}//end class
