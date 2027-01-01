<?php

/**
 * CaseLifecycleService refusal and default coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseLifecycleService;
use OCA\Dossiq\Service\DeadlineExtensionService;
use OCA\Dossiq\Service\DeadlinePauseService;
use OCA\Dossiq\Service\Lifecycle\CaseDeadlineServices;
use OCA\Dossiq\Service\Lifecycle\CaseEndingActs;
use OCA\Dossiq\Service\TermService;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use OCA\Dossiq\Service\Transitions\CaseTypeReader;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A missing case, a resume of a running case and a reopen without a usable
 * initial status are refused; a suspension without a length pauses 14 days.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseLifecycleService::class)]
#[UsesClass(\OCA\Dossiq\Service\Lifecycle\CaseDeadlineServices::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\RowList::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseReopening::class)]
#[UsesClass(\OCA\Dossiq\Service\Lifecycle\ExtensionEndDate::class)]
class CaseLifecycleServiceCoverageTest extends TestCase {

	/**
	 * The service over the given case and case type.
	 *
	 * @param array<string, mixed>|null $case          The stored case, null when absent.
	 * @param array<string, mixed>      $caseType      The case type's rules.
	 * @param bool                      $statusOfType  Whether the initial status belongs to the type.
	 * @param DeadlinePauseService|null $pauseService  The pause service.
	 * @param array<string, mixed>|null $termInstance  The case's statutory term.
	 *
	 * @return CaseLifecycleService
	 */
	private function service(
		?array $case,
		array $caseType = ['suspensionAllowed' => true, 'extensionAllowed' => false, 'initialStatus' => 'st-received'],
		bool $statusOfType = true,
		?DeadlinePauseService $pauseService = null,
		?array $termInstance = null,
	): CaseLifecycleService {
		$store = $this->createMock(CaseStatusStore::class);
		$store->method('loadCase')->willReturn($case);
		$store->method('saveCase')->willReturnArgument(0);
		$store->expects($this->never())->method('writeStatusRecord');

		$caseTypes = $this->createMock(CaseTypeReader::class);
		$caseTypes->method('read')->willReturn($caseType);
		$caseTypes->method('isFinalStatus')->willReturnCallback(static fn (string $id): bool => $id === 'st-done');
		$caseTypes->method('statusBelongsTo')->willReturn($statusOfType);

		$termService = $this->createMock(TermService::class);
		$termService->method('getTermijnInstanceForZaak')->willReturn($termInstance);

		return new CaseLifecycleService(
			store: $store,
			caseTypes: $caseTypes,
			deadlines: new CaseDeadlineServices(
				termService: $termService,
				pauseService: ($pauseService ?? $this->createMock(DeadlinePauseService::class)),
				extensionService: $this->createMock(DeadlineExtensionService::class),
			),
			logger: $this->createMock(LoggerInterface::class),
			endings: $this->createMock(CaseEndingActs::class),
		);
	}//end service()

	/**
	 * A case that cannot be read is refused.
	 *
	 * @return void
	 */
	public function testAMissingCaseIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('case_not_found');

		$this->service(case: null)->resume(caseId: 'case-x', reason: 'Hervat');
	}//end testAMissingCaseIsRefused()

	/**
	 * Resuming a case that is not suspended is refused.
	 *
	 * @return void
	 */
	public function testResumingARunningCaseIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('not_suspended');

		$this->service(case: ['id' => 'case-1', 'caseType' => 'ct-1', 'status' => 'st-progress'])
			->resume(caseId: 'case-1', reason: 'Hervat');
	}//end testResumingARunningCaseIsRefused()

	/**
	 * A suspension without a length pauses the statutory clock for 14 days.
	 *
	 * @return void
	 */
	public function testASuspensionWithoutALengthPausesFourteenDays(): void {
		$pauseService = $this->createMock(DeadlinePauseService::class);
		$pauseService->expects($this->once())->method('registerPauze')
			->with(termInstanceId: 'ti-1', durationDays: 14, rationale: 'Wacht op aanvulling')
			->willReturn([]);

		$this->service(
			case: ['id' => 'case-1', 'caseType' => 'ct-1', 'status' => 'st-progress'],
			pauseService: $pauseService,
			termInstance: ['id' => 'ti-1'],
		)->suspend(caseId: 'case-1', reason: 'Wacht op aanvulling', days: 0);
	}//end testASuspensionWithoutALengthPausesFourteenDays()

	/**
	 * Reopening needs the case type to name an initial status.
	 *
	 * @return void
	 */
	public function testReopenWithoutAnInitialStatusIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('initial_status_not_configured');

		$this->service(case: ['id' => 'case-1', 'caseType' => 'ct-1', 'status' => 'st-done'], caseType: ['initialStatus' => ''])
			->reopen(caseId: 'case-1', reason: 'Nieuw feit');
	}//end testReopenWithoutAnInitialStatusIsRefused()

	/**
	 * Reopening refuses an initial status of another case type.
	 *
	 * @return void
	 */
	public function testReopenToAnotherTypesStatusIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('initial_status_not_of_case_type');

		$this->service(case: ['id' => 'case-1', 'caseType' => 'ct-1', 'status' => 'st-done'], statusOfType: false)
			->reopen(caseId: 'case-1', reason: 'Nieuw feit');
	}//end testReopenToAnotherTypesStatusIsRefused()
}//end class
