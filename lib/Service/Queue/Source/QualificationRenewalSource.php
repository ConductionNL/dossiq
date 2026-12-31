<?php

/**
 * Supplier qualifications the reader has to get renewed.
 *
 * The reminder `qualificationExpiringOfficers` (procurementSupplierQualification, REQ-SUP-004)
 * tells the account manager of each of a supplier's contracts, within 90 days
 * of the qualification's end, to get it renewed. A notification is read once
 * and gone; this source keeps the same qualifications on the account
 * manager's queue until they are renewed, so the ask reaches a queue
 * (AsksAPersonDeclaresASourceTest).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Queue\Source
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
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Queue\Source;

use DateInterval;
use DateTimeImmutable;
use OCA\Dossiq\Service\Queue\QueueItem;
use OCA\Dossiq\Service\SettingsService;
use OCP\IL10N;
use Override;

/**
 * The qualifications ending within 90 days of suppliers whose contracts the reader manages.
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md
 */
class QualificationRenewalSource extends RegisterBackedSource {

	/**
	 * How far ahead a qualification's end puts it on the queue, as the reminder reads it.
	 */
	private const AHEAD = 'P90D';

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settings The register configuration.
	 * @param IL10N           $l10n     Translations.
	 *
	 * @return void
	 */
	public function __construct(
		SettingsService $settings,
		private readonly IL10N $l10n,
	) {
		parent::__construct(settings: $settings);
	}//end __construct()

	/**
	 * The source's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/add-work-queue/spec.md
	 */
	#[Override]
	public function name(): string {
		return 'qualificationRenewals';
	}//end name()

	/**
	 * What the reader sees above this group.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/add-work-queue/spec.md
	 */
	#[Override]
	public function label(): string {
		return $this->l10n->t('Supplier qualifications to renew');
	}//end label()

	/**
	 * What takes one of these off the queue.
	 *
	 * @return string The closing condition.
	 *
	 * @spec openspec/specs/add-work-queue/spec.md
	 */
	#[Override]
	public function closesWhen(): string {
		return $this->l10n->t('A qualification leaves when it is renewed, or when you no longer manage a contract with the supplier.');
	}//end closesWhen()

	/**
	 * The mechanisms this source covers.
	 *
	 * @return array<int, string> The mechanism ids.
	 *
	 * @spec openspec/specs/add-work-queue/spec.md
	 */
	#[Override]
	public function mechanisms(): array {
		return ['notification:qualificationExpiringOfficers'];
	}//end mechanisms()

	/**
	 * The qualifications ending within 90 days, or already ended, of the
	 * suppliers whose contracts this person manages.
	 *
	 * @param string $userId The person.
	 *
	 * @return array<int, QueueItem> The items.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md
	 */
	#[Override]
	public function itemsFor(string $userId): array {
		if (trim($userId) === '') {
			return [];
		}

		$horizon = (new DateTimeImmutable('today'))->add(new DateInterval(self::AHEAD))->format('Y-m-d');
		$items = [];
		foreach ($this->managedSuppliers(userId: $userId) as $supplierId) {
			array_push($items, ...$this->renewalsOf(supplierId: $supplierId, horizon: $horizon));
		}

		return $items;
	}//end itemsFor()

	/**
	 * The items of one supplier's qualifications that run out by the horizon.
	 *
	 * @param string $supplierId The supplier.
	 * @param string $horizon    The last day looked ahead to, Y-m-d.
	 *
	 * @return array<int, QueueItem> The items.
	 */
	private function renewalsOf(string $supplierId, string $horizon): array {
		$items = [];
		foreach ($this->rows(schema: 'procurementSupplierQualification', filters: ['supplier' => $supplierId]) as $row) {
			$validUntil = substr((string)($row['validUntil'] ?? ''), 0, 10);
			if ($validUntil === '' || $validUntil > $horizon) {
				continue;
			}

			$items[] = $this->itemOf(row: $row, supplierId: $supplierId, validUntil: $validUntil);
		}

		return $items;
	}//end renewalsOf()

	/**
	 * The suppliers of the contracts this person manages, each once.
	 *
	 * @param string $userId The person.
	 *
	 * @return array<int, string> The supplier ids.
	 */
	private function managedSuppliers(string $userId): array {
		$suppliers = [];
		foreach ($this->rows(schema: 'supplierContract', filters: ['accountManager' => $userId]) as $contract) {
			$supplierId = trim((string)($contract['supplierRef'] ?? ''));
			if ($supplierId !== '' && in_array($supplierId, $suppliers, true) === false) {
				$suppliers[] = $supplierId;
			}
		}

		return $suppliers;
	}//end managedSuppliers()

	/**
	 * The queue item for one qualification: due on its end, opening the supplier.
	 *
	 * @param array<string, mixed> $row        The qualification.
	 * @param string               $supplierId The supplier.
	 * @param string               $validUntil Its end, Y-m-d.
	 *
	 * @return QueueItem The item.
	 */
	private function itemOf(array $row, string $supplierId, string $validUntil): QueueItem {
		$id = $this->idOf(row: $row);

		return new QueueItem(
			fields: [
				'source' => $this->name(),
				'subjectType' => 'procurementSupplierQualification',
				'subjectId' => $id,
				'title' => (string)($row['title'] ?? $id),
				'priority' => '',
				'dueAt' => $validUntil,
				'coveredFor' => null,
				'route' => ['name' => 'SupplierDetail', 'params' => ['id' => $supplierId]],
			]
		);
	}//end itemOf()
}//end class
