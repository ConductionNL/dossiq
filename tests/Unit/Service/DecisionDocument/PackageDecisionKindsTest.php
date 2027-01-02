<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\DecisionDocument
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DecisionDocument\PackageDecisionKinds;
use OCA\Dossiq\Tests\Unit\Support\BareDecisionDocumentLifecycle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use OCA\Dossiq\Service\DecisionDocument\DeclaredKindMove;
use OCA\Dossiq\Service\DecisionDocument\DeclaredKindReference;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The decision kinds the shipped packages declare.
 */
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DeclaredKindMove::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DeclaredKindReference::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentMove::class)]
#[CoversClass(PackageDecisionKinds::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DeclaredDecisionStatusMoves::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\StoredDecisionStatus::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentStatuses::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator::class)]
class PackageDecisionKindsTest extends TestCase {

	/**
	 * The subsidie package's grant decision: sending is granting, the older status field still reads.
	 *
	 * @return void
	 */
	public function testTheSubsidiePackageDeclaresTheGrantDecisionKind(): void {
		$moves = (new PackageDecisionKinds(lifecycle: BareDecisionDocumentLifecycle::make()))
			->movesFor(reference: new DeclaredKindReference(package: 'subsidie', kind: 'subsidieBeschikking', olderStatuses: ['draft', 'granted', 'withdrawn']));

		$changes = $moves->move(move: new DeclaredKindMove(document: ['kind' => 'subsidieBeschikking', 'currentStatus' => 'draft'],
			to: 'approved',
			actor: 'adejong',
			moment: new DateTimeImmutable('2027-01-02T10:00:00+00:00')));

		$this->assertSame(expected: 'approved', actual: $changes['currentStatus']);
		$this->assertSame(expected: 'granted', actual: $moves->withOlderStatus(patch: ['currentStatus' => 'granted'])['status']);
		$this->assertSame(expected: 'draft', actual: $moves->withOlderStatus(patch: ['currentStatus' => 'approved'])['status']);
	}//end testTheSubsidiePackageDeclaresTheGrantDecisionKind()

	/**
	 * A withdrawn grant reads as archived, so the core moves it nowhere.
	 *
	 * @return void
	 */
	public function testAWithdrawnGrantMovesNowhere(): void {
		$moves = (new PackageDecisionKinds(lifecycle: BareDecisionDocumentLifecycle::make()))
			->movesFor(reference: new DeclaredKindReference(package: 'subsidie', kind: 'subsidieBeschikking'));

		$this->expectException(exception: RefusedException::class);
		$moves->move(move: new DeclaredKindMove(document: ['kind' => 'subsidieBeschikking', 'currentStatus' => 'withdrawn'],
			to: 'approved',
			actor: 'adejong',
			moment: new DateTimeImmutable('2027-01-02T10:00:00+00:00')));
	}//end testAWithdrawnGrantMovesNowhere()

	/**
	 * A kind the package does not declare is refused by name.
	 *
	 * @return void
	 */
	public function testAKindThePackageDoesNotDeclareIsRefused(): void {
		$kinds = new PackageDecisionKinds(lifecycle: BareDecisionDocumentLifecycle::make());

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'The subsidie package declares no unknownKind decision kind.');
		$kinds->movesFor(reference: new DeclaredKindReference(package: 'subsidie', kind: 'unknownKind'));
	}//end testAKindThePackageDoesNotDeclareIsRefused()

	/**
	 * A package that is not shipped is refused by name.
	 *
	 * @return void
	 */
	public function testAPackageThatIsNotShippedIsRefused(): void {
		$kinds = new PackageDecisionKinds(lifecycle: BareDecisionDocumentLifecycle::make());

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'There is no nonexistent package.');
		$kinds->movesFor(reference: new DeclaredKindReference(package: 'nonexistent', kind: 'subsidieBeschikking'));
	}//end testAPackageThatIsNotShippedIsRefused()
}//end class
