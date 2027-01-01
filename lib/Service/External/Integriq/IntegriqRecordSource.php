<?php

/**
 * Dossiq IntegriqRecordSource.
 *
 * Reads records from one of integriq's registry property sources.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\External\Integriq
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\External\Integriq;

use OCA\Dossiq\Support\FleetAppId;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Throwable;
use UnexpectedValueException;

/**
 * Dossiq holds no registry HTTP client: integriq's property sources (BRK, WOZ,
 * ...) talk to the registries. This class reaches a source by class name at
 * runtime, so dossiq installs and runs without integriq.
 *
 * Every answer says whether the question was answered: a list of records, or
 * a reason string (integriq missing, the source missing, or unreachable).
 *
 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md#requirement-registry-lookups-go-through-integriq
 */
class IntegriqRecordSource {
	public const REASON_NOT_INSTALLED = 'integriq-not-installed';

	public const REASON_NO_SOURCE = 'integriq-source-missing';

	public const REASON_UNREACHABLE = 'transport-error';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container  The service container.
	 * @param IAppManager        $appManager The app manager.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
	) {
	}//end __construct()

	/**
	 * The records a search query finds, each resolved to its full record.
	 *
	 * @param string $source The source class relative to integriq's namespace.
	 * @param string $query  The free-text query the source understands.
	 *
	 * @return array<int,array<string,mixed>>|string The records, or the reason there is no answer.
	 *
	 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md#requirement-registry-lookups-go-through-integriq
	 */
	public function search(string $source, string $query): array|string {
		$provider = $this->provider(source: $source);
		if (is_string($provider) === true) {
			return $provider;
		}

		try {
			return self::resolved(provider: $provider, suggestions: $provider->suggest($query));
		} catch (Throwable) {
			return self::REASON_UNREACHABLE;
		}
	}//end search()

	/**
	 * Each suggestion's full record, in order; suggestions without an identifier are skipped.
	 * A suggestion that resolves to anything but a record makes the whole search unanswered.
	 *
	 * @param object                          $provider    The property source.
	 * @param array<int,array<string,string>> $suggestions What its suggest answered.
	 *
	 * @return array<int,array<string,mixed>> The records.
	 *
	 * @throws UnexpectedValueException When a suggestion resolves to no record.
	 */
	private static function resolved(object $provider, array $suggestions): array {
		$records = [];
		foreach ($suggestions as $suggestion) {
			$identifier = (string)($suggestion['identifier'] ?? '');
			if ($identifier === '') {
				continue;
			}

			$record = $provider->resolve($identifier);
			if (is_array($record) === false) {
				throw new UnexpectedValueException('The property source resolved "' . $identifier . '" to no record.');
			}

			$records[] = $record;
		}

		return $records;
	}//end resolved()

	/**
	 * One record by its registry identifier.
	 *
	 * @param string $source     The source class relative to integriq's namespace.
	 * @param string $identifier The record's identifier in the registry.
	 *
	 * @return array<string,mixed>|string The record, or the reason there is no answer.
	 *
	 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md#requirement-registry-lookups-go-through-integriq
	 */
	public function record(string $source, string $identifier): array|string {
		$provider = $this->provider(source: $source);
		if (is_string($provider) === true) {
			return $provider;
		}

		try {
			$record = $provider->resolve($identifier);
		} catch (Throwable) {
			return self::REASON_UNREACHABLE;
		}

		if (is_array($record) === false) {
			return self::REASON_UNREACHABLE;
		}

		return $record;
	}//end record()

	/**
	 * Integriq's property source, or the reason it cannot be reached.
	 *
	 * @param string $source The source class relative to integriq's namespace.
	 *
	 * @return object|string The source, or the reason.
	 */
	private function provider(string $source): object|string {
		if (FleetAppId::isInstalled(appManager: $this->appManager, canonical: 'integriq') === false) {
			return self::REASON_NOT_INSTALLED;
		}

		$provider = FleetAppId::getService(container: $this->container, canonical: 'integriq', relative: $source);
		if ($provider === null || method_exists($provider, 'suggest') === false || method_exists($provider, 'resolve') === false) {
			return self::REASON_NO_SOURCE;
		}

		return $provider;
	}//end provider()
}//end class
