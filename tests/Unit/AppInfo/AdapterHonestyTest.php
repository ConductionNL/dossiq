<?php

/**
 * An adapter says whether it is real.
 *
 * WHAT THIS SPEC IS GUARDING, because none of it fails loudly on its own.
 * Two seams in dossiq ship a mock, and both used to say nothing about it.
 * `BerichtenboxService::getAdapter()` built `MockAdapter` inline behind the
 * comment "For MVP, always use mock adapter", and `DecisionDocumentAdapterRegistrar`
 * aliased the template engine onto its mock unconditionally. Neither failed.
 * Both SUCCEEDED: a send returned a message id, a render returned a document,
 * and nothing left the instance. A working-looking channel that delivers
 * nothing is worse than a broken one, because nobody goes looking.
 *
 * So the assertions here are about what the app SAYS, not about whether a
 * class resolves. Three things have to hold: an integrator can substitute a
 * real adapter without editing dossiq, a class that cannot serve the seam is
 * refused rather than silently swapped for a mock, and the Integrations page
 * carries a state that means "this works and it is not real".
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Service\DecisionDocument\DecisionTemplateEngine;
use OCA\Dossiq\Service\Registrar\ConfiguredAdapter;
use OCA\Dossiq\Service\Registrar\SubstitutableAdapterRegistrar;
use OCA\Dossiq\Service\DecisionDocument\FilinqTemplateEngineAdapter;
use OCA\Dossiq\Service\DecisionDocument\MockTemplateEngineAdapter;
use OCA\Dossiq\Service\DecisionDocument\TemplateEngineAdapterInterface;
use OCA\Dossiq\Service\BerichtenboxAdapter\BerichtenboxAdapterInterface;
use OCA\Dossiq\Service\BerichtenboxAdapter\IntegriqAdapter;
use OCA\Dossiq\Service\BerichtenboxAdapter\MockAdapter;
use OCA\Dossiq\Service\IntegrationStatusService;
use OCA\Dossiq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A real Berichtenbox adapter, for the substitution test.
 *
 * Its whole job is to be a class that is not the mock and does implement the
 * seam, so the resolver has something true to pick.
 */
class RealBerichtenboxAdapter implements BerichtenboxAdapterInterface {

	/**
	 * Pretend to send.
	 *
	 * @param string $bsn Citizen BSN.
	 * @param string $subject Message subject.
	 * @param string $body Plain text body.
	 * @param string $typeCode Bericht type code.
	 * @param string|null $attachment Optional attachment.
	 * @param string $category The letter's category.
	 * @param string $caseRef The case.
	 *
	 * @return array<string, string> The send result.
	 */
	public function sendMessage(
		string $bsn,
		string $subject,
		string $body,
		string $typeCode,
		?string $attachment = null,
		string $category = 'case-update',
		string $caseRef = '',
	): array {
		return ['messageId' => 'real-1', 'status' => 'sent'];
	}//end sendMessage()
}//end class

/**
 * A class that answers to the config key but cannot serve the seam.
 */
class NotAnAdapter {
}//end class

/**
 * The seam resolves what the admin named, and says so when it cannot.
 */
#[UsesClass(\OCA\Dossiq\Service\BerichtenboxAdapter\MockAdapter::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\MockTemplateEngineAdapter::class)]
#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
#[UsesClass(\OCA\Dossiq\Service\BerichtenboxAdapter\IntegriqAdapter::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\FilinqTemplateEngineAdapter::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\ConfiguredAdapter::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\TemplateAdapterChoice::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\AdapterBinding::class)]
#[CoversClass(\OCA\Dossiq\Service\Registrar\ConfiguredAdapter::class)]
#[CoversClass(\OCA\Dossiq\Service\Registrar\SubstitutableAdapterRegistrar::class)]
class AdapterHonestyTest extends TestCase {

