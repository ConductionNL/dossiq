<?php

/**
 * SettingsService edge-case unit tests
 *
 * The OpenRegister lookups the service delegates (grant resolver, party role
 * service, named class), secret redaction for non-admin callers, the value
 * rules refusing a save before anything is written, the portal name, the
 * decidiq decision-schema fallback in all its failure shapes, the KCC and
 * WOO-publication defaults and the declarative reconcile without OpenRegister.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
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

use InvalidArgumentException;
use OCA\Dossiq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Edge cases of the SettingsService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\SettingsService::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\OpenRegisterBridge::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\ConfigurationImport::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\SchemaAnnotationReconciler::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\SchemaKeyReconciler::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\SchemaSlugResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\RegisterStorageDeclaration::class)]
class SettingsServiceEdgesTest extends TestCase {

	/**
	 * The app configuration.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * The app manager.
	 *
	 * @var IAppManager&MockObject
	 */
	private IAppManager $appManager;

	/**
	 * The DI container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface $container;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The service under test.
	 *
	 * @var SettingsService
	 */
	private SettingsService $service;

	/**
	 * Build the service on fresh mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new SettingsService(
			appConfig: $this->appConfig,
			appManager: $this->appManager,
			container: $this->container,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * Make OpenRegister look installed.
	 *
	 * @return void
	 */
	private function openRegisterInstalled(): void {
		$this->appManager->method('isEnabledForUser')->with('openregister')->willReturn(true);
	}//end openRegisterInstalled()

	/**
	 * The grant resolver, party role service and a named class come from the container by name.
	 *
	 * @return void
	 */
	public function testOpenRegisterLookupsResolveByName(): void {
		$this->openRegisterInstalled();
		$grants = new stdClass();
		$parties = new stdClass();
		$named = new stdClass();
		$this->container->method('get')->willReturnMap(
			[
				['OCA\OpenRegister\Service\Rbac\ObjectGrantResolver', $grants],
				['OCA\OpenRegister\Service\Party\PartyRoleServiceInterface', $parties],
				['OCA\OpenRegister\Db\ApprovalChainMapper', $named],
			]
		);

		$this->assertSame(expected: $grants, actual: $this->service->getObjectGrantResolver());
		$this->assertSame(expected: $parties, actual: $this->service->getPartyRoleService());
		$this->assertSame(expected: $named, actual: $this->service->getOpenRegisterClass('OCA\OpenRegister\Db\ApprovalChainMapper'));
	}//end testOpenRegisterLookupsResolveByName()

	/**
	 * Without OpenRegister every lookup answers null and the container is never asked.
	 *
	 * @return void
	 */
	public function testLookupsAnswerNullWithoutOpenRegister(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(false);
		$this->appManager->method('isInstalled')->willReturn(false);
		$this->container->expects($this->never())->method('get');

		$this->assertNull($this->service->getObjectService());
		$this->assertNull($this->service->getObjectGrantResolver());
		$this->assertNull($this->service->getPartyRoleService());
		$this->assertNull($this->service->getOpenRegisterClass('Anything'));
		$this->assertSame(expected: 0, actual: $this->service->reconcileSchemaDeclarativeConfig());
	}//end testLookupsAnswerNullWithoutOpenRegister()

	/**
	 * Non-empty secrets read as '***' for non-admins; empty ones stay empty, others are untouched.
	 *
	 * @return void
	 */
	public function testPublicSettingsRedactOnlyNonEmptySecrets(): void {
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => match ($key) {
				'ai_api_key' => 'sk-secret',
				'ai_model_url' => '',
				'payout_callback_secret' => 'hmac',
				'register' => '7',
				default => '',
			}
		);

		$public = $this->service->getPublicSettings();

		$this->assertSame(expected: '***', actual: $public['ai_api_key']);
		$this->assertSame(expected: '', actual: $public['ai_model_url']);
		$this->assertSame(expected: '***', actual: $public['payout_callback_secret']);
		$this->assertSame(expected: '7', actual: $public['register']);
		// The admin read is not redacted.
		$this->assertSame(expected: 'sk-secret', actual: $this->service->getSettings()['ai_api_key']);
	}//end testPublicSettingsRedactOnlyNonEmptySecrets()

	/**
	 * Registered value rules see the posted data and a refusal stops the save before any write.
	 *
	 * @return void
	 */
	public function testValueRulesRefuseBeforeAnythingIsWritten(): void {
		$rules = new class {
			/**
			 * What was checked.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $seen = [];

			/**
			 * Refuse every save.
			 *
			 * @param array<string, mixed> $data The save.
			 *
			 * @return void
			 */
			public function assertValid(array $data): void {
				$this->seen[] = $data;
				throw new InvalidArgumentException('out of bounds');
			}
		};
		$this->container->method('has')->willReturnCallback(
			static fn (string $id): bool => $id === SettingsService::VALUE_RULES
		);
		$this->container->method('get')->with(SettingsService::VALUE_RULES)->willReturn($rules);
		$this->appConfig->expects($this->never())->method('setValueString');
		$this->logger->expects($this->never())->method('info');

		try {
			$this->service->updateSettings(['register' => '9']);
			$this->fail('The refusal was swallowed');
		} catch (InvalidArgumentException $e) {
			$this->assertSame(expected: 'out of bounds', actual: $e->getMessage());
		}

		$this->assertSame(expected: [['register' => '9']], actual: $rules->seen);
	}//end testValueRulesRefuseBeforeAnythingIsWritten()

	/**
	 * The portal name is portaliq's, trimmed and capped at 255 characters.
	 *
	 * @return void
	 */
	public function testPortalNameIsTrimmedAndCapped(): void {
		$this->appConfig->expects($this->exactly(2))->method('getValueString')
			->with('portaliq', 'portalName', '')
			->willReturnOnConsecutiveCalls('  Mijn Zuiddrecht  ', str_repeat('é', 300));

		$this->assertSame(expected: 'Mijn Zuiddrecht', actual: $this->service->getPortalName());
		$this->assertSame(expected: str_repeat('é', 255), actual: $this->service->getPortalName());
	}//end testPortalNameIsTrimmedAndCapped()

	/**
	 * An unset decision_schema falls through to decidiq's `decision` schema, by application and slug.
	 *
	 * @return void
	 */
	public function testUnsetDecisionSchemaResolvesToDecidiqs(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$this->appManager->method('isInstalled')->with('decidiq')->willReturn(true);
		$mapper = new class {
			/**
			 * The lookups made.
			 *
			 * @var array<int, array<int, string>>
			 */
			public array $calls = [];

			/**
			 * Answer a schema with id 42.
			 *
			 * @param string $slug        The slug.
			 * @param string $application The owning app.
			 *
			 * @return object
			 */
			public function findByApplicationAndSlug(string $slug, string $application): object {
				$this->calls[] = [$slug, $application];
				return new class {
					/**
					 * The id.
					 *
					 * @return int
					 */
					public function getId(): int {
						return 42;
					}
				};
			}
		};
		$this->container->method('get')->with('OCA\\OpenRegister\\Db\\SchemaMapper')->willReturn($mapper);

		$this->assertSame(expected: '42', actual: $this->service->getConfigValue('decision_schema'));
		$this->assertSame(expected: [['decision', 'decidiq']], actual: $mapper->calls);
	}//end testUnsetDecisionSchemaResolvesToDecidiqs()

	/**
	 * Without decidiq the schema id is '' and OpenRegister is never asked.
	 *
	 * @return void
	 */
	public function testNoDecidiqAnswersEmpty(): void {
		$this->appManager->method('isInstalled')->with('decidiq')->willReturn(false);
		$this->container->expects($this->never())->method('get');

		$this->assertSame(expected: '', actual: $this->service->decidiqDecisionSchemaId());
	}//end testNoDecidiqAnswersEmpty()

	/**
	 * A mapper without the pair lookup, or one that finds nothing, answers ''.
	 *
	 * @return void
	 */
	public function testMapperWithoutLookupOrWithoutSchemaAnswersEmpty(): void {
		$this->appManager->method('isInstalled')->with('decidiq')->willReturn(true);
		$finder = new class {
			/**
			 * Find nothing.
			 *
			 * @param string $slug        The slug.
			 * @param string $application The owning app.
			 *
			 * @return null
			 */
			public function findByApplicationAndSlug(string $slug, string $application): ?object {
				return null;
			}
		};
		$this->container->method('get')->willReturnOnConsecutiveCalls(new stdClass(), $finder);
		$this->logger->expects($this->never())->method('debug');

		$this->assertSame(expected: '', actual: $this->service->decidiqDecisionSchemaId());
		$this->assertSame(expected: '', actual: $this->service->decidiqDecisionSchemaId());
	}//end testMapperWithoutLookupOrWithoutSchemaAnswersEmpty()

	/**
	 * A failing lookup is logged at debug with its message and answers ''.
	 *
	 * @return void
	 */
	public function testFailingLookupIsLoggedAndAnswersEmpty(): void {
		$this->appManager->method('isInstalled')->with('decidiq')->willReturn(true);
		$this->container->method('get')->willThrowException(new RuntimeException('no mapper'));
		$this->logger->expects($this->once())->method('debug')
			->with('Dossiq: decidiq\'s decision schema is unavailable', ['error' => 'no mapper']);

		$this->assertSame(expected: '', actual: $this->service->decidiqDecisionSchemaId());
	}//end testFailingLookupIsLoggedAndAnswersEmpty()

	/**
	 * KCC settings read their documented default, also when stored empty; a stored value wins.
	 *
	 * @return void
	 */
	public function testKccSettingsFallBackToTheirDefaults(): void {
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => match ($key) {
				'identification_method' => '',
				'max_zaken_voorblad' => '25',
				default => $default,
			}
		);

		$this->assertSame(expected: 'both', actual: $this->service->getKccConfigValue('identification_method'));
		$this->assertSame(expected: '25', actual: $this->service->getKccConfigValue('max_zaken_voorblad'));
		$this->assertSame(expected: '0.8', actual: $this->service->getKccConfigValue('identification_score_threshold'));
		$this->assertSame(expected: '', actual: $this->service->getKccConfigValue('not_a_kcc_key'));
	}//end testKccSettingsFallBackToTheirDefaults()

	/**
	 * WOO publication settings read OpenCatalogi's slugs by default; a stored value wins.
	 *
	 * @return void
	 */
	public function testWooPublicationSettingsFallBackToTheirDefaults(): void {
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => match ($key) {
				'woo_publication_schema' => '',
				'woo_publication_register' => 'woo',
				default => $default,
			}
		);

		$this->assertSame(expected: 'publication', actual: $this->service->getWooPublicationConfigValue('woo_publication_schema'));
		$this->assertSame(expected: 'woo', actual: $this->service->getWooPublicationConfigValue('woo_publication_register'));
		$this->assertSame(expected: 'collection', actual: $this->service->getWooPublicationConfigValue('woo_collection_schema'));
	}//end testWooPublicationSettingsFallBackToTheirDefaults()
}//end class
