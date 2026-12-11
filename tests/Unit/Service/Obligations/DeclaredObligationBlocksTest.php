<?php

/**
 * Tests for DeclaredObligationBlocks and the advice obligation that uses it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Obligations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/consultation-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Obligations;

use OCA\Dossiq\Kernel\Contracts\PauseReasonReaderInterface;
use OCA\Dossiq\Service\AdviceDelegationService;
use OCA\Dossiq\Service\Consultation\ConsultationDependencyGraph;
use OCA\Dossiq\Service\Consultation\ConsultationRecords;
use OCA\Dossiq\Service\Consultation\ConsultationRepository;
use OCA\Dossiq\Service\ConsultationService;
use OCA\Dossiq\Service\Obligations\DeclaredObligationBlocks;
use OCA\Dossiq\Service\Obligations\ObligationDeclaration;
use OCA\Dossiq\Service\Obligations\ObligationService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * A mandatory advice obligation withholds what its case type declares.
 *
 * The live pass of case-type-advice-types 4.1 (7 Dec 2026) moved a case with
 * an open mandatory Brandveiligheid advice to Besluitvorming: the obligation
 * was placed without `blocks`, so it could only withhold the closing statuses.
 *
 * @spec openspec/specs/consultation-management/spec.md
 */
class DeclaredObligationBlocksTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * The status id of the decision step in these tests.
	 *
	 * @var string
	 */
	private const DECISION_STATUS = 'status-besluitvorming';

	/**
	 * The reader over a case type that declares the advice kind.
	 *
	 * @param array<string, mixed> $caseType The case type row.
	 *
	 * @return DeclaredObligationBlocks
	 */
	private function blocksOver(array $caseType): DeclaredObligationBlocks {
		$caseTypes = $this->createMock(originalClassName: PauseReasonReaderInterface::class);
		$caseTypes->method('caseTypeForCase')->willReturn($caseType);

		return new DeclaredObligationBlocks(
			caseTypes: $caseTypes,
			declaration: new ObligationDeclaration(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end blocksOver()

	/**
	 * A case type that declares the advice kind gives its blocks.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	public function testTheDeclaredKindGivesItsBlocks(): void {
		$blocks = $this->blocksOver(
			caseType: ['obligationKinds' => [['kind' => 'advice', 'blocks' => [self::DECISION_STATUS, 'closing']]]],
		);

		self::assertSame(
			expected: [self::DECISION_STATUS, 'closing'],
			actual: $blocks->forCase(caseId: 'case-1', kind: 'advice'),
		);
	}//end testTheDeclaredKindGivesItsBlocks()

	/**
	 * A case type that does not declare the kind gives nothing, so the obligation keeps blocking closing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	public function testAnUndeclaredKindGivesNothing(): void {
		$blocks = $this->blocksOver(
			caseType: ['obligationKinds' => [['kind' => 'fee', 'blocks' => [self::DECISION_STATUS]]]],
		);

		self::assertSame(expected: [], actual: $blocks->forCase(caseId: 'case-1', kind: 'advice'));
		self::assertSame(expected: [], actual: $this->blocksOver(caseType: [])->forCase(caseId: 'case-1', kind: 'advice'));
	}//end testAnUndeclaredKindGivesNothing()

	/**
	 * A case type that cannot be read gives nothing rather than failing the advice request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	public function testAnUnreadableCaseTypeGivesNothing(): void {
		$caseTypes = $this->createMock(originalClassName: PauseReasonReaderInterface::class);
		$caseTypes->method('caseTypeForCase')->willThrowException(new RuntimeException(message: 'store down'));
		$blocks = new DeclaredObligationBlocks(
			caseTypes: $caseTypes,
			declaration: new ObligationDeclaration(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		self::assertSame(expected: [], actual: $blocks->forCase(caseId: 'case-1', kind: 'advice'));
	}//end testAnUnreadableCaseTypeGivesNothing()

	/**
	 * The mandatory advice obligation carries the case type's blocks; without them it is placed as before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	public function testTheAdviceObligationCarriesTheDeclaredBlocks(): void {
		$placed = $this->placedFor(
			declared: $this->blocksOver(
				caseType: ['obligationKinds' => [['kind' => 'advice', 'blocks' => [self::DECISION_STATUS]]]],
			),
		);
		self::assertSame(expected: [self::DECISION_STATUS], actual: ($placed['blocks'] ?? null));
		self::assertSame(expected: 'advice', actual: $placed['kind']);

		$placed = $this->placedFor(declared: null);
		self::assertArrayNotHasKey(key: 'blocks', array: $placed);
	}//end testTheAdviceObligationCarriesTheDeclaredBlocks()

	/**
	 * The obligation the consultation service places for one mandatory advice request.
	 *
	 * @param DeclaredObligationBlocks|null $declared The declared blocks, or none wired.
	 *
	 * @return array<string, mixed> What was handed to ObligationService::place().
	 */
	private function placedFor(?DeclaredObligationBlocks $declared): array {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$repository = new ConsultationRepository(settingsService: $settings, logger: $logger, declaredBlocks: $declared);
		$placed = [];
		$obligations = $this->createMock(originalClassName: ObligationService::class);
		$obligations->method('place')->willReturnCallback(
			static function (array $obligation) use (&$placed): string {
				$placed = $obligation;
				return 'obligation-1';
			}
		);

		$service = new ConsultationService(
			settingsService: $settings,
			logger: $logger,
			adviceDelegation: $this->createMock(originalClassName: AdviceDelegationService::class),
			records: new ConsultationRecords(
				repository: $repository,
				dependencyGraph: new ConsultationDependencyGraph(repository: $repository),
				obligations: $obligations,
			),
			dates: $this->caseDates(),
		);

		$method = new ReflectionMethod(objectOrMethod: $service, method: 'placeAdviceObligation');
		$method->invoke(
			$service,
			'consultation-1',
			[
				'parentCase' => 'case-1',
				'subject' => 'Brandveiligheid',
				'adviceAuthority' => 'Brandweer',
				'mandatory' => true,
				'latestResponseDate' => '2027-01-04',
			],
		);

		return $placed;
	}//end placedFor()
	/**
	 * A blank case or kind blocks nothing, and the case type is never read.
	 *
	 * @return void
	 */
	public function testABlankCaseOrKindBlocksNothing(): void {
		$caseTypes = $this->createMock(originalClassName: PauseReasonReaderInterface::class);
		$caseTypes->expects($this->never())->method('caseTypeForCase');
		$blocks = new DeclaredObligationBlocks(
			caseTypes: $caseTypes,
			declaration: new ObligationDeclaration(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		self::assertSame(expected: [], actual: $blocks->forCase(caseId: ' ', kind: 'advice'));
		self::assertSame(expected: [], actual: $blocks->forCase(caseId: 'case-1', kind: ''));
	}//end testABlankCaseOrKindBlocksNothing()
}//end class
