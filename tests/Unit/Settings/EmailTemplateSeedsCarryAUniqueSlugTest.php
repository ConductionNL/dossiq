<?php

/**
 * Every shipped email template seed carries a slug, and no two seeds share one.
 *
 * The slug is the key a second load of the register matches on, so a seed
 * without one, or two with the same, would be created again each time.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-email-integration/spec.md#scenario-seed-templates-load-idempotently
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * @coversNothing Structural assertions over the shipped register files, not behaviour.
 */
class EmailTemplateSeedsCarryAUniqueSlugTest extends TestCase {

	/**
	 * The `@self` blocks of every `emailTemplate` object in the register files.
	 *
	 * @return array<int, array{file: string, self: array<string, mixed>}> The seeds.
	 */
	private function seeds(): array {
		$root = dirname(path: __DIR__, levels: 3) . '/lib/Settings';
		$files = array_merge(
			[$root . '/dossiq_register.json'],
			glob(pattern: $root . '/register.d/*.json') ?: []
		);

		$seeds = [];
		foreach ($files as $file) {
			$decoded = json_decode(json: (string)file_get_contents(filename: $file), associative: true);
			$this->collect(node: $decoded, file: basename($file), seeds: $seeds);
		}

		return $seeds;
	}//end seeds()

	/**
	 * Walk a decoded document and collect the email template seeds.
	 *
	 * @param mixed                                                              $node  The node.
	 * @param string                                                             $file  The file it came from.
	 * @param array<int, array{file: string, self: array<string, mixed>}> $seeds The collected seeds.
	 *
	 * @return void
	 */
	private function collect(mixed $node, string $file, array &$seeds): void {
		if (is_array($node) === false) {
			return;
		}

		$self = $node['@self'] ?? null;
		if (is_array($self) === true && ($self['schema'] ?? null) === 'emailTemplate') {
			$seeds[] = ['file' => $file, 'self' => $self];
		}

		foreach ($node as $child) {
			$this->collect(node: $child, file: $file, seeds: $seeds);
		}
	}//end collect()

	/**
	 * Every email template seed names its slug.
	 *
	 * @return void
	 */
	public function testEverySeedCarriesASlug(): void {
		$seeds = $this->seeds();
		self::assertGreaterThanOrEqual(expected: 3, actual: count($seeds), message: 'The sweep found almost no email template seeds.');

		$without = [];
		foreach ($seeds as $seed) {
			if (is_string($seed['self']['slug'] ?? null) === false || $seed['self']['slug'] === '') {
				$without[] = $seed['file'];
			}
		}

		self::assertSame(expected: [], actual: $without, message: 'A seed without a slug is created again on every load.');
	}//end testEverySeedCarriesASlug()

	/**
	 * No two seeds share a slug.
	 *
	 * @return void
	 */
	public function testNoTwoSeedsShareASlug(): void {
		$slugs = array_map(static fn (array $seed): string => (string)($seed['self']['slug'] ?? ''), $this->seeds());

		self::assertSame(expected: array_values(array_unique($slugs)), actual: array_values($slugs), message: 'Two seeds share a slug, so one hides the other.');
	}//end testNoTwoSeedsShareASlug()
}//end class
