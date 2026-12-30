<?php

/**
 * Dossiq mandaat CSV parser.
 *
 * Turns a Decidesk CSV export into data rows and parses the individual cell
 * dialects it uses: `1/true/ja/yes/y` for a boolean and a semicolon-separated
 * list for a multi-value column. Split out of MandaatImportService so that
 * service keeps the import *decision* — what is new, changed or removed
 * against the prior besluit version — while the wire format it happens to
 * arrive in is parsed here.
 *
 * The required-column check lives here too, and it fails loudly: an export
 * missing a mandatory column must abort the import rather than silently
 * produce mandaten with empty fields.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Mandaat
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-04-decidesk-import/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Mandaat;

use RuntimeException;

/**
 * Parses the Decidesk mandaat CSV export and its cell dialects.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-04-decidesk-import/tasks.md
 */
class MandaatCsvParser {
	/**
	 * Columns an import CSV must carry.
	 *
	 * These are CSV HEADERS, not schema property names — an external input
	 * contract that operators' existing files already use. They deliberately do
	 * NOT move with the mandaat -> mandate rename; MandaatImportService maps
	 * them onto the renamed properties and accepts either spelling. Renaming
	 * them here would reject every import file in the field.
	 *
	 * @var string[]
	 */
	/**
	 * Column headers the uploaded CSV must contain.
	 *
	 * These are DUTCH deliberately and must not be translated: they are the
	 * header row of a file authored outside this codebase, so renaming them
	 * makes every existing import fail with "missing required column". The
	 * adapter boundary is the one exemption to the English-only rule.
	 *
	 * @var array<int, string>
	 */
	public const REQUIRED_COLUMNS = ['mandaatNummer', 'omschrijving', 'rolNaam', 'plafondCents'];

	/**
	 * Values a boolean CSV cell may carry for "true".
	 *
	 * @var string[]
	 */
	private const TRUTHY_VALUES = ['1', 'true', 'ja', 'yes', 'y'];

	/**
	 * Parse RFC-4180-ish CSV with first row = header.
	 *
	 * @param string $csv CSV.
	 *
	 * @return array<int, array<string, string>> The data rows keyed by header name.
	 *
	 * @throws RuntimeException When a required column is missing from the header.
	 *
	 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-04-decidesk-import/tasks.md
	 */
	public function parse(string $csv): array {
		$lines = preg_split('/\r\n|\n|\r/', trim($csv));
		if ($lines === false || count($lines) < 2) {
			return [];
		}

		$header = $this->readHeader(line: (string)$lines[0]);

		$rows = [];
		foreach (array_slice($lines, 1) as $line) {
			$line = trim((string)$line);
			if ($line !== '') {
				$rows[] = $this->readRow(line: $line, header: $header);
			}
		}

		return $rows;
	}//end parse()

	/**
	 * Read the header row and check it carries every required column.
	 *
	 * @param string $line The first CSV line.
	 *
	 * @return array<int, string> The column names.
	 *
	 * @throws RuntimeException When a required column is missing from the header.
	 *
	 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-04-decidesk-import/tasks.md
	 */
	private function readHeader(string $line): array {
		$header = str_getcsv($line, ',', '"', '');
		$missing = array_diff(self::REQUIRED_COLUMNS, $header);
		if (count($missing) > 0) {
			throw new RuntimeException('Missing required CSV columns: ' . implode(', ', $missing));
		}

		return $header;
	}//end readHeader()

	/**
	 * Read one data line into a row keyed by the header, padding short lines.
	 *
	 * @param string             $line   A non-empty CSV data line.
	 * @param array<int, string> $header The column names.
	 *
	 * @return array<string, string> The row keyed by header name.
	 *
	 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-04-decidesk-import/tasks.md
	 */
	private function readRow(string $line, array $header): array {
		$values = str_getcsv($line, ',', '"', '');
		return array_combine($header, array_pad($values, count($header), ''));
	}//end readRow()

	/**
	 * Parse a boolean from CSV text.
	 *
	 * @param string $value Boolean text.
	 *
	 * @return bool True for `1`, `true`, `ja`, `yes` or `y` (case-insensitive).
	 *
	 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-04-decidesk-import/tasks.md
	 */
	public function parseBool(string $value): bool {
		return in_array(strtolower(trim($value)), self::TRUTHY_VALUES, true);
	}//end parseBool()

	/**
	 * Parse a semicolon-separated list from CSV text.
	 *
	 * @param string $value Semicolon-separated list.
	 *
	 * @return array<int, string> The trimmed, non-empty entries.
	 *
	 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-04-decidesk-import/tasks.md
	 */
	public function parseList(string $value): array {
		$value = trim($value);
		if ($value === '') {
			return [];
		}

		return array_values(array_filter(array_map('trim', explode(';', $value))));
	}//end parseList()
}//end class
