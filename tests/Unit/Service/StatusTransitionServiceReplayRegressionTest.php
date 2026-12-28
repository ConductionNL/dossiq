<?php

/**
 * StatusTransitionService::replay() Phase-0 Regression Tests
 *
 * Locks the Phase-0 fix where replay() queries OpenRegister via the real
 * `searchObjects(['@self' => [...], 'case' => ...])` API instead of the
 * non-existent `findObjects()` method, and orders the history chronologically.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\ComposedCaseMoves;
use OCA\Dossiq\Service\Transitions\CaseDeclarations;
use OCA\Dossiq\Service\Transitions\CaseMoveLedger;
use OCA\Dossiq\Service\Archival\ArchivalBaseDateResolver;
use OCA\Dossiq\Service\Archival\ArchivalNominationDeriver;
use OCA\Dossiq\Service\Transitions\CaseResultWriter;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use OCA\Dossiq\Service\Transitions\StatusTypeLookup;
use OCA\Dossiq\Service\Transitions\GuardRegistry;
use OCA\Dossiq\Service\Transitions\SideEffectDispatcher;
use OCA\Dossiq\Service\Transitions\StatusChecklist;
use OCA\Dossiq\Service\Transitions\TransitionAuthorizer;
use OCA\Dossiq\Service\Transitions\TransitionSpecReader;
use OCA\Dossiq\Service\WorkflowTemplateLoader;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use OCA\Dossiq\Tests\Support\MakesStatusDeclarations;
use OCA\Dossiq\Tests\Support\MakesTransitionDeclarations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Service\Lifecycle\ProcessOwnedStatusRule;
use OCA\Dossiq\Lifecycle\OpenRegisterMoveHandoff;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Minimal OpenRegister ObjectService shape used by StatusTransitionService.
 *
 * The lack of a `findObjects()` method here is intentional — it documents the
 * Phase-0 root cause (that method never existed on the real ObjectService).
 */
interface ReplayObjectServiceStub {
	public function searchObjects(array $query): array;
}//end interface

