<?php

/**
 * Dossiq Belplan Routing Service.
 *
 * Datagedreven inbound-telephony routing: resolves the active belplan for a
 * dialed number, maps a keuzemenu selection to a vaardigheid, and picks the
 * available specialist with the shortest wachtrij. When every specialist is
 * busy beyond the configured thresholds it overflows to a generalist with an
 * escalatie-flag.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T06
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\BelplanRoutingServiceInterface;
use OCA\Dossiq\Service\Support\CastArray;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Override;

/**
 * Routes inbound calls onto available specialists per belplan.
 *
 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T06
 */
class BelplanRoutingService implements BelplanRoutingServiceInterface {
	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The settings service.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolve the active belplan for a dialed phone number.
	 *
	 * @param string $phoneNumber The dialed number.
	 *
	 * @return array<string, mixed>|null The belplan record, or null when none matches.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T06
	 */
	public function getActiveBelplan(string $phoneNumber): ?array {
		$phoneNumber = trim($phoneNumber);
		if ($phoneNumber === '') {
			return null;
		}

		foreach ($this->loadBelplannen() as $belplan) {
			if (($belplan['isActive'] ?? true) !== true) {
				continue;
			}

			$triggers = (array)($belplan['triggerNumber'] ?? []);
			if (in_array($phoneNumber, array_map('strval', $triggers), true) === true) {
				return $belplan;
			}
		}

		return null;
	}//end getActiveBelplan()

	/**
	 * Route a call to the best specialist, applying overflow rules.
	 *
	 * @param string $phoneNumber The dialed number.
	 * @param string $menuSelection The keuzemenu selection (e.g. "Omgevingsvergunningen").
	 *
	 * @return array{destinationSpecialistId: ?string, vaardigheid: string, escalatieFlag: bool, estimatedWaitTime: int, fallbackRol: ?string}
	 *
	 * @throws RuntimeException When no belplan matches the dialed number.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T06
	 */
	#[Override]
	public function routeCall(string $phoneNumber, string $menuSelection): array {
		$belplan = $this->getActiveBelplan(phoneNumber: $phoneNumber);
		if ($belplan === null) {
			throw new RuntimeException('No active belplan for number');
		}

		$vaardigheid = $this->resolveVaardigheid(belplan: $belplan, menuSelection: $menuSelection);
		// The plan routes to every specialist with the skill, so the agent
		// routing the call reads the availability past their RBAC (within the
		// organisation), as the plans themselves are read in loadBelplannen().
		$specialists = $this->availability(vaardigheid: $vaardigheid, pastReadRules: true);

		$available = self::availableByQueue(specialists: $specialists);

		$overflow = $this->overflowConfig(belplan: $belplan);

		if (empty($available) === true || (int)($available[0]['currentQueueLength'] ?? 0) > $overflow['wachtrij']) {
			// All busy or queue too long → overflow to generalist with escalatie.
			$waitTime = $this->estimateWait(specialists: $specialists);
			return self::overflowRoute(vaardigheid: $vaardigheid, overflow: ['waitTime' => $waitTime, 'fallbackRol' => $overflow['fallbackRol']]);
		}

		return self::chosenRoute(chosen: $available[0], vaardigheid: $vaardigheid);
	}//end routeCall()

	/**
	 * The available specialists, shortest queue first.
	 *
	 * @param array<int, array<string, mixed>> $specialists The availability records.
	 *
	 * @return array<int, array<string, mixed>> The available ones, by queue length.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T06
	 */
	private static function availableByQueue(array $specialists): array {
		$available = array_values(array_filter($specialists, static function (array $specialist): bool {
			return (($specialist['status'] ?? '') === 'beschikbaar');
		}));

		usort(
			$available,
			static function (array $a, array $b): int {
				return ((int)($a['currentQueueLength'] ?? 0) <=> (int)($b['currentQueueLength'] ?? 0));
			}
		);

		return $available;
	}//end availableByQueue()

	/**
	 * The route of a call that overflows to a generalist, with escalatie.
	 *
	 * @param string                                        $vaardigheid The resolved vaardigheid.
	 * @param array{waitTime: int, fallbackRol: string|null} $overflow    The estimated wait and the overflow's fallback role.
	 *
	 * @return array{destinationSpecialistId: ?string, vaardigheid: string, escalatieFlag: bool, estimatedWaitTime: int, fallbackRol: ?string}
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T06
	 */
	private static function overflowRoute(string $vaardigheid, array $overflow): array {
		return [
			'destinationSpecialistId' => null,
			'vaardigheid' => $vaardigheid,
			'escalatieFlag' => true,
			'estimatedWaitTime' => $overflow['waitTime'],
			'fallbackRol' => $overflow['fallbackRol'],
		];
	}//end overflowRoute()

