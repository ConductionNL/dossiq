<?php

/**
 * StoredDecisionStatus unit tests.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\DecisionDocument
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

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Service\DecisionDocument\StoredDecisionStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The status a stored decision document is in.
 */
#[CoversClass(StoredDecisionStatus::class)]
class StoredDecisionStatusTest extends TestCase {

	/**
	 * The current status wins; then the older field, where a draft with a signer is signed.
	 *
	 * @return void
	 */
	public function testTheStoredStatusReadsTheOlderFieldAndTheSigner(): void {
		$this->assertSame(expected: 'sent', actual: (new StoredDecisionStatus())->statusOf(decision: ['currentStatus' => ' sent ', 'status' => 'draft']));
		$this->assertSame(expected: 'published', actual: (new StoredDecisionStatus())->statusOf(decision: ['status' => ' published ']));
		$this->assertSame(expected: 'signed', actual: (new StoredDecisionStatus())->statusOf(decision: ['status' => 'draft', 'signedBy' => 'marieke']));
		$this->assertSame(expected: 'signed', actual: (new StoredDecisionStatus())->statusOf(decision: ['signedBy' => 'marieke']));
		$this->assertSame(expected: 'draft', actual: (new StoredDecisionStatus())->statusOf(decision: ['status' => 'draft', 'signedBy' => '  ']));
		$this->assertSame(expected: 'draft', actual: (new StoredDecisionStatus())->statusOf(decision: []));
	}//end testTheStoredStatusReadsTheOlderFieldAndTheSigner()

	/**
	 * The older field takes the current status only where it knows it.
	 *
	 * @return void
	 */
	public function testTheOlderFieldKnowsOnlyItsOwnStatuses(): void {
		$known = ['draft', 'granted', 'withdrawn'];

		$granted = (new StoredDecisionStatus())->withOlderField(patch: ['currentStatus' => 'granted'], olderStatuses: $known);
		$signed = (new StoredDecisionStatus())->withOlderField(patch: ['currentStatus' => 'signed'], olderStatuses: $known);
		$bare = (new StoredDecisionStatus())->withOlderField(patch: [], olderStatuses: $known);
		$this->assertSame(expected: 'granted', actual: $granted['status']);
		$this->assertSame(expected: 'draft', actual: $signed['status']);
		$this->assertSame(expected: 'draft', actual: $bare['status']);
		$kept = (new StoredDecisionStatus())->withOlderField(patch: ['currentStatus' => 'withdrawn', 'x' => 1], olderStatuses: $known);
		$this->assertSame(expected: ['currentStatus' => 'withdrawn', 'x' => 1, 'status' => 'withdrawn'], actual: $kept);
	}//end testTheOlderFieldKnowsOnlyItsOwnStatuses()
}//end class
