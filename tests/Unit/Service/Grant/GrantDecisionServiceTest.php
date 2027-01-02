<?php

/**
 * GrantDecisionService Unit Tests.
 *
 * Exercises the grant-decision validation and bezwaartermijn math
 * (REQ-SUB-001): draft validity (voorschot-schema reconciliation) and the
 * 6-week objection window.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Grant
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

namespace OCA\Dossiq\Tests\Unit\Service\Grant;

use DateTimeImmutable;
use OCA\Dossiq\Service\Grant\DecisionStatusMoves;
use OCA\Dossiq\Tests\Unit\Support\BareDecisionDocumentLifecycle;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Grant\GrantDecisionService;
use OCA\Dossiq\Service\Grant\GrantService;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 *
 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/tasks.md#TASK-SUB-09
 */
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DeclaredDecisionStatusMoves::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\PackageDecisionKinds::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DeclaredKindMove::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DeclaredKindReference::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentMove::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentStatuses::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition::class)]
#[CoversClass(\OCA\Dossiq\Service\Grant\GrantDecisionService::class)]
#[UsesClass(\OCA\Dossiq\Service\Grant\GrantService::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator::class)]
#[UsesClass(\OCA\Dossiq\Service\Grant\DecisionStatusMoves::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\StoredDecisionStatus::class)]
class GrantDecisionServiceTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var GrantDecisionService
	 */
	private GrantDecisionService $service;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		$settings = $this->createMock(SettingsService::class);
		$session = $this->createMock(IUserSession::class);
		$logger = $this->createMock(LoggerInterface::class);
		$core = new GrantService(settingsService: $settings, logger: $logger);
		$this->service = new GrantDecisionService(settingsService: $settings, subsidyService: $core, userSession: $session, logger: $logger, moves: new DecisionStatusMoves(lifecycle: BareDecisionDocumentLifecycle::make()));
	}//end setUp()

	/**
	 * @return void
	 */
	public function testBezwaartermijnSixWeeks(): void {
		$publication = new DateTimeImmutable('2026-06-01');
		$this->assertSame('2026-07-13', $this->service->computeBezwaartermijn($publication)->format('Y-m-d'));
	}//end testBezwaartermijnSixWeeks()

	/**
	 * REQ-SUB-001: a draft with a non-reconciling voorschot-schema is rejected.
	 *
	 * @return void
	 */
	public function testDraftRejectsMismatchedVoorschot(): void {
		$this->expectException(OCSBadRequestException::class);
		$this->service->assertDraftValid([
			'grantedAmount' => 450000,
			'advanceSchema' => [
				['date' => '2026-01-15', 'amount' => 100000],
			],
		]);
	}//end testDraftRejectsMismatchedVoorschot()

	/**
	 * A draft with a reconciling voorschot-schema (passed as a JSON string)
	 * is accepted.
	 *
	 * @return void
	 */
	public function testDraftAcceptsReconcilingVoorschot(): void {
		$this->service->assertDraftValid([
			'grantedAmount' => 240000,
			'advanceSchema' => json_encode([
				['date' => '2026-01-15', 'amount' => 120000],
				['date' => '2027-01-15', 'amount' => 120000],
			]),
		]);
		$this->addToAssertionCount(1);
	}//end testDraftAcceptsReconcilingVoorschot()

	/**
	 * A non-positive verleendBedrag is rejected.
	 *
	 * @return void
	 */
	public function testDraftRejectsNonPositiveAmount(): void {
		$this->expectException(OCSBadRequestException::class);
		$this->service->assertDraftValid(['grantedAmount' => 0]);
	}//end testDraftRejectsNonPositiveAmount()

	/**
	 * A draft with no voorschot-schema (lump-sum grant) is accepted.
	 *
	 * @return void
	 */
	public function testDraftAllowsNoVoorschot(): void {
		$this->service->assertDraftValid(['grantedAmount' => 10000]);
		$this->addToAssertionCount(1);
	}//end testDraftAllowsNoVoorschot()
}//end class
