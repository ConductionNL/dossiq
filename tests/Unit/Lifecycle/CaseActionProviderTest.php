<?php

/**
 * The case lifecycle provider answers on OpenRegister's vocabulary.
 *
 * OpenRegister asks this class what a case can do next, and renders the answer
 * as a clickable timeline. Every assertion below is about the MAPPING, not
 * about the moves: the moves are StatusTransitionService's answer, and this
 * class exists precisely so nothing re-derives them.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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

namespace OCA\Dossiq\Tests\Unit\Lifecycle;

use OCA\Dossiq\Lifecycle\CaseActionList;
use OCA\Dossiq\Lifecycle\CaseActionProvider;
use OCA\Dossiq\Lifecycle\CaseClaimRule;
use OCA\Dossiq\Service\Access\OpenRegisterGrantsGateway;
use OCA\Dossiq\Service\Cases\ExternalHome;
use OCA\Dossiq\Service\SettingsService;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use OCA\Dossiq\Service\StatusTransitionService;
use OCA\Dossiq\Service\Transitions\CaseDeclarations;
use OCA\Dossiq\Service\Transitions\CaseMoveLedger;
use OCA\Dossiq\Service\Money\CasePaymentReader;
use OCA\Dossiq\Service\Money\CasePaymentState;
use OCA\Dossiq\Service\Money\UnpaidCaseGate;
use OCA\Dossiq\Service\Transitions\CaseTypeReader;
use OCA\Dossiq\Service\Transitions\CaseResultWriter;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use OCA\Dossiq\Service\Transitions\GuardRegistry;
use OCA\Dossiq\Service\Transitions\SideEffectDispatcher;
use OCA\Dossiq\Service\Transitions\StatusChecklist;
use OCA\Dossiq\Service\Transitions\TransitionAuthorizer;
use OCA\Dossiq\Service\Transitions\TransitionSpecReader;
use OCA\Dossiq\Service\WorkflowTemplateLoader;
use OCA\OpenRegister\Exception\LifecycleProviderException;
use OCP\IUserSession;
use OCA\Dossiq\Tests\Support\MakesStatusDeclarations;
use OCA\Dossiq\Tests\Support\MakesTransitionDeclarations;
use PHPUnit\Framework\TestCase;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Dossiq\Service\Lifecycle\ProcessOwnedStatusRule;
use OCA\Dossiq\Lifecycle\OpenRegisterMoveHandoff;

/**
 * Maps dossiq's transitions onto OpenRegister's published actions.
 *
 * @covers \OCA\Dossiq\Lifecycle\CaseActionProvider
 * @uses \OCA\Dossiq\Service\Transitions\CaseDeclarations
 * @uses \OCA\Dossiq\Service\Transitions\CaseMoveLedger
 * @uses \OCA\Dossiq\Lifecycle\CaseActionList
 * @uses \OCA\Dossiq\Service\StatusTransitionService
 * @uses \OCA\Dossiq\Service\Transitions\TransitionAsk
 * @uses \OCA\Dossiq\Service\Transitions\TransitionStep
 * @uses \OCA\Dossiq\Service\Transitions\TransitionSpecReader
 * @uses \OCA\Dossiq\Service\Access\OpenRegisterGrantsGateway
 * @uses \OCA\Dossiq\Service\Cases\ExternalHome
 * @uses \OCA\Dossiq\Service\Transitions\OfferedTransitions
 * @uses \OCA\Dossiq\Service\Money\UnpaidCaseGate
 * @uses   \OCA\Dossiq\Service\Money\CasePaymentState
 */
class CaseActionProviderTest extends TestCase {

	use \OCA\Dossiq\Tests\Support\MovesThroughFakeOpenRegister;
	use MakesStatusDeclarations;
	use MakesTransitionDeclarations;


	/**
	 * A case as OpenRegister hands it to the provider.
	 *
	 * @var array<string, mixed>
	 */
	private const CASE_PAYLOAD = [
		'id' => 'c7b1f0de-0a6c-4a1e-9a0e-3b1f0de0a6c4',
		'title' => 'Handhavingsverzoek Kerkstraat 12',
		'caseType' => 'ct-handhaving',
		'status' => 'st-intake',
		'@self' => ['id' => 'c7b1f0de-0a6c-4a1e-9a0e-3b1f0de0a6c4', 'version' => 4],
	];

