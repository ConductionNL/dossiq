<?php

/**
 * Hands a role's open mandate escalations to whoever holds the role today.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Mandate
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Mandate;

use DateTimeImmutable;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * An open escalation routed under one of a role's mandates to somebody who no longer holds the
 * role goes to the role's current holder, primair first, keeping the holder it had.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */
class EscalationHandover {
	use SearchesObjects;

	/**
	 * The order in which assignment types hold a role.
	 *
	 * @var array<string, int>
	 */
	private const RANK = ['primair' => 0, 'observer' => 1, 'tijdelijk' => 2];

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settings The register configuration.
	 * @param LoggerInterface $logger   The logger.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Hand the open escalations of a role to whoever holds it today.
	 *
	 * Nothing moves when nobody holds the role today: an escalation is not routed to an empty seat.
	 *
	 * @param string $roleId The role whose assignments changed.
	 *
	 * @return int Number of rerouted escalations.
	 *
	 * @throws Throwable When the assignments, mandates or escalations could not be read.
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
	 */
	public function rerouteForRole(string $roleId): int {
		$store = $this->store();
		if ($store === null || $roleId === '') {
			return 0;
		}

		[$objectService, $register, $schema] = $store;
		$holders    = $this->holdersToday(objectService: $objectService, register: $register, roleId: $roleId);
		$mandateIds = $this->mandatesOf(objectService: $objectService, register: $register, roleId: $roleId);
		if ($holders === [] || $mandateIds === []) {
			return 0;
		}

		$open  = $this->rows(
			objectService: $objectService,
			register: $register,
			configKey: 'mandaat_escalatie_schema',
			filters: ['status' => 'open']
		);
		$moved = 0;
		foreach ($open as $row) {
			if ($this->isStale(row: $row, mandateIds: $mandateIds, holders: $holders) === true
				&& $this->moveTo(objectService: $objectService, target: [$register, $schema], row: $row, holder: $holders[0]) === true
			) {
				$moved++;
			}
		}

		return $moved;
	}//end rerouteForRole()

	/**
	 * The object service, register and escalation schema, or null when any is missing.
	 *
	 * @return array{0: object, 1: string, 2: string}|null
	 */
	private function store(): ?array {
		$objectService = $this->settings->getObjectService();
		$register      = (string)$this->settings->getConfigValue('register');
		$schema        = (string)$this->settings->getConfigValue('mandaat_escalatie_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return [$objectService, $register, $schema];
	}//end store()

	/**
	 * Whether an escalation is open under one of the role's mandates with somebody who no longer holds it.
	 *
	 * @param array<string, mixed> $row        The escalation.
	 * @param array<int, string>   $mandateIds The role's mandates.
	 * @param array<int, string>   $holders    Today's holders.
	 *
	 * @return bool
	 */
	private function isStale(array $row, array $mandateIds, array $holders): bool {
		return (string)($row['status'] ?? '') === 'open'
			&& in_array((string)($row['targetMandateId'] ?? ''), $mandateIds, true) === true
			&& in_array((string)($row['targetUserId'] ?? ''), $holders, true) === false;
	}//end isStale()

	/**
	 * Point one escalation at the new holder, keeping the one it had; whether it saved.
	 *
	 * @param object               $objectService The object service.
	 * @param array{0: string, 1: string} $target The register and the escalation schema.
	 * @param array<string, mixed> $row           The escalation.
	 * @param string               $holder        The new holder.
	 *
	 * @return bool
	 */
	private function moveTo(object $objectService, array $target, array $row, string $holder): bool {
		$row['previousTargetUserId'] = (string)($row['targetUserId'] ?? '');
		$row['targetUserId']         = $holder;
		try {
			$this->saveObjectAsArray(objectService: $objectService, register: $target[0], schema: $target[1], object: $row);
		} catch (Throwable $e) {
			$this->logger->warning('Mandaat reroute failed', ['id' => $row['id'] ?? '', 'error' => $e->getMessage()]);
			return false;
		}

		return true;
	}//end moveTo()

	/**
	 * The accounts that hold the role today, primair first.
	 *
	 * @param object $objectService The object service.
	 * @param string $register      The register.
	 * @param string $roleId        The role.
	 *
	 * @return array<int, string>
	 */
	private function holdersToday(object $objectService, string $register, string $roleId): array {
		$today       = (new DateTimeImmutable())->format('Y-m-d');
		$assignments = $this->rows(
			objectService: $objectService,
			register: $register,
			configKey: 'medewerker_rol_toewijzing_schema',
			filters: ['roleId' => $roleId]
		);
		usort(
			$assignments,
			static fn (array $one, array $other): int => (self::RANK[(string)($one['allocationType'] ?? 'primair')] ?? 99)
				<=> (self::RANK[(string)($other['allocationType'] ?? 'primair')] ?? 99)
		);

		$holders = [];
		foreach ($assignments as $assignment) {
			$from  = substr((string)($assignment['validFrom'] ?? ''), 0, 10);
			$until = substr((string)($assignment['validUntil'] ?? ''), 0, 10);
			if (($from === '' || $from <= $today) && ($until === '' || $until >= $today)) {
				$holders[] = (string)($assignment['userId'] ?? '');
			}
		}

		return array_values(array_unique(array_filter($holders, static fn (string $userId): bool => $userId !== '')));
	}//end holdersToday()

	/**
	 * The ids of the active mandates the role holds.
	 *
	 * @param object $objectService The object service.
	 * @param string $register      The register.
	 * @param string $roleId        The role.
	 *
	 * @return array<int, string>
	 */
	private function mandatesOf(object $objectService, string $register, string $roleId): array {
		$ids = [];
		$mandates = $this->rows(objectService: $objectService, register: $register, configKey: 'mandaat_schema', filters: ['status' => 'active']);
		foreach ($mandates as $mandate) {
			if ((string)($mandate['mandateeRole'] ?? '') === $roleId && (string)($mandate['id'] ?? '') !== '') {
				$ids[] = (string)$mandate['id'];
			}
		}

		return $ids;
	}//end mandatesOf()

	/**
	 * The rows of a configured schema; none when it is unconfigured.
	 *
	 * A failed read throws: not knowing who holds a role is not "nobody holds it".
	 *
	 * @param object               $objectService The object service.
	 * @param string               $register      The register.
	 * @param string               $configKey     The schema's config key.
	 * @param array<string, mixed> $filters       The filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(object $objectService, string $register, string $configKey, array $filters): array {
		$schema = (string)$this->settings->getConfigValue($configKey);
		if ($schema === '') {
			return [];
		}

		return $this->searchObjectsAsArrays(objectService: $objectService, register: $register, schema: $schema, filters: $filters);
	}//end rows()
}//end class
