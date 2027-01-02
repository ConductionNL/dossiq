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

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use DateTimeImmutable;
use OCA\Dossiq\Service\DecisionDocument\DeclaredKindReference;
use OCA\Dossiq\Service\DecisionDocument\PackageKindMoves;
use OCP\AppFramework\OCS\OCSBadRequestException;
use RuntimeException;
use OCA\Dossiq\Tests\Unit\Support\BareDecisionDocumentLifecycle;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The status a beschikking is stored in.
 *
 */
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DeclaredDecisionStatusMoves::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\PackageDecisionKinds::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DeclaredKindMove::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DeclaredKindReference::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentMove::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentStatuses::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition::class)]
#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\PackageKindMoves::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\StoredDecisionStatus::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator::class)]
class PackageKindMovesTest extends TestCase {

	/**
	 * The current status wins; then the older status field, where a draft with a signer is signed.
	 *
	 * @return void
	 */
	public function testTheStoredStatusReadsTheOlderFieldAndTheSigner(): void {
		$moves = self::grantMoves();

		$this->assertSame('sent', $moves->storedStatusOf(decision: ['currentStatus' => ' sent ', 'status' => 'draft']));
		$this->assertSame('published', $moves->storedStatusOf(decision: ['status' => ' published ']));
		$this->assertSame('signed', $moves->storedStatusOf(decision: ['status' => 'draft', 'signedBy' => 'marieke']));
		$this->assertSame('signed', $moves->storedStatusOf(decision: ['signedBy' => 'marieke']));
		$this->assertSame('draft', $moves->storedStatusOf(decision: ['status' => 'draft', 'signedBy' => '  ']));
		$this->assertSame('draft', $moves->storedStatusOf(decision: []));
	}//end testTheStoredStatusReadsTheOlderFieldAndTheSigner()

	/**
	 * A move the core refuses comes back as a 400, not as the core's own exception.
	 *
	 * @return void
	 */
	public function testAMoveTheCoreRefusesIsABadRequest(): void {
		$moves = self::grantMoves();

		$this->expectException(OCSBadRequestException::class);
		$moves->move(document: ['currentStatus' => 'draft'], to: 'sent', actor: 'marieke', now: new DateTimeImmutable('2027-01-04'));
	}//end testAMoveTheCoreRefusesIsABadRequest()

	/**
	 * The older status field shows a status it knows, and draft for any other.
	 *
	 * @return void
	 */
	public function testTheOlderStatusFieldFollowsTheCurrentStatus(): void {
		$moves = self::grantMoves();

		$this->assertSame('draft', $moves->withLegacyStatus(patch: ['currentStatus' => 'signed'])['status']);
		$this->assertSame('withdrawn', $moves->withLegacyStatus(patch: ['currentStatus' => 'withdrawn'])['status']);
	}//end testTheOlderStatusFieldFollowsTheCurrentStatus()

	/**
	 * A package that is not shipped fails when its moves are first read.
	 *
	 * @return void
	 */
	public function testAMissingPackageFails(): void {
		$moves = new PackageKindMoves(lifecycle: BareDecisionDocumentLifecycle::make(), reference: new DeclaredKindReference(package: 'no-such-package', kind: 'anything'));

		$this->expectException(RuntimeException::class);
		$moves->storedStatusOf(decision: []);
	}//end testAMissingPackageFails()

	/**
	 * The grant decision's moves.
	 *
	 * @return PackageKindMoves The moves.
	 */
	private static function grantMoves(): PackageKindMoves {
		return new PackageKindMoves(
			lifecycle: BareDecisionDocumentLifecycle::make(),
			reference: new DeclaredKindReference(package: 'subsidie', kind: 'subsidieBeschikking', olderStatuses: ['draft', 'granted', 'withdrawn'])
		);
	}//end grantMoves()
}//end class