	/**
	 * The `current` block a loaded case always carries.
	 *
	 * @var array<string, string>
	 */
	private const CURRENT = [
		'statusId' => 'st-intake',
		'statusName' => 'Intake',
		'statusColour' => '#1a73e8',
	];

	/**
	 * Build the provider over a transition engine we dictate.
	 *
	 * @param array<string, mixed> $answer What getAvailableTransitions() returns.
	 * @param array<int, string> $finalStatuses The statusType ids that close a case.
	 * @param IL10N|null $l10n The translator the action list names its inputs with.
	 *
	 * @return CaseActionProvider
	 */
	private function providerAnswering(array $answer, array $finalStatuses = [], ?IL10N $l10n = null): CaseActionProvider {
		$engine = $this->createMock(StatusTransitionService::class);
		$engine->method('getAvailableTransitions')->willReturn($answer);

		return new CaseActionProvider(
			transitionEngine: $engine,
			grants: $this->createMock(OpenRegisterGrantsGateway::class),
			claim: new CaseClaimRule(),
			// A REAL action list over the SAME doubles the assertions read
			// through. Only the wiring lines moved when the acts and what
			// blocks them were split out.
			actions: new CaseActionList(
				resultWriter: $this->resultWriterClosingOn(finalStatuses: $finalStatuses),
				externalHome: new ExternalHome(),
				caseTypes: $this->createMock(CaseTypeReader::class),
				unpaidCases: new UnpaidCaseGate(new CasePaymentState()),
				payments: $this->createMock(CasePaymentReader::class),
				l10n: $l10n,
			),
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end providerAnswering()

	/**
	 * A result writer that calls exactly the named statuses final.
	 *
	 * @param array<int, string> $finalStatuses The statusType ids that close a case.
	 *
	 * @return CaseResultWriter
	 */
	private function resultWriterClosingOn(array $finalStatuses): CaseResultWriter {
		$resultWriter = $this->createMock(CaseResultWriter::class);
		$resultWriter->method('isFinalStatus')->willReturnCallback(
			static fn (string $statusTypeId): bool => in_array($statusTypeId, $finalStatuses, true)
		);

		return $resultWriter;
	}//end resultWriterClosingOn()

	/**
	 * An ordinary move arrives on OpenRegister's vocabulary, key for key.
	 *
	 * @return void
	 */
	public function testAnOpenMoveIsPublishedOnOpenRegistersVocabulary(): void {
		$provider = $this->providerAnswering(
			answer: [
				'current' => self::CURRENT,
				'transitions' => [
					[
						'id' => 'tr-in-behandeling',
						'label' => 'In behandeling nemen',
						'description' => 'Neem het verzoek in behandeling.',
						'toStatus' => 'st-behandeling',
						'guardsPassed' => true,
						'failedGuards' => [],
					],
				],
			],
		);

		self::assertSame(
			[
				[
					'action' => 'tr-in-behandeling',
					'to' => 'st-behandeling',
					'requires' => null,
					'description' => 'Neem het verzoek in behandeling.',
					'inputs' => [],
					'label' => 'In behandeling nemen',
					'blocked' => false,
				],
			],
			$provider->availableActions(object: self::CASE_PAYLOAD, userId: 'behandelaar'),
		);
	}//end testAnOpenMoveIsPublishedOnOpenRegistersVocabulary()

	/**
	 * A guard-failing move stays visible, is marked blocked, and says why.
	 *
	 * The reason matters more than the flag. A handler told only that a move
	 * is blocked has to guess which of the transition's guards to satisfy, so
	 * every failed guard's own message travels with it.
	 *
	 * @return void
	 */
	public function testAGuardFailingMoveIsBlockedAndKeepsItsMessages(): void {
		$provider = $this->providerAnswering(
			answer: [
				'current' => self::CURRENT,
				'transitions' => [
					[
						'id' => 'tr-besluiten',
						'label' => 'Besluit nemen',
						'description' => 'Neem een besluit op het verzoek.',
						'toStatus' => 'st-besluit',
						'guardsPassed' => false,
						'failedGuards' => [
							[
								'type' => 'checklist',
								'passed' => false,
								'failureMessage' => '2 checklistitem niet afgevinkt: \'Hoorzitting ingepland\'',
								'details' => [],
							],
							[
								'type' => 'requiredField',
								'passed' => false,
								'failureMessage' => 'Vereist veld ontbreekt: motivering',
								'details' => [],
							],
						],
					],
				],
			],
		);

		$actions = $provider->availableActions(object: self::CASE_PAYLOAD, userId: 'behandelaar');

		self::assertCount(1, $actions, 'A blocked move is still offered, greyed out, not hidden.');
		self::assertTrue($actions[0]['blocked'], 'A move whose guards failed must be marked blocked.');
		self::assertSame(
			'2 checklistitem niet afgevinkt: \'Hoorzitting ingepland\' Vereist veld ontbreekt: motivering',
			$actions[0]['description'],
			'A blocked move must carry every failed guard\'s own message, not the transition description.',
		);
	}//end testAGuardFailingMoveIsBlockedAndKeepsItsMessages()

	/**
	 * A move into a final status declares the result the write path demands.
	 *
	 * `StatusTransitionService::execute()` refuses a closing transition that
	 * carries no resultType, before it mutates anything. Declaring the input
	 * is what turns that refusal into a question asked first.
	 *
	 * @return void
	 */
	public function testAClosingMoveDeclaresItsResultType(): void {
		$provider = $this->providerAnswering(
			answer: [
				'current' => self::CURRENT,
				'transitions' => [
					[
						'id' => 'tr-afhandelen',
						'label' => 'Afhandelen',
						'description' => '',
						'toStatus' => 'st-afgehandeld',
						'guardsPassed' => true,
						'failedGuards' => [],
					],
					[
						'id' => 'tr-aanhouden',
						'label' => 'Aanhouden',
						'description' => '',
						'toStatus' => 'st-aangehouden',
						'guardsPassed' => true,
						'failedGuards' => [],
					],
				],
			],
			finalStatuses: ['st-afgehandeld'],
		);

		$actions = $provider->availableActions(object: self::CASE_PAYLOAD, userId: 'behandelaar');

		self::assertSame(
			[['field' => 'resultTypeId', 'required' => true]],
			$actions[0]['inputs'],
			'A move that closes the case must declare resultTypeId as a required input.',
		);
		self::assertSame(
			[],
			$actions[1]['inputs'],
			'A move that does not close the case declares no inputs.',
		);
	}//end testAClosingMoveDeclaresItsResultType()

	/**
	 * A closing move offers the case type's results to pick from, by name.
	 *
	 * The results come off the offered move's `resultTypes`, which the engine
	 * filled from the case type and its parents, so the stages widget shows a
	 * picker of names instead of a bare `resultTypeId` text field. A row
	 * without an id cannot be sent and is dropped; one without a name shows
	 * its id.
	 *
	 * @return void
	 */
	public function testAClosingMoveOffersTheCaseTypesResults(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text === 'Result' ? 'Resultaat' : $text);

		$provider = $this->providerAnswering(
			answer: [
				'current' => self::CURRENT,
				'transitions' => [
					[
						'id' => 'tr-afhandelen',
						'label' => 'Afhandelen',
						'description' => '',
						'toStatus' => 'st-afgehandeld',
						'guardsPassed' => true,
						'failedGuards' => [],
						'closesCase' => true,
						'resultTypes' => [
							['id' => 'rt-toegekend', 'name' => 'Toegekend'],
							['id' => 'rt-geweigerd', 'name' => ''],
							['id' => '', 'name' => 'No id'],
							['name' => 'Missing id'],
							'not-a-row',
						],
					],
				],
			],
			finalStatuses: ['st-afgehandeld'],
			l10n: $l10n,
		);

		$actions = $provider->availableActions(object: self::CASE_PAYLOAD, userId: 'behandelaar');

		self::assertSame(
			[
				[
					'field' => 'resultTypeId',
					'required' => true,
					'label' => 'Resultaat',
					'options' => [
						['value' => 'rt-toegekend', 'label' => 'Toegekend'],
						['value' => 'rt-geweigerd', 'label' => 'rt-geweigerd'],
					],
				],
			],
			$actions[0]['inputs'],
		);
	}//end testAClosingMoveOffersTheCaseTypesResults()

	/**
	 * A role-hidden move never reaches OpenRegister.
	 *
	 * This one runs the REAL engine, because the filter is the engine's:
	 * `getAvailableTransitions()` drops a transition whose roleGuard denied
	 * silently, through `TransitionSpecReader::isRoleHidden()`. The provider
	 * publishes what it is given and adds nothing, so a provider that started
	 * deriving its own list would surface the hidden move here.
	 *
	 * @return void
	 */
	public function testARoleHiddenMoveIsAbsent(): void {
		$template = [
			'transitions' => [
				[
					'id' => 'tr-in-behandeling',
					'label' => 'In behandeling nemen',
					'fromStatus' => 'st-intake',
					'toStatus' => 'st-behandeling',
					'guards' => [],
				],
				[
					'id' => 'tr-seponeren',
					'label' => 'Seponeren',
					'fromStatus' => 'st-intake',
					'toStatus' => 'st-geseponeerd',
					'guards' => [['type' => 'roleGuard', 'allowedRoles' => ['rol-teamleider']]],
				],
			],
		];

		$store = $this->createMock(CaseStatusStore::class);
		$store->method('loadCase')->willReturn(self::CASE_PAYLOAD);
		$store->method('lookupStatusName')->willReturn('Intake');
		$store->method('lookupStatusColour')->willReturn('#1a73e8');

		$templateLoader = $this->createMock(WorkflowTemplateLoader::class);
		$templateLoader->method('getTemplateForCase')->willReturn($template);

		// The first transition's guards all pass; the second is denied by a
		// roleGuard that asked to stay silent, which is how dossiq hides a move
		// from a user who may not make it.
		$guardRegistry = $this->createMock(GuardRegistry::class);
		$guardRegistry->method('evaluateAll')->willReturnOnConsecutiveCalls(
			[['type' => 'statusChecklist', 'passed' => true, 'failureMessage' => null, 'details' => []]],
			[
				[
					'type' => 'roleGuard',
					'passed' => false,
					'failureMessage' => 'Onvoldoende rechten',
					'details' => ['silent' => true],
				],
			],
		);

		$engine = $this->fakeOpenRegister()->bindTo(new StatusTransitionService(
			templateLoader: $templateLoader,
			guardRegistry: $guardRegistry,
			authorizer: $this->createMock(TransitionAuthorizer::class),
			specReader: new TransitionSpecReader(),
			userSession: $this->createMock(IUserSession::class),
			logger: $this->createMock(LoggerInterface::class),
			processOwnedStatus: $this->createMock(originalClassName: ProcessOwnedStatusRule::class),
			declarations: new CaseDeclarations(
				statuses: $this->undeclaredStatuses(),
				moves: $this->undeclaredTransitions(),
				offered: $this->offeredTransitions(
					guards: $guardRegistry,
					reader: new TransitionSpecReader(),
					statuses: $this->undeclaredStatuses(),
				),
				checklist: $this->createMock(StatusChecklist::class),
				store: $store,
			),
			ledger: new CaseMoveLedger(
				store: $store,
				resultWriter: $this->createMock(CaseResultWriter::class),
				dispatcher: $this->createMock(SideEffectDispatcher::class),
				logger: $this->createMock(LoggerInterface::class),
			),
			openRegister: new OpenRegisterMoveHandoff(moves: $this->fakeOpenRegister(), notes: $this->fakeOpenRegister()->notes),
		));

		$provider = new CaseActionProvider(
			transitionEngine: $engine,
			grants: $this->createMock(OpenRegisterGrantsGateway::class),
			claim: new CaseClaimRule(),
			// A REAL action list over the SAME doubles the assertions read
			// through. Only the wiring lines moved when the acts and what
			// blocks them were split out.
			actions: new CaseActionList(
				resultWriter: $this->resultWriterClosingOn(finalStatuses: []),
				externalHome: new ExternalHome(),
				caseTypes: $this->createMock(CaseTypeReader::class),
				unpaidCases: new UnpaidCaseGate(new CasePaymentState()),
				payments: $this->createMock(CasePaymentReader::class),
			),
			logger: $this->createMock(LoggerInterface::class),
		);

		$actions = $provider->availableActions(object: self::CASE_PAYLOAD, userId: 'behandelaar');

		self::assertSame(
			['tr-in-behandeling'],
			array_column($actions, 'action'),
			'A move a silent roleGuard hides must not be published at all, blocked or otherwise.',
		);
	}//end testARoleHiddenMoveIsAbsent()

	/**
	 * A throwing engine does not escape, and does not become an empty answer.
	 *
	 * Both halves are the assertion. Letting the throwable out makes
	 * OpenRegister answer 502 with a dossiq stack trace in it; swallowing it to
	 * `[]` tells the widget the case is finished. The provider does neither: it
	 * rethrows the type OpenRegister documents, carrying the original as its
	 * previous so the log still names the real fault.
	 *
	 * @return void
	 */
	public function testAThrowingEngineDoesNotEscape(): void {
		$failure = new RuntimeException('storage_unavailable');
		$engine = $this->createMock(StatusTransitionService::class);
		$engine->method('getAvailableTransitions')->willThrowException($failure);

		$provider = new CaseActionProvider(
			transitionEngine: $engine,
			grants: $this->createMock(OpenRegisterGrantsGateway::class),
			claim: new CaseClaimRule(),
			// A REAL action list over the SAME doubles the assertions read
			// through. Only the wiring lines moved when the acts and what
			// blocks them were split out.
			actions: new CaseActionList(
				resultWriter: $this->resultWriterClosingOn(finalStatuses: []),
				externalHome: new ExternalHome(),
				caseTypes: $this->createMock(CaseTypeReader::class),
				unpaidCases: new UnpaidCaseGate(new CasePaymentState()),
				payments: $this->createMock(CasePaymentReader::class),
			),
			logger: $this->createMock(LoggerInterface::class),
		);

		try {
			$provider->availableActions(object: self::CASE_PAYLOAD, userId: 'behandelaar');
			self::fail('A failing transition engine must not be published as a case with no moves.');
		} catch (LifecycleProviderException $e) {
			self::assertSame(
				$failure,
				$e->getPrevious(),
				'The original failure must travel with the provider exception, or the log names nothing.',
			);
		}
	}//end testAThrowingEngineDoesNotEscape()

	/**
	 * A case that could not be read is not published as a case with no moves.
	 *
	 * `getAvailableTransitions()` answers with an empty `current` block when it
	 * could not load the case at all. Only `current` tells that apart from a
	 * case sitting in a terminal status, which is why it is read here.
	 *
	 * @return void
	 */
	public function testACaseThatCouldNotBeReadThrows(): void {
		$provider = $this->providerAnswering(answer: ['current' => [], 'transitions' => []]);

		$this->expectException(LifecycleProviderException::class);
		$provider->availableActions(object: self::CASE_PAYLOAD, userId: 'behandelaar');
	}//end testACaseThatCouldNotBeReadThrows()

	/**
	 * A case that loaded and offers nothing answers with an empty list.
	 *
	 * This is the answer the throw above exists to stay distinct from: a
	 * genuinely terminal case is not a failure, and must not read as one.
	 *
	 * @return void
	 */
	public function testATerminalCaseAnswersWithNoMoves(): void {
		$provider = $this->providerAnswering(
			answer: [
				'current' => ['statusId' => 'st-afgehandeld', 'statusName' => 'Afgehandeld', 'statusColour' => '#0b8043'],
				'transitions' => [],
			],
		);

		self::assertSame([], $provider->availableActions(object: self::CASE_PAYLOAD, userId: 'behandelaar'));
	}//end testATerminalCaseAnswersWithNoMoves()

	/**
	 * A payload carrying no case id is refused rather than answered.
	 *
	 * @return void
	 */
	public function testAnUnidentifiablePayloadThrows(): void {
		$provider = $this->providerAnswering(answer: ['current' => self::CURRENT, 'transitions' => []]);

		$this->expectException(LifecycleProviderException::class);
		$provider->availableActions(object: ['title' => 'Nameless'], userId: 'behandelaar');
	}//end testAnUnidentifiablePayloadThrows()

	/**
	 * A move OpenRegister refuses the caller is not offered (REQ-CGP-02).
	 *
	 * The two authorities answer different questions. dossiq's guards say
	 * whether this MOVE is allowed from here; OpenRegister's grants say whether
	 * this CALLER may write the object at all. A case they may not write offers
	 * no move, whatever the workflow says, because the requirement is that an
	 * action they may not take is not offered.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/case-grants-name-their-source/specs/case-management/spec.md
	 */
	public function testAMoveOpenRegisterRefusesIsNotOffered(): void {
		$engine = $this->createMock(StatusTransitionService::class);
		$engine->method('getAvailableTransitions')->willReturn(
			[
				'current' => self::CURRENT,
				'transitions' => [
					[
						'id' => 'tr-in-behandeling',
						'label' => 'In behandeling nemen',
						'toStatus' => 'st-behandeling',
						'guardsPassed' => true,
						'failedGuards' => [],
					],
				],
			]
		);

		$provider = new CaseActionProvider(
			transitionEngine: $engine,
			grants: $this->grantsAnswering(
				provenance: [
					'update' => [
						'action' => 'update',
						'granted' => false,
						'source' => 'deny',
						'rule' => 'waarnemers',
						'principal' => 'waarnemers',
					],
				]
			),
			claim: new CaseClaimRule(),
			// A REAL action list over the SAME doubles the assertions read
			// through. Only the wiring lines moved when the acts and what
			// blocks them were split out.
			actions: new CaseActionList(
				resultWriter: $this->resultWriterClosingOn(finalStatuses: []),
				externalHome: new ExternalHome(),
				caseTypes: $this->createMock(CaseTypeReader::class),
				unpaidCases: new UnpaidCaseGate(new CasePaymentState()),
				payments: $this->createMock(CasePaymentReader::class),
			),
			logger: $this->createMock(LoggerInterface::class),
		);

		self::assertSame(
			[],
			$provider->availableActions(object: self::CASE_PAYLOAD, userId: 'waarnemer'),
			'A caller OpenRegister refuses the write must be offered no move at all.',
		);
	}//end testAMoveOpenRegisterRefusesIsNotOffered()

	/**
	 * A grant from OpenRegister leaves dossiq's own answer exactly as it was.
	 *
	 * The mirror of the test above, and the one that proves the read is not a
	 * filter: OpenRegister granting the write must add nothing and remove
	 * nothing, because whether the MOVE is allowed is still dossiq's question.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/case-grants-name-their-source/specs/case-management/spec.md
	 */
	public function testAGrantFromOpenRegisterChangesNothing(): void {
		$engine = $this->createMock(StatusTransitionService::class);
		$engine->method('getAvailableTransitions')->willReturn(
			[
				'current' => self::CURRENT,
				'transitions' => [
					[
						'id' => 'tr-in-behandeling',
						'label' => 'In behandeling nemen',
						'toStatus' => 'st-behandeling',
						'guardsPassed' => true,
						'failedGuards' => [],
					],
				],
			]
		);

		$provider = new CaseActionProvider(
			transitionEngine: $engine,
			grants: $this->grantsAnswering(
				provenance: [
					'update' => ['action' => 'update', 'granted' => true, 'source' => 'role', 'role' => 'behandelaar'],
				]
			),
			claim: new CaseClaimRule(),
			// A REAL action list over the SAME doubles the assertions read
			// through. Only the wiring lines moved when the acts and what
			// blocks them were split out.
			actions: new CaseActionList(
				resultWriter: $this->resultWriterClosingOn(finalStatuses: []),
				externalHome: new ExternalHome(),
				caseTypes: $this->createMock(CaseTypeReader::class),
				unpaidCases: new UnpaidCaseGate(new CasePaymentState()),
				payments: $this->createMock(CasePaymentReader::class),
			),
			logger: $this->createMock(LoggerInterface::class),
		);

		self::assertSame(
			['tr-in-behandeling'],
			array_column($provider->availableActions(object: self::CASE_PAYLOAD, userId: 'behandelaar'), 'action'),
		);
	}//end testAGrantFromOpenRegisterChangesNothing()

	/**
	 * An OpenRegister that cannot answer does not empty the list.
	 *
	 * 🔴 THE FAIL-OPEN IS DELIBERATE AND IT IS THE POINT OF THE TEST. The
	 * gateway answers null when OpenRegister is absent or predates
	 * openregister#3726. Reading that as a refusal would lock every handler out
	 * of every case the day the app is disabled, which is a worse failure than
	 * the one this change is about. The authorization that still runs is
	 * OpenRegister's own, at the object API, which dossiq never bypasses.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/case-grants-name-their-source/specs/case-management/spec.md
	 */
	public function testAnOpenRegisterThatCannotAnswerLeavesTheListAlone(): void {
		$engine = $this->createMock(StatusTransitionService::class);
		$engine->method('getAvailableTransitions')->willReturn(
			[
				'current' => self::CURRENT,
				'transitions' => [
					[
						'id' => 'tr-in-behandeling',
						'label' => 'In behandeling nemen',
						'toStatus' => 'st-behandeling',
						'guardsPassed' => true,
						'failedGuards' => [],
					],
				],
			]
		);

		$provider = new CaseActionProvider(
			transitionEngine: $engine,
			grants: $this->grantsAnswering(provenance: null),
			claim: new CaseClaimRule(),
			// A REAL action list over the SAME doubles the assertions read
			// through. Only the wiring lines moved when the acts and what
			// blocks them were split out.
			actions: new CaseActionList(
				resultWriter: $this->resultWriterClosingOn(finalStatuses: []),
				externalHome: new ExternalHome(),
				caseTypes: $this->createMock(CaseTypeReader::class),
				unpaidCases: new UnpaidCaseGate(new CasePaymentState()),
				payments: $this->createMock(CasePaymentReader::class),
			),
			logger: $this->createMock(LoggerInterface::class),
		);

		self::assertSame(
			['tr-in-behandeling'],
			array_column($provider->availableActions(object: self::CASE_PAYLOAD, userId: 'behandelaar'), 'action'),
			'An absent OpenRegister must not read as a refusal.',
		);
	}//end testAnOpenRegisterThatCannotAnswerLeavesTheListAlone()

	/**
	 * A gateway answering the provenance we dictate.
	 *
	 * 🔑 `onlyMethods` AND NOT `addMethods`: a double that adds a method the
	 * real class lacks can only ever pass, so the double would survive the
	 * gateway being renamed out from under it. Only `provenanceForCase()` is
	 * dictated; `refusesTheWrite()` and `refuses()` are the REAL methods
	 * reading the record, so a change to how the verdict is read reddens these
	 * tests rather than sliding past them.
	 *
	 * @param array<string, array<string, mixed>>|null $provenance What OpenRegister answers.
	 *
	 * @return OpenRegisterGrantsGateway The gateway double.
	 */
	private function grantsAnswering(?array $provenance): OpenRegisterGrantsGateway {
		$gateway = $this->getMockBuilder(OpenRegisterGrantsGateway::class)
			->setConstructorArgs(
				[
					$this->createMock(IAppManager::class),
					$this->createMock(ContainerInterface::class),
					$this->createMock(SettingsService::class),
					$this->createMock(LoggerInterface::class),
				]
			)
			->onlyMethods(['provenanceForCase'])
			->getMock();
		$gateway->method('provenanceForCase')->willReturn($provenance);

		return $gateway;
	}//end grantsAnswering()
}//end class
