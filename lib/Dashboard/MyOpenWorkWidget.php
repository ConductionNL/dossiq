<?php

/**
 * Mijn werk dashboard widget.
 *
 * Summarises the signed-in person's open cases and tasks from the one personal
 * queue, through Nextcloud's widget item API, so any host that reads items
 * (the Nextcloud dashboard, the mobile apps, a start page built on them)
 * renders it without dossiq's JavaScript.
 *
 * @category Dashboard
 * @package  OCA\Dossiq\Dashboard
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
 * @spec openspec/specs/dashboard/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Dashboard;

use OCA\Dossiq\Kernel\Contracts\PersonalQueueServiceInterface;
use OCA\Dossiq\Service\Dashboard\WidgetAudience;
use OCA\Dossiq\Service\Queue\QueueItem;
use OCP\Dashboard\IButtonWidget;
use OCP\Dashboard\IConditionalWidget;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\IReloadableWidget;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItems;
use OCP\IL10N;
use OCP\IUserSession;
use Override;

/**
 * The person's open work as summary rows, with a button to My work.
 *
 * It reads the queue through the same service the My work page uses, so the
 * widget and the page cannot disagree about what is open.
 *
 * @spec openspec/specs/dashboard/spec.md
 */
class MyOpenWorkWidget implements IButtonWidget, IIconWidget, IReloadableWidget, IConditionalWidget {

	/**
	 * How often a host reloads the items, in seconds.
	 *
	 * 300 rather than the default 60: the queue reads eleven sources, and the
	 * widget endpoint is called by every open start page.
	 */
	private const RELOAD_SECONDS = 300;

	/**
	 * Constructor.
	 *
	 * @param IL10N                $l10n    Translations.
	 * @param PersonalQueueServiceInterface $queue   The one personal queue.
	 * @param OpenWorkSummary      $summary Counts the queue into summary rows, and holds the links.
	 * @param WidgetAudience       $audience    The groups that may see the widget.
	 * @param IUserSession         $userSession The signed-in user.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard/spec.md
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly PersonalQueueServiceInterface $queue,
		private readonly OpenWorkSummary $summary,
		private readonly WidgetAudience $audience,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Whether the signed-in user is in the widget's audience; outside it the dashboard never lists the widget.
	 *
	 * @return bool True when the widget is offered to this user.
	 *
	 * @spec openspec/specs/dashboard-widget-visibility/spec.md#requirement-req-dwv-002-a-user-outside-the-audience-never-sees-the-widget
	 */
	#[Override]
	public function isEnabled(): bool {
		return $this->audience->admits(widgetId: $this->getId(), userId: $this->userSession->getUser()?->getUID());
	}//end isEnabled()

	/**
	 * The widget's id.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/dashboard/spec.md
	 */
	#[Override]
	public function getId(): string {
		// A new widget, so it takes the app's current id. The seven older ones
		// stay frozen at the old prefix, see CasesOverviewWidget::getId().
		return 'dossiq_my_open_work_widget';
	}//end getId()

	/**
	 * The widget's title.
	 *
	 * @return string The title.
	 *
	 * @spec openspec/specs/dashboard/spec.md
	 */
	#[Override]
	public function getTitle(): string {
		return $this->l10n->t('My work');
	}//end getTitle()

	/**
	 * The widget's place among the others.
	 *
	 * @return int The order.
	 *
	 * @spec openspec/specs/dashboard/spec.md
	 */
	#[Override]
	public function getOrder(): int {
		return 11;
	}//end getOrder()

	/**
	 * The widget's icon class.
	 *
	 * @return string The class.
	 *
	 * @spec openspec/specs/dashboard/spec.md
	 */
	#[Override]
	public function getIconClass(): string {
		return 'icon-dossiq-widget';
	}//end getIconClass()

	/**
	 * The widget's icon as an address, for hosts that draw no CSS class.
	 *
	 * @return string The address.
	 *
	 * @spec openspec/specs/dashboard/spec.md
	 */
	#[Override]
	public function getIconUrl(): string {
		return $this->summary->links()->iconUrl();
	}//end getIconUrl()

	/**
	 * Where the widget's title leads: the My work page.
	 *
	 * @return string|null The address.
	 *
	 * @spec openspec/specs/dashboard/spec.md
	 */
	#[Override]
	public function getUrl(): ?string {
		return $this->summary->links()->myWorkUrl();
	}//end getUrl()

