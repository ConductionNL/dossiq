<?php

/**
 * Unit tests for what must hold before a case outcome is published.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Publication
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Publication;

use OCA\Dossiq\Kernel\Contracts\PagesSeenInterface;
use OCA\Dossiq\Service\Assessment\NothingToDisclose;
use OCA\Dossiq\Service\Publication\PublishPreconditions;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Pins the unseen pages and the delivery refusals, with and without the optional readers.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Publication\PublishPreconditions::class)]
#[UsesClass(\OCA\Dossiq\Service\Publication\DisclosableDocumentCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\AccessExceptionValue::class)]
class PublishPreconditionsTest extends TestCase {

	/**
	 * Without a pages-seen reader nothing waits; with one, its unseen pages are answered for the case.
	 *
	 * @return void
	 */
	public function testTheUnseenPagesComeFromThePagesSeenReader(): void {
		$this->assertSame(expected: [], actual: (new PublishPreconditions())->unseenPages(caseId: 'case-1'));

		$pagesSeen = $this->createMock(originalClassName: PagesSeenInterface::class);
		$pagesSeen->expects($this->once())->method('unseenInCase')->with('case-1')->willReturn(['doc-1' => [2, 3]]);

		$this->assertSame(
			expected: ['doc-1' => [2, 3]],
			actual: (new PublishPreconditions(pagesSeen: $pagesSeen))->unseenPages(caseId: 'case-1')
		);
	}//end testTheUnseenPagesComeFromThePagesSeenReader()

	/**
	 * A document whose file could not be read is refused before anything else is asked.
	 *
	 * @return void
	 */
	public function testAnUnreadableDocumentIsRefusedFirst(): void {
		$nothing = $this->createMock(originalClassName: NothingToDisclose::class);
		$nothing->expects($this->never())->method('recorded');

		$refusal = (new PublishPreconditions(nothingToDisclose: $nothing))->deliveryRefusal(
			case: ['id' => 'case-1'],
			caseId: 'case-1',
			delivery: ['documents' => [['name' => 'brief.pdf', 'content' => '']], 'assessments' => []],
		);

		$this->assertSame(expected: 'documents_unreadable', actual: $refusal['reason'] ?? null);
		$this->assertFalse(condition: $refusal['available']);
	}//end testAnUnreadableDocumentIsRefusedFirst()

	/**
	 * A readable set goes out; an empty set is refused unless the case records that nothing can be made public.
	 *
	 * @return void
	 */
	public function testAnEmptySetGoesOutOnlyWhenTheCaseRecordsNothingToDisclose(): void {
		$readable = ['documents' => [['name' => 'brief.pdf', 'content' => 'PDF']], 'assessments' => []];
		$empty = ['documents' => [], 'assessments' => [['classification' => 'niet_openbaar']]];

		$this->assertNull(actual: (new PublishPreconditions())->deliveryRefusal(case: [], caseId: 'case-1', delivery: $readable));
		$this->assertSame(
			expected: ['available' => false, 'reason' => 'no_publishable_documents'],
			actual: (new PublishPreconditions())->deliveryRefusal(case: [], caseId: 'case-1', delivery: $empty)
		);

		$recorded = $this->createMock(originalClassName: NothingToDisclose::class);
		$recorded->expects($this->once())->method('recorded')
			->with(['id' => 'case-1'], 'case-1', $empty['assessments'])
			->willReturn(true);
		$this->assertNull(
			actual: (new PublishPreconditions(nothingToDisclose: $recorded))->deliveryRefusal(case: ['id' => 'case-1'], caseId: 'case-1', delivery: $empty)
		);

		$notRecorded = $this->createMock(originalClassName: NothingToDisclose::class);
		$notRecorded->method('recorded')->willReturn(false);
		$refused = (new PublishPreconditions(nothingToDisclose: $notRecorded))->deliveryRefusal(case: [], caseId: 'case-1', delivery: $empty);
		$this->assertSame(expected: 'no_publishable_documents', actual: $refused['reason'] ?? null);
	}//end testAnEmptySetGoesOutOnlyWhenTheCaseRecordsNothingToDisclose()
}//end class
