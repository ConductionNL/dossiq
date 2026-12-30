<?php

/**
 * DecisionMoves Unit Tests.
 *
 * Verifies the formal beschikking state-machine: permitted transitions, the
 * single back-edge, immutability boundaries, and that transition logging is
 * skipped gracefully when storage is unavailable.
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

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\DecisionMoves;
use OCA\Dossiq\Tests\Unit\Fixtures\RegisterDeclaredMoves;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for DecisionMoves.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DecisionMoves::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\DeclaredLifecycleMoves::class)]
#[UsesClass(\OCA\Dossiq\Exception\InvalidTransitionException::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
class DecisionMovesTest extends TestCase {
	/**
	 * The settings service mock.
	 *
	 * @var SettingsService|\PHPUnit\Framework\MockObject\MockObject
	 */
	private SettingsService $settingsService;

	/**
	 * The service under test.
	 *
	 * @var DecisionMoves
	 */
	private DecisionMoves $service;

	/**
	 * The status the beschikking under test stands in.
	 *
	 * @var string
	 */
	private string $status = 'draft';

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settingsService = $this->createMock(SettingsService::class);
		$logger = $this->createMock(LoggerInterface::class);
		$this->status = 'draft';
		$this->service = new DecisionMoves(
			settingsService: $this->settingsService,
			logger: $logger,
			moves: new RegisterDeclaredMoves(slug: 'beschikking', statusOf: fn (string $id): ?string => match ($id) {
				'b-1' => $this->status,
				default => null,
			}),
		);
	}//end setUp()

	/**
	 * Whether the beschikking may move, asked with it standing in a status.
	 *
	 * @param string $from The stored status.
	 * @param string $to   The target status.
	 *
	 * @return bool
	 */
	private function moves(string $from, string $to): bool {
		$this->status = $from;
		return $this->service->allowsMove('b-1', $to);
	}//end moves()

	/**
	 * The happy-path forward transitions the register declares are all permitted.
	 *
	 * @return void
	 */
	public function testForwardTransitionsAllowed(): void {
		$this->assertTrue($this->moves('draft', 'approved-mandate'));
		$this->assertTrue($this->moves('approved-mandate', 'signed'));
		$this->assertTrue($this->moves('signed', 'sent'));
		$this->assertTrue($this->moves('sent', 'received-confirmation'));
		$this->assertTrue($this->moves('sent', 'archived'));
		$this->assertTrue($this->moves('received-confirmation', 'archived'));
	}//end testForwardTransitionsAllowed()

	/**
	 * The single back-edge (akkoord-mandaat -> ontwerp) is permitted.
	 *
	 * @return void
	 */
	public function testBackEdgeAllowed(): void {
		$this->assertTrue($this->moves('approved-mandate', 'draft'));
	}//end testBackEdgeAllowed()

	/**
	 * Skipping a state or reversing the machine is rejected.
	 *
	 * @return void
	 */
	public function testInvalidTransitionsRejected(): void {
		$this->assertFalse($this->moves('draft', 'signed'));
		$this->assertFalse($this->moves('sent', 'draft'));
		$this->assertFalse($this->moves('archived', 'sent'));
		$this->assertFalse($this->moves('signed', 'draft'));
		$this->assertFalse($this->moves('signed', 'archived'));
		$this->assertFalse($this->moves('unknown', 'draft'));
	}//end testInvalidTransitionsRejected()

	/**
	 * A refused move names the states the declared lifecycle allows; a permitted move passes silently.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md#scenario-invalid-state-transition-is-rejected
	 */
	public function testARefusedMoveNamesTheAllowedNextStates(): void {
		$this->status = 'draft';
		$this->service->requireMove('b-1', 'approved-mandate');

		try {
			$this->service->requireMove('b-1', 'signed');
			$this->fail('draft to signed must be refused');
		} catch (\OCA\Dossiq\Exception\InvalidTransitionException $refusal) {
			$this->assertSame('invalid_transition', $refusal->getMessage());
			$this->assertSame($this->service->allowedNext('b-1'), $refusal->allowedNext());
		}
	}//end testARefusedMoveNamesTheAllowedNextStates()

	/**
	 * The answer is the register's: an unknown beschikking may not move at all.
	 *
	 * @return void
	 */
	public function testAnUnknownBeschikkingMayNotMove(): void {
		$this->assertFalse($this->service->allowsMove('b-unknown', 'approved-mandate'));
	}//end testAnUnknownBeschikkingMayNotMove()

	/**
	 * Immutability begins at ondertekend.
	 *
	 * @return void
	 */
	public function testImmutabilityBoundary(): void {
		$this->assertFalse($this->service->isImmutable('draft'));
		$this->assertFalse($this->service->isImmutable('approved-mandate'));
		$this->assertTrue($this->service->isImmutable('signed'));
		$this->assertTrue($this->service->isImmutable('sent'));
		$this->assertTrue($this->service->isImmutable('archived'));
	}//end testImmutabilityBoundary()

	/**
	 * logTransition returns an empty array when storage is unavailable.
	 *
	 * @return void
	 */
	public function testLogTransitionWithoutStorage(): void {
		$this->settingsService->method('getObjectService')->willReturn(null);

		$result = $this->service->logTransition('besch-1', 'draft', 'approved-mandate');

		$this->assertSame([], $result);
	}//end testLogTransitionWithoutStorage()
}//end class
