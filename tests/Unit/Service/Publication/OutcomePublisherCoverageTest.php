<?php

/**
 * OutcomePublisher withdraw-refusal and delivery tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Publication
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
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Publication;

use OCA\Dossiq\Service\Publication\CasePublicationState;
use OCA\Dossiq\Service\Publication\OpenCatalogiApiClient;
use OCA\Dossiq\Service\Publication\OutcomePublisher;
use OCA\Dossiq\Service\Publication\PublicationCategory;
use OCA\Dossiq\Service\Publication\PublicationSources;
use OCA\Dossiq\Service\SettingsService;
use OCP\App\IAppManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A withdraw without OpenCatalogi or without a decision to withdraw is refused; a delivery is collected by the sources.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Publication\OutcomePublisher::class)]
#[UsesClass(\OCA\Dossiq\Service\Publication\CatalogTransport::class)]
#[UsesClass(\OCA\Dossiq\Service\Publication\PublishPreconditions::class)]
#[UsesClass(\OCA\Dossiq\Service\Publication\DecisionPublicationRecord::class)]
class OutcomePublisherCoverageTest extends TestCase {

	/**
	 * The case ledger.
	 *
	 * @var CasePublicationState&MockObject
	 */
	private CasePublicationState $ledger;

	/**
	 * The publication sources.
	 *
	 * @var PublicationSources&MockObject
	 */
	private PublicationSources $sources;

	/**
	 * The publisher, with or without OpenCatalogi installed.
	 *
	 * @param boolean $installed Whether OpenCatalogi is installed and enabled.
	 *
	 * @return OutcomePublisher The publisher.
	 */
	private function publisher(bool $installed): OutcomePublisher {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(new \stdClass());
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('isInstalled')->willReturn($installed);
		$apps->method('isEnabledForUser')->willReturn($installed);
		$this->ledger  = $this->createMock(originalClassName: CasePublicationState::class);
		$this->sources = $this->createMock(originalClassName: PublicationSources::class);

		return new OutcomePublisher(
			settingsService: $settings,
			apiClient: $this->createMock(originalClassName: OpenCatalogiApiClient::class),
			publicationCategory: $this->createMock(originalClassName: PublicationCategory::class),
			appManager: $apps,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			caseLedger: $this->ledger,
			sources: $this->sources,
		);
	}//end publisher()

	/**
	 * Without OpenCatalogi a withdraw is refused before anything is resolved.
	 *
	 * @return void
	 */
	public function testAWithdrawWithoutOpenCatalogiIsRefused(): void {
		$publisher = $this->publisher(installed: false);
		$this->ledger->expects($this->never())->method('resolveDecision');

		self::assertSame(
			expected: ['available' => false, 'reason' => 'opencatalogi_not_installed'],
			actual: $publisher->withdraw(decisionId: '', caseId: 'case-1')
		);
	}//end testAWithdrawWithoutOpenCatalogiIsRefused()

	/**
	 * A case whose decision cannot be resolved answers the ledger's refusal.
	 *
	 * @return void
	 */
	public function testAnUnresolvedDecisionAnswersTheRefusal(): void {
		$publisher = $this->publisher(installed: true);
		$refusal   = ['available' => false, 'reason' => 'no_woo_decision'];
		$this->ledger->expects($this->once())->method('resolveDecision')->with('case-1')->willReturn(['decisionId' => '', 'refusal' => $refusal]);

		self::assertSame(expected: $refusal, actual: $publisher->withdraw(decisionId: '', caseId: 'case-1'));
	}//end testAnUnresolvedDecisionAnswersTheRefusal()

	/**
	 * A delivery is collected by the publication sources.
	 *
	 * @return void
	 */
	public function testADeliveryIsCollectedByTheSources(): void {
		$publisher = $this->publisher(installed: true);
		$loader    = static fn (array $assessment): array => [];
		$collected = ['documents' => [], 'items' => []];
		$this->sources->expects($this->once())->method('collectDelivery')->with([['id' => 'a-1']], $loader)->willReturn($collected);

		self::assertSame(expected: $collected, actual: $publisher->collectDelivery(assessments: [['id' => 'a-1']], documentLoader: $loader));
	}//end testADeliveryIsCollectedByTheSources()
}//end class