	/**
	 * The route of a call to the chosen specialist.
	 *
	 * @param array<string, mixed> $chosen      The specialist with the shortest queue.
	 * @param string               $vaardigheid The resolved vaardigheid.
	 *
	 * @return array{destinationSpecialistId: ?string, vaardigheid: string, escalatieFlag: bool, estimatedWaitTime: int, fallbackRol: ?string}
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T06
	 */
	private static function chosenRoute(array $chosen, string $vaardigheid): array {
		return [
			'destinationSpecialistId' => (string)($chosen['employeeId'] ?? ''),
			'vaardigheid' => $vaardigheid,
			'escalatieFlag' => false,
			'estimatedWaitTime' => ((int)($chosen['currentQueueLength'] ?? 0) * (int)($chosen['averageHandlingDuration'] ?? 0)),
			'fallbackRol' => null,
		];
	}//end chosenRoute()

	/**
	 * Fetch specialist availability records for a vaardigheid.
	 *
	 * @param string $vaardigheid The vaardigheid / expertise code, empty for all.
	 *
	 * @return array<int, array<string, mixed>> The availability records.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T06
	 */
	#[Override]
	public function getSpecialistBeschikbaarheid(string $vaardigheid = ''): array {
		return $this->availability(vaardigheid: $vaardigheid, pastReadRules: false);
	}//end getSpecialistBeschikbaarheid()

	/**
	 * The availability records for a vaardigheid, read with or past the caller's RBAC.
	 *
	 * @param string $vaardigheid   The vaardigheid / expertise code, empty for all.
	 * @param bool   $pastReadRules Whether to read past the caller's RBAC (routing only), within the organisation.
	 *
	 * @return array<int, array<string, mixed>> The availability records.
	 */
	private function availability(string $vaardigheid, bool $pastReadRules): array {
		$target = $this->availabilityTarget();
		if ($target === null) {
			return [];
		}

		return $this->withExpertise(results: $this->availabilityRows(target: $target, pastReadRules: $pastReadRules), vaardigheid: $vaardigheid);
	}//end availability()

	/**
	 * Where the availability records live, or null when OpenRegister, the register or the schema is missing.
	 *
	 * @return array{objectService: object, register: string, schema: string}|null The target.
	 */
	private function availabilityTarget(): array|null {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('specialist_beschikbaarheid_schema');
		if ($register === '' || $schema === '') {
			return null;
		}

		return ['objectService' => $objectService, 'register' => $register, 'schema' => $schema];
	}//end availabilityTarget()