/**
 * Regression tests for StatusTransitionService::replay().
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Transitions\CaseStatusPanel::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TransitionAsk::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TransitionStep::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\CaseDeclarations::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\CaseMoveLedger::class)]
#[UsesClass(\OCA\Dossiq\Service\Archival\ArchivalBaseDateResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\Archival\ArchivalNominationDeriver::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\CaseResultWriter::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\CaseStatusStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TransitionAuthorizer::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\StatusTypeLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\OfferedTransitions::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TransitionSpecReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\TranslatedText::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\CaseEdgeGuard::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\OpenRegisterMoveHandoff::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\ActingUser::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\FreeFormMove::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\GuardedMove::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TransitionLabel::class)]
class StatusTransitionServiceReplayRegressionTest extends TestCase {

	use \OCA\Dossiq\Tests\Support\MovesThroughFakeOpenRegister;
	use MakesStatusDeclarations;
	use MakesTransitionDeclarations;


	/**
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settingsService;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The service under test.
	 *
	 * @var ComposedCaseMoves
	 */
	private ComposedCaseMoves $service;

	/**
	 * Set up the test environment.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = $this->fakeOpenRegister()->bindTo(new ComposedCaseMoves(
			templateLoader: $this->createMock(WorkflowTemplateLoader::class),
			guardRegistry: $this->createMock(GuardRegistry::class),
			authorizer: new TransitionAuthorizer($this->createMock(IGroupManager::class), $this->logger),
			specReader: new TransitionSpecReader(),
			userSession: $this->createMock(IUserSession::class),
			logger: $this->logger,
			processOwnedStatus: $this->createMock(originalClassName: ProcessOwnedStatusRule::class),
			declarations: new CaseDeclarations(
				statuses: $this->undeclaredStatuses(),
				moves: $this->undeclaredTransitions(),
				offered: $this->offeredTransitions(
					guards: $this->createMock(originalClassName: GuardRegistry::class),
					reader: new TransitionSpecReader(),
					statuses: $this->undeclaredStatuses(),
				),
				checklist: $this->createMock(StatusChecklist::class),
				store: new CaseStatusStore($this->settingsService, new StatusTypeLookup($this->settingsService, new CaseTypeResolver(new CaseTypeStore($this->settingsService))), $this->logger),
			),
			ledger: new CaseMoveLedger(
				store: new CaseStatusStore($this->settingsService, new StatusTypeLookup($this->settingsService, new CaseTypeResolver(new CaseTypeStore($this->settingsService))), $this->logger),
				resultWriter: new CaseResultWriter($this->settingsService, new CaseTypeResolver(new CaseTypeStore($this->settingsService)), new ArchivalNominationDeriver($this->settingsService, new ArchivalBaseDateResolver($this->settingsService), $this->logger)),
				dispatcher: $this->createMock(SideEffectDispatcher::class),
				logger: $this->logger,
			),
			openRegister: new OpenRegisterMoveHandoff(moves: $this->fakeOpenRegister(), notes: $this->fakeOpenRegister()->notes),
		));

	}//end setUp()

	/**
	 * Configure the SettingsService mock with register + status_record_schema IDs.
	 *
	 * @param object $objectService The ObjectService mock to return.
	 *
	 * @return void
	 */
	private function withObjectService(object $objectService): void {
		$this->settingsService->method('getObjectService')->willReturn($objectService);
		$this->settingsService->method('getConfigValue')->willReturnMap(
			[
				['register', '', '7'],
				['status_record_schema', '', '99'],
			]
		);

	}//end withObjectService()

	/**
	 * replay() must call searchObjects() with the @self register/schema context
	 * and a top-level `case` equality filter — the Phase-0 query shape.
	 *
	 * @return void
	 */
	public function testReplayUsesSearchObjectsWithSelfBlock(): void {
		$objectService = $this->createMock(ReplayObjectServiceStub::class);
		$this->withObjectService($objectService);

		$objectService->expects($this->once())
			->method('searchObjects')
			->with(
				$this->callback(
					static function (array $query): bool {
						return ($query['@self']['register'] ?? null) === 7
							&& ($query['@self']['schema'] ?? null) === 99
							&& ($query['case'] ?? null) === 'case-1';
					}
				)
			)
			->willReturn([]);

		$result = $this->service->replay('case-1');

		$this->assertSame([], $result['history']);
		$this->assertTrue($result['replayable']);

	}//end testReplayUsesSearchObjectsWithSelfBlock()

	/**
	 * replay() orders records chronologically by createdAt.
	 *
	 * @return void
	 */
	public function testReplaySortsHistoryChronologically(): void {
		$objectService = $this->createMock(ReplayObjectServiceStub::class);
		$this->withObjectService($objectService);

		$objectService->method('searchObjects')->willReturn(
			[
				['id' => 'later', 'createdAt' => '2026-06-02T10:00:00+00:00'],
				['id' => 'earlier', 'createdAt' => '2026-06-01T10:00:00+00:00'],
			]
		);

		$result = $this->service->replay('case-2');

		$this->assertTrue($result['replayable']);
		$this->assertSame('earlier', $result['history'][0]['id']);
		$this->assertSame('later', $result['history'][1]['id']);

	}//end testReplaySortsHistoryChronologically()

	/**
	 * A throwing searchObjects() is caught and yields a non-replayable empty set.
	 *
	 * @return void
	 */
	public function testReplaySwallowsSearchObjectsFailure(): void {
		$objectService = $this->createMock(ReplayObjectServiceStub::class);
		$this->withObjectService($objectService);

		$objectService->method('searchObjects')
			->willThrowException(new \RuntimeException('boom'));

		$result = $this->service->replay('case-err');

		$this->assertSame([], $result['history']);
		$this->assertFalse($result['replayable']);

	}//end testReplaySwallowsSearchObjectsFailure()

	/**
	 * No ObjectService (OpenRegister absent) returns a non-replayable empty set.
	 *
	 * @return void
	 */
	public function testReplayReturnsEmptyWithoutObjectService(): void {
		$this->settingsService->method('getObjectService')->willReturn(null);

		$result = $this->service->replay('case-x');

		$this->assertSame([], $result['history']);
		$this->assertFalse($result['replayable']);

	}//end testReplayReturnsEmptyWithoutObjectService()
}//end class
