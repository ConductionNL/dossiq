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
use OCP\IServerContainer;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;

#[CoversClass(\OCA\Dossiq\AppInfo\Application::class)]
#[UsesClass(\OCA\Dossiq\AppInfo\Registrar\BootRegistrar::class)]
#[UsesClass(\OCA\Dossiq\AppInfo\Registrar\MapCspRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\FilteredSubscription::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\NarrowedSubscriptionRegistrar::class)]
#[UsesClass(\OCA\Dossiq\AppInfo\OpenRegisterAutoloader::class)]
#[UsesClass(\OCA\Dossiq\AppInfo\Registrar\ComponentContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\AppInfo\Registrar\DocumentCollectionContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\AppInfo\Registrar\DocumentDeliveryContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\AppInfo\Registrar\PlatformHookRegistrar::class)]
#[UsesClass(\OCA\Dossiq\AppInfo\Registrar\WiringRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Contribution\ContributionContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Dashboard\DashboardWidgetList::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Integration\IntegrationContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\LifecycleRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\BulkActionRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CacheInvalidationListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseAccessListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseActivityListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseFactsListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseLinkListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseMarkerListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PrioritisedSubscription::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseMergeRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CasePriorityListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseRequesterListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypeIntakeListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypeListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypePortalGuardRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypeCarryRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ContactListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CrossAppListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DeadlineTimerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DeleteGuardListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DerivedStatusListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DisclosureListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DocumentListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ForfeitInvoiceListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ImmutabilityListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeFormListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeObligationListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeValidationListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ObjectListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\UnnarrowedListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\OnboardingListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PersonListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ReviewListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\SaasServiceRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\SubsystemListenerRegistrars::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TaskListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TenderListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TemplateAndLayerListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TermTimerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\WorkflowListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Middleware\MiddlewareRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Notification\NotificationContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalResidentActsContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Repair\RepairPortRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Review\ReviewContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Review\ReviewPlanContractRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\ContractBindings::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\AppHostRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\BespokeServiceRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\BrkRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\DecisionDocumentAdapterRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\ExternalRegisterRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\MailIntakeRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\ServiceRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\SubstitutableAdapterRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\WozRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\ZgwPartsRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DecisionListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PreSaveBlock::class)]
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

		$containerType = (new ReflectionMethod(App::class, 'getContainer'))->getReturnType();
		if ($containerType instanceof ReflectionNamedType && is_a(DIContainer::class, $containerType->getName(), true) === false) {
			$this->markTestSkipped('This server types the app container as ' . $containerType->getName() . ', which the bare stand-in is not.');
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
		$dispatcher = $this->createMock(IEventDispatcher::class);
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
		$server = $this->createMock(IServerContainer::class);
		$server->method('get')->willReturnCallback(
			static function (string $id) use ($dispatcher): object {
				return match ($id) {
					IEventDispatcher::class => $dispatcher,
					LoggerInterface::class => new NullLogger(),
					default => throw new \RuntimeException('no ' . $id),
				};
			}
		);
		$context = $this->createMock(IBootContext::class);
		$context->expects($this->once())->method('getServerContainer')->willReturn($server);

		self::application()->boot($context);

		$this->assertGreaterThan(0, actual: $subscriptions);
		$this->assertContains(needle: AddContentSecurityPolicyEvent::class, haystack: $events, message: 'the map policy is added when a page builds its CSP');
	}//end testBootSubscribesListenersAndAddsTheMapPolicy()
}//end class
