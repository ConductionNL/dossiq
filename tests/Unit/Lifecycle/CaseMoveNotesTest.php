<?php

/**
 * Unit tests for CaseMoveNotes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Lifecycle;

use OCA\Dossiq\Lifecycle\CaseMoveNotes;
use PHPUnit\Framework\TestCase;

/**
 * CaseMoveNotes keeps one comment per case and hands it out once.
 */
class CaseMoveNotesTest extends TestCase {

	/**
	 * A kept comment is taken once, per case.
	 */
	public function testKeptCommentIsTakenOncePerCase(): void {
		$notes = new CaseMoveNotes();
		$notes->keep(caseId: 'case-1', comment: 'Eerste');
		$notes->keep(caseId: 'case-2', comment: 'Tweede');

		$this->assertSame('Eerste', $notes->take(caseId: 'case-1'));
		$this->assertNull($notes->take(caseId: 'case-1'));
		$this->assertSame('Tweede', $notes->take(caseId: 'case-2'));
	}

	/**
	 * An empty comment clears an earlier one, and a case without id keeps nothing.
	 */
	public function testEmptyCommentClearsAndNoIdKeepsNothing(): void {
		$notes = new CaseMoveNotes();
		$notes->keep(caseId: 'case-1', comment: 'Oud');
		$notes->keep(caseId: 'case-1', comment: '');
		$notes->keep(caseId: '', comment: 'Zonder zaak');

		$this->assertNull($notes->take(caseId: 'case-1'));
		$this->assertNull($notes->take(caseId: ''));
	}
}
