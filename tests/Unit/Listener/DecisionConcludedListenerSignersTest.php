<?php

/**
 * DecisionConcludedListener signer projection tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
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
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\DecisionConcludedListener;
use OCA\Dossiq\Service\DecisionMaterialisationService;
use OCA\Dossiq\Service\Objection\AdvisoryCommitteeService;
use OCA\Dossiq\Service\SettingsService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Object-service stub exposing the search surface the case lookup calls.
 */
interface SignersObjectServiceStub {
	/**
	 * @param string              $registerSlug Register slug.
	 * @param string              $schemaSlug   Schema slug.
	 * @param array<string,mixed> $filters      Filters.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function searchObjectsBySlug(string $registerSlug, string $schemaSlug, array $filters): array;
}//end interface

/**
 * An outcome event that carries no usable signers still materialises, with an empty signer list.
 */
#[CoversClass(\OCA\Dossiq\Listener\DecisionConcludedListener::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\ConcludedDecisionRecord::class)]
#[UsesClass(\OCA\Dossiq\Service\Flow\WaitingRunResumer::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class DecisionConcludedListenerSignersTest extends TestCase {

	/**
	 * An event without a getSigners() getter projects no signers and no mandaathouder.
	 *
	 * @return void
	 */
	public function testAnEventWithoutSignersGetterMaterialisesWithoutSigners(): void {
		$projected = $this->materialisedProjection(
			event: new class extends Event {
				/**
				 * @return string
				 */
				public function getSourceApp(): string {
					return 'procest';
				}

				/**
				 * @return string
				 */
				public function getStatus(): string {
					return 'Approved';
				}

				/**
				 * @return string
				 */
				public function getDecisionId(): string {
					return 'dec-1';
				}

				/**
				 * @return string
				 */
				public function getExternalReference(): string {
					return 'case-9';
				}

				/**
				 * @return string
				 */
				public function getDecisionType(): string {
					return 'mandate';
				}
			}
		);

		$this->assertSame([], $projected['signers']);
		$this->assertSame('', $projected['signer']);
		$this->assertSame('mandate', $projected['method']);
		$this->assertSame('Approved', $projected['status']);
	}//end testAnEventWithoutSignersGetterMaterialisesWithoutSigners()

	/**
	 * A getSigners() that returns something other than a list is read as no signers.
	 *
	 * @return void
	 */
	public function testANonArraySignersValueIsReadAsNoSigners(): void {
		$projected = $this->materialisedProjection(
			event: new class extends Event {
				/**
				 * @return string
				 */
				public function getSourceApp(): string {
					return 'procest';
				}

				/**
				 * @return string
				 */
				public function getStatus(): string {
					return 'rejected';
				}

				/**
				 * @return string
				 */
				public function getDecisionId(): string {
					return 'dec-1';
				}

				/**
				 * @return string
				 */
				public function getExternalReference(): string {
					return 'case-9';
				}

				/**
				 * A bare user id instead of a list.
				 *
				 * @return string
				 */
				public function getSigners(): string {
					return 'alice';
				}
			}
		);

		$this->assertSame([], $projected['signers']);
		$this->assertSame('', $projected['signer']);
	}//end testANonArraySignersValueIsReadAsNoSigners()

	/**
	 * Run the event through a listener that resolves the case from the external reference, and return the
	 * projection handed to the materialiser.
	 *
	 * @param Event $event The outcome event.
	 *
	 * @return array<string,mixed>
	 */
	private function materialisedProjection(Event $event): array {
		$objectService = $this->createMock(SignersObjectServiceStub::class);
		$objectService->method('searchObjectsBySlug')->willReturn([]);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);

		$projected = null;
		$materialiser = $this->createMock(DecisionMaterialisationService::class);
		$materialiser->expects($this->once())
			->method('materialiseFromConcludedEvent')
			->willReturnCallback(
				function (string $caseId, string $decisionId, array $event) use (&$projected): array {
					$this->assertSame('case-9', $caseId);
					$this->assertSame('', $decisionId);
					$projected = $event;
					return ['ok' => true];
				}
			);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$listener = new DecisionConcludedListener(
			$settings,
			$materialiser,
			$this->createMock(AdvisoryCommitteeService::class),
			$logger
		);
		$listener->handle($event);

		$this->assertIsArray($projected);

		return $projected;
	}//end materialisedProjection()
}//end class
