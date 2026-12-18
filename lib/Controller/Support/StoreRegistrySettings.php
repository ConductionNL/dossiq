<?php

/**
 * Dossiq StoreRegistrySettings
 *
 * Reads and saves the store registry connection, never handing out the token.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dossiq-store-surface/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\ConfiguredRegistryServiceInterface;
use OCP\IAppConfig;

/**
 * The store registry connection in the app config.
 *
 * @spec openspec/specs/dossiq-store-surface/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class StoreRegistrySettings {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig                         $appConfig App config store holding the registry connection.
	 * @param ConfiguredRegistryServiceInterface $registry  Records the Store card's status.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ConfiguredRegistryServiceInterface $registry,
	) {
	}//end __construct()

	/**
	 * Read the registry connection.
	 *
	 * Reports WHETHER a token is set and never what it is. A settings form that
	 * round-trips a credential through the browser has published it to every
	 * extension the administrator happens to be running.
	 *
	 * @return array{registryUrl: string, registryRegister: string, registryTokenSet: bool} The connection, minus the token value.
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function read(): array {
		return [
			'registryUrl' => $this->appConfig->getValueString(AppIdentity::APP_ID, 'registry_url', ''),
			'registryRegister' => $this->appConfig->getValueString(
				AppIdentity::APP_ID,
				'registry_register',
				'dossiq'
			),
			'registryTokenSet' => trim(
				$this->appConfig->getValueString(AppIdentity::APP_ID, 'registry_token', '')
			) !== '',
		];
	}//end read()

	/**
	 * Save the registry connection.
	 *
	 * An EMPTY token leaves the stored one untouched. The form cannot show the
	 * current token, so it posts an empty field whenever the administrator did
	 * not retype it — treating that as "clear the credential" would silently
	 * disconnect the store on every unrelated edit to the URL.
	 *
	 * @param mixed $url      The posted registry URL; a non-string leaves the stored one.
	 * @param mixed $register The posted register; a non-string or empty one leaves the stored one.
	 * @param mixed $token    The posted token; a non-string or empty one leaves the stored one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function save(mixed $url, mixed $register, mixed $token): void {
		if (is_string($url) === true) {
			$this->appConfig->setValueString(AppIdentity::APP_ID, 'registry_url', trim($url));
		}

		if (is_string($register) === true && trim($register) !== '') {
			$this->appConfig->setValueString(AppIdentity::APP_ID, 'registry_register', trim($register));
		}

		if (is_string($token) === true && trim($token) !== '') {
			$this->appConfig->setValueString(AppIdentity::APP_ID, 'registry_token', trim($token));
		}

		// The Store card on the Integrations page reads what was just saved.
		// The registry URL is the whole requirement: a registry with no address
		// is a Store that resolves nothing, whatever else is filled in.
		$this->registry->recordStoreStatus(
			registryUrl: trim($this->appConfig->getValueString(AppIdentity::APP_ID, 'registry_url', ''))
		);
	}//end save()
}//end class
