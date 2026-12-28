<?php

/**
 * The composition root: what Application::register() and boot() hand to Nextcloud.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OC\AppFramework\DependencyInjection\DIContainer;
use OCA\Dossiq\AppInfo\Application;
use OCA\Dossiq\AppInfo\ConfigLexicon;
use OCA\Dossiq\Capabilities;
use OCA\Dossiq\Mcp\DossiqScannableServices;
use OCA\Dossiq\SetupCheck\DsoIntakeCheck;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionProperty;

/**
 * @uses \OCA\Dossiq\AppInfo\Registrar\BootRegistrar
 * @uses \OCA\Dossiq\AppInfo\Registrar\MapCspRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\FilteredSubscription
 * @uses \OCA\Dossiq\Listener\Registrar\NarrowedSubscriptionRegistrar
 * @uses \OCA\Dossiq\AppInfo\OpenRegisterAutoloader
 * @uses \OCA\Dossiq\AppInfo\Registrar\ComponentContractRegistrar
 * @uses \OCA\Dossiq\AppInfo\Registrar\DocumentCollectionContractRegistrar
 * @uses \OCA\Dossiq\AppInfo\Registrar\DocumentDeliveryContractRegistrar
 * @uses \OCA\Dossiq\AppInfo\Registrar\PlatformHookRegistrar
 * @uses \OCA\Dossiq\AppInfo\Registrar\WiringRegistrar
 * @uses \OCA\Dossiq\Contribution\ContributionContractRegistrar
 * @uses \OCA\Dossiq\Dashboard\DashboardWidgetList
 * @uses \OCA\Dossiq\Disclosure\DisclosureContractRegistrar
 * @uses \OCA\Dossiq\Integration\IntegrationContractRegistrar
 * @uses \OCA\Dossiq\Lifecycle\LifecycleRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\BulkActionRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CacheInvalidationListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseAccessListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseActivityListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseFactsListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseLinkListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseMarkerListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\PrioritisedSubscription
 * @uses \OCA\Dossiq\Listener\Registrar\CaseMergeRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CasePriorityListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseRequesterListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseTypeIntakeListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseTypeListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseTypePortalGuardRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseTypeCarryRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\ContactListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CrossAppListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DeadlineTimerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DeleteGuardListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DerivedStatusListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DisclosureListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DocumentListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\ForfeitInvoiceListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\ImmutabilityListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\IntakeFormListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\IntakeListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\IntakeObligationListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\IntakeValidationListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\ListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\ObjectListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\UnnarrowedListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\OnboardingListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\PersonListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\ReviewListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\SaasServiceRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\SubsystemListenerRegistrars
 * @uses \OCA\Dossiq\Listener\Registrar\TaskListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\TenderListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\TemplateAndLayerListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\TermTimerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\WorkflowListenerRegistrar
 * @uses \OCA\Dossiq\Middleware\MiddlewareRegistrar
 * @uses \OCA\Dossiq\Notification\NotificationContractRegistrar
 * @uses \OCA\Dossiq\Portal\PortalContractRegistrar
 * @uses \OCA\Dossiq\Portal\PortalResidentActsContractRegistrar
 * @uses \OCA\Dossiq\Repair\RepairPortRegistrar
 * @uses \OCA\Dossiq\Review\ReviewContractRegistrar
 * @uses \OCA\Dossiq\Review\ReviewPlanContractRegistrar
 * @uses \OCA\Dossiq\Service\ContractBindings
 * @uses \OCA\Dossiq\Service\Registrar\AppHostRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\BespokeServiceRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\BrkRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\DecisionDocumentAdapterRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\ExternalRegisterRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\MailIntakeRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\ServiceRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\SubstitutableAdapterRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\WozRegistrar
 * @uses \OCA\Dossiq\Service\Registrar\ZgwPartsRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DecisionListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\PreSaveBlock
 */
#[CoversClass(\OCA\Dossiq\AppInfo\Application::class)]
class ApplicationTest extends TestCase {

	use RecordsRegistrations;

