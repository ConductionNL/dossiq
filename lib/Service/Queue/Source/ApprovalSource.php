<?php

/**
 * The advice requests waiting on this person's signature.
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
 * @spec openspec/specs/my-work/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Queue\Source;

use OCA\Dossiq\Service\Queue\QueueItem;
use OCA\Dossiq\Service\SettingsService;
use OCP\IL10N;
use Override;

/**
 * Open advice requests addressed to the reader.
 *
 * @spec openspec/specs/my-work/spec.md
 */
class ApprovalSource extends RegisterBackedSource {

	use WaitingRequestItems;

	/**
	 * The statuses an advice request has finished in: the register's own
	 * (`received`, `expired`) and the Dutch ones older rows still carry.
	 *
	 * @var array<int, string>
	 */
	private const CLOSED_STATUSES = ['received', 'expired', 'ontvangen', 'verwerkt', 'vervallen', 'ingetrokken', 'afgerond'];

	/**
	 * The case tab that holds the advice card, by the id the tabs widget
	 * opens from the route hash.
	 *
	 * @var string
	 */
	public const ADVICE_TAB = 'case-decisions-panel';

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settings The register configuration.
	 * @param IL10N           $l10n     Translations.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/my-work/spec.md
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
		return 'approvals';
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
		return $this->l10n->t('Waiting for your signature');
	}//end label()

	/**
	 * What takes one of these off the queue.
	 *
	 * @return string The closing condition.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	#[Override]
	public function closesWhen(): string {
		return $this->l10n->t('A request leaves when you sign it, or when it is withdrawn.');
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
		return [];
	}//end mechanisms()

	/**
	 * The advice requests still waiting on this person.
	 *
	 * @param string $userId The person.
	 *
	 * @return array<int, QueueItem> The items.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 * @spec openspec/changes/archive/2026-11-25-advice-and-consultation-on-the-case/specs/advice-management/spec.md#requirement-a-handler-asks-for-advice-from-the-case-req-adv-case-01
	 */
	#[Override]
	public function itemsFor(string $userId): array {
		return $this->waitingItems(
			schema: 'adviceRequestRecord',
			filters: ['advisor' => $userId],
			itemOf: fn (array $row, string $id): QueueItem => $this->itemOf(row: $row, id: $id)
		);
	}//end itemsFor()

	/**
	 * The queue item for one waiting advice request.
	 *
	 * @param array<string, mixed> $row The row.
	 * @param string               $id  The row's id.
	 *
	 * @return QueueItem
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function itemOf(array $row, string $id): QueueItem {
		$case = trim((string)($row['case'] ?? ''));
		$caseRoute = ['name' => 'CaseDetail', 'params' => ['id' => $case], 'hash' => '#' . self::ADVICE_TAB];
		$route = $this->waitingRows()->routeOf(case: $case, caseRoute: $caseRoute);

		return new QueueItem(
			fields: [
				'source' => $this->name(),
				'subjectType' => 'advice',
				'subjectId' => $id,
				'title' => (string)($row['subject'] ?? $id),
				'priority' => '',
				'dueAt' => $this->dateOf(row: $row, key: 'deadline'),
				'coveredFor' => null,
				'route' => $route,
			]
		);
	}//end itemOf()
}//end class
