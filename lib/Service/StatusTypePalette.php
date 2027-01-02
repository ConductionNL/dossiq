<?php

/**
 * The colours the boards draw a status in, by status name.
 *
 * Every status dossiq ships names one of these; the boards draw received
 * blue, work in progress purple, waiting orange, a decision teal, done or
 * published green, refused or stranded red, and withdrawn or archived grey.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 *
 * @spec openspec/specs/case-types/spec.md#requirement-a-shipped-status-takes-the-colour-its-boards-draw
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\Contracts\StatusTypePaletteInterface;
use Override;

/**
 * The board colour of each shipped status name, and what each shipped row held before.
 *
 * @spec openspec/specs/case-types/spec.md#requirement-a-shipped-status-takes-the-colour-its-boards-draw
 */
final class StatusTypePalette implements StatusTypePaletteInterface {

	/**
	 * The tables file, next to this class: the colour per shipped status name, and the
	 * colour each shipped row held before this palette, by its slug or id.
	 *
	 * @var string
	 */
	private const TABLES_FILE = __DIR__.'/status-type-palette.json';

	/**
	 * The decoded tables file, read once per request.
	 *
	 * @var array{colours: array<string, string>, previouslyShipped: array<string, string>}|null
	 */
	private static ?array $tables = null;

	/**
	 * The colour per shipped status name.
	 *
	 * @return array<string, string> Status name => board colour.
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-a-shipped-status-takes-the-colour-its-boards-draw
	 */
	public static function colours(): array {
		return self::tables()['colours'];
	}//end colours()

	/**
	 * The colour each shipped row held before this palette, by its slug or id.
	 * A stored row still holding it was never recoloured here.
	 *
	 * @return array<string, string> Slug or id => the colour it shipped with.
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-a-shipped-status-takes-the-colour-its-boards-draw
	 */
	public static function previouslyShipped(): array {
		return self::tables()['previouslyShipped'];
	}//end previouslyShipped()

	/**
	 * Read and decode the tables file once.
	 *
	 * @return array{colours: array<string, string>, previouslyShipped: array<string, string>} The tables.
	 */
	private static function tables(): array {
		if (self::$tables === null) {
			$decoded      = json_decode((string) file_get_contents(self::TABLES_FILE), true, 512, JSON_THROW_ON_ERROR);
			self::$tables = [
				'colours'           => $decoded['colours'],
				'previouslyShipped' => $decoded['previouslyShipped'],
			];
		}

		return self::$tables;
	}//end tables()

	/**
	 * The colour a shipped status should take now, or null to leave it.
	 *
	 * A row takes the board colour while it holds no colour, the schema's
	 * grey default, or the colour dossiq shipped it with; any other colour was
	 * chosen here and stays.
	 *
	 * @param array<string, mixed> $row The stored status type.
	 *
	 * @return string|null The colour to write, or null.
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-a-shipped-status-takes-the-colour-its-boards-draw
	 */
	#[Override]
	public function recolour(array $row): ?string {
		$target = $this->boardColourOf(row: $row);
		$current = ($row['colour'] ?? null);
		if ($target === null || $current === $target) {
			return null;
		}

		if ($this->isUnchosen(colour: $current) === true || $this->wasShipped(row: $row, colour: $current) === true) {
			return $target;
		}

		return null;
	}//end recolour()

	/**
	 * The board colour for a row's status name, or null for a name the palette does not know.
	 *
	 * The name is translatable, so a row read without a request language (a repair step) carries
	 * it as a map of language to text, `{"nl": "Ontvangen", "en": "Received"}`; every text in it
	 * is looked up, the source language (nl) first.
	 *
	 * @param array<string, mixed> $row The stored status type.
	 *
	 * @return string|null The colour.
	 */
	private function boardColourOf(array $row): ?string {
		$name = ($row['name'] ?? null);
		if (is_string($name) === true) {
			return (self::colours()[$name] ?? null);
		}

		if (is_array($name) === false) {
			return null;
		}

		return $this->colourOfTexts(name: $name);
	}//end boardColourOf()

	/**
	 * The board colour for a name given as a map of language to text, the source language (nl) first.
	 *
	 * @param array<mixed> $name The translated name.
	 *
	 * @return string|null The colour of the first text the palette knows.
	 */
	private function colourOfTexts(array $name): ?string {
		$texts = $name;
		if (isset($name['nl']) === true) {
			$texts = (['nl' => $name['nl']] + $name);
		}

		$colours = self::colours();
		foreach ($texts as $text) {
			if (is_string($text) === true && isset($colours[$text]) === true) {
				return $colours[$text];
			}
		}

		return null;
	}//end colourOfTexts()

	/**
	 * Whether a colour is one nobody chose: none, empty, or the schema's grey default.
	 *
	 * @param mixed $colour The stored colour.
	 *
	 * @return bool True when it was never chosen.
	 */
	private function isUnchosen(mixed $colour): bool {
		return in_array($colour, [null, '', 'grey'], true);
	}//end isUnchosen()

	/**
	 * Whether a row still holds the colour dossiq shipped it with, matched by its slug or id.
	 *
	 * @param array<string, mixed> $row    The stored status type.
	 * @param mixed                $colour The stored colour.
	 *
	 * @return bool True when the colour is the shipped one.
	 */
	private function wasShipped(array $row, mixed $colour): bool {
		$self = ($row['@self'] ?? []);
		if (is_array($self) === false) {
			$self = [];
		}

		$shipped = self::previouslyShipped();
		foreach ([($self['slug'] ?? null), ($row['id'] ?? null), ($self['id'] ?? null)] as $key) {
			if (is_string($key) === true && ($shipped[$key] ?? null) === $colour) {
				return true;
			}
		}

		return false;
	}//end wasShipped()
}//end class
