<?php

/**
 * The Cases page declares the reassign bulk action, and the menu no longer carries a reassignment page.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/reassignment-bulk-action/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use PHPUnit\Framework\TestCase;

/**
 * Reassignment is reachable from the cases, not from a page of its own.
 */
class ReassignBulkActionDeclarationTest extends TestCase {

	/**
	 * Read the shipped manifest.
	 *
	 * @return array<string, mixed>
	 */
	private function manifest(): array {
		return json_decode(
			json: (string) file_get_contents(filename: __DIR__.'/../../../src/manifest.json'),
			associative: true,
			flags: JSON_THROW_ON_ERROR
		);
	}//end manifest()

	/**
	 * Exactly one page declares a `reassign` bulk action, and its handler is the reassign function.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/reassignment-bulk-action/spec.md#scenario-the-bulk-action-is-declared
	 */
	public function testTheCasesPageDeclaresTheReassignBulkAction(): void {
		$declaring = [];
		foreach ($this->manifest()['pages'] as $page) {
			foreach (($page['config']['bulkActions'] ?? []) as $action) {
				if (($action['id'] ?? '') === 'reassign') {
					$declaring[] = ['page' => $page['id'], 'handler' => $action['handler'] ?? null];
				}
			}
		}

		$this->assertCount(expectedCount: 1, haystack: $declaring);
		$this->assertSame(expected: 'reassignSelection', actual: $declaring[0]['handler']);
		$this->assertStringContainsString(needle: 'cases', haystack: strtolower((string) $declaring[0]['page']));
	}//end testTheCasesPageDeclaresTheReassignBulkAction()

	/**
	 * No menu entry leads to a reassignment page.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/reassignment-bulk-action/spec.md#scenario-the-bulk-action-is-declared
	 */
	public function testNoMenuEntryLeadsToAReassignmentPage(): void {
		$this->assertStringNotContainsString(
			needle: 'reassign',
			haystack: strtolower((string) json_encode($this->manifest()['menu']))
		);
	}//end testNoMenuEntryLeadsToAReassignmentPage()
}//end class
