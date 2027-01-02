<?php

/**
 * Declared number format.
 *
 * Formats a running number the way a package's case type declares it (prefix,
 * year, width), so a numbering scheme is configuration and the code that
 * formats a number stays generic.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Numbering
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

namespace OCA\Dossiq\Service\Numbering;

use DateTimeImmutable;
use OCA\Dossiq\Service\Status\DeclaredTransitionTable;
use RuntimeException;

/**
 * A number format read from a package's case type.
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */
final class DeclaredNumberFormat {

	/**
	 * The loaded format, read on first use.
	 *
	 * @var array{prefix: string, width: int}|null
	 */
	private ?array $format = null;

	/**
	 * Constructor.
	 *
	 * @param string $package   The package id.
	 * @param string $key       The case type key that holds the format.
	 * @param string $directory Where the packages live.
	 */
	public function __construct(
		private readonly string $package,
		private readonly string $key,
		private readonly string $directory = DeclaredTransitionTable::PACKAGES_DIRECTORY,
	) {
	}//end __construct()

	/**
	 * The format the package declares under the key, read once.
	 *
	 * @return array{prefix: string, width: int} The prefix and the width of the running number.
	 *
	 * @throws RuntimeException When the package is missing or declares no such format.
	 */
	private function format(): array {
		if ($this->format !== null) {
			return $this->format;
		}

		$file = $this->directory . '/' . basename($this->package) . '/case-type.json';
		if (is_file($file) === false) {
			throw new RuntimeException('There is no ' . $this->package . ' package.');
		}

		$declared = ((array)(json_decode((string)file_get_contents($file), true)['caseType'] ?? []))[$this->key] ?? null;
		$declared = (array)$declared;
		$prefix = ($declared['prefix'] ?? null);
		$width = ($declared['width'] ?? null);
		if (is_string($prefix) === false || $prefix === '' || is_int($width) === false || $width < 1) {
			throw new RuntimeException('The ' . $this->package . ' package declares no ' . $this->key . ' format.');
		}

		$this->format = ['prefix' => $prefix, 'width' => $width];

		return $this->format;
	}//end format()

	/**
	 * Format a running number as PREFIX-YYYY-NNNNNN.
	 *
	 * @param int                    $sequence The running number; below 1 counts as 1.
	 * @param DateTimeImmutable|null $now      Clock injection for tests.
	 *
	 * @return string The formatted number.
	 *
	 * @throws RuntimeException When the package is missing or declares no such format.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function number(int $sequence, ?DateTimeImmutable $now = null): string {
		$format = $this->format();
		$year = ($now ?? new DateTimeImmutable())->format('Y');

		return sprintf('%s-%s-%0' . $format['width'] . 'd', $format['prefix'], $year, max(1, $sequence));
	}//end number()
}//end class
