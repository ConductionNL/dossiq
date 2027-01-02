<?php

/**
 * A declared portal collection or action is looked up by its id.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\DeclaredRows;
use OCA\Dossiq\Portal\PortalPages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Portal\DeclaredRows::class)]
final class DeclaredRowsTest extends TestCase {

	/**
	 * A row is declared when one carries the id, compared as a string.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testARowIsDeclaredByItsId(): void {
		$rows = new DeclaredRows();
		$declared = [['id' => 'mijnZaken'], ['label' => 'no id'], ['id' => 7]];

		$this->assertTrue(condition: $rows->declares(rows: $declared, id: 'mijnZaken'));
		$this->assertTrue(condition: $rows->declares(rows: $declared, id: '7'));
		$this->assertFalse(condition: $rows->declares(rows: $declared, id: 'vragenAanU'));
		$this->assertFalse(condition: $rows->declares(rows: [], id: ''));
	}//end testARowIsDeclaredByItsId()

	/**
	 * A collection's schema is the first match's, or '' when there is none or it names none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testACollectionsSchemaIsTheFirstMatchs(): void {
		$rows = new DeclaredRows();
		$collections = [['id' => 'verzoeken', 'schema' => 'request'], ['id' => 'verzoeken', 'schema' => 'other'], ['id' => 'bare']];

		$this->assertSame(expected: 'request', actual: $rows->schemaOf(collections: $collections, id: 'verzoeken'));
		$this->assertSame(expected: '', actual: $rows->schemaOf(collections: $collections, id: 'bare'));
		$this->assertSame(expected: '', actual: $rows->schemaOf(collections: $collections, id: 'absent'));
	}//end testACollectionsSchemaIsTheFirstMatchs()

	/**
	 * The lookups left the pages: the reader has no static method and the pages no lookup of their own.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testTheLookupsLeftThePages(): void {
		foreach ((new ReflectionClass(objectOrClass: DeclaredRows::class))->getMethods() as $method) {
			$this->assertFalse(condition: $method->isStatic(), message: $method->getName().' is static');
		}

		$pages = new ReflectionClass(objectOrClass: PortalPages::class);
		$this->assertFalse(condition: $pages->hasMethod('declares'));
		$this->assertFalse(condition: $pages->hasMethod('schemaOf'));
	}//end testTheLookupsLeftThePages()
}//end class
