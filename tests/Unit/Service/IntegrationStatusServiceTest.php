<?php

/**
 * IntegrationStatusService unit tests.
 *
 * The service tells integriq's connection registry what dossiq observed. Every
 * test here guards one way it could quietly stop doing that: sending the wrong
 * app or key, sending a status integriq would drop, turning a working
 * connection test into a 500 because a listener threw, logging a fault when
 * integriq is simply not installed, or asking about a connection the save
 * never touched.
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
 * @spec openspec/specs/admin-settings/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Kernel\Contracts\StoredDecisionTablesInterface;
use OCA\Dossiq\Service\DecisionDocument\MockTemplateEngineAdapter;
use OCA\Dossiq\Service\DecisionDocument\TemplateAdapterChoice;
use OCA\Dossiq\Service\IntegrationStatusService;
use OCA\Integriq\Event\ConnectionRefreshRequestedEvent;
use OCA\Integriq\Event\ConnectionStatusReportedEvent;
use OCP\EventDispatcher\Event;
use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for IntegrationStatusService.
 *
 * The integriq event classes come from tests/Stubs/Integriq/Event, which mirror
 * design D6 of the hydra change connection-registry.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\IntegrationStatusService::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\TemplateAdapterChoice::class)]
#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
class IntegrationStatusServiceTest extends TestCase {

	/**
	 * Mocked event dispatcher.
	 *
	 * @var IEventDispatcher&\PHPUnit\Framework\MockObject\MockObject
	 */
	private IEventDispatcher $dispatcher;

	/**
	 * Mocked logger.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Every event handed to the dispatcher.
	 *
	 * @var array<int, Event>
	 */
	private array $sent = [];

	/**
	 * Set up the fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->dispatcher = $this->createMock(IEventDispatcher::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->sent = [];
		$this->dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				$this->sent[] = $event;
			}
		);
	}//end setUp()

	/**
	 * The service as production builds it.
	 *
	 * @return IntegrationStatusService
	 */
	private function service(): IntegrationStatusService {
		return new IntegrationStatusService(
			eventDispatcher: $this->dispatcher,
			logger: $this->logger,
		);
	}//end service()

	/**
	 * The service as it behaves on an instance without integriq.
	 *
	 * Only the class lookup is replaced. The stubs make both event classes
	 * resolvable in this process, so absence has to be simulated at the one
	 * seam that asks.
	 *
	 * @return IntegrationStatusService
	 */
	private function serviceWithoutIntegriq(): IntegrationStatusService {
		return new class($this->dispatcher, $this->logger) extends IntegrationStatusService {

			/**
			 * Integriq is not installed, so no class resolves.
			 *
			 * @param string $eventClass The class name asked for.
			 *
			 * @return string|null Always null.
			 */
			protected function resolveEventClass(string $eventClass): ?string {
				return null;
			}//end resolveEventClass()
		};
	}//end serviceWithoutIntegriq()

	/**
	 * A report reaches integriq as one event with dossiq's id and the probe's words.
	 *
	 * @return void
	 */
	public function testAReportIsSentWithTheAppKeyStatusAndMessage(): void {
		$this->assertTrue(condition: $this->service()->record(key: 'mailbox', status: 'error', message: 'Connection refused'));

		$this->assertCount(expectedCount: 1, haystack: $this->sent);
		$event = $this->sent[0];
		$this->assertInstanceOf(expected: ConnectionStatusReportedEvent::class, actual: $event);
		$this->assertSame(expected: 'dossiq', actual: $event->app);
		$this->assertSame(expected: 'mailbox', actual: $event->key);
		$this->assertSame(expected: 'error', actual: $event->status);
		$this->assertSame(expected: 'Connection refused', actual: $event->message);
	}//end testAReportIsSentWithTheAppKeyStatusAndMessage()

	/**
	 * The event names are the ones the contract fixes, and they resolve here.
	 *
	 * A string class name is exactly the reference that rots into a silent
	 * no-op after a rename, so it is compared to the stub's real name.
	 *
	 * @return void
	 */
	public function testTheEventNamesAreTheContractNames(): void {
		$this->assertSame(expected: ConnectionStatusReportedEvent::class, actual: IntegrationStatusService::STATUS_EVENT);
		$this->assertSame(expected: ConnectionRefreshRequestedEvent::class, actual: IntegrationStatusService::REFRESH_EVENT);
	}//end testTheEventNamesAreTheContractNames()

	/**
	 * The class lookup answers null for a class nobody ships.
	 *
	 * This is the real guard, not the test double: an instance without
	 * integriq has no class, and the lookup must say so instead of throwing.
	 *
	 * @return void
	 */
	public function testTheLookupAnswersNullForAnAbsentClass(): void {
		$method = new ReflectionMethod(IntegrationStatusService::class, 'resolveEventClass');

		$this->assertNull(actual: $method->invoke($this->service(), 'OCA\\Nobody\\Event\\ShipsThisEvent'));
		$this->assertSame(
			expected: '\\' . IntegrationStatusService::STATUS_EVENT,
			actual: $method->invoke($this->service(), IntegrationStatusService::STATUS_EVENT)
		);
	}//end testTheLookupAnswersNullForAnAbsentClass()

	/**
	 * Without integriq nothing is sent, nothing is logged and nothing throws.
	 *
	 * A missing optional app is not a fault. A warning on every IMAP test
	 * would fill the log of every instance that never wanted integriq.
	 *
	 * @return void
	 */
	public function testWithoutIntegriqNothingIsSentOrLogged(): void {
		$this->dispatcher->expects($this->never())->method('dispatchTyped');
		$this->logger->expects($this->never())->method('warning');
		$this->logger->expects($this->never())->method('error');

		$service = $this->serviceWithoutIntegriq();

		$this->assertFalse(condition: $service->record(key: 'mailbox', status: 'configured', message: 'ok'));
		$this->assertSame(expected: [], actual: $service->recordFromSave(saved: ['identification_method' => 'both']));
	}//end testWithoutIntegriqNothingIsSentOrLogged()

	/**
	 * An unknown key is refused with a warning and never sent.
	 *
	 * @return void
	 */
	public function testAnUnknownKeyIsRefused(): void {
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains(string: 'unknown connection key'), ['key' => 'sharepoint']);

		$this->assertFalse(condition: $this->service()->record(key: 'sharepoint', status: 'configured'));
		$this->assertSame(expected: [], actual: $this->sent);
	}//end testAnUnknownKeyIsRefused()

	/**
	 * A status outside the six is refused, and each of the six is sent.
	 *
	 * The list is compared with contract D3's enum, not only with itself, so a
	 * status the contract adds or drops cannot slip past this test.
	 *
	 * @return void
	 */
	public function testStatusMustBeOneOfTheSix(): void {
		$service = $this->service();

		$this->assertEqualsCanonicalizing(
			expected: ['configured', 'limited', 'unconfigured', 'simulated', 'unavailable', 'error'],
			actual: IntegrationStatusService::STATUSES
		);

		$this->assertFalse(condition: $service->record(key: 'mailbox', status: 'degraded'));
		$this->assertSame(expected: [], actual: $this->sent);

		foreach (IntegrationStatusService::STATUSES as $status) {
			$this->assertTrue(condition: $service->record(key: 'mailbox', status: $status));
		}

		$this->assertCount(expectedCount: count(IntegrationStatusService::STATUSES), haystack: $this->sent);
	}//end testStatusMustBeOneOfTheSix()

	/**
	 * A listener that throws never escapes into the probe that reported.
	 *
	 * @return void
	 */
	public function testAThrowingListenerNeverEscapes(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willThrowException(new RuntimeException('registry down'));
		$this->logger->expects($this->atLeastOnce())->method('warning')
			->with($this->stringContains(string: 'could not send'), $this->anything());

		$service = new IntegrationStatusService(eventDispatcher: $dispatcher, logger: $this->logger);

		$this->assertFalse(condition: $service->record(key: 'stuf', status: 'configured', message: 'Gemeente Zuid'));
		$this->assertSame(expected: [], actual: $service->recordFromSave(saved: ['identification_method' => 'both']));
	}//end testAThrowingListenerNeverEscapes()

	/**
	 * A save asks for a refresh of the connection whose keys it carried.
	 *
	 * Dossiq sends no status for it: integriq reads the saved values and
	 * decides (design D6).
	 *
	 * @return void
	 */
	public function testASaveRequestsARefreshForTheTouchedConnection(): void {
		$refreshed = $this->service()->recordFromSave(saved: ['identification_method' => 'both']);

		$this->assertSame(expected: ['kcc'], actual: $refreshed);
		$this->assertCount(expectedCount: 1, haystack: $this->sent);
		$event = $this->sent[0];
		$this->assertInstanceOf(expected: ConnectionRefreshRequestedEvent::class, actual: $event);
		$this->assertSame(expected: 'dossiq', actual: $event->app);
		$this->assertSame(expected: 'kcc', actual: $event->key);
	}//end testASaveRequestsARefreshForTheTouchedConnection()

	/**
	 * A cleared key is still a touched key, so the refresh still goes out.
	 *
	 * Clearing the adapter class is what flips Berichtenbox back to Simulated,
	 * and integriq only learns that if it is asked.
	 *
	 * @return void
	 */
	public function testAClearedKeyStillRequestsARefresh(): void {
		$this->assertSame(expected: ['berichtenbox'], actual: $this->service()->recordFromSave(saved: ['berichtenbox_adapter' => '']));
	}//end testAClearedKeyStillRequestsARefresh()

	/**
	 * One save touching two sections asks about both, in declaration order.
	 *
	 * @return void
	 */
	public function testASaveTouchingTwoSectionsRefreshesBoth(): void {
		$refreshed = $this->service()->recordFromSave(
			saved: ['case_schema' => 'case', 'payout_callback_secret' => 's3cret']
		);

		$this->assertSame(expected: ['zgw', 'financial'], actual: $refreshed);
		$this->assertCount(expectedCount: 2, haystack: $this->sent);
	}//end testASaveTouchingTwoSectionsRefreshesBoth()

	/**
	 * A save that named no connection's keys sends nothing.
	 *
	 * @return void
	 */
	public function testASaveOnlyTouchesTheSectionsItNamed(): void {
		$this->assertSame(expected: [], actual: $this->service()->recordFromSave(saved: ['advice_reminder_days' => '7']));
		$this->assertSame(expected: [], actual: $this->sent);
	}//end testASaveOnlyTouchesTheSectionsItNamed()

	/**
	 * Every key the save map names is a declared connection.
	 *
	 * @return void
	 */
	public function testEverySaveMappedKeyIsADeclaredConnection(): void {
		foreach (array_keys(IntegrationStatusService::SAVE_REQUIRED_KEYS) as $key) {
			$this->assertContains(needle: $key, haystack: IntegrationStatusService::KEYS);
		}
	}//end testEverySaveMappedKeyIsADeclaredConnection()

	/**
	 * The probed connections are deliberately absent from the save map.
	 *
	 * A saved form must not ask integriq to overrule what the network answered.
	 *
	 * @return void
	 */
	public function testProbedConnectionsAreNotDrivenBySaves(): void {
		$this->assertArrayNotHasKey(key: 'stuf', array: IntegrationStatusService::SAVE_REQUIRED_KEYS);
		$this->assertArrayNotHasKey(key: 'mailbox', array: IntegrationStatusService::SAVE_REQUIRED_KEYS);
		$this->assertArrayNotHasKey(key: 'store', array: IntegrationStatusService::SAVE_REQUIRED_KEYS);
	}//end testProbedConnectionsAreNotDrivenBySaves()
	/**
	 * The service with the readers the templates card needs.
	 *
	 * @param bool   $filinq Whether filinq is installed and enabled.
	 * @param string $named  The value of beschikking_template_adapter.
	 *
	 * @return IntegrationStatusService
	 */
	private function serviceForTemplates(bool $filinq, string $named): IntegrationStatusService {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(
			static fn (string $id): bool => ($filinq === true && $id === 'filinq')
		);
		$appManager->method('isEnabledForUser')->willReturn($filinq);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($named);

		return new IntegrationStatusService(
			eventDispatcher: $this->dispatcher,
			logger: $this->logger,
			templateChoice: new TemplateAdapterChoice(appManager: $appManager),
			appConfig: $appConfig,
		);
	}//end serviceForTemplates()

	/**
	 * The templates card reads Live with filinq enabled and the key empty, and
	 * Simulated with filinq disabled and the key still empty.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-generation/spec.md#scenario-the-card-reads-what-the-seam-bound
	 */
	public function testTheTemplatesCardReadsWhatTheSeamBinds(): void {
		$this->assertSame('configured', $this->serviceForTemplates(filinq: true, named: '')->templatesStatus()['status']);
		$this->assertSame('simulated', $this->serviceForTemplates(filinq: false, named: '')->templatesStatus()['status']);
		$this->assertSame(
			'simulated',
			$this->serviceForTemplates(filinq: true, named: MockTemplateEngineAdapter::class)->templatesStatus()['status']
		);
		$this->assertNull($this->service()->templatesStatus(), 'without the readers the service claims nothing');
	}//end testTheTemplatesCardReadsWhatTheSeamBinds()

	/**
	 * Each state of the templates card says its own words.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md#scenario-the-card-reads-what-the-seam-bound
	 */
	public function testTheTemplatesCardSaysWhichRendererAnswers(): void {
		$this->assertSame(
			expected: 'Filinq renders the templates.',
			actual: $this->serviceForTemplates(filinq: true, named: '')->templatesStatus()['message']
		);
		$this->assertSame(
			expected: 'Filinq is not installed. A mock adapter answers here and no template reaches Filinq.',
			actual: $this->serviceForTemplates(filinq: false, named: '')->templatesStatus()['message']
		);
		$this->assertSame(
			expected: 'beschikking_template_adapter names the mock. No template reaches Filinq. Clear it to render through Filinq.',
			actual: $this->serviceForTemplates(filinq: true, named: MockTemplateEngineAdapter::class)->templatesStatus()['message']
		);
	}//end testTheTemplatesCardSaysWhichRendererAnswers()

	/**
	 * Saving the template key also reports what the seam binds, because
	 * integriq cannot see whether filinq is enabled.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-generation/spec.md
	 */
	public function testSavingTheTemplateKeyReportsTheCard(): void {
		$refreshed = $this->serviceForTemplates(filinq: true, named: '')->recordFromSave(['beschikking_template_adapter' => '']);

		$this->assertSame(['templates'], $refreshed);
		$reports = array_values(array_filter($this->sent, static fn (Event $event): bool => $event instanceof ConnectionStatusReportedEvent));
		$this->assertCount(1, $reports);
		$this->assertSame('templates', $reports[0]->key);
		$this->assertSame('configured', $reports[0]->status);
	}//end testSavingTheTemplateKeyReportsTheCard()

	/**
	 * The Decision tables card reads Configured when OpenRegister's register answers.
	 *
	 * @return void
	 */
	public function testTheDecisionTablesCardIsConfiguredWhenTheRegisterAnswers(): void {
		$tables = $this->createMock(StoredDecisionTablesInterface::class);
		$tables->expects($this->once())->method('idOf')->with(StoredDecisionTablesInterface::KEY_PREFIX.'probe')->willReturn(null);
		$service = new IntegrationStatusService(eventDispatcher: $this->dispatcher, logger: $this->logger, decisionTables: $tables);

		$this->assertTrue($service->recordDmn());

		$this->assertCount(1, $this->sent);
		$this->assertSame('dmn', $this->sent[0]->key);
		$this->assertSame('configured', $this->sent[0]->status);
	}//end testTheDecisionTablesCardIsConfiguredWhenTheRegisterAnswers()

	/**
	 * A register that cannot be read makes the card Unavailable and says why.
	 *
	 * @return void
	 */
	public function testTheDecisionTablesCardIsUnavailableWhenTheRegisterThrows(): void {
		$tables = $this->createMock(StoredDecisionTablesInterface::class);
		$tables->method('idOf')->willThrowException(new RuntimeException('no register'));
		$service = new IntegrationStatusService(eventDispatcher: $this->dispatcher, logger: $this->logger, decisionTables: $tables);

		$status = $service->dmnStatus();

		$this->assertSame('unavailable', $status['status']);
		$this->assertStringContainsString('cannot be read', $status['message']);
	}//end testTheDecisionTablesCardIsUnavailableWhenTheRegisterThrows()

	/**
	 * Without the probe nothing is reported, and the card is not driven by a save.
	 *
	 * @return void
	 */
	public function testWithoutTheProbeTheDecisionTablesCardSendsNothing(): void {
		$this->assertNull($this->service()->dmnStatus());
		$this->assertFalse($this->service()->recordDmn());
		$this->assertSame([], $this->sent);
		$this->assertArrayNotHasKey(key: 'dmn', array: IntegrationStatusService::SAVE_REQUIRED_KEYS);
	}//end testWithoutTheProbeTheDecisionTablesCardSendsNothing()

	/**
	 * The reported cards go out together: the Decision tables card is sent even without the template readers.
	 *
	 * @return void
	 */
	public function testTheReportedCardsIncludeTheDecisionTablesCard(): void {
		$tables = $this->createMock(StoredDecisionTablesInterface::class);
		$tables->method('idOf')->willReturn(null);
		$service = new IntegrationStatusService(eventDispatcher: $this->dispatcher, logger: $this->logger, decisionTables: $tables);

		$this->assertTrue($service->recordReportedCards());
		$this->assertSame(['dmn'], array_map(static fn (object $event): string => $event->key, $this->sent));
	}//end testTheReportedCardsIncludeTheDecisionTablesCard()
}//end class
