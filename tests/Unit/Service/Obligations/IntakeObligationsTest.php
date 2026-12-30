<?php

/**
 * Tests for the obligations a form asked for when it opened the case.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Obligations;

use DateTimeImmutable;
use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\Obligations\IntakeObligationCase;
use OCA\Dossiq\Service\Obligations\IntakeObligationKinds;
use OCA\Dossiq\Service\Obligations\IntakeObligationHolder;
use OCA\Dossiq\Service\Obligations\IntakeObligations;
use OCA\Dossiq\Service\Obligations\ObligationDeclaration;
use OCA\Dossiq\Service\Obligations\ObligationService;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 *
 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md
 */
#[CoversClass(\OCA\Dossiq\Service\Obligations\IntakeObligations::class)]
#[CoversClass(\OCA\Dossiq\Service\Obligations\IntakeObligationCase::class)]
#[CoversClass(\OCA\Dossiq\Service\Obligations\IntakeObligationKinds::class)]
#[UsesClass(\OCA\Dossiq\Service\Obligations\IntakeObligationHolder::class)]
#[UsesClass(\OCA\Dossiq\Service\Obligations\ObligationDeclaration::class)]
class IntakeObligationsTest extends TestCase {

	/**
	 * The obligation rows.
	 *
	 * @var ObligationService&MockObject
	 */
	private ObligationService&MockObject $obligations;

	/**
	 * The case the object service answers.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $stored = null;

	/**
	 * What the object service was asked to patch.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $patches = [];

	/**
	 * The case type's whenUnmet for kind `cosign`.
	 *
	 * @var string
	 */
	private string $whenUnmet = 'stay';

