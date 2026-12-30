<?php

/**
 * Dossiq: the accounts that hold an organisation role today.
 *
 * Reads the role assignments (`medewerkerRolToewijzing`): an account holds a
 * role on a day when an assignment names the role and the day falls in its
 * `validFrom`..`validUntil` window. decidiq's delegations name accounts
 * (decided 7 Dec 2026, option (b)), so a role's mandate is what its holders
 * hold there.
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
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Mandate;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers which accounts hold a role on a day.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
class RoleHolders {

	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settings Finds the assignment store.
	 * @param LoggerInterface $logger   Logs an assignment store that could not be read.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The accounts assigned the role on the day.
	 *
	 * @param array<int, string>     $roleKeys The role's id and name, as assignments may name it.
	 * @param DateTimeImmutable|null $day      The day; today when null.
	 *
	 * @return array<int, string> The accounts, each once.
	 *
	 * @throws RefusedException When the assignments could not be read (503): not knowing is not "nobody".
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function holdersOf(array $roleKeys, ?DateTimeImmutable $day=null): array {
		$source = $this->assignmentSource();
		if ($source === null) {
			return [];
		}

		$source['date'] = ($day ?? new DateTimeImmutable())->format('Y-m-d');

		$accounts = [];
		foreach (array_unique(array_filter($roleKeys, static fn (string $key): bool => $key !== '')) as $key) {
			array_push($accounts, ...$this->holdersFor(source: $source, key: $key));
		}

		return array_values(array_unique($accounts));
	}//end holdersOf()

	/**
	 * Where the role assignments live.
	 *
	 * @return array{objectService: object, register: string, schema: string}|null Null when not configured.
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	private function assignmentSource(): ?array {
		$objectService = $this->settings->getObjectService();
		$register      = (string)$this->settings->getConfigValue(key: 'register');
		$schema        = (string)$this->settings->getConfigValue(key: 'medewerker_rol_toewijzing_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return ['objectService' => $objectService, 'register' => $register, 'schema' => $schema];
	}//end assignmentSource()

	/**
	 * The accounts an assignment of the role key names on the source's day.
	 *
	 * @param array{objectService: object, register: string, schema: string, date: string} $source Where the assignments live.
	 * @param string                                                                        $key    The role's id or name.
	 *
	 * @return array<int, string> The accounts, in assignment order.
	 *
	 * @throws RefusedException When the assignments could not be read (503): not knowing is not "nobody".
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	private function holdersFor(array $source, string $key): array {
		$accounts = [];
		foreach ($this->assignmentsOf(source: $source, key: $key) as $row) {
			$account = (string)($row['userId'] ?? '');
			if ($account !== '' && (string)($row['roleId'] ?? '') === $key && $this->validOn(row: $row, date: $source['date']) === true) {
				$accounts[] = $account;
			}
		}

		return $accounts;
	}//end holdersFor()

	/**
	 * The assignments the store returns for the role key.
	 *
	 * @param array{objectService: object, register: string, schema: string, date: string} $source Where the assignments live.
	 * @param string                                                                        $key    The role's id or name.
	 *
	 * @return array<int, array<string, mixed>> The assignments as the store returned them.
	 *
	 * @throws RefusedException When the assignments could not be read (503): not knowing is not "nobody".
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	private function assignmentsOf(array $source, string $key): array {
		$where = $source;
		unset($where['date']);
		try {
			return $this->searchObjectsAsArrays(...$where, filters: ['roleId' => $key]);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq could not read the role assignments: ' . $e->getMessage(), ['app' => 'dossiq', 'role' => $key]);
			throw new RefusedException(
				rule: 'role-assignments-unreadable',
				sentence: 'The role assignments could not be read right now.',
				status: RefusedException::STATUS_INDETERMINATE,
				previous: $e,
			);
		}
	}//end assignmentsOf()

	/**
	 * Whether an assignment's window holds the day.
	 *
	 * @param array<string, mixed> $row  The assignment.
	 * @param string               $date The day, Y-m-d.
	 *
	 * @return bool
	 */
	private function validOn(array $row, string $date): bool {
		$from  = substr((string)($row['validFrom'] ?? ''), 0, 10);
		$until = substr((string)($row['validUntil'] ?? ''), 0, 10);

		return ($from === '' || $from <= $date) && ($until === '' || $until >= $date);
	}//end validOn()
}//end class
