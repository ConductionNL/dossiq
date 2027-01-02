<?php

/**
 * Dossiq AccruingAmountSettler.
 *
 * Settles an amount that OpenRegister accrues as a stored calculation (a
 * daily penalty, a late fee, interest): it writes the day accrual stopped
 * and the new status, lets OpenRegister re-materialise the accrued amount on
 * that save, and locks the materialised amount into the definitive field.
 * The arithmetic is configuration on the schema (`graduated` over
 * `rateBands`); this class only stops the clock (ADR-118 C16).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Money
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
 * @spec openspec/specs/accruing-amount/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Money;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\AccruingAmountSettlerInterface;
use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use RuntimeException;
use Override;

/**
 * Stops an accruing amount and locks what it reached.
 *
 * @spec openspec/specs/accruing-amount/spec.md
 */
class AccruingAmountSettler implements AccruingAmountSettlerInterface {
	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService    $settingsService Settings (object service, register, schema keys).
	 * @param CaseDateNormaliser $dates           The administered calendar day of a moment.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly CaseDateNormaliser $dates,
	) {
	}//end __construct()

	/**
	 * Stop the accrual on a day, set the status, and lock the accrued amount.
	 *
	 * @param string                 $schemaConfigKey The app config key naming the schema.
	 * @param string                 $id              The object id.
	 * @param string                 $status          The status the object moves to.
	 * @param array<string, mixed> $options Optional `stopAt` (DateTimeImmutable, now when absent), `amountField` (default
	 *                                  cumulativeAmount) and `lockField` (default definitiveAmount).
	 *
	 * @return array<string, mixed>|null The settled object, or null when it does not exist.
	 *
	 * @throws RuntimeException When the store is not configured or a save fails.
	 *
	 * @spec openspec/specs/accruing-amount/spec.md
	 */
	#[Override]
	public function settle(
		string $schemaConfigKey,
		string $id,
		string $status,
		array $options = [],
	): ?array {
		return $this->settled(
			store: $this->storeFor(schemaConfigKey: $schemaConfigKey),
			settlement: self::withDefaults(settlement: ['id' => $id, 'status' => $status] + $options)
		);
	}//end settle()

	/**
	 * A settlement with the option defaults filled in where an option is absent or null.
	 *
	 * @param array<string, mixed> $settlement The `id`, `status` and the caller's options.
	 *
	 * @return array<string, mixed> The settlement with `stopAt`, `amountField` and `lockField` set.
	 */
	private static function withDefaults(array $settlement): array {
		$given = array_filter($settlement, static fn (mixed $value): bool => $value !== null);

		return $given + ['stopAt' => null, 'amountField' => 'cumulativeAmount', 'lockField' => 'definitiveAmount'];
	}//end withDefaults()

	/**
	 * Stop the stored object's accrual, set its status and lock the accrued amount.
	 *
	 * @param array{0: object, 1: string, 2: string} $store      The object service, register and schema.
	 * @param array<string, mixed>                   $settlement The object `id`, the `status` it moves to, the `stopAt`
	 *                                                           moment (now when null), the `amountField` and the `lockField`.
	 *
	 * @return array<string, mixed>|null The settled object, or null when it does not exist.
	 *
	 * @throws RuntimeException When a save fails.
	 */
	private function settled(array $store, array $settlement): ?array {
		[$objectService, $register, $schema] = $store;
		$stopAt = $settlement['stopAt'];
		$row = $this->findObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $settlement['id']);
		if ($row === null) {
			return null;
		}

		if ($this->alreadySettled(row: $row, settlement: $settlement) === true) {
			return $row;
		}

		if ((string)($row['stoppedOn'] ?? '') === '') {
			$row['stoppedOn'] = $this->dates->formatCalendarDate(($stopAt ?? $this->dates->now()));
		}

		$row['status'] = $settlement['status'];
		// OpenRegister re-materialises the stored calculations on this save,
		// so the answer carries the amount accrued up to stoppedOn.
		$stopped = ($this->saveObjectAsArray(
			objectService: $objectService,
			write: new ObjectWrite(register: $register, schema: $schema, object: $row)
		) ?? $row);
		$stopped[$settlement['lockField']] = (int)($stopped[$settlement['amountField']] ?? 0);

		return ($this->saveObjectAsArray(
			objectService: $objectService,
			write: new ObjectWrite(register: $register, schema: $schema, object: $stopped)
		) ?? $stopped);
	}//end settled()

	/**
	 * Whether the amount was settled with this status already; refuses an amount whose amount is locked otherwise.
	 *
	 * A running amount, or one an objection froze, settles. One already
	 * settled with the same status answers as it stands, so a repeated call
	 * changes nothing. One whose amount another step locked (reconsidered
	 * after an objection) keeps it: settling again would overwrite the
	 * decided amount with what it accrued.
	 *
	 * @param array<string, mixed> $row        The stored object.
	 * @param array<string, mixed> $settlement The `status` it moves to and the `lockField`.
	 *
	 * @return bool True when it already stands settled with this status.
	 *
	 * @throws RefusedException When another step locked the amount (409 amount-already-locked).
	 *
	 * @spec openspec/specs/accruing-amount/spec.md
	 */
	private function alreadySettled(array $row, array $settlement): bool {
		$stopped = (string)($row['stoppedOn'] ?? '') !== '';
		if ($stopped === true && (string)($row['status'] ?? '') === $settlement['status']) {
			return true;
		}

		if (($row[$settlement['lockField']] ?? null) === null || $row[$settlement['lockField']] === '') {
			return false;
		}

		throw new RefusedException(
			rule: 'amount-already-locked',
			sentence: 'The amount was decided already, so it cannot be settled again.'
		);
	}//end alreadySettled()

	/**
	 * The object service, register and schema of the store a config key names.
	 *
	 * @param string $schemaConfigKey The app config key naming the schema.
	 *
	 * @return array{0: object, 1: string, 2: string} The object service, register and schema.
	 *
	 * @throws RuntimeException When the store is not configured.
	 */
	private function storeFor(string $schemaConfigKey): array {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue($schemaConfigKey);
		if ($objectService === null || $register === '' || $schema === '') {
			throw new RuntimeException('The store for ' . $schemaConfigKey . ' is not configured');
		}

		return [$objectService, $register, $schema];
	}//end storeFor()
}//end class
