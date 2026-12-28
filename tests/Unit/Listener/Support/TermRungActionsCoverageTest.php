<?php

/**
 * TermRungActions expired-pause follow-up and rung-key edge tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener\Support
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
 * @spec openspec/changes/archive/2026-11-16-expired-pause-resumes-the-term/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener\Support;

use OCA\Dossiq\Kernel\Contracts\CaseObjectReaderInterface;
use OCA\Dossiq\Tests\Support\TermEventArgs;
use OCA\Dossiq\Kernel\Contracts\DeadlineEscalationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DeadlinePauseServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SupplementRequestResolutionInterface;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Listener\Support\TermPauseFollowUp;
use OCA\Dossiq\Listener\Support\TermRungActions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers the branches TermRungActionsTest leaves out.
 */
#[CoversClass(\OCA\Dossiq\Listener\Support\TermRungActions::class)]
#[UsesClass(\OCA\Dossiq\Listener\TermRungFire::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\TermPauseFollowUp::class)]
class TermRungActionsCoverageTest extends TestCase {

	/**
	 * The term service.
	 *
	 * @var TermServiceInterface&MockObject
	 */
	private TermServiceInterface&MockObject $terms;

	/**
	 * The escalation service.
	 *
	 * @var DeadlineEscalationServiceInterface&MockObject
	 */
	private DeadlineEscalationServiceInterface&MockObject $escalation;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the shared mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->terms = $this->createMock(originalClassName: TermServiceInterface::class);
		$this->escalation = $this->createMock(originalClassName: DeadlineEscalationServiceInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * Build the actions with the given follow-up.
	 *
	 * @param TermPauseFollowUp $followUp The optional collaborators.
	 *
	 * @return TermRungActions
	 */
	private function actions(TermPauseFollowUp $followUp): TermRungActions {
		return new TermRungActions(
			termService: $this->terms,
			escalationService: $this->escalation,
			logger: $this->logger,
			followUp: $followUp,
		);
	}//end actions()

	/**
	 * A failing request expiry is logged and does not stop the pause-expired event.
	 *
	 * @return void
	 */
	public function testAFailingRequestExpiryIsLogged(): void {
		$requests = $this->createMock(originalClassName: SupplementRequestResolutionInterface::class);
		$requests->expects(self::once())->method('expireIfRunOut')->with('case-1')
			->willThrowException(new RuntimeException('store down'));
		$this->terms->expects(self::once())->method('recordEvent')
			->with(TermEventArgs::starting('ti-1', 'pause-expired', 'AWB 4:5', 'Pauzetermijn verlopen zonder aanvulling', 0));
		$this->logger->expects(self::once())->method('warning')->with(
			'Dossiq: the aanvullingsverzoek behind an expired pause could not be marked expired',
			['case' => 'case-1', 'instance' => 'ti-1', 'error' => 'store down']
		);

		$this->actions(followUp: new TermPauseFollowUp(aanvullingen: $requests))->route(
			rungKey: 'slaBreached:0',
			instance: ['id' => 'ti-1', 'status' => 'paused', 'case' => ' case-1 '],
			instanceId: 'ti-1',
			metadata: ['kind' => 'hersteltermijn']
		);
	}//end testAFailingRequestExpiryIsLogged()

	/**
	 * Without a case reader the term still resumes, with an empty notice.
	 *
	 * @return void
	 */
	public function testResumeWithoutACaseReaderSendsAnEmptyNotice(): void {
		$pauses = $this->createMock(originalClassName: DeadlinePauseServiceInterface::class);
		$pauses->expects(self::once())->method('resumeAfterExpiry')->with('ti-2', [])->willReturn([]);
		$this->logger->expects(self::never())->method('warning');

		$this->actions(followUp: new TermPauseFollowUp(pauses: $pauses))->route(
			rungKey: 'slaBreached:0',
			instance: ['id' => 'ti-2', 'status' => 'paused', 'case' => 'case-2'],
			instanceId: 'ti-2',
			metadata: ['kind' => 'hersteltermijn']
		);
	}//end testResumeWithoutACaseReaderSendsAnEmptyNotice()

	/**
	 * A case without a title is named by its identifier in the resume notice.
	 *
	 * @return void
	 */
	public function testAnUntitledCaseIsNamedByItsIdentifier(): void {
		$cases = $this->createMock(originalClassName: CaseObjectReaderInterface::class);
		$cases->method('fetchCaseById')->with('case-3')
			->willReturn(['title' => '  ', 'identifier' => ' Z-2026-3 ', 'assignee' => ' jan ']);
		$pauses = $this->createMock(originalClassName: DeadlinePauseServiceInterface::class);
		$pauses->expects(self::once())->method('resumeAfterExpiry')
			->with('ti-3', ['notify' => 'jan', 'caseTitle' => 'Z-2026-3'])
			->willReturn([]);

		$this->actions(followUp: new TermPauseFollowUp(pauses: $pauses, cases: $cases))->route(
			rungKey: 'slaBreached:0',
			instance: ['id' => 'ti-3', 'status' => 'paused', 'case' => 'case-3'],
			instanceId: 'ti-3',
			metadata: ['kind' => 'hersteltermijn']
		);
	}//end testAnUntitledCaseIsNamedByItsIdentifier()

	/**
	 * A beslistermijn rung whose key carries no offset is ignored.
	 *
	 * @return void
	 */
	public function testARungKeyWithoutOffsetIsIgnored(): void {
		$this->terms->expects(self::never())->method('updateTermijnInstance');
		$this->escalation->expects(self::never())->method('notifyThreshold');

		$followUp = new TermPauseFollowUp();
		$this->actions(followUp: $followUp)->route(rungKey: 'slaBreached', instance: ['status' => 'lopend'], instanceId: 'ti-4', metadata: []);
		$this->actions(followUp: $followUp)->route(rungKey: 'slaBreached:soon', instance: ['status' => 'lopend'], instanceId: 'ti-4', metadata: []);
	}//end testARungKeyWithoutOffsetIsIgnored()
}//end class
