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
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * An open escalation routed under one of a role's mandates to somebody who no longer holds the
 * role goes to the role's current holder, primair first, keeping the holder it had.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */
class EscalationHandover {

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
		$reader = $this->reader();
		if ($reader === null || $roleId === '') {
			return 0;
		}

		$seat = $this->seatOf(reader: $reader, roleId: $roleId);
		if ($seat === null) {
			return 0;
		}

		return $this->moveStale(reader: $reader, seat: $seat);
	}//end rerouteForRole()

	/**
	 * The register reader, or null when there is no object service or register.
	 *
	 * @return RegisterReader|null
	 */
	private function reader(): ?RegisterReader {
		$objectService = $this->settings->getObjectService();
		$register      = (string)$this->settings->getConfigValue('register');
		if ($objectService === null || $register === '') {
			return null;
		}

		return new RegisterReader(settings: $this->settings, objectService: $objectService, register: $register);
	}//end reader()

	/**
	 * The role's seat, or null when nobody holds it today or it holds no mandate.
	 *
	 * @param RegisterReader $reader The register.
	 * @param string         $roleId The role.
	 *
	 * @return RoleSeat|null
	 */
	private function seatOf(RegisterReader $reader, string $roleId): ?RoleSeat {
		$holders    = $this->holdersToday(reader: $reader, roleId: $roleId);
		$mandateIds = $this->mandatesOf(reader: $reader, roleId: $roleId);
		if ($holders === [] || $mandateIds === []) {
			return null;
		}

		return new RoleSeat(holders: $holders, mandateIds: $mandateIds);
	}//end seatOf()

	/**
	 * Point every stale open escalation at the seat's holder; how many saved.
	 *
	 * @param RegisterReader $reader The register.
	 * @param RoleSeat       $seat   The role's seat.
	 *
	 * @return int
	 */
	private function moveStale(RegisterReader $reader, RoleSeat $seat): int {
		$moved = 0;
		foreach ($reader->rows(configKey: 'mandaat_escalatie_schema', filters: ['status' => 'open']) as $row) {
			if ($seat->isStale(row: $row) === true && $this->moveTo(reader: $reader, row: $seat->retarget(row: $row)) === true) {
				$moved++;
			}
		}

		return $moved;
	}//end moveStale()

	/**
	 * Save one rerouted escalation; whether it saved.
	 *
	 * @param RegisterReader       $reader The register.
	 * @param array<string, mixed> $row    The escalation, already retargeted.
	 *
	 * @return bool
	 */
	private function moveTo(RegisterReader $reader, array $row): bool {
		try {
			$reader->save(configKey: 'mandaat_escalatie_schema', row: $row);
		} catch (Throwable $e) {
			$this->logger->warning('Mandaat reroute failed', ['id' => $row['id'] ?? '', 'error' => $e->getMessage()]);
			return false;
		}

		return true;
	}//end moveTo()

	/**
	 * The accounts that hold the role today, primair first.
	 *
	 * @param RegisterReader $reader The register.
	 * @param string         $roleId The role.
	 *
	 * @return array<int, string>
	 */
	private function holdersToday(RegisterReader $reader, string $roleId): array {
		$today       = (new DateTimeImmutable())->format('Y-m-d');
		$assignments = $reader->rows(configKey: 'medewerker_rol_toewijzing_schema', filters: ['roleId' => $roleId]);
		usort($assignments, static fn (array $one, array $other): int => self::rank(assignment: $one) <=> self::rank(assignment: $other));

		$holders = [];
		foreach ($assignments as $assignment) {
			$userId = (string)($assignment['userId'] ?? '');
			if ($userId !== '' && self::heldOn(assignment: $assignment, day: $today) === true) {
				$holders[] = $userId;
			}
		}

		return array_values(array_unique($holders));
	}//end holdersToday()

	/**
	 * Where an assignment's type puts it among the holders.
	 *
	 * @param array<string, mixed> $assignment The assignment.
	 *
	 * @return int
	 */
	private static function rank(array $assignment): int {
		return self::RANK[(string)($assignment['allocationType'] ?? 'primair')] ?? 99;
	}//end rank()

	/**
	 * Whether an assignment's window holds the day.
	 *
	 * @param array<string, mixed> $assignment The assignment.
	 * @param string               $day        The day, Y-m-d.
	 *
	 * @return bool
	 */
	private static function heldOn(array $assignment, string $day): bool {
		$from  = substr((string)($assignment['validFrom'] ?? ''), 0, 10);
		$until = substr((string)($assignment['validUntil'] ?? ''), 0, 10);

		return ($from === '' || $from <= $day) && ($until === '' || $until >= $day);
	}//end heldOn()

	/**
	 * The ids of the active mandates the role holds.
	 *
	 * @param RegisterReader $reader The register.
	 * @param string         $roleId The role.
	 *
	 * @return array<int, string>
	 */
	private function mandatesOf(RegisterReader $reader, string $roleId): array {
		$ids = [];
		foreach ($reader->rows(configKey: 'mandaat_schema', filters: ['status' => 'active']) as $mandate) {
			if ((string)($mandate['mandateeRole'] ?? '') === $roleId && (string)($mandate['id'] ?? '') !== '') {
				$ids[] = (string)$mandate['id'];
			}
		}

		return $ids;
	}//end mandatesOf()
}//end class