	/**
	 * The service aliases register() stated, as [alias, target] pairs.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $aliases = [];

	/**
	 * An Application without its constructor, which needs a live server.
	 *
	 * @return Application
	 */
	private static function application(): Application {
		return (new ReflectionClass(Application::class))->newInstanceWithoutConstructor();
	}//end application()

	/**
	 * register() states the OpenRegister alias, the MCP scan alias, the setup check,
	 * the capability and the config lexicon, and runs the listener registrars.
	 *
	 * @return void
	 */
	public function testRegisterWiresTheApp(): void {
		if (class_exists(DIContainer::class) === false) {
			require_once __DIR__ . '/../Stubs/DIContainerStub.php';
		}

		if ((new ReflectionClass(DIContainer::class))->getFileName() !== realpath(__DIR__ . '/../Stubs/DIContainerStub.php')) {
			$this->markTestSkipped('The server\'s own DIContainer is loadable here; it needs a live server.');
		}

		$application = self::application();
		(new ReflectionProperty(App::class, 'container'))->setValue($application, new DIContainer());

		$context = $this->recordingContext();
		$context->method('registerServiceAlias')->willReturnCallback(
			function (string $alias, string $target): void {
				$this->aliases[] = [$alias, $target];
			}
		);
		$setupChecks = [];
		$context->method('registerSetupCheck')->willReturnCallback(
			static function (string $check) use (&$setupChecks): void {
				$setupChecks[] = $check;
			}
		);
		$context->expects($this->once())->method('registerCapability')->with(Capabilities::class);
		$context->expects($this->once())->method('registerConfigLexicon')->with(ConfigLexicon::class);

		$application->register($context);

		$this->assertContains(needle: [ObjectServiceInterface::class, 'OCA\OpenRegister\Service\ObjectService'], haystack: $this->aliases);
		$this->assertContains(
			needle: ['OCA\\OpenRegister\\Mcp\\IMcpScannableServices::dossiq', DossiqScannableServices::class],
			haystack: $this->aliases
		);
		$this->assertSame(expected: DsoIntakeCheck::class, actual: ($setupChecks[0] ?? null), message: 'the DSO intake check is registered first');
		$this->assertSame(expected: [ObjectServiceInterface::class, 'OCA\OpenRegister\Service\ObjectService'], actual: $this->aliases[0], message: 'the OpenRegister alias comes first');
		$this->assertNotSame(expected: [], actual: $this->listeners, message: 'the listener registrars ran');
	}//end testRegisterWiresTheApp()

	/**
	 * boot() hands the server's event dispatcher to the objection subscriptions and
	 * subscribes the map's content security policy to the page's CSP event, without
	 * reading the CSP manager at boot (MapCspRegistrar).
	 *
	 * @return void
	 */
	public function testBootSubscribesListenersAndAddsTheMapPolicy(): void {
		$subscriptions = 0;
		$events = [];
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->method('addServiceListener')->willReturnCallback(
			static function () use (&$subscriptions): void {
				$subscriptions++;
			}
		);
		$dispatcher->method('addListener')->willReturnCallback(
			static function (string $eventName) use (&$subscriptions, &$events): void {
				$subscriptions++;
				$events[] = $eventName;
			}
		);
		$server = $this->createMock(originalClassName: ContainerInterface::class);
		$server->method('get')->willReturnCallback(
			static function (string $id) use ($dispatcher): object {
				return match ($id) {
					IEventDispatcher::class => $dispatcher,
					LoggerInterface::class => new NullLogger(),
					default => throw new \RuntimeException('no ' . $id),
				};
			}
		);
		$context = $this->createMock(originalClassName: IBootContext::class);
		$context->expects($this->once())->method('getServerContainer')->willReturn($server);

		self::application()->boot($context);

		$this->assertGreaterThan(expected: 0, actual: $subscriptions);
		$this->assertContains(needle: AddContentSecurityPolicyEvent::class, haystack: $events, message: 'the map policy is added when a page builds its CSP');
	}//end testBootSubscribesListenersAndAddsTheMapPolicy()
}//end class
