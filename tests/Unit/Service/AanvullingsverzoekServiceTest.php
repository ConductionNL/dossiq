<?php

/**
 * Asking writes the request, and the act that sends and suspends runs FIRST.
 *
 * REQ-AVR-01. Three things are pinned here.
 *
 * 🔴 THE ORDER OF THE TWO WRITES IS THE REQUIREMENT, NOT AN IMPLEMENTATION
 * DETAIL. `InformationRequestService::ask()` sends the letter and only then
 * suspends the clock. If this class wrote its record first, a failed send would
 * leave a case showing a request the applicant never received, on a term that
 * never stopped — and that half-state reads as complete, which is what makes it
 * worse than the other one. So a send that did not happen writes NOTHING.
 *
 * 🔴 THE HERSTELTERMIJN IS READ BACK OFF THE SUSPENSION, never computed here.
 * The date in the letter is the date the applicant is held to and the date the
 * term was suspended to; computing it twice is how two dates that must agree
 * stop agreeing, and the one a handler is judged on is the clock's.
 *
 * 🔴 A SECOND REQUEST ON A CASE ALREADY WAITING IS REFUSED. Two open requests
 * would make "what are we waiting on" ambiguous and would suspend a term that
 * is already suspended.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/termijn-pause-extension/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Portal\ResidentQuestionTask;
use OCA\Dossiq\Service\AanvullingsverzoekService;
use OCA\Dossiq\Service\InformationRequestService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Intake\RequestCaseIntake;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;

class AanvullingsverzoekServiceTest extends TestCase {

	/**
	 * The act that sends and suspends as one.
	 *
	 * @var InformationRequestService&MockObject
	 */
	private InformationRequestService $act;

	/**
	 * The OpenRegister seam.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settings;

	/**
	 * Wire the service over doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->act = $this->createMock(originalClassName: InformationRequestService::class);
		$this->settings = $this->createMock(originalClassName: SettingsService::class);
	}//end setUp()

	/**
	 * The service under test, with `openFor` answered by the test.
	 *
	 * `openFor()` reaches the store, which these assertions are not about, so
	 * it is the one method doubled. Everything else runs for real, which is
	 * what keeps this file about the ORDER and the refusals rather than about
	 * a query.
	 *
	 * @param array<string, mixed>|null $open The open request, or null.
	 *
	 * @return AanvullingsverzoekService&MockObject The service.
	 */
	private function service(?array $open = null): AanvullingsverzoekService {
		$service = $this->getMockBuilder(className: AanvullingsverzoekService::class)
			->setConstructorArgs(
				[
					'act' => $this->act,
					'settingsService' => $this->settings,
					'logger' => new NullLogger(),
				]
			)
			->onlyMethods(['openFor', 'write', 'markCaseWaiting'])
			->getMock();

		$service->method('openFor')->willReturn($open);
		$service->method('write')->willReturnArgument(0);

		return $service;
	}//end service()

	/**
	 * The same service, told what the case's portal subject is.
	 *
	 * @param string $subject The case's portal subject, or '' for none.
	 *
	 * @return AanvullingsverzoekService&MockObject The service.
	 */
	private function serviceForSubject(string $subject): AanvullingsverzoekService {
		$service = $this->getMockBuilder(className: AanvullingsverzoekService::class)
			->setConstructorArgs(
				[
					'act' => $this->act,
					'settingsService' => $this->settings,
					'logger' => new NullLogger(),
				]
			)
			->onlyMethods(['openFor', 'write', 'markCaseWaiting', 'portalSubjectOf'])
			->getMock();

		$service->method('openFor')->willReturn(null);
		$service->method('write')->willReturnArgument(0);
		$service->method('portalSubjectOf')->willReturn($subject);

		return $service;
	}//end serviceForSubject()

	/**
	 * The request names who may read it in the portal, copied from the case.
	 *
	 * @return void
	 */
	public function testTheRequestNamesWhoMayReadItInThePortal(): void {
		$this->act->expects($this->once())->method('ask')->willReturn($this->sent());

		$request = $this->serviceForSubject(subject: 'person:bsn-hash-1')->ask(
			request: [
				'caseId' => 'case-1',
				'items' => ['Bankafschrift'],
				'recipient' => 'aanvrager@example.org',
				'durationDays' => 14,
				'userId' => 'handler1',
				'pauseReason' => 'reason-awb-45',
				'rationale' => 'Zonder bankafschrift kan de aanvraag niet worden beoordeeld',
			],
		);

		self::assertSame(expected: 'person:bsn-hash-1', actual: $request['portalSubject']);
	}//end testTheRequestNamesWhoMayReadItInThePortal()

	/**
	 * The request carries its case's title, so the portal's task line can
	 * name the case (board MyOverview, "Voor uw aanvraag ...").
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-resident-sees-what-the-organisation-still-needs-from-them-req-srpd-001
	 *
	 * @return void
	 */
	public function testTheRequestCarriesItsCaseTitle(): void {
		$this->act->method('ask')->willReturn($this->sent());

		$request = $this->serviceForCaseRow(row: ['id' => 'case-1', 'title' => ' Aanvraag parkeervergunning '])->ask(
			request: [
				'caseId' => 'case-1',
				'items' => ['Bankafschrift'],
				'recipient' => '',
				'durationDays' => 14,
				'userId' => 'handler1',
			],
		);

		self::assertSame(expected: 'Aanvraag parkeervergunning', actual: $request['caseTitle']);
	}//end testTheRequestCarriesItsCaseTitle()

	/**
	 * The request carries its case's number, so a theme page's task line
	 * can write "zaak 2026-0061" under it (board ThemeOverview).
	 *
	 * @return void
	 */
	public function testTheRequestCarriesItsCaseNumber(): void {
		$this->act->method('ask')->willReturn($this->sent());

		$request = $this->serviceForCaseRow(row: ['id' => 'case-1', 'title' => 'Parkeervergunning', 'identifier' => ' 2026-0061 '])->ask(
			request: [
				'caseId' => 'case-1',
				'items' => ['Bankafschrift'],
				'recipient' => '',
				'durationDays' => 14,
				'userId' => 'handler1',
			],
		);

		self::assertSame(expected: '2026-0061', actual: $request['caseIdentifier']);
	}//end testTheRequestCarriesItsCaseNumber()

	/**
	 * A case without a title writes no empty case line.
	 *
	 * @return void
	 */
	public function testACaseWithoutTitleWritesNoCaseTitle(): void {
		$this->act->method('ask')->willReturn($this->sent());

		$request = $this->serviceForCaseRow(row: ['id' => 'case-1'])->ask(
			request: [
				'caseId' => 'case-1',
				'items' => ['Bankafschrift'],
				'recipient' => '',
				'durationDays' => 14,
				'userId' => 'handler1',
			],
		);

		self::assertArrayNotHasKey(key: 'caseTitle', array: $request);
		self::assertArrayNotHasKey(key: 'caseIdentifier', array: $request);
	}//end testACaseWithoutTitleWritesNoCaseTitle()

	/**
	 * A case that cannot be read writes the request without a case title.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseWritesNoCaseTitle(): void {
		$this->act->method('ask')->willReturn($this->sent());

		$service = $this->getMockBuilder(className: AanvullingsverzoekService::class)
			->setConstructorArgs(['act' => $this->act, 'settingsService' => $this->settings, 'logger' => new NullLogger()])
			->onlyMethods(['openFor', 'write', 'markCaseWaiting', 'portalSubjectOf', 'caseRowOf', 'portalThemeOf'])
			->getMock();
		$service->method('openFor')->willReturn(null);
		$service->method('write')->willReturnArgument(0);
		$service->method('portalSubjectOf')->willReturn('');
		$service->method('portalThemeOf')->willReturn('');
		$service->method('caseRowOf')->willReturnCallback(
			function (string $caseId): array {
				static $calls = 0;
				$calls++;
				// The act's own read succeeds; the title read fails.
				if ($calls > 1) {
					throw new \RuntimeException('store down');
				}

				return ['id' => $caseId];
			}
		);

		$request = $service->ask(request: ['caseId' => 'case-1', 'items' => ['Bankafschrift'], 'recipient' => '', 'durationDays' => 14, 'userId' => 'handler1']);

		self::assertArrayNotHasKey(key: 'caseTitle', array: $request);
	}//end testAnUnreadableCaseWritesNoCaseTitle()

	/**
	 * The same service, reading the given case row.
	 *
	 * @param array<string, mixed> $row The case row.
	 *
	 * @return AanvullingsverzoekService&MockObject The service.
	 */
	private function serviceForCaseRow(array $row): AanvullingsverzoekService {
		$service = $this->getMockBuilder(className: AanvullingsverzoekService::class)
			->setConstructorArgs(['act' => $this->act, 'settingsService' => $this->settings, 'logger' => new NullLogger()])
			->onlyMethods(['openFor', 'write', 'markCaseWaiting', 'portalSubjectOf', 'caseRowOf', 'portalThemeOf'])
			->getMock();
		$service->method('openFor')->willReturn(null);
		$service->method('write')->willReturnArgument(0);
		$service->method('portalSubjectOf')->willReturn('');
		$service->method('portalThemeOf')->willReturn('');
		$service->method('caseRowOf')->willReturn($row);

		return $service;
	}//end serviceForCaseRow()

	/**
	 * The request carries its case's portal theme, so the portal lists it on
	 * that theme page; a case without one writes none.
	 *
	 * @return void
	 */
	public function testTheRequestCarriesItsCasesPortalTheme(): void {
		$this->act->expects($this->exactly(count: 2))->method('ask')->willReturn($this->sent());

		$requests = [];
		foreach (['parkeren', ''] as $theme) {
			$service = $this->getMockBuilder(className: AanvullingsverzoekService::class)
				->setConstructorArgs(['act' => $this->act, 'settingsService' => $this->settings, 'logger' => new NullLogger()])
				->onlyMethods(['openFor', 'write', 'markCaseWaiting', 'portalSubjectOf', 'portalThemeOf', 'caseRowOf'])
				->getMock();
			$service->method('openFor')->willReturn(null);
			$service->method('write')->willReturnArgument(0);
			$service->method('portalSubjectOf')->willReturn('person:bsn-hash-1');
			$service->method('portalThemeOf')->willReturn($theme);
			$service->method('caseRowOf')->willReturn([]);

			$requests[] = $service->ask(
				request: [
					'caseId' => 'case-1',
					'items' => ['Kopie ID-bewijs'],
					'recipient' => '',
					'durationDays' => 14,
					'userId' => 'handler1',
					'pauseReason' => 'reason-awb-45',
					'rationale' => 'Wij moeten weten dat u op dit adres woont',
				],
			);
		}

		self::assertSame(expected: 'parkeren', actual: $requests[0]['portalTheme']);
		self::assertArrayNotHasKey(key: 'portalTheme', array: $requests[1]);
	}//end testTheRequestCarriesItsCasesPortalTheme()

	/**
	 * The act gets the case row, so the letter can reach the requester's portal
	 * inbox (or digital post, or paper): sent on the case id alone, a request
	 * on a portal case found no channel and was refused (30 Nov 2026 live,
	 * woo-dossier-shared-with-the-requester).
	 *
	 * @return void
	 */
	public function testTheActIsHandedTheCaseRow(): void {
		$row = ['id' => 'case-1', 'portalSubject' => 'person:bsn-hash-1'];
		$handed = null;
		$this->act->expects($this->once())->method('ask')->willReturnCallback(
			function (...$args) use (&$handed): array {
				$handed = $args;
				return $this->sent();
			}
		);

		$service = $this->getMockBuilder(className: AanvullingsverzoekService::class)
			->setConstructorArgs(['act' => $this->act, 'settingsService' => $this->settings, 'logger' => new NullLogger()])
			->onlyMethods(['openFor', 'write', 'markCaseWaiting', 'portalSubjectOf', 'caseFieldOf', 'caseRowOf'])
			->getMock();
		$service->method('openFor')->willReturn(null);
		$service->method('write')->willReturnArgument(0);
		$service->method('portalSubjectOf')->willReturn('person:bsn-hash-1');
		$service->method('caseFieldOf')->willReturn('');
		$service->expects($this->once())->method('caseRowOf')->with('case-1')->willReturn($row);

		$service->ask(
			request: [
				'caseId' => 'case-1',
				'items' => ['Bankafschrift'],
				'recipient' => '',
				'durationDays' => 14,
				'userId' => 'handler1',
				'pauseReason' => 'reason-awb-45',
				'rationale' => 'Zonder bankafschrift kan de aanvraag niet worden beoordeeld',
			],
		);

		// ask(caseId, items, recipient, durationDays, rationale, pauseReason, case).
		self::assertSame(expected: $row, actual: $handed[6] ?? null);
	}//end testTheActIsHandedTheCaseRow()

	/**
	 * 🔴 A case with no portal subject writes none, so the request reaches
	 * nobody rather than everybody: the portal scopes this collection by that
	 * one field, and an empty value there would match no row at all, while a
	 * wrong one would match somebody else's.
	 *
	 * @return void
	 */
	public function testACaseWithoutAPortalSubjectWritesNone(): void {
		$this->act->expects($this->once())->method('ask')->willReturn($this->sent());

		$request = $this->serviceForSubject(subject: '')->ask(
			request: [
				'caseId' => 'case-1',
				'items' => ['Bankafschrift'],
				'recipient' => 'aanvrager@example.org',
				'durationDays' => 14,
				'userId' => 'handler1',
				'pauseReason' => 'reason-awb-45',
				'rationale' => 'Zonder bankafschrift kan de aanvraag niet worden beoordeeld',
			],
		);

		self::assertArrayNotHasKey('portalSubject', $request);
	}//end testACaseWithoutAPortalSubjectWritesNone()

	/**
	 * What the act answers for a send that worked.
	 *
	 * @return array<string, mixed> The outcome.
	 */
	private function sent(): array {
		return [
			'sent' => true,
			'suspended' => true,
			'instance' => ['id' => 'term-1', 'pauseDeadline' => '2026-10-01', 'status' => 'paused'],
			'record' => ['type' => 'information-requested'],
			'error' => '',
		];
	}//end sent()

	/**
	 * Asking writes the request, naming both items, the reason and the date.
	 *
	 * @return void
	 */
	public function testAskingWritesTheRequestNamingBothItems(): void {
		$this->act->expects($this->once())->method('ask')->willReturn($this->sent());

		$request = $this->service()->ask(
			request: [
				'caseId' => 'case-1',
				'items' => ['Bankafschrift', 'Huurcontract'],
				'recipient' => 'aanvrager@example.org',
				'durationDays' => 14,
				'userId' => 'handler1',
				'pauseReason' => 'reason-awb-45',
				'rationale' => 'Zonder bankafschrift kan de aanvraag niet worden beoordeeld',
			],
		);

		self::assertSame(expected: 'case-1', actual: $request['case']);
		self::assertSame(expected: 'open', actual: $request['state']);
		self::assertSame(
			expected: ['Bankafschrift', 'Huurcontract'],
			actual: array_column($request['missingItems'], 'item')
		);
		self::assertSame(
			expected: [false, false],
			actual: array_column($request['missingItems'], 'received'),
			message: 'nothing has arrived at the moment of asking'
		);
		self::assertSame(expected: 'reason-awb-45', actual: $request['pauseReason']);
		self::assertSame(expected: 'handler1', actual: $request['requestedBy']);
		self::assertNotSame(expected: '', actual: (string)$request['requestedAt']);
	}//end testAskingWritesTheRequestNamingBothItems()

	/**
	 * The service, told what the case's type is.
	 *
	 * @param string $case The case's type identifier or id.
	 *
	 * @return AanvullingsverzoekService&MockObject The service.
	 */
	private function serviceForCase(string $case): AanvullingsverzoekService {
		$service = $this->getMockBuilder(className: AanvullingsverzoekService::class)
			->setConstructorArgs(['act' => $this->act, 'settingsService' => $this->settings, 'logger' => new NullLogger()])
			->onlyMethods(['openFor', 'write', 'markCaseWaiting', 'caseTypeOf'])
			->getMock();
		$service->method('openFor')->willReturn(null);
		$service->method('write')->willReturnArgument(0);
		$service->method('caseTypeOf')->willReturn($case);

		return $service;
	}//end serviceForCase()

	/**
	 * A clarification may be asked on any version of the Woo request case
	 * type, and on no other type.
	 *
	 * @return void
	 */
	public function testAClarificationIsAskedOnEveryVersionOfTheWooCaseType(): void {
		$this->act->method('ask')->willReturn($this->sent());
		$ask = static fn (AanvullingsverzoekService $service): array => $service->ask(
			request: [
				'caseId' => 'case-1',
				'items' => [],
				'recipient' => 'aanvrager@example.org',
				'durationDays' => 14,
				'userId' => 'handler1',
			],
			question: 'Welke periode bedoelt u?',
		);

		self::assertSame(expected: 'verduidelijking', actual: $ask($this->serviceForCase(case: RequestCaseIntake::CASE_TYPE_ID))['kind']);
		self::assertSame(expected: 'verduidelijking', actual: $ask($this->serviceForCase(case: 'woo-verzoek'))['kind']);

		try {
			$ask($this->serviceForCase(case: 'melding-openbare-ruimte'));
			self::fail(message: 'a clarification on another case type is refused');
		} catch (RefusedException $e) {
			self::assertSame(expected: 'aanvullingsverzoek-clarification-woo-only', actual: $e->getRule());
		}
	}//end testAClarificationIsAskedOnEveryVersionOfTheWooCaseType()

	/**
	 * The hersteltermijn is the one the suspension landed on.
	 *
	 * @return void
	 */
	public function testTheHersteltermijnComesOffTheSuspension(): void {
		$this->act->method('ask')->willReturn($this->sent());

		$request = $this->service()->ask(
			request: [
				'caseId' => 'case-1',
				'items' => ['Bankafschrift'],
				'recipient' => 'aanvrager@example.org',
				'durationDays' => 14,
				'userId' => 'handler1',
			],
		);

		self::assertSame(
			expected: '2026-10-01',
			actual: $request['hersteltermijn'],
			message: 'the date in the letter is the date the clock was suspended to'
		);
		self::assertSame(
			expected: 'term-1',
			actual: $request['deadlineInstance'],
			message: 'the record points at the suspension rather than keeping a second clock'
		);
		self::assertSame(expected: 14, actual: $request['pauseDays']);
	}//end testTheHersteltermijnComesOffTheSuspension()

	/**
	 * A send that did not happen writes nothing at all.
	 *
	 * @return void
	 */
	public function testASendThatDidNotHappenWritesNothing(): void {
		$this->act->method('ask')->willReturn(
			[
				'sent' => false,
				'suspended' => false,
				'instance' => [],
				'record' => null,
				'error' => 'the transport is unreachable',
			]
		);

		$service = $this->service();
		$service->expects($this->never())->method('write');
		$service->expects($this->never())->method('markCaseWaiting');

		try {
			$service->ask(
				request: [
					'caseId' => 'case-1',
					'items' => ['Bankafschrift'],
					'recipient' => 'aanvrager@example.org',
					'durationDays' => 14,
					'userId' => 'handler1',
				],
			);
			self::fail(message: 'a request that was not sent must not be recorded as sent');
		} catch (RefusedException $e) {
			self::assertSame(expected: 'aanvullingsverzoek-not-sent', actual: $e->getRule());
		}
	}//end testASendThatDidNotHappenWritesNothing()

	/**
	 * A refusal from the act stops everything, and nothing is written.
	 *
	 * @return void
	 */
	public function testARefusalFromTheActWritesNothing(): void {
		$this->act->method('ask')->willThrowException(
			new RefusedException(
				rule: 'no-running-term',
				sentence: 'This case has no running term to suspend.',
				status: RefusedException::STATUS_REFUSED,
			)
		);

		$service = $this->service();
		$service->expects($this->never())->method('write');

		$this->expectException(exception: RefusedException::class);

		$service->ask(
			request: [
				'caseId' => 'case-1',
				'items' => ['Bankafschrift'],
				'recipient' => 'aanvrager@example.org',
				'durationDays' => 14,
				'userId' => 'handler1',
			],
		);
	}//end testARefusalFromTheActWritesNothing()

	/**
	 * A case already waiting is refused before the act is even asked.
	 *
	 * @return void
	 */
	public function testASecondRequestOnAWaitingCaseIsRefused(): void {
		$this->act->expects($this->never())->method('ask');

		$service = $this->service(open: ['id' => 'avr-1', 'state' => 'open']);
		$service->expects($this->never())->method('write');

		try {
			$service->ask(
				request: [
					'caseId' => 'case-1',
					'items' => ['Bankafschrift'],
					'recipient' => 'aanvrager@example.org',
					'durationDays' => 14,
					'userId' => 'handler1',
				],
			);
			self::fail(message: 'a second open request on one case must be refused');
		} catch (RefusedException $e) {
			self::assertSame(expected: 'aanvullingsverzoek-already-open', actual: $e->getRule());
		}
	}//end testASecondRequestOnAWaitingCaseIsRefused()

	/**
	 * The case is marked waiting, with the moment the request went out.
	 *
	 * @return void
	 */
	public function testTheCaseIsMarkedWaitingFromTheMomentItWasAsked(): void {
		$this->act->method('ask')->willReturn($this->sent());

		$service = $this->service();
		$service->expects($this->once())
			->method('markCaseWaiting')
			->with(
				'case-1',
				$this->callback(callback: static fn (?string $since): bool => ($since !== null && $since !== ''))
			);

		$service->ask(
			request: [
				'caseId' => 'case-1',
				'items' => ['Bankafschrift'],
				'recipient' => 'aanvrager@example.org',
				'durationDays' => 14,
				'userId' => 'handler1',
			],
		);
	}//end testTheCaseIsMarkedWaitingFromTheMomentItWasAsked()

	/**
	 * Blank lines in the asked-for list are dropped rather than stored.
	 *
	 * An empty item can never be marked as received, so a request carrying one
	 * could never be completed and would sit open for ever.
	 *
	 * @return void
	 */
	public function testBlankItemsNeverReachTheRecord(): void {
		$this->act->method('ask')->willReturn($this->sent());

		$request = $this->service()->ask(
			request: [
				'caseId' => 'case-1',
				'items' => ['Bankafschrift', '   ', '', 'Huurcontract'],
				'recipient' => 'aanvrager@example.org',
				'durationDays' => 14,
				'userId' => 'handler1',
			],
		);

		self::assertSame(
			expected: ['Bankafschrift', 'Huurcontract'],
			actual: array_column($request['missingItems'], 'item')
		);
	}//end testBlankItemsNeverReachTheRecord()

	/**
	 * Decision 169: asking raises the resident's portal task and remembers it
	 * on the request; a case without a portal subject raises none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-an-aanvullingsverzoek-is-a-task-in-the-residents-portal-req-avr-06
	 */
	public function testAskingRaisesThePortalTaskAndRemembersIt(): void {
		$this->act->method('ask')->willReturn($this->sent());
		$portalTask = $this->createMock(ResidentQuestionTask::class);
		$raisedFor = [];
		$portalTask->method('raise')->willReturnCallback(
			function (array $question, string $actor) use (&$raisedFor): ?string {
				$raisedFor[] = [$question['id'], $question['portalSubject'], $question['title'], $question['items'], $question['due'], $question['source'], $actor];
				return 'task-1';
			}
		);

		$writes = [];
		$service = $this->getMockBuilder(className: AanvullingsverzoekService::class)
			->setConstructorArgs(['act' => $this->act, 'settingsService' => $this->settings, 'logger' => new NullLogger(), 'portalTask' => $portalTask])
			->onlyMethods(['openFor', 'write', 'markCaseWaiting', 'portalSubjectOf'])
			->getMock();
		$service->method('openFor')->willReturn(null);
		$service->method('portalSubjectOf')->willReturn('person:bsn-hash-1');
		$service->method('write')->willReturnCallback(
			function (array $request, string $id = '') use (&$writes): array {
				$writes[] = [$id, $request];
				return array_merge($request, ['id' => ($id !== '' ? $id : 'avr-1')]);
			}
		);

		$request = $service->ask(
			request: [
				'caseId' => 'case-1',
				'items' => ['Bankafschrift'],
				'recipient' => 'aanvrager@example.org',
				'durationDays' => 14,
				'userId' => 'handler1',
				'pauseReason' => 'reason-awb-45',
				'rationale' => 'Zonder bankafschrift kan de aanvraag niet worden beoordeeld',
			],
		);

		self::assertSame([['avr-1', 'person:bsn-hash-1', 'Vul uw aanvraag aan', ['Bankafschrift'], '2026-10-01', 'dossiq.aanvullingsverzoek', 'handler1']], $raisedFor);
		self::assertSame('task-1', $request['portalTask']);
		self::assertSame(['avr-1', ['portalTask' => 'task-1']], $writes[1]);
	}//end testAskingRaisesThePortalTaskAndRemembersIt()

	/**
	 * Decision 169: a write that moves a request out of `open` closes its
	 * portal task with the stored request; a write that keeps it open does not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-an-aanvullingsverzoek-is-a-task-in-the-residents-portal-req-avr-06
	 */
	public function testAWriteThatLeavesOpenClosesThePortalTask(): void {
		$objects = new class {
			/**
			 * @param string               $objectId The id.
			 * @param array<string, mixed> $data     The changes.
			 * @param mixed                $register The register.
			 * @param mixed                $schema   The schema.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): array {
				$objectId = $patch->objectId;
				$data = $patch->data;
				$register = $patch->target->register;
				$schema = $patch->target->schema;
				return array_merge(['id' => $objectId, 'portalTask' => 'task-1', 'state' => 'open'], $data);
			}
		};
		$this->settings->method('getObjectService')->willReturn($objects);
		$this->settings->method('getConfigValue')->willReturn('register-1');

		$closed = [];
		$portalTask = $this->createMock(ResidentQuestionTask::class);
		$portalTask->method('close')->willReturnCallback(
			function (string $taskUuid, string $reason, string $source) use (&$closed): bool {
				$closed[] = [$taskUuid, $reason, $source];
				return true;
			}
		);
		$service = new AanvullingsverzoekService(act: $this->act, settingsService: $this->settings, logger: new NullLogger(), portalTask: $portalTask);

		$service->write(request: ['hersteltermijn' => '2026-11-01'], id: 'avr-1');
		self::assertSame([], $closed);

		$service->write(request: ['state' => 'answered', 'answeredBy' => 'handler1'], id: 'avr-1');
		self::assertSame([['task-1', 'The aanvullingsverzoek is answered in dossiq.', 'dossiq.aanvullingsverzoek']], $closed);
	}//end testAWriteThatLeavesOpenClosesThePortalTask()

	/**
	 * How long a request has been open is counted in whole days, never negative.
	 *
	 * @return void
	 */
	public function testDaysOpenCountsWholeDaysSinceTheRequest(): void {
		$service = $this->service();
		$now = new \DateTimeImmutable('2026-03-20T12:00:00+01:00');

		$this->assertSame(14, $service->daysOpen(request: ['requestedAt' => '2026-03-06T09:00:00+01:00'], now: $now));
		// One hour short of a whole day is no day yet.
		$this->assertSame(0, $service->daysOpen(request: ['requestedAt' => '2026-03-19T13:00:00+01:00'], now: $now));
		$this->assertSame(1, $service->daysOpen(request: ['requestedAt' => '2026-03-19T12:00:00+01:00'], now: $now));
		// A request dated after now reads as its distance: the count has no sign.
		$this->assertSame(2, $service->daysOpen(request: ['requestedAt' => '2026-03-22T12:00:00+01:00'], now: $now));
		$this->assertSame(0, $service->daysOpen(request: [], now: $now));
		$this->assertSame(0, $service->daysOpen(request: ['requestedAt' => 'not a date'], now: $now));
	}//end testDaysOpenCountsWholeDaysSinceTheRequest()

	/**
	 * A portal task that is raised but cannot be remembered leaves the request as written, and says so.
	 *
	 * @return void
	 */
	public function testATaskThatCannotBeRememberedLeavesTheRequestAsWritten(): void {
		$this->act->method('ask')->willReturn($this->sent());
		$portalTask = $this->createMock(ResidentQuestionTask::class);
		$portalTask->method('raise')->willReturn('task-1');
		$logger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$warnings = [];
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context = []) use (&$warnings): void {
				$warnings[] = [$message, $context];
			}
		);

		$service = $this->getMockBuilder(className: AanvullingsverzoekService::class)
			->setConstructorArgs(['act' => $this->act, 'settingsService' => $this->settings, 'logger' => $logger, 'portalTask' => $portalTask])
			->onlyMethods(['openFor', 'write', 'markCaseWaiting', 'portalSubjectOf'])
			->getMock();
		$service->method('openFor')->willReturn(null);
		$service->method('portalSubjectOf')->willReturn('person:bsn-hash-1');
		$service->method('write')->willReturnCallback(
			static function (array $request, string $id = ''): array {
				if ($id !== '') {
					throw new RefusedException(rule: 'aanvullingsverzoek-not-written', sentence: 'The request could not be written down.', status: RefusedException::STATUS_INDETERMINATE);
				}

				return array_merge($request, ['id' => 'avr-1']);
			}
		);

		$request = $service->ask(
			request: [
				'caseId' => 'case-1',
				'items' => ['Bankafschrift'],
				'recipient' => 'aanvrager@example.org',
				'durationDays' => 14,
				'userId' => 'handler1',
				'pauseReason' => 'reason-awb-45',
				'rationale' => 'Zonder bankafschrift kan de aanvraag niet worden beoordeeld',
			],
		);

		self::assertArrayNotHasKey('portalTask', $request);
		self::assertSame('avr-1', $request['id']);
		self::assertSame(
			[
				[
					'Dossiq: the portal task was raised, but the request could not remember it',
					['app' => 'dossiq', 'request' => 'avr-1', 'task' => 'task-1', 'error' => 'aanvullingsverzoek_not_written'],
				],
			],
			$warnings
		);
	}//end testATaskThatCannotBeRememberedLeavesTheRequestAsWritten()

	/**
	 * OpenRegister refusing the task never refuses the ask: the letter goes,
	 * the term is suspended, the request is written without a portal task and
	 * the refusal is logged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-an-aanvullingsverzoek-is-a-task-in-the-residents-portal-req-avr-06
	 */
	public function testARefusedPortalTaskNeverRefusesTheAsk(): void {
		$this->act->expects($this->once())->method('ask')->willReturn($this->sent());

		$container = $this->createMock(originalClassName: \Psr\Container\ContainerInterface::class);
		$container->method('get')->willReturn(
			new class {
				/**
				 * OpenRegister refusing the task.
				 *
				 * @param array<string, mixed> $data  The task.
				 * @param string|null          $actor Who.
				 *
				 * @return object
				 */
				public function import(array $data, ?string $actor): object {
					throw new \RuntimeException(message: 'refused');
				}
			}
		);
		$dates = $this->createMock(originalClassName: \OCA\Dossiq\Kernel\Contracts\CaseDateNormaliserInterface::class);
		$dates->method('tryParse')->willReturnCallback(
			static function (mixed $value): ?\DateTimeImmutable {
				if (is_string(value: $value) === false || $value === '') {
					return null;
				}

				return new \DateTimeImmutable(datetime: $value);
			}
		);
		$warnings = [];
		$logger = $this->createMock(originalClassName: \Psr\Log\LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);
		$portalTask = new ResidentQuestionTask(container: $container, dates: $dates, logger: $logger);

		$writes = [];
		$service = $this->getMockBuilder(className: AanvullingsverzoekService::class)
			->setConstructorArgs(['act' => $this->act, 'settingsService' => $this->settings, 'logger' => new NullLogger(), 'portalTask' => $portalTask])
			->onlyMethods(['openFor', 'write', 'markCaseWaiting', 'portalSubjectOf'])
			->getMock();
		$service->method('openFor')->willReturn(null);
		$service->method('portalSubjectOf')->willReturn('person:bsn-hash-1');
		$service->method('write')->willReturnCallback(
			function (array $request, string $id = '') use (&$writes): array {
				$writes[] = [$id, $request];
				if ($id === '') {
					$id = 'avr-1';
				}

				return array_merge($request, ['id' => $id]);
			}
		);

		$request = $service->ask(
			request: [
				'caseId' => 'case-1',
				'items' => ['Bankafschrift'],
				'recipient' => 'aanvrager@example.org',
				'durationDays' => 14,
				'userId' => 'handler1',
				'pauseReason' => 'reason-awb-45',
				'rationale' => 'Zonder bankafschrift kan de aanvraag niet worden beoordeeld',
			],
		);

		self::assertSame(expected: 'avr-1', actual: $request['id']);
		self::assertSame(expected: 'open', actual: $request['state']);
		self::assertArrayNotHasKey(key: 'portalTask', array: $request);
		self::assertCount(expectedCount: 1, haystack: $writes, message: 'Only the request itself is written; no task is remembered.');
		self::assertSame(
			expected: ['Dossiq: the question to the resident stands, but its portal task could not be raised'],
			actual: $warnings
		);
	}//end testARefusedPortalTaskNeverRefusesTheAsk()

	/**
	 * A task the portal does not raise, or a request the store answered without an id, is never remembered.
	 *
	 * The request comes back as written, and the second write (the one that
	 * remembers the task) does not happen. A portal that is not wired raises nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testATaskNotRaisedOrARequestWithoutIdIsNotRemembered(): void {
		$this->act->method('ask')->willReturn($this->sent());
		$cases = [
			'the portal raises no task' => [null, 'avr-1'],
			'the stored request has no id' => ['task-1', ''],
		];

		foreach ($cases as $label => [$raised, $storedId]) {
			$portalTask = $this->createMock(originalClassName: ResidentQuestionTask::class);
			$portalTask->expects($this->once())->method('raise')->willReturn($raised);
			$writes = [];
			$service = $this->getMockBuilder(className: AanvullingsverzoekService::class)
				->setConstructorArgs(['act' => $this->act, 'settingsService' => $this->settings, 'logger' => new NullLogger(), 'portalTask' => $portalTask])
				->onlyMethods(['openFor', 'write', 'markCaseWaiting', 'portalSubjectOf'])
				->getMock();
			$service->method('openFor')->willReturn(null);
			$service->method('portalSubjectOf')->willReturn('person:bsn-hash-1');
			$service->method('write')->willReturnCallback(
				function (array $request, string $id = '') use (&$writes, $storedId): array {
					$writes[] = [$id, $request];
					if ($storedId === '') {
						return $request;
					}

					return array_merge($request, ['id' => $storedId]);
				}
			);

			$request = $service->ask(request: ['caseId' => 'case-1', 'items' => ['Bankafschrift'], 'recipient' => 'aanvrager@example.org', 'durationDays' => 14, 'userId' => 'handler1']);

			self::assertCount(expectedCount: 1, haystack: $writes, message: $label);
			self::assertArrayNotHasKey(key: 'portalTask', array: $request, message: $label);
		}

		$request = $this->service()->ask(
			request: [
				'caseId' => 'case-1',
				'items' => ['Bankafschrift'],
				'recipient' => 'aanvrager@example.org',
				'durationDays' => 14,
				'userId' => 'handler1',
			],
		);
		self::assertArrayNotHasKey(key: 'portalTask', array: $request, message: 'no portal wired');
	}//end testATaskNotRaisedOrARequestWithoutIdIsNotRemembered()
}//end class
