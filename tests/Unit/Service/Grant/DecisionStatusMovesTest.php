<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Grant
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Grant;

use OCA\Dossiq\Service\Grant\DecisionStatusMoves;
use OCA\Dossiq\Tests\Unit\Support\BareDecisionDocumentLifecycle;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The status a beschikking is stored in.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Grant\DecisionStatusMoves::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\StoredDecisionStatus::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator::class)]
class DecisionStatusMovesTest extends TestCase {

	/**
	 * The current status wins; then the older status field, where a draft with a signer is signed.
	 *
	 * @return void
	 */
	public function testTheStoredStatusReadsTheOlderFieldAndTheSigner(): void {
		$moves = new DecisionStatusMoves(lifecycle: BareDecisionDocumentLifecycle::make());

		$this->assertSame('sent', $moves->storedStatusOf(decision: ['currentStatus' => ' sent ', 'status' => 'draft']));
		$this->assertSame('published', $moves->storedStatusOf(decision: ['status' => ' published ']));
		$this->assertSame('signed', $moves->storedStatusOf(decision: ['status' => 'draft', 'signedBy' => 'marieke']));
		$this->assertSame('signed', $moves->storedStatusOf(decision: ['signedBy' => 'marieke']));
		$this->assertSame('draft', $moves->storedStatusOf(decision: ['status' => 'draft', 'signedBy' => '  ']));
		$this->assertSame('draft', $moves->storedStatusOf(decision: []));
	}//end testTheStoredStatusReadsTheOlderFieldAndTheSigner()

	/**
	 * The package declares the grant decision: sending is granting, a withdrawn grant reads as archived, nothing is signed by a filinq signature.
	 *
	 * @return void
	 */
	public function testThePackageDeclaresTheGrantDecisionKind(): void {
		$definition = (new DecisionStatusMoves(lifecycle: BareDecisionDocumentLifecycle::make()))->definition();

		$this->assertSame(expected: 'subsidieBeschikking', actual: $definition->kind);
		$this->assertSame(expected: 'granted', actual: $definition->storedStatus(status: 'sent'));
		$this->assertSame(expected: 'sent', actual: $definition->genericStatus(stored: 'granted'));
		$this->assertSame(expected: 'archived', actual: $definition->genericStatus(stored: 'withdrawn'));
		$this->assertFalse(condition: $definition->signed);
		$this->assertFalse(condition: $definition->remedyRequired);
		$this->assertFalse(condition: $definition->authorityRequired);
	}//end testThePackageDeclaresTheGrantDecisionKind()
}//end class