	/**
	 * Read the availability records, with or past the caller's RBAC; a failed read is logged and reads as none.
	 *
	 * @param array{objectService: object, register: string, schema: string} $target        Where the records live.
	 * @param bool                                                           $pastReadRules Whether to read past the caller's RBAC.
	 *
	 * @return array<int, mixed> The search results.
	 */
	private function availabilityRows(array $target, bool $pastReadRules): array {
		[$objects, $register, $schema, $filters] = [$target['objectService'], $target['register'], $target['schema'], ['_limit' => 200]];
		try {
			if ($pastReadRules === true) {
				return $this->searchObjectsAsArraysPastReadRules(objectService: $objects, register: $register, schema: $schema, filters: $filters);
			}

			return $this->searchObjectsAsArrays(objectService: $objects, register: $register, schema: $schema, filters: $filters);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: failed to fetch specialist beschikbaarheid: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID],
			);
			return [];
		}
	}//end availabilityRows()

	/**
	 * The availability records, kept only when they list the vaardigheid (all of them for an empty one).
	 *
	 * @param mixed  $results     The search results.
	 * @param string $vaardigheid The vaardigheid / expertise code, empty for all.
	 *
	 * @return array<int, array<string, mixed>> The availability records.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T06
	 */
	private function withExpertise(mixed $results, string $vaardigheid): array {
		$records = [];
		foreach ((array)$results as $result) {
			$record = $this->toArray(result: $result);
			if ($vaardigheid !== '') {
				$expertises = array_map('strval', (array)($record['expertises'] ?? []));
				if (in_array($vaardigheid, $expertises, true) === false) {
					continue;
				}
			}

			$records[] = $record;
		}

		return $records;
	}//end withExpertise()

	/**
	 * Map a keuzemenu selection onto a vaardigheid via belplan routing steps.
	 *
	 * @param array<string, mixed> $belplan The belplan record.
	 * @param string $menuSelection The menu selection.
	 *
	 * @return string The resolved vaardigheid (lowercased selection fallback).
	 */
	private function resolveVaardigheid(array $belplan, string $menuSelection): string {
		$normalized = strtolower(trim($menuSelection));

		foreach ((array)($belplan['routingSteps'] ?? []) as $step) {
			if (($step['type'] ?? '') !== 'vaardigheid_match') {
				continue;
			}

			$map = (array)($step['zaaktype_to_vaardigheid'] ?? []);
			foreach ($map as $caseType => $vaardigheid) {
				if (strtolower((string)$caseType) === $normalized) {
					return (string)$vaardigheid;
				}
			}

			// Also allow the selection itself to be a vaardigheid value.
			if (in_array($normalized, array_map('strtolower', array_map('strval', $map)), true) === true) {
				return $normalized;
			}
		}

		return $normalized;
	}//end resolveVaardigheid()

	/**
	 * Read overflow thresholds, preferring per-belplan values then global config.
	 *
	 * @param array<string, mixed> $belplan The belplan record.
	 *
	 * @return array{wachttijd: int, wachtrij: int, fallbackRol: string}
	 */
	private function overflowConfig(array $belplan): array {
		$wachttijd = (int)$this->settingsService->getKccConfigValue('belplan_overflow_threshold_wachttijd');
		$queue = (int)$this->settingsService->getKccConfigValue('belplan_overflow_threshold_wachtrij_lengte');
		$fallbackRole = 'generalist';

		foreach ((array)($belplan['routingSteps'] ?? []) as $step) {
			if (($step['type'] ?? '') === 'wachtrij_overflow') {
				$wachttijd = (int)($step['threshold_wachttijd_sec'] ?? $wachttijd);
				$fallbackRole = (string)($step['fallback_rol'] ?? $fallbackRole);
			}
		}

		return ['wachttijd' => $wachttijd, 'wachtrij' => $queue, 'fallbackRol' => $fallbackRole];
	}//end overflowConfig()

	/**
	 * Estimate the wait time across a set of specialists.
	 *
	 * @param array<int, array<string, mixed>> $specialists The availability records.
	 *
	 * @return int Estimated wait time in seconds.
	 */
	private function estimateWait(array $specialists): int {
		if (empty($specialists) === true) {
			return 0;
		}

		$totalQueue = 0;
		$totalDur = 0;
		foreach ($specialists as $specialist) {
			$totalQueue += (int)($specialist['currentQueueLength'] ?? 0);
			$totalDur += (int)($specialist['averageHandlingDuration'] ?? 0);
		}

		$avgDur = (int)($totalDur / max(1, count($specialists)));
		return ($totalQueue * $avgDur);
	}//end estimateWait()

	/**
	 * Load all belplan records, for routing only.
	 *
	 * @return array<int, array<string, mixed>> The belplan records.
	 */
	private function loadBelplannen(): array {
		$source = $this->belplanSource();
		if ($source === null) {
			return [];
		}

		// Belplannen are configuration, not personal data, and routing a call
		// needs every active plan: read past the caller's RBAC (the agent who
		// routes holds no read grant on belplan), within the organisation.
		[$objectService, $register, $schema] = $source;
		try {
			$results = $this->searchObjectsAsArraysPastReadRules(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				filters: ['_limit' => 200]
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: failed to load belplannen: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID],
			);
			return [];
		}

		return $this->belplanRecords(results: $results);
	}//end loadBelplannen()

	/**
	 * The object service, register and belplan schema, when all are configured.
	 *
	 * @return array{0: object, 1: string, 2: string}|null Null when one is missing.
	 */
	private function belplanSource(): array|null {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('belplan_schema');
		if ($register === '' || $schema === '') {
			return null;
		}

		return [$objectService, $register, $schema];
	}//end belplanSource()

	/**
	 * Every belplan search result as a plain array.
	 *
	 * @param mixed $results The search results.
	 *
	 * @return array<int, array<string, mixed>> The belplan records.
	 */
	private function belplanRecords(mixed $results): array {
		$records = [];
		foreach ((array)$results as $result) {
			$records[] = $this->toArray(result: $result);
		}

		return $records;
	}//end belplanRecords()

	/**
	 * Normalise an ObjectService result into a plain array.
	 *
	 * @param mixed $result The ObjectService result.
	 *
	 * @return array<string, mixed> The normalised record.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function toArray($result): array {
		return (new CastArray())->toArray(value: $result);
	}//end toArray()
}//end class