	/**
	 * Build the service with a fake object service.
	 *
	 * @return IntakeObligations
	 */
	private function service(): IntakeObligations {
		$this->obligations = $this->createMock(ObligationService::class);

		$test          = $this;
		$objectService = new class($test) {
			/**
			 * @param IntakeObligationsTest $test The test holding the state.
			 */
			public function __construct(private IntakeObligationsTest $test) {
			}

			/**
			 * @param callable $operation The operation.
			 *
			 * @return mixed
			 */
			public function runAsSystem(callable $operation): mixed {
				return $operation();
			}

			/**
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, ?ObjectFindOptions $options = null): ?array {
				return $this->test->storedCase();
			}

			/**
			 * @param ObjectPatch $patch The changes and the object they go to.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch): array {
				$this->test->recordPatch(data: $patch->data);
				return $patch->data;
			}
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnMap([
			['register', '', 'dossiq'],
			['case_schema', '', 'case'],
		]);

		$caseTypes = $this->createMock(CaseTypeResolver::class);
		$caseTypes->method('effectiveCaseType')->willReturnCallback(
			fn (): array => ['obligationKinds' => [
				['kind' => 'cosign', 'title' => 'the second signature', 'whenUnmet' => $this->whenUnmet],
			],
			]
		);

		$dates = $this->createMock(CaseDateNormaliser::class);
		$dates->method('nowAsMoment')->willReturn('2026-10-30T12:00:00+01:00');
		$dates->method('today')->willReturn(new DateTimeImmutable('2026-10-30'));

		$logger = $this->createMock(LoggerInterface::class);

		return new IntakeObligations(
			obligations: $this->obligations,
			kinds: new IntakeObligationKinds(declaration: new ObligationDeclaration(), caseTypes: $caseTypes),
			cases: new IntakeObligationCase(settingsService: $settings, dates: $dates, logger: $logger),
			logger: $logger,
		);
	}//end service()

	/**
	 * The case the fake answers.
	 *
	 * @return array<string, mixed>|null
	 */
	public function storedCase(): ?array {
		return $this->stored;
	}//end storedCase()

	/**
	 * Record a patch.
	 *
	 * @param array<string, mixed> $data The changes.
	 *
	 * @return void
	 */
	public function recordPatch(array $data): void {
		$this->patches[] = $data;
	}//end recordPatch()

	/**
	 * A case waiting on a second signer.
	 *
	 * @param string $state The entry's state.
	 *
	 * @return array<string, mixed>
	 */
	private function waitingCase(string $state = 'awaiting'): array {
		return [
			'id' => 'case-1',
			'caseType' => 'type-1',
			'portalSubject' => 'subject-applicant',
			'intakeObligations' => [
				[
					'kind' => 'cosign',
					'holderName' => 'Henk de Vries',
					'holderEmail' => 'henk@example.nl',
					'holderSubject' => 'subject-holder',
					'dueAt' => '2026-10-22',
					'state' => $state,
				],
			],
		];
	}//end waitingCase()

	/**
	 * A received case with an awaiting entry gets an obligation that blocks closing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-a-case-opened-with-intake-obligations-waits-on-them
	 */
	public function testAReceivedCaseWaitsOnWhatTheFormAskedFor(): void {
		$service = $this->service();
		$this->obligations->method('idForSource')->willReturn('');
		$this->obligations->expects(self::once())->method('place')->with(
			self::callback(
				static fn (array $row): bool => $row['case'] === 'case-1'
					&& $row['kind'] === 'cosign'
					&& $row['title'] === 'the second signature'
					&& $row['holderName'] === 'Henk de Vries'
					&& $row['dueAt'] === '2026-10-22'
					&& $row['blocks'] === ['closing']
					&& $row['source'] === 'intake:case-1:cosign'
			)
		)->willReturn('obligation-1');

		self::assertSame(1, $service->placeFor(case: $this->waitingCase()));
	}//end testAReceivedCaseWaitsOnWhatTheFormAskedFor()

	/**
	 * A second receipt of the same case places nothing again.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-a-case-opened-with-intake-obligations-waits-on-them
	 */
	public function testAnObligationIsPlacedOnce(): void {
		$service = $this->service();
		$this->obligations->method('idForSource')->willReturn('obligation-1');
		$this->obligations->expects(self::never())->method('place');

		self::assertSame(0, $service->placeFor(case: $this->waitingCase()));
	}//end testAnObligationIsPlacedOnce()

	/**
	 * Signing meets the obligation, records who signed, and the case says signed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
	 */
	public function testTheHolderSigns(): void {
		$service      = $this->service();
		$this->stored = $this->waitingCase();
		$this->obligations->method('idForSource')->willReturn('obligation-1');
		$this->obligations->expects(self::once())->method('meet')->with(
			'obligation-1',
			self::anything(),
			['settledBySubject' => 'subject-holder', 'settledTrust' => 'substantial']
		)->willReturn(true);

		$result = $service->settle(caseId: 'case-1', kind: 'cosign', answer: 'sign', holder: ['subject' => 'subject-holder', 'trust' => 'substantial']);

		self::assertSame(200, $result['status']);
		self::assertSame('signed', $result['body']['state']);
		self::assertSame('signed', $this->patches[0]['intakeObligations'][0]['state']);
		self::assertSame('Henk de Vries', $this->patches[0]['intakeObligations'][0]['holderName']);
	}//end testTheHolderSigns()

	/**
	 * The applicant cannot settle their own case's obligation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
	 */
	public function testTheApplicantCannotSignForThemselves(): void {
		$service      = $this->service();
		$this->stored = $this->waitingCase();
		$this->obligations->expects(self::never())->method('meet');

		$result = $service->settle(caseId: 'case-1', kind: 'cosign', answer: 'sign', holder: ['subject' => 'subject-applicant', 'trust' => 'substantial']);

		self::assertSame(403, $result['status']);
		self::assertSame([], $this->patches);
	}//end testTheApplicantCannotSignForThemselves()

	/**
	 * Only the subject the entry is bound to may settle it; an entry bound to
	 * no subject cannot be settled from the portal at all.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
	 */
	public function testOnlyTheEntrysHolderMaySettleIt(): void {
		$service      = $this->service();
		$this->stored = $this->waitingCase();
		$this->obligations->method('idForSource')->willReturn('obligation-1');
		$this->obligations->expects(self::never())->method('meet');
		$this->obligations->expects(self::never())->method('withdraw');

		$result = $service->settle(caseId: 'case-1', kind: 'cosign', answer: 'sign', holder: ['subject' => 'subject-stranger', 'trust' => 'substantial']);
		self::assertSame(expected: ['status' => 403, 'body' => ['error' => 'not_holder']], actual: $result);

		$result = $service->settle(caseId: 'case-1', kind: 'cosign', answer: 'refuse', holder: ['subject' => 'subject-stranger', 'trust' => 'substantial']);
		self::assertSame(expected: 403, actual: $result['status']);

		$this->stored = $this->waitingCase();
		unset($this->stored['intakeObligations'][0]['holderSubject']);
		$result = $service->settle(caseId: 'case-1', kind: 'cosign', answer: 'sign', holder: ['subject' => 'subject-holder', 'trust' => 'substantial']);
		self::assertSame(expected: ['status' => 403, 'body' => ['error' => 'not_holder']], actual: $result);
		self::assertSame(expected: [], actual: $this->patches);
	}//end testOnlyTheEntrysHolderMaySettleIt()

	/**
	 * A case whose co-signer the form named by e-mail: no subject yet, the digest of the mailed code.
	 *
	 * @return array<string, mixed>
	 */
	private function claimableCase(): array {
		$case = $this->waitingCase();
		unset($case['intakeObligations'][0]['holderSubject']);
		$case['intakeObligations'][0]['claimDigest'] = hash('sha256', '7RQK3M');
		return $case;
	}//end claimableCase()

	/**
	 * The first subject with the mailed code becomes the holder and signs; the digest is spent.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
	 */
	public function testTheMailedCodeBindsTheSignerAndSigns(): void {
		$service      = $this->service();
		$this->stored = $this->claimableCase();
		$this->obligations->method('idForSource')->willReturn('obligation-1');
		$this->obligations->expects(self::once())->method('meet')->with(
			'obligation-1',
			self::anything(),
			['settledBySubject' => 'subject-henk', 'settledTrust' => 'substantial']
		)->willReturn(true);

		$result = $service->settle(caseId: 'case-1', kind: 'cosign', answer: 'sign', holder: ['subject' => 'subject-henk', 'trust' => 'substantial', 'code' => '7rq-k3m']);

		self::assertSame(200, $result['status']);
		$entry = $this->patches[0]['intakeObligations'][0];
		self::assertSame('signed', $entry['state']);
		self::assertSame('subject-henk', $entry['holderSubject']);
		self::assertArrayNotHasKey('claimDigest', $entry);
	}//end testTheMailedCodeBindsTheSignerAndSigns()

	/**
	 * A wrong code, no code, or the applicant with the right code: 403 and nothing changes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
	 */
	public function testAClaimNeedsTheRightCodeAndAnotherPerson(): void {
		$service      = $this->service();
		$this->stored = $this->claimableCase();
		$this->obligations->method('idForSource')->willReturn('obligation-1');
		$this->obligations->expects(self::never())->method('meet');
		$this->obligations->expects(self::never())->method('withdraw');

		$wrong = $service->settle(caseId: 'case-1', kind: 'cosign', answer: 'sign', holder: ['subject' => 'subject-henk', 'trust' => 'substantial', 'code' => '7RQ-K3N']);
		self::assertSame(['status' => 403, 'body' => ['error' => 'not_holder']], $wrong);

		$none = $service->settle(caseId: 'case-1', kind: 'cosign', answer: 'refuse', holder: ['subject' => 'subject-henk', 'trust' => 'substantial']);
		self::assertSame(403, $none['status']);

		$own = $service->settle(caseId: 'case-1', kind: 'cosign', answer: 'sign', holder: ['subject' => 'subject-applicant', 'trust' => 'substantial', 'code' => '7RQ-K3M']);
		self::assertSame(['status' => 403, 'body' => ['error' => 'same_subject']], $own);
		self::assertSame([], $this->patches);
	}//end testAClaimNeedsTheRightCodeAndAnotherPerson()

	/**
	 * Once bound, the code no longer lets anybody else answer.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
	 */
	public function testABoundEntryIgnoresTheCode(): void {
		$service      = $this->service();
		$this->stored = $this->waitingCase();
		$this->stored['intakeObligations'][0]['claimDigest'] = hash('sha256', '7RQK3M');
		$this->obligations->expects(self::never())->method('meet');

		$result = $service->settle(caseId: 'case-1', kind: 'cosign', answer: 'sign', holder: ['subject' => 'subject-stranger', 'trust' => 'substantial', 'code' => '7RQ-K3M']);

		self::assertSame(['status' => 403, 'body' => ['error' => 'not_holder']], $result);
	}//end testABoundEntryIgnoresTheCode()

	/**
	 * The holder with the code reads the request; reading binds nobody and writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
	 */
	public function testTheHolderReadsTheRequestBeforeAnswering(): void {
		$service      = $this->service();
		$this->stored = $this->claimableCase() + ['identifier' => 'ZAAK-2026-0042', 'title' => 'Woo-verzoek', 'description' => 'Stukken over de brug', 'startDate' => '2026-10-08'];

		$result = $service->open(caseId: 'case-1', kind: 'cosign', holder: ['subject' => 'subject-henk', 'trust' => 'substantial', 'code' => '7RQK3M']);

		self::assertSame(200, $result['status']);
		self::assertSame('the second signature', $result['body']['title']);
		self::assertSame('Henk de Vries', $result['body']['holderName']);
		self::assertSame('2026-10-22', $result['body']['dueAt']);
		self::assertSame(['reference' => 'ZAAK-2026-0042', 'title' => 'Woo-verzoek', 'description' => 'Stukken over de brug', 'receivedAt' => '2026-10-08'], $result['body']['request']);
		self::assertSame([], $this->patches);

		$wrong = $service->open(caseId: 'case-1', kind: 'cosign', holder: ['subject' => 'subject-henk', 'trust' => 'substantial', 'code' => 'AAAAAA']);
		self::assertSame(403, $wrong['status']);
		self::assertSame(400, $service->open(caseId: 'case-1', kind: 'cosign', holder: [])['status']);
	}//end testTheHolderReadsTheRequestBeforeAnswering()

	/**
	 * The digest is the sha256 of the code without case, spaces or the dash.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
	 */
	public function testTheClaimDigestIgnoresCaseAndTheDash(): void {
		self::assertSame(hash('sha256', '7RQK3M'), IntakeObligationHolder::claimDigest(code: ' 7rq-k3m '));
		self::assertSame('', IntakeObligationHolder::claimDigest(code: '--'));
	}//end testTheClaimDigestIgnoresCaseAndTheDash()

	/**
	 * An entry that is no longer awaiting cannot be answered again.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
	 */
	public function testAnAnsweredEntryIsNotAnsweredTwice(): void {
		$service      = $this->service();
		$this->stored = $this->waitingCase(state: 'expired');

		$result = $service->settle(caseId: 'case-1', kind: 'cosign', answer: 'sign', holder: ['subject' => 'subject-holder', 'trust' => 'substantial']);

		self::assertSame(409, $result['status']);
	}//end testAnAnsweredEntryIsNotAnsweredTwice()

	/**
	 * An unknown answer or kind is refused before anything is read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-the-holder-settles-an-intake-obligation-from-the-portal
	 */
	public function testBadInputIsRefused(): void {
		$service      = $this->service();
		$this->stored = $this->waitingCase();

		self::assertSame(400, $service->settle(caseId: 'case-1', kind: 'cosign', answer: 'maybe', holder: ['subject' => 'subject-holder', 'trust' => 'low'])['status']);
		self::assertSame(404, $service->settle(caseId: 'case-1', kind: 'other', answer: 'sign', holder: ['subject' => 'subject-holder', 'trust' => 'low'])['status']);
	}//end testBadInputIsRefused()

	/**
	 * Refusing under `stay` keeps the obligation open; under `withdraw` it is withdrawn.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-a-refused-or-lapsed-intake-obligation-follows-its-kinds-rule
	 */
	public function testARefusalFollowsTheKindsRule(): void {
		$service      = $this->service();
		$this->stored = $this->waitingCase();
		$this->obligations->method('idForSource')->willReturn('obligation-1');
		$this->obligations->expects(self::never())->method('withdraw');

		$result = $service->settle(caseId: 'case-1', kind: 'cosign', answer: 'refuse', holder: ['subject' => 'subject-holder', 'trust' => 'substantial']);
		self::assertSame('refused', $result['body']['state']);
		self::assertSame('refused', $this->patches[0]['intakeObligations'][0]['state']);

		$this->whenUnmet = 'withdraw';
		$this->patches   = [];
		$service         = $this->service();
		$this->obligations->method('idForSource')->willReturn('obligation-1');
		$this->obligations->expects(self::once())->method('withdraw')->with('obligation-1', self::anything())->willReturn(true);

		$result = $service->settle(caseId: 'case-1', kind: 'cosign', answer: 'refuse', holder: ['subject' => 'subject-holder', 'trust' => 'substantial']);
		self::assertSame(200, $result['status']);
	}//end testARefusalFollowsTheKindsRule()

	/**
	 * A passed due date marks the entry expired; a future one is left alone.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-a-refused-or-lapsed-intake-obligation-follows-its-kinds-rule
	 */
	public function testAPassedDueDateLapses(): void {
		$this->whenUnmet = 'withdraw';
		$service         = $this->service();
		$this->stored    = $this->waitingCase();
		$this->obligations->method('openRows')->willReturn([
			['id' => 'obligation-1', 'case' => 'case-1', 'kind' => 'cosign', 'dueAt' => '2026-10-22', 'source' => 'intake:case-1:cosign'],
			['id' => 'obligation-2', 'case' => 'case-1', 'kind' => 'cosign', 'dueAt' => '2026-11-22', 'source' => 'intake:case-1:cosign'],
			['id' => 'obligation-3', 'case' => 'case-2', 'kind' => 'advice', 'dueAt' => '2026-10-01', 'source' => 'consultation-9'],
		]);
		$this->obligations->expects(self::once())->method('withdraw')->with('obligation-1', self::anything())->willReturn(true);

		self::assertSame(1, $service->lapse());
		self::assertSame('expired', $this->patches[0]['intakeObligations'][0]['state']);
	}//end testAPassedDueDateLapses()
	/**
	 * A kind that stays on a lapse keeps its obligation open: the entry expires, nothing is withdrawn.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/obligations-placed-at-intake/spec.md#requirement-a-refused-or-lapsed-intake-obligation-follows-its-kinds-rule
	 */
	public function testALapsedStayKindKeepsTheObligationOpen(): void {
		$this->whenUnmet = 'stay';
		$service         = $this->service();
		$this->stored    = $this->waitingCase();
		$this->obligations->method('openRows')->willReturn([
			['id' => 'obligation-1', 'case' => 'case-1', 'kind' => 'cosign', 'dueAt' => '2026-10-22', 'source' => 'intake:case-1:cosign'],
		]);
		$this->obligations->expects(self::never())->method('withdraw');

		self::assertSame(1, $service->lapse());
		self::assertSame('expired', $this->patches[0]['intakeObligations'][0]['state']);
	}//end testALapsedStayKindKeepsTheObligationOpen()

	/**
	 * A withdrawal that fails leaves the entry awaiting for the next sweep.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-a-refused-or-lapsed-intake-obligation-follows-its-kinds-rule
	 */
	public function testAFailedWithdrawalDoesNotLapse(): void {
		$this->whenUnmet = 'withdraw';
		$service         = $this->service();
		$this->stored    = $this->waitingCase();
		$this->obligations->method('openRows')->willReturn([
			['id' => 'obligation-1', 'case' => 'case-1', 'kind' => 'cosign', 'dueAt' => '2026-10-22', 'source' => 'intake:case-1:cosign'],
		]);
		$this->obligations->expects(self::once())->method('withdraw')->with('obligation-1', self::anything())->willReturn(false);

		self::assertSame(0, $service->lapse());
		self::assertSame([], $this->patches);
	}//end testAFailedWithdrawalDoesNotLapse()
	/**
	 * A case without an id or without entries places nothing.
	 *
	 * @return void
	 */
	public function testACaseWithoutEntriesPlacesNothing(): void {
		$service = $this->service();
		$this->obligations->expects(self::never())->method('place');

		$case = $this->waitingCase();
		self::assertSame(0, $service->placeFor(case: ['id' => 'case-1', 'intakeObligations' => []]));
		unset($case['id']);
		self::assertSame(0, $service->placeFor(case: $case));
	}//end testACaseWithoutEntriesPlacesNothing()

	/**
	 * Only awaiting entries with a kind are placed; a kind the type does not declare is still placed.
	 *
	 * @return void
	 */
	public function testOnlyAwaitingEntriesArePlacedAndAnUndeclaredKindStillBlocks(): void {
		$service = $this->service();
		$case    = $this->waitingCase();
		$case['intakeObligations'] = [
			['kind' => '  ', 'state' => 'awaiting'],
			['kind' => 'cosign', 'state' => 'signed'],
			['kind' => 'witness', 'holderName' => 'Ans', 'dueAt' => '2026-11-01'],
		];
		$this->obligations->method('idForSource')->willReturn('');
		$this->obligations->expects(self::once())->method('place')->with(
			self::callback(
				static fn (array $row): bool => $row['kind'] === 'witness'
					&& $row['blocks'] === ['closing']
					&& $row['source'] === 'intake:case-1:witness'
			)
		)->willReturn('obligation-9');

		self::assertSame(1, $service->placeFor(case: $case));
	}//end testOnlyAwaitingEntriesArePlacedAndAnUndeclaredKindStillBlocks()

	/**
	 * An entry no longer awaiting is not lapsed again.
	 *
	 * @return void
	 */
	public function testAnAnsweredEntryDoesNotLapse(): void {
		$this->whenUnmet = 'withdraw';
		$service         = $this->service();
		$this->stored    = $this->waitingCase(state: 'signed');
		$this->obligations->method('openRows')->willReturn([
			['id' => 'obligation-1', 'case' => 'case-1', 'kind' => 'cosign', 'dueAt' => '2026-10-22', 'source' => 'intake:case-1:cosign'],
		]);
		$this->obligations->expects(self::never())->method('withdraw');

		self::assertSame(0, $service->lapse());
		self::assertSame([], $this->patches);
	}//end testAnAnsweredEntryDoesNotLapse()

	/**
	 * An answer before the obligation row exists asks to try again later and writes nothing.
	 *
	 * @return void
	 */
	public function testAnAnswerBeforeTheObligationExistsIsRetried(): void {
		$service      = $this->service();
		$this->stored = $this->waitingCase();
		$this->obligations->method('idForSource')->willReturn('');
		$this->obligations->expects(self::never())->method('meet');

		$result = $service->settle(caseId: 'case-1', kind: 'cosign', answer: 'sign', holder: ['subject' => 'subject-holder', 'trust' => 'substantial']);

		self::assertSame(['status' => 503, 'body' => ['error' => 'try_again_later']], $result);
		self::assertSame([], $this->patches);
	}//end testAnAnswerBeforeTheObligationExistsIsRetried()

	/**
	 * An obligation that cannot be met leaves the entry awaiting and asks to try again later.
	 *
	 * @return void
	 */
	public function testAnUnmetSettlementIsRetried(): void {
		$service      = $this->service();
		$this->stored = $this->waitingCase();
		$this->obligations->method('idForSource')->willReturn('obligation-1');
		$this->obligations->expects(self::once())->method('meet')->willReturn(false);

		$result = $service->settle(caseId: 'case-1', kind: 'cosign', answer: 'sign', holder: ['subject' => 'subject-holder', 'trust' => 'substantial']);

		self::assertSame(['status' => 503, 'body' => ['error' => 'try_again_later']], $result);
		self::assertSame([], $this->patches);
	}//end testAnUnmetSettlementIsRetried()

	/**
	 * A case without a case type declares no obligation kinds and never asks for its type.
	 *
	 * @return void
	 */
	public function testACaseWithoutACaseTypeHasNoKinds(): void {
		$caseTypes = $this->createMock(CaseTypeResolver::class);
		$caseTypes->expects($this->never())->method('effectiveCaseType');
		$kinds = new IntakeObligationKinds(declaration: new ObligationDeclaration(), caseTypes: $caseTypes);

		self::assertSame([], $kinds->kindsOf(case: ['id' => 'c-1', 'caseType' => '  ']));
		self::assertSame([], $kinds->kindsOf(case: ['id' => 'c-1']));
	}//end testACaseWithoutACaseTypeHasNoKinds()
}//end class
