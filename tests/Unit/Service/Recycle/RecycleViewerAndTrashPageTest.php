<?php

/**
 * Tests for the recycle lens's viewer and page values.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Recycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Recycle;

use OCA\Dossiq\Kernel\Contracts\CaseRecycleServiceInterface;
use OCA\Dossiq\Service\Recycle\RecycleViewer;
use OCA\Dossiq\Service\Recycle\TrashPage;
use PHPUnit\Framework\TestCase;

/**
 * The viewer carries the caller and their authority; the page carries the window and the term.
 */
class RecycleViewerAndTrashPageTest extends TestCase {

	/**
	 * The viewer answers the array shape the visibility check reads.
	 *
	 * @return void
	 */
	public function testTheViewerReadsAsTheVisibilityShape(): void {
		$admin = new RecycleViewer(forUser: 'archivaris', isAdmin: true);
		$stranger = new RecycleViewer(forUser: 'iemand-anders', isAdmin: false);

		$this->assertSame(expected: ['forUser' => 'archivaris', 'isAdmin' => true], actual: $admin->toArray());
		$this->assertSame(expected: ['forUser' => 'iemand-anders', 'isAdmin' => false], actual: $stranger->toArray());
	}//end testTheViewerReadsAsTheVisibilityShape()

	/**
	 * A page without arguments is the first page of the standard size, with no search term.
	 *
	 * @return void
	 */
	public function testTheDefaultPageIsTheFirstFullPage(): void {
		$page = new TrashPage();

		$this->assertSame(expected: ['offset' => 0, 'limit' => CaseRecycleServiceInterface::PAGE_SIZE], actual: $page->window());
		$this->assertSame(expected: '', actual: $page->search);
	}//end testTheDefaultPageIsTheFirstFullPage()

	/**
	 * A page keeps the window and the term it was given.
	 *
	 * @return void
	 */
	public function testAPageKeepsItsWindowAndTerm(): void {
		$page = new TrashPage(limit: 10, offset: 20, search: '0009');

		$this->assertSame(expected: ['offset' => 20, 'limit' => 10], actual: $page->window());
		$this->assertSame(expected: '0009', actual: $page->search);
	}//end testAPageKeepsItsWindowAndTerm()
}//end class