	/**
	 * What the log was told.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $logged = [];

	/**
	 * Build a container that answers with the given adapter class name.
	 *
	 * @param string $named The value of the app-config key.
	 *
	 * @return ContainerInterface The wired container.
	 */
	private function container(string $named, bool $filinq = false): ContainerInterface {
		$this->logged = [];

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(
			static fn (string $id): bool => ($filinq === true && $id === 'filinq')
		);
		$appManager->method('isEnabledForUser')->willReturn($filinq);

		// The stored value answers reads and takes writes, so a shorthand the
		// registrar rewrites to a class name is read back as that class name.
		$stored = $named;
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function () use (&$stored): string {
				return $stored;
			}
		);
		$appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$stored): bool {
				$stored = $value;
				return true;
			}
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message): void {
				$this->logged[] = ['warning', $message];
			}
		);
		$logger->method('error')->willReturnCallback(
			function (string $message): void {
				$this->logged[] = ['error', $message];
			}
		);

		// The Berichtenbox DEFAULT is IntegriqAdapter now, not MockAdapter, so
		// the container has to be able to build it. Left to `new $id()` it
		// dies with an ArgumentCountError on five constructor arguments, which
		// reads as a registrar that binds nothing rather than as a test that
		// was not told the default moved.
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$userSession = $this->createMock(IUserSession::class);

		$settings = $this->createMock(SettingsService::class);
		$engines = $this->createMock(DecisionTemplateEngine::class);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use (&$container, $appConfig, $appManager, $dispatcher, $engines, $l10n, $logger, $settings, $userSession): object {
				return match ($id) {
					FilinqTemplateEngineAdapter::class => new FilinqTemplateEngineAdapter(
						container: $container,
						settings: $settings,
						userSession: $userSession,
						logger: $logger,
						engines: $engines,
					),
					IAppConfig::class => $appConfig,
					IAppManager::class => $appManager,
					IL10N::class => $l10n,
					LoggerInterface::class => $logger,
					MockAdapter::class => new MockAdapter(logger: $logger),
					MockTemplateEngineAdapter::class => new MockTemplateEngineAdapter(),
					IntegriqAdapter::class => new IntegriqAdapter(
						dispatcher: $dispatcher,
						appManager: $appManager,
						appConfig: $appConfig,
						userSession: $userSession,
						logger: $logger,
					),
					default => new $id(),
				};
			}
		);

		return $container;
	}//end container()

	/**
	 * Resolve the Berichtenbox seam through the container under test.
	 *
	 * @param string $named The configured adapter class name.
	 *
	 * @return object The adapter the seam bound.
	 */
	private function resolveBerichtenbox(string $named): object {
		return (new ConfiguredAdapter())->resolve(
			container: $this->container(named: $named),
			configKey: SubstitutableAdapterRegistrar::BERICHTENBOX_CONFIG_KEY,
			interface: BerichtenboxAdapterInterface::class,
			mockClass: MockAdapter::class,
			fallbackReason: 'no adapter configured, messages are simulated',
		);
	}//end resolveBerichtenbox()

	/**
	 * Run the registrar and hand back the two factories it registered.
	 *
	 * 🔑 THROUGH THE REGISTRAR, NOT PAST IT. A registrar that binds the wrong
	 * interface, or reads a config key nothing writes, is a silent no-op: the
	 * app boots, the seam resolves to the mock forever, and no test that calls
	 * ConfiguredAdapter directly would notice. That is the same class of
	 * failure this whole change is about, so the wiring is exercised rather
	 * than assumed.
	 *
	 * @return array<string, callable> The factories, keyed by interface.
	 */
	private function registeredFactories(): array {
		$factories = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);

		(new SubstitutableAdapterRegistrar())->register(context: $context);

		return $factories;
	}//end registeredFactories()

	/**
	 * Both seams are bound, to their own interface and nothing else.
	 *
	 * @return void
	 */
	public function testTheRegistrarBindsBothSeams(): void {
		$factories = $this->registeredFactories();

		$this->assertArrayHasKey(BerichtenboxAdapterInterface::class, $factories);
		$this->assertArrayHasKey(TemplateEngineAdapterInterface::class, $factories);

		// IntegriqAdapter and NOT MockAdapter: the registrar's own comment
		// says why the default moved. An instance that never set the key used
		// to report every letter to a citizen as delivered, because the mock
		// simulates the send. The unconfigured seam refuses now, and this is
		// where that is asserted rather than described.
		$berichtenbox = $factories[BerichtenboxAdapterInterface::class]($this->container(named: ''));
		$this->assertInstanceOf(IntegriqAdapter::class, $berichtenbox);

		$template = $factories[TemplateEngineAdapterInterface::class]($this->container(named: ''));
		$this->assertInstanceOf(MockTemplateEngineAdapter::class, $template);
	}//end testTheRegistrarBindsBothSeams()

	/**
	 * An administrator may write `mock` (in any case) instead of the class
	 * name: the registrar writes the class name back and binds the mock.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/berichtenbox-integration/spec.md
	 */
	public function testTheMockShorthandBindsTheMockAdapter(): void {
		$factory = $this->registeredFactories()[BerichtenboxAdapterInterface::class];

		$this->assertInstanceOf(MockAdapter::class, $factory($this->container(named: ' Mock ')));
	}//end testTheMockShorthandBindsTheMockAdapter()

	/**
	 * Naming the Berichtenbox mock binds it and logs that messages are simulated.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/berichtenbox-integration/spec.md#scenario-the-mock-is-selectable-and-says-so-when-it-answers
	 */
	public function testANamedBerichtenboxMockLogsThatMessagesAreSimulated(): void {
		$factory = $this->registeredFactories()[BerichtenboxAdapterInterface::class];

		$adapter = $factory($this->container(named: 'mock'));

		$this->assertInstanceOf(expected: MockAdapter::class, actual: $adapter);
		$this->assertCount(expectedCount: 1, haystack: $this->logged);
		$this->assertSame(expected: 'warning', actual: $this->logged[0][0]);
		$this->assertStringContainsString(needle: 'simulated', haystack: $this->logged[0][1]);
		$this->assertStringContainsString(needle: 'Mijn Overheid', haystack: $this->logged[0][1]);
	}//end testANamedBerichtenboxMockLogsThatMessagesAreSimulated()

	/**
	 * The default integriq adapter binds without any simulation warning.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/berichtenbox-integration/spec.md
	 */
	public function testTheDefaultBerichtenboxAdapterIsNotCalledSimulated(): void {
		$factory = $this->registeredFactories()[BerichtenboxAdapterInterface::class];

		$adapter = $factory($this->container(named: IntegriqAdapter::class));

		$this->assertNotInstanceOf(expected: MockAdapter::class, actual: $adapter);
		$this->assertSame(expected: [], actual: $this->logged);
	}//end testTheDefaultBerichtenboxAdapterIsNotCalledSimulated()

	/**
	 * Filinq absent: the mock, and the warning says to install filinq.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md#scenario-filinq-absent-and-the-warning-says-to-install-it
	 */
	public function testWithoutFilinqTheMockRunsAndTheWarningSaysInstallIt(): void {
		$factory = $this->registeredFactories()[TemplateEngineAdapterInterface::class];

		$adapter = $factory($this->container(named: '', filinq: false));

		$this->assertInstanceOf(MockTemplateEngineAdapter::class, $adapter);
		$this->assertCount(1, $this->logged);
		$this->assertSame('warning', $this->logged[0][0]);
		$this->assertStringContainsString('not installed', $this->logged[0][1]);
		$this->assertStringContainsString('Install filinq', $this->logged[0][1]);
	}//end testWithoutFilinqTheMockRunsAndTheWarningSaysInstallIt()

	/**
	 * Filinq present and the key empty: filinq's adapter, and no warning.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md#scenario-filinq-present-but-no-adapter-named-and-the-warning-says-which
	 */
	public function testWithFilinqAndAnEmptyKeyFilinqRenders(): void {
		$factory = $this->registeredFactories()[TemplateEngineAdapterInterface::class];

		$adapter = $factory($this->container(named: '', filinq: true));

		$this->assertInstanceOf(FilinqTemplateEngineAdapter::class, $adapter);
		$this->assertSame([], $this->logged, 'filinq bound by default warns about nothing');
		$this->assertSame(
			FilinqTemplateEngineAdapter::class,
			SubstitutableAdapterRegistrar::defaultTemplateAdapter(container: $this->container(named: '', filinq: true))
		);
		$this->assertSame(
			MockTemplateEngineAdapter::class,
			SubstitutableAdapterRegistrar::defaultTemplateAdapter(container: $this->container(named: '', filinq: false))
		);
	}//end testWithFilinqAndAnEmptyKeyFilinqRenders()

	/**
	 * An administrator who names the mock gets the mock, and the log says it was chosen.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md#scenario-an-administrator-chose-the-mock
	 */
	public function testANamedMockRunsAndTheLogSaysItWasChosen(): void {
		$factory = $this->registeredFactories()[TemplateEngineAdapterInterface::class];

		$adapter = $factory($this->container(named: MockTemplateEngineAdapter::class, filinq: true));

		$this->assertInstanceOf(MockTemplateEngineAdapter::class, $adapter);
		$this->assertCount(1, $this->logged);
		$this->assertSame('warning', $this->logged[0][0]);
		$this->assertStringContainsString('names the mock', $this->logged[0][1]);
		$this->assertStringContainsString('Clear beschikking_template_adapter', $this->logged[0][1]);
	}//end testANamedMockRunsAndTheLogSaysItWasChosen()

	/**
	 * The substitution point that did not exist.
	 *
	 * Before this change the only way to send a real Berichtenbox message was
	 * to edit `BerichtenboxService::getAdapter()`, which an integrator running
	 * dossiq from the app store cannot do.
	 *
	 * @return void
	 */
	public function testAnIntegratorCanSubstituteARealAdapterFromConfigAlone(): void {
		$adapter = $this->resolveBerichtenbox(named: RealBerichtenboxAdapter::class);

		$this->assertInstanceOf(RealBerichtenboxAdapter::class, $adapter);
		$this->assertSame([], $this->logged, 'a real adapter warns about nothing');
	}//end testAnIntegratorCanSubstituteARealAdapterFromConfigAlone()

	/**
	 * With nothing configured the mock runs, and it runs LOUDLY.
	 *
	 * The mock itself is not the defect. The silence was.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredSeamFallsBackToTheMockAndSaysSo(): void {
		$adapter = $this->resolveBerichtenbox(named: '');

		$this->assertInstanceOf(MockAdapter::class, $adapter);
		$this->assertCount(1, $this->logged);
		$this->assertSame('warning', $this->logged[0][0]);
		$this->assertStringContainsString('simulated', $this->logged[0][1]);
	}//end testAnUnconfiguredSeamFallsBackToTheMockAndSaysSo()

	/**
	 * A named class that cannot serve the seam is an ERROR, not a fallback.
	 *
	 * The admin asked for a real adapter. Downgrading that to the same warning
	 * an empty setting gets would hide a typo behind a channel that looks like
	 * it is merely unconfigured.
	 *
	 * @return void
	 */
	public function testAClassThatCannotServeTheSeamIsLoggedAsAnError(): void {
		$adapter = $this->resolveBerichtenbox(named: NotAnAdapter::class);

		$this->assertInstanceOf(MockAdapter::class, $adapter);
		$this->assertSame('error', $this->logged[0][0]);
	}//end testAClassThatCannotServeTheSeamIsLoggedAsAnError()

	/**
	 * A config value naming a class nobody ships behaves the same way.
	 *
	 * @return void
	 */
	public function testAnAbsentClassIsLoggedAsAnError(): void {
		$adapter = $this->resolveBerichtenbox(named: 'OCA\\Nobody\\Ships\\This');

		$this->assertInstanceOf(MockAdapter::class, $adapter);
		$this->assertSame('error', $this->logged[0][0]);
	}//end testAnAbsentClassIsLoggedAsAnError()

	/**
	 * The template seam is bound through the same config key it advertises.
	 *
	 * A registrar that reads a different key from the one the settings form
	 * writes is a silent no-op, which is the failure this whole change is
	 * about.
	 *
	 * @return void
	 */
	public function testBothSeamsAdvertiseTheConfigKeyTheyRead(): void {
		$this->assertSame('berichtenbox_adapter', SubstitutableAdapterRegistrar::BERICHTENBOX_CONFIG_KEY);
		$this->assertSame('beschikking_template_adapter', SubstitutableAdapterRegistrar::TEMPLATE_CONFIG_KEY);

		// And the Integrations page looks the seams up under keys that resolve
		// to those same settings, so saving one moves the row it belongs to.
		// Berichtenbox carries a second key: the adapter is bound by default
		// now, and what an instance still has to set is the integriq source it
		// sends over.
		$this->assertSame(
			[IntegriqAdapter::SOURCE_CONFIG_KEY, SubstitutableAdapterRegistrar::BERICHTENBOX_CONFIG_KEY],
			IntegrationStatusService::SAVE_REQUIRED_KEYS['berichtenbox']
		);
		$this->assertSame(
			[SubstitutableAdapterRegistrar::TEMPLATE_CONFIG_KEY],
			IntegrationStatusService::SAVE_REQUIRED_KEYS['templates']
		);
	}//end testBothSeamsAdvertiseTheConfigKeyTheyRead()

	/**
	 * An unconfigured adapter seam is declared so it reads as Simulated.
	 *
	 * "Not configured" is what every other row says when it knows nothing about
	 * itself. These two rows know something: a mock is running. Integriq shows
	 * Simulated when `adapter.configKey` is empty (connection-registry D4 rule
	 * 3), so the declaration has to name the key this registrar really reads
	 * and carry a message that says the word mock.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredAdapterSeamReadsAsSimulated(): void {
		$expected = [
			'berichtenbox' => SubstitutableAdapterRegistrar::BERICHTENBOX_CONFIG_KEY,
			'templates' => SubstitutableAdapterRegistrar::TEMPLATE_CONFIG_KEY,
		];

		foreach ($expected as $key => $configKey) {
			$adapter = ($this->declaredConnection(key: $key)['adapter'] ?? []);

			$this->assertSame(expected: $configKey, actual: ($adapter['configKey'] ?? null), message: $key . ' must name the key the registrar reads');
			$this->assertStringContainsStringIgnoringCase(needle: 'mock', haystack: (string)($adapter['simulatedMessage'] ?? ''));
			$this->assertContains(needle: $key, haystack: IntegrationStatusService::KEYS);
		}

		$this->assertContains(needle: 'simulated', haystack: IntegrationStatusService::STATUSES);
	}//end testAnUnconfiguredAdapterSeamReadsAsSimulated()

	/**
	 * The templates row reads Simulated for the mock only, and says what to do.
	 *
	 * An empty key is no longer a simulated value: with filinq enabled it binds
	 * filinq's adapter. The row's sentence names the two ways out, installing
	 * filinq or clearing a key that names the mock, and the class it would
	 * otherwise have told an admin to paste is no longer needed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function testTheTemplatesRowReadsSimulatedForTheMockOnly(): void {
		$adapter = $this->declaredConnection(key: 'templates')['adapter'];

		$this->assertSame([MockTemplateEngineAdapter::class], $adapter['simulatedValues']);
		$this->assertStringContainsString('Install Filinq', (string)$adapter['simulatedMessage']);
		$this->assertStringContainsString(SubstitutableAdapterRegistrar::TEMPLATE_CONFIG_KEY, (string)$adapter['simulatedMessage']);
	}//end testTheTemplatesRowReadsSimulatedForTheMockOnly()

	/**
	 * One entry of lib/Settings/connections.json, by key.
	 *
	 * @param string $key The connection key.
	 *
	 * @return array<string, mixed> The entry, or an empty array when absent.
	 */
	private function declaredConnection(string $key): array {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/connections.json');
		$this->assertIsString(actual: $raw);
		$declaration = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

		foreach ($declaration['connections'] as $connection) {
			if ($connection['key'] === $key) {
				return $connection;
			}
		}

		$this->fail(message: 'connections.json declares no ' . $key);
	}//end declaredConnection()
}//end class