	/**
	 * Nothing to load: the host renders the items itself.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard/spec.md
	 */
	#[Override]
	public function load(): void {
	}//end load()

	/**
	 * The person's open work as summary rows (OpenWorkSummary).
	 *
	 * A queue source that cannot be read is left out by the queue service,
	 * which names it as unavailable; the widget shows what the others answer.
	 *
	 * @param string      $userId The person.
	 * @param string|null $since  Not used: the queue has no "since" cursor.
	 * @param int         $limit  Not used: the summary has at most two rows.
	 *
	 * @return WidgetItems The items.
	 *
	 * @spec openspec/specs/dashboard/spec.md
	 * @spec openspec/specs/dashboard-widget-visibility/spec.md#requirement-req-dwv-002-a-user-outside-the-audience-never-sees-the-widget
	 */
	#[Override]
	public function getItemsV2(string $userId, ?string $since = null, int $limit = 7): WidgetItems {
		// The interface passes a cursor and a limit; the summary has at most two rows.
		unset($since, $limit);
		if ($this->audience->admits(widgetId: $this->getId(), userId: $userId) === false) {
			return new WidgetItems([], '');
		}

		$queue = $this->queue->forPerson(userId: $userId);
		$rows = [];
		foreach ((array)($queue['items'] ?? []) as $item) {
			$row = self::queueItem(item: $item);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return new WidgetItems(
			$this->summary->rows(queueItems: $rows),
			$this->l10n->t('Nothing waiting for you.')
		);
	}//end getItemsV2()

	/**
	 * One queue item, whichever form the queue handed it in.
	 *
	 * PersonalQueueService::forPerson() answers its ordered items as the rows
	 * the My work page reads (QueueItem::jsonSerialize() plus the ordering's
	 * fields), not as QueueItem objects. Keeping only objects here dropped every
	 * item, so the widget said "Nothing waiting for you." to everyone.
	 *
	 * @param mixed $item A QueueItem or its serialized row.
	 *
	 * @return QueueItem|null The item, or null for anything else.
	 */
	private static function queueItem(mixed $item): ?QueueItem {
		if ($item instanceof QueueItem) {
			return $item;
		}

		if (is_array($item) === false || isset($item['subjectType'], $item['subjectId']) === false) {
			return null;
		}

		return new QueueItem(fields: self::queueFields(row: $item));
	}//end queueItem()

	/**
	 * The QueueItem fields of a serialized queue row.
	 *
	 * @param array<string, mixed> $row The row, with its subjectType and subjectId set.
	 *
	 * @return array<string, mixed> The fields, as QueueItem takes them.
	 */
	private static function queueFields(array $row): array {
		return [
			'source' => (string)($row['source'] ?? ''),
			'subjectType' => (string)$row['subjectType'],
			'subjectId' => (string)$row['subjectId'],
			'title' => (string)($row['title'] ?? ''),
			'priority' => (string)($row['priority'] ?? ''),
			'dueAt' => self::optionalString(value: $row['dueAt'] ?? null),
			'coveredFor' => self::optionalString(value: $row['coveredFor'] ?? null),
			'route' => (array)($row['route'] ?? []),
			'waiting' => (array)($row['waiting'] ?? []),
		];
	}//end queueFields()

	/**
	 * A set value as a string, or null when it is not set.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function optionalString(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		return (string)$value;
	}//end optionalString()

	/**
	 * The one button: Go to My work.
	 *
	 * @param string $userId The person.
	 *
	 * @return list<WidgetButton> The buttons.
	 *
	 * @spec openspec/specs/dashboard/spec.md
	 */
	#[Override]
	public function getWidgetButtons(string $userId): array {
		// The button is the same for everyone.
		unset($userId);
		return [
			new WidgetButton(WidgetButton::TYPE_MORE, $this->summary->links()->myWorkUrl(), $this->l10n->t('Go to My work')),
		];
	}//end getWidgetButtons()

	/**
	 * How often a host reloads the items.
	 *
	 * @return int Seconds.
	 *
	 * @spec openspec/specs/dashboard/spec.md
	 */
	#[Override]
	public function getReloadInterval(): int {
		return self::RELOAD_SECONDS;
	}//end getReloadInterval()
}//end class
