<?php

/**
 * Dossiq ZGW Mapping Service
 *
 * Service for managing ZGW API mapping configuration stored in IAppConfig.
 * Each mapping defines how English OpenRegister properties translate to/from
 * Dutch ZGW API properties using Twig templates.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Service for managing ZGW API mapping configuration.
 *
 * Stores mapping configuration as JSON in IAppConfig under keys like
 * `zgw_mapping_zaak`, `zgw_mapping_zaaktype`, etc.
 *
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
class ZgwMappingService implements ZgwMappingServiceInterface {
	/**
	 * Prefix for ZGW mapping config keys in IAppConfig.
	 */
	private const CONFIG_PREFIX = 'zgw_mapping_';

	/**
	 * All known ZGW resource keys.
	 *
	 * THIS LIST IS THE `zgw_mapping_<key>` INVENTORY, and it must name exactly
	 * what `LoadDefaultZgwMappings::getDefaultMappings()` writes. Four entries
	 * did not: `zaaktype`, `resultaat`, `rol` and `besluit` were left behind by
	 * the Dutch-to-English vocabulary translation (#832), which renamed the
	 * repair step's keys to `caseType`, `result`, `role` and `decision`.
	 * `listMappings()` walks this list, so those four read back as null and the
	 * admin settings screen offered an operator four mappings that no longer
	 * exist while hiding four that do. ZgwResourceMapConsistencyTest holds the
	 * two lists together.
	 *
	 * @var string[]
	 */
	private const RESOURCE_KEYS = [
		'catalogus',
		'zaak',
		'caseType',
		'status',
		'statustype',
		'result',
		'resultaattype',
		'role',
		'roltype',
		'eigenschap',
		'decision',
		'besluittype',
		'informatieobjecttype',
		'zaaktypeinformatieobjecttype',
		'zaakeigenschap',
		'zaakinformatieobject',
		'zaakobject',
		'klantcontact',
		'besluitinformatieobject',
		'verzending',
		'applicatie',
		'enkelvoudiginformatieobject',
		'objectinformatieobject',
		'gebruiksrechten',
		'kanaal',
		'abonnement',
	];

	/**
	 * Constructor for the ZgwMappingService.
	 *
	 * @param IAppConfig $appConfig The app configuration service
	 * @param LoggerInterface $logger The logger interface
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the mapping configuration for a specific ZGW resource.
	 *
	 * @param string $resourceKey The ZGW resource key (e.g., 'zaak', 'zaaktype')
	 *
	 * @return array|null The mapping configuration or null if not found
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function getMapping(string $resourceKey): ?array {
		$json = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			self::CONFIG_PREFIX . $resourceKey,
			''
		);

		if ($json === '') {
			return null;
		}

		$config = json_decode($json, true);
		if ($config === null || is_array($config) === false) {
			return null;
		}

		return $config;
	}//end getMapping()

	/**
	 * Save the mapping configuration for a specific ZGW resource.
	 *
	 * @param string $resourceKey The ZGW resource key (e.g., 'zaak', 'zaaktype')
	 * @param array $config The mapping configuration
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function saveMapping(string $resourceKey, array $config): void {
		$json = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			self::CONFIG_PREFIX . $resourceKey,
			$json
		);

		$this->logger->info(
			'ZGW mapping saved',
			['resourceKey' => $resourceKey]
		);
	}//end saveMapping()

	/**
	 * List all ZGW mapping configurations.
	 *
	 * Returns an associative array keyed by resource key. Resources without
	 * a saved configuration will have null values.
	 *
	 * @return array<string, array|null>
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function listMappings(): array {
		$mappings = [];

		foreach (self::RESOURCE_KEYS as $key) {
			$mappings[$key] = $this->getMapping(resourceKey: $key);
		}

		return $mappings;
	}//end listMappings()

	/**
	 * Delete the mapping configuration for a specific ZGW resource.
	 *
	 * @param string $resourceKey The ZGW resource key (e.g., 'zaak', 'zaaktype')
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function deleteMapping(string $resourceKey): void {
		$configKey = self::CONFIG_PREFIX . $resourceKey;
		$this->appConfig->deleteKey(app: AppIdentity::APP_ID, key: $configKey);

		$this->logger->info(
			'ZGW mapping deleted',
			['resourceKey' => $resourceKey]
		);
	}//end deleteMapping()

	/**
	 * Get all known ZGW resource keys.
	 *
	 * @return string[]
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function getResourceKeys(): array {
		return self::RESOURCE_KEYS;
	}//end getResourceKeys()

	/**
	 * Check whether a mapping exists for a given resource.
	 *
	 * @param string $resourceKey The ZGW resource key
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function hasMapping(string $resourceKey): bool {
		return $this->getMapping(resourceKey: $resourceKey) !== null;
	}//end hasMapping()

	/**
	 * Reset a mapping to its default configuration.
	 *
	 * Loads the default from the defaults array and saves it.
	 *
	 * @param string $resourceKey The ZGW resource key
	 * @param array $defaults The default mapping configurations
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function resetToDefault(string $resourceKey, array $defaults): void {
		if (isset($defaults[$resourceKey]) === true) {
			$this->saveMapping(resourceKey: $resourceKey, config: $defaults[$resourceKey]);
			$this->logger->info(
				'ZGW mapping reset to default',
				['resourceKey' => $resourceKey]
			);
		}
	}//end resetToDefault()
}//end class
