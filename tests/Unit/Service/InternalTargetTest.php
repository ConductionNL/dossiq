<?php

/**
 * The internal target: clocked apart, and never shown to the citizen.
 *
 * GLPI calls it an OLA beside the SLA. It is a team target, and the one thing
 * that must not happen to it is reaching a portal, because a number a citizen
 * reads is a promise whether or not anyone meant it that way.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Term\CaseTermSources;
use DateTimeImmutable;
use OCA\Dossiq\Service\CaseTermsService;
use OCA\Dossiq\Service\TermDeclarationReader;
use OCA\Dossiq\Service\TermNotificationService;
use OCA\Dossiq\Service\TermService;
use OCA\Dossiq\Service\TermTimerService;
use OCA\Dossiq\Service\TermKind;
use OCA\Dossiq\Service\Term\WorkingDayRoll;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * REQ-TERM-063: an internal target is clocked apart and never shown to the citizen.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseTermsService::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermDefinitionReadings::class)]
#[CoversClass(\OCA\Dossiq\Service\TermKind::class)]
#[CoversClass(\OCA\Dossiq\Service\Term\CaseTermSources::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermsByKind::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermDefinitions::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTermBinding::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermCaseCondition::class)]
class InternalTargetTest extends TestCase {
	use BindsTermFixtures;

	/**
	 * The store.
	 *
	 * @var TermService&MockObject
	 */
	private TermService $termService;

	/**
	 * The declarations.
	 *
	 * @var TermDeclarationReader&MockObject
	 */
	private TermDeclarationReader $declarations;

	/**
	 * The service under test.
	 *
	 * @var CaseTermsService
	 */
	private CaseTermsService $service;

	/**
	 * Wire the service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->termService = $this->createMock(originalClassName: TermService::class);
		$this->declarations = $this->createMock(TermDeclarationReader::class);
		$timers = $this->createMock(originalClassName: TermTimerService::class);
		$timers->method('rollTermEndFor')->willReturnArgument(0);

		$this->written = [];
		$this->termService->method('saveTermInstance')->willReturnCallback(
			function (array $instance): array {
				$instance['id'] = ('written-' . count($this->written));
				$this->written[] = $instance;

				return $instance;
			}
		);
		$this->termService->method('instancesForCase')->willReturnCallback(
			fn (string $caseId): array => $this->instances
		);

		$this->service = new CaseTermsService(
			sources: new CaseTermSources(
				termService: $this->termService,
				declarations: $this->declarations,
				timers: $timers,
			),
			logger: new NullLogger(),
		);
	}//end setUp()

	/**
	 * A statutory term of 56 days and an internal target of 30 both run.
	 *
	 * @return void
	 */
	public function testBothTermsRun(): void {
		$this->declarations->method('forCaseType')->willReturn(
			$this->declared(['leadTimeDays' => 56, 'internalTargetDays' => 30])
		);

		$this->service->bindForCase(
			caseId: 'c1',
			caseTypeId: 'ct1',
			start: new DateTimeImmutable('2026-09-01'),
		);

		self::assertCount(
			expectedCount: 1,
			haystack: $this->written,
			message: 'The statutory term is bound by TermService; this call adds the internal one.'
		);
		self::assertSame(TermKind::INTERNAL, $this->written[0]['kind']);
		self::assertSame('2026-10-01', $this->written[0]['endDateCurrent']);
	}//end testBothTermsRun()

	/**
	 * The internal target counts working days on the administered calendar.
	 *
	 * Thirty working days from Tuesday 1 September is 13 October, not the
	 * 1 October a calendar-day count gives (REQ-OTE-04).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-lead-times-and-the-work-queue-count-working-days-on-the-administered-calendar-req-ote-04
	 */
	public function testTheInternalTargetCountsWorkingDays(): void {
		$calendar = $this->createMock(WorkingDayRoll::class);
		$calendar->expects(self::once())->method('endAfterOrCalendarDays')
			->with(self::anything(), 30, WorkingDayRoll::MODE_WORKING_DAYS)
			->willReturn(new DateTimeImmutable('2026-10-13'));
		$timers = $this->createMock(originalClassName: TermTimerService::class);
		$timers->method('rollTermEndFor')->willReturnArgument(0);
		$service = new CaseTermsService(
			sources: new CaseTermSources(
				termService: $this->termService,
				declarations: $this->declarations,
				timers: $timers,
			),
			logger: new NullLogger(),
			calendar: $calendar,
		);
		$this->declarations->method('forCaseType')->willReturn(
			$this->declared(['leadTimeDays' => 56, 'internalTargetDays' => 30])
		);

		$service->bindForCase(caseId: 'c1', caseTypeId: 'ct1', start: new DateTimeImmutable('2026-09-01'));

		self::assertSame('2026-10-13', $this->written[0]['endDateCurrent']);
	}//end testTheInternalTargetCountsWorkingDays()

	/**
	 * The internal target is not in the portal view of the case.
	 *
	 * @return void
	 */
	public function testTheInternalTargetIsNotInThePortalView(): void {
		$this->instances = [
			$this->instanceOf(kind: TermKind::STATUTORY, end: '2026-11-01'),
			$this->instanceOf(kind: TermKind::INTERNAL, end: '2026-10-01'),
		];

		$visible = $this->service->citizenTermsFor(caseId: 'c1', now: new DateTimeImmutable('2026-09-15'));

		self::assertCount(1, $visible);
		self::assertNotContains(
			TermKind::INTERNAL,
			array_column($visible, 'kind'),
			'A portal read that carried the team target would have made it a promise.'
		);
	}//end testTheInternalTargetIsNotInThePortalView()

	/**
	 * The handler read still carries it, marked as not citizen visible.
	 *
	 * @return void
	 */
	public function testTheHandlerReadCarriesItAndSaysItIsNotForTheCitizen(): void {
		$this->instances = [$this->instanceOf(kind: TermKind::INTERNAL, end: '2026-10-01')];

		$terms = $this->service->termsForCase(caseId: 'c1', now: new DateTimeImmutable('2026-09-15'));

		self::assertSame(TermKind::INTERNAL, $terms[0]['kind']);
		self::assertFalse($terms[0]['citizenVisible']);
	}//end testTheHandlerReadCarriesItAndSaysItIsNotForTheCitizen()

	/**
	 * No template the citizen receives quotes an internal target.
	 *
	 * The templates that reach an applicant are the four
	 * {@see TermNotificationService::TEMPLATES} names plus the request for
	 * information. None of them renders a term other than the statutory one,
	 * and this case is what notices when a new one does.
	 *
	 * @return void
	 */
	public function testNoCitizenTemplateQuotesTheInternalTarget(): void {
		$source = file_get_contents(__DIR__ . '/../../../lib/Service/TermNotificationService.php');

		self::assertIsString($source);
		self::assertStringNotContainsString(
			'internalTarget',
			$source,
			'A message to an applicant that quoted the internal target would turn a team number into a promise.'
		);
		self::assertStringNotContainsString("TermKind::INTERNAL", $source);
	}//end testNoCitizenTemplateQuotesTheInternalTarget()
}//end class
