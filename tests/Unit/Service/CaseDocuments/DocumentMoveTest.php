<?php

/**
 * A document move names the file, the record and the case in its log line.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\DocumentMove;
use PHPUnit\Framework\TestCase;

class DocumentMoveTest extends TestCase {

	public function testTheLogLineNamesFileRecordAndCase(): void {
		$move = new DocumentMove(['fileName' => 'besluit.pdf'], 'rec-1', 'case-9');

		$this->assertSame('besluit.pdf', $move->fileName);
		$this->assertSame('Dossiq documents: moved besluit.pdf of rec-1 into case case-9', $move->logLine());
	}

	public function testARecordWithoutAFileNameGivesAnEmptyName(): void {
		$this->assertSame('', (new DocumentMove([], 'rec-1', 'case-9'))->fileName);
	}
}
