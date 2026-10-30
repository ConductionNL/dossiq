<?php

/**
 * An advice request made through the API shows on the case.
 *
 * POST /api/cases/{id}/advice-requests must store the `adviesAanvraag` that
 * the case card, the queue, the timer and the repository read; a request
 * stored under any other schema answers 201 and shows nowhere. These tests
 * drive the real controller, service and repository over one in-memory store,
 * so the row the POST writes is the row the GET reads.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/advice-and-consultation-on-the-case/specs/advice-management/spec.md#requirement-a-handler-asks-for-advice-from-the-case-req-adv-case-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\AdviceController;
use OCA\Dossiq\Service\Advice\AdviceAuthorizationGuard;
use OCA\Dossiq\Service\Advice\AdviceNotifier;
use OCA\Dossiq\Service\Advice\AdviceRepository;
use OCA\Dossiq\Service\AdviceDelegationService;
use OCA\Dossiq\Service\AdviceService;
use OCA\Dossiq\Service\CaseAccessGuard;
use OCA\Dossiq\Service\CaseAttentionConditionService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCA\Dossiq\Tests\Support\PhpInputStream;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\Dossiq\Controller\AdviceController
 * @covers \OCA\Dossiq\Service\AdviceService
 * @covers \OCA\Dossiq\Service\Advice\AdviceRepository
 * @covers \OCA\Dossiq\Service\CaseAttentionConditionService
 * @uses \OCA\Dossiq\Service\Advice\AdviceAuthorizationGuard
 * @uses \OCA\Dossiq\Service\Advice\AdviceNotifier
 * @uses \OCA\Dossiq\Service\CaseDateNormaliser
 * @uses \OCA\Dossiq\Tests\Support\InMemoryRegister
 * @uses \OCA\Dossiq\Tests\Support\PhpInputStream
 */
class AdviceRequestShowsOnTheCaseTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * The store both the POST and the GET talk to.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * Settings answering the register and the advice schema.
	 *
	 * @var SettingsService
	 */
	private SettingsService $settings;

	/**
	 * Build the store and the settings.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->store = new InMemoryRegister();

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => [
				'register' => 'dossiq',
				'advies_aanvraag_schema' => 'adviesAanvraag',
			][$key] ?? ''
		);
		$this->settings = $settings;
	}//end setUp()

	/**
	 * A request made through the API is listed on its case, as the card reads it.
	 *
	 * The body claims another case and a received status. Neither wins: the
	 * case comes from the route and a new request starts as requested.
	 *
	 * @return void
	 */
	public function testARequestMadeThroughTheApiShowsOnTheCase(): void {
		$controller = $this->controller();

		$created = PhpInputStream::with(
			(string)json_encode(
				[
					'advisor' => 'welstand',
					'type' => 'extern',
					'subject' => 'Gevelwijziging',
					'questions' => 'Past de nieuwe gevel in het straatbeeld?',
					'deadline' => '2026-11-20',
					'case' => 'some-other-case',
					'caseRef' => 'some-other-case',
					'status' => 'received',
				]
			),
			static fn () => $controller->createForCase(id: 'case-1')
		);

		$this->assertSame(Http::STATUS_CREATED, $created->getStatus());
		$this->assertArrayNotHasKey('adviceRequest', $this->store->rows, 'the retired schema is never written');
		$this->assertCount(1, $this->store->rows['adviesAanvraag'] ?? []);

		$listed = $controller->getForCase(id: 'case-1');
		$this->assertSame(Http::STATUS_OK, $listed->getStatus());

		$rows = $listed->getData();
		$this->assertCount(1, $rows);
		$row = $rows[0];
		$this->assertSame('case-1', $row['case']);
		$this->assertSame('welstand', $row['advisor']);
		$this->assertSame('extern', $row['type']);
		$this->assertSame('Gevelwijziging', $row['subject']);
		$this->assertSame('Past de nieuwe gevel in het straatbeeld?', $row['questions']);
		$this->assertSame('2026-11-20', $row['deadline']);
		$this->assertSame('requested', $row['status']);
		$this->assertNotSame('', (string)$row['requestedAt']);
		$this->assertSame('decision-1', $row['decisionRef']);

		$this->assertSame([], $controller->getForCase(id: 'some-other-case')->getData());
	}//end testARequestMadeThroughTheApiShowsOnTheCase()

	/**
	 * Every field the API writes is a property the shipped schema declares.
	 *
	 * OpenRegister drops an undeclared property, so a field outside the schema
	 * would be written and then be gone.
	 *
	 * @return void
	 */
	public function testEveryStoredFieldIsDeclaredOnTheShippedSchema(): void {
		$controller = $this->controller();
		PhpInputStream::with(
			(string)json_encode(['advisor' => 'alice', 'subject' => 'Bestemmingsplan', 'deadline' => '2026-11-20']),
			static fn () => $controller->createForCase(id: 'case-1')
		);

		$register = json_decode(
			(string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/dossiq_register.json'),
			true
		);
		$schemas = $register['components']['schemas'];
		$this->assertArrayNotHasKey('adviceRequest', $schemas, 'adviceRequest is retired');

		$declared = array_keys($schemas['adviesAanvraag']['properties']);
		$row = array_values($this->store->rows['adviesAanvraag'])[0];
		unset($row['id']);

		$this->assertSame([], array_values(array_diff(array_keys($row), $declared)));
		foreach ($schemas['adviesAanvraag']['required'] as $required) {
			$this->assertArrayHasKey($required, $row);
		}
	}//end testEveryStoredFieldIsDeclaredOnTheShippedSchema()

	/**
	 * A caller that still sends `question` gets it stored as the questions, as
	 * an internal request.
	 *
	 * @return void
	 */
	public function testTheOldQuestionFieldIsStoredAsTheQuestions(): void {
		$controller = $this->controller();
		PhpInputStream::with(
			(string)json_encode(['advisor' => 'alice', 'question' => 'Mag dit?']),
			static fn () => $controller->createForCase(id: 'case-1')
		);

		$row = array_values($this->store->rows['adviesAanvraag'])[0];
		$this->assertSame('Mag dit?', $row['questions']);
		$this->assertSame('intern', $row['type']);
	}//end testTheOldQuestionFieldIsStoredAsTheQuestions()

	/**
	 * A type the schema does not know is refused, and nothing is stored.
	 *
	 * @return void
	 */
	public function testAnUnknownTypeIsRefused(): void {
		$controller = $this->controller();
		$response = PhpInputStream::with(
			(string)json_encode(['advisor' => 'alice', 'type' => 'informal']),
			static fn () => $controller->createForCase(id: 'case-1')
		);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertArrayNotHasKey('adviesAanvraag', $this->store->rows);
	}//end testAnUnknownTypeIsRefused()

	/**
	 * The overdue marker reads the request the API wrote.
	 *
	 * @return void
	 */
	public function testTheOverdueMarkerReadsTheRequestTheApiWrote(): void {
		$controller = $this->controller();
		PhpInputStream::with(
			(string)json_encode(['advisor' => 'alice', 'deadline' => '2026-01-05']),
			static fn () => $controller->createForCase(id: 'case-1')
		);

		$conditions = new CaseAttentionConditionService(
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			settingsService: $this->settings,
		);

		$reason = $conditions->reasonFor(
			condition: 'advice-request-overdue',
			case: ['id' => 'case-1'],
			now: new \DateTimeImmutable('2026-02-01'),
			context: $conditions->contextFor(caseId: 'case-1'),
		);

		$this->assertSame('1 advice request(s) are past the date they were asked for.', $reason);
	}//end testTheOverdueMarkerReadsTheRequestTheApiWrote()

	/**
	 * The real controller, service and repository over the in-memory store.
	 *
	 * @return AdviceController
	 */
	private function controller(): AdviceController {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('bob');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$delegation = $this->createMock(originalClassName: AdviceDelegationService::class);
		$delegation->method('raiseAdviceDecision')->willReturn('decision-1');

		$guard = $this->createMock(originalClassName: CaseAccessGuard::class);
		$guard->method('hasCaseMutationAccess')->willReturn(true);
		$guard->method('hasCaseReadAccess')->willReturn(true);

		$service = new AdviceService(
			settingsService: $this->settings,
			userSession: $session,
			logger: $logger,
			adviceDelegation: $delegation,
			repository: new AdviceRepository(settingsService: $this->settings, logger: $logger),
			guard: new AdviceAuthorizationGuard(
				settingsService: $this->settings,
				userSession: $session,
				groupManager: $this->createMock(originalClassName: IGroupManager::class),
			),
			notifier: new AdviceNotifier(
				notificationManager: $this->createMock(originalClassName: INotificationManager::class),
				logger: $logger,
			),
			dates: $this->caseDates(),
		);

		return new AdviceController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			adviceService: $service,
			userSession: $session,
			logger: $logger,
			caseAccessGuard: $guard,
		);
	}//end controller()
}//end class
