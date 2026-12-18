<?php

/**
 * The resident's documents page: every document of every case they may read,
 * on one page, kept out of the menu unless a portal names it.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-resident-may-read-the-documents-of-all-their-cases-on-one-page
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\PortalPages;
use PHPUnit\Framework\TestCase;

/**
 * The documents page of the resident pages.
 */
class ResidentDocumentsPageTest extends TestCase {

	/**
	 * The resident pages for the case collection, by id.
	 *
	 * @param array<string, string> $labels The label per page id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function pages(array $labels = []): array {
		$collections = [['id' => 'mijnZaken', 'label' => 'Mijn zaken', 'schema' => 'case']];
		$pages       = (new PortalPages())->forResident(collections: $collections, actions: [], group: 'G', labels: $labels);

		return array_column($pages, null, 'id');
	}//end pages()

	/**
	 * One page lists the documents of each case, titled by the case and its number, and keeps out of the menu.
	 *
	 * @return void
	 */
	public function testOnePageListsTheDocumentsOfEveryCase(): void {
		$page = $this->pages()['mijnDocumenten'];

		$this->assertSame(expected: 'Documenten', actual: $page['label']);
		$this->assertSame(expected: 'G', actual: $page['group']);
		$this->assertFalse(condition: $page['menu']);
		$block = ['type' => 'documents', 'collection' => 'mijnZaken', 'eachRecord' => true, 'titleFields' => ['title'], 'subtitleFields' => ['identifier']];
		$this->assertSame(expected: [$block], actual: $page['blocks']);
	}//end testOnePageListsTheDocumentsOfEveryCase()

	/**
	 * A deployment may name the page its own way.
	 *
	 * @return void
	 */
	public function testADeploymentNamesThePage(): void {
		$this->assertSame(expected: 'Stukken', actual: $this->pages(labels: ['mijnDocumenten' => 'Stukken'])['mijnDocumenten']['label']);
	}//end testADeploymentNamesThePage()
}//end class
