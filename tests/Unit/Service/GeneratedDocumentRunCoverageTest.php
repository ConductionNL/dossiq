<?php

/**
 * GeneratedDocumentRun value-object tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\GeneratedDocumentRun;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * One document generation run.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\GeneratedDocumentRun::class)]
class GeneratedDocumentRunCoverageTest extends TestCase {

	/**
	 * A case without an id gets the requested id; one with an id keeps its own.
	 *
	 * @return void
	 */
	public function testTheCaseCarriesAnId(): void {
		$bare = new GeneratedDocumentRun(caseId: 'case-1', case: ['title' => 'Aanvraag']);
		$own = new GeneratedDocumentRun(caseId: 'case-1', case: ['id' => 'stored-id']);

		$this->assertSame(expected: 'case-1', actual: $bare->caseId);
		$this->assertSame(expected: ['title' => 'Aanvraag', 'id' => 'case-1'], actual: $bare->case);
		$this->assertSame(expected: 'stored-id', actual: $own->case['id']);
		$this->assertNull(actual: $bare->renderData);
	}//end testTheCaseCarriesAnId()
}//end class
