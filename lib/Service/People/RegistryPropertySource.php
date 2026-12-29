<?php

/**
 * One record from a base registry through integriq's property sources.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\People
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-10-registry-backed-fields-take-over-the-fixed-slots/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\People;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Asks integriq's property-source resolver for a record by its identifier.
 *
 * Dossiq does not depend on integriq: without it, for an unknown provider, an
 * unreachable registry or any failure, the answer is null and the caller keeps
 * its own way of looking the record up (dossiq#3188 part 3).
 *
 * @spec openspec/changes/archive/2026-12-10-registry-backed-fields-take-over-the-fixed-slots/tasks.md
 */
class RegistryPropertySource {

	/**
	 * integriq's resolver, by name, so dossiq loads without integriq.
	 */
	public const RESOLVER = 'OCA\\Integriq\\PropertySource\\PropertySourceResolverInterface';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Where integriq's resolver lives when it is installed.
	 * @param LoggerInterface    $logger    Records a resolve that failed.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The record the registry holds under an identifier, or null.
	 *
	 * @param string $provider   integriq's provider id, such as `kvk`.
	 * @param string $identifier The registry's own identifier.
	 *
	 * @return array<string, mixed>|null The record as the registry holds it.
	 *
	 * @spec openspec/changes/archive/2026-12-10-registry-backed-fields-take-over-the-fixed-slots/tasks.md
	 */
	public function record(string $provider, string $identifier): ?array {
		$resolved = $this->resolved(provider: $provider, identifier: $identifier);
		if ($resolved === null) {
			return null;
		}

		return $this->valueOf(resolved: $resolved);
	}//end record()

	/**
	 * Ask integriq's resolver for the record; null when integriq is absent, fails or cannot reach the registry.
	 *
	 * @param string $provider   integriq's provider id.
	 * @param string $identifier The registry's own identifier.
	 *
	 * @return object|null
	 */
	private function resolved(string $provider, string $identifier): object|null {
		// No has() gate: an app container answers false for a service another app
		// registers (Nextcloud's DIContainer::has() does not look in other apps'
		// containers), while get() does resolve it. The gate kept integriq out.
		if (interface_exists(self::RESOLVER) === false) {
			return null;
		}

		$resolved = $this->asked(provider: $provider, identifier: $identifier);
		if ($resolved === null || (method_exists($resolved, 'isUnreachable') === true && $resolved->isUnreachable() === true)) {
			return null;
		}

		return $resolved;
	}//end resolved()

	/**
	 * Call the resolver; null when it throws.
	 *
	 * @param string $provider   integriq's provider id.
	 * @param string $identifier The registry's own identifier.
	 *
	 * @return object|null
	 */
	private function asked(string $provider, string $identifier): object|null {
		try {
			return $this->container->get(self::RESOLVER)->resolve($provider, $identifier);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: integriq could not resolve a registry record, so the lookup answers without it',
				['provider' => $provider, 'exception' => $e->getMessage()]
			);
			return null;
		}
	}//end asked()

	/**
	 * The non-empty record value a resolved answer carries.
	 *
	 * @param object $resolved The resolver's answer.
	 *
	 * @return array<string, mixed>|null
	 */
	private function valueOf(object $resolved): array|null {
		if (method_exists($resolved, 'toArray') === false) {
			return null;
		}

		$value = ($resolved->toArray()['value'] ?? null);
		if (is_array($value) === false || $value === []) {
			return null;
		}

		return $value;
	}//end valueOf()
}//end class
