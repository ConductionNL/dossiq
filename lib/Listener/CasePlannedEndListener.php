<?php

/**
 * Dossiq planned end listener.
 *
 * A case created without a planned end date plans to end on its deadline: the
 * date its case type's term gives it (dossiq#5327). The deadline is already in
 * the save when this runs: the calculation (startDate plus the case type's
 * processing term), an inherited or anchored deadline, or a bound statutory
 * term's end. A planned end date the person typed is kept, and an update never
 * fills one in: there an empty planned end date is a choice someone made.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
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
 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-012-a-new-case-plans-to-end-on-its-deadline
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Listener\Support\ReadsCaseWrites;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Fill an empty planned end date on a new case from its deadline.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-012-a-new-case-plans-to-end-on-its-deadline
 */
class CasePlannedEndListener implements IEventListener {
	use ReadsCaseWrites;

	/**
	 * The check named in the log when a payload cannot be read.
	 */
	private const PAYLOAD_CHECK = 'planned end listener';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Schema slug bridge.
	 * @param LoggerInterface          $logger          Structured logger.
	 *
	 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-012-a-new-case-plans-to-end-on-its-deadline
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Fill in the planned end date on a case about to be created.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-012-a-new-case-plans-to-end-on-its-deadline
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent === false) {
			return;
		}

		(new PreSaveCheck(logger: $this->logger))->inspect(event: $event, inspect: $this->apply(...));
	}//end handle()

	/**
	 * Write `plannedEndDate` as the date part of the deadline, when the case has a deadline and no planned end.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-persist event, a create.
	 * @param ObjectEntity                            $entity The case being written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-012-a-new-case-plans-to-end-on-its-deadline
	 */
	private function apply(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): void {
		$case = $this->caseAsSaved(event: $event, entity: $entity);
		if ($case === null || self::isFilled(value: ($case['plannedEndDate'] ?? null)) === true) {
			return;
		}

		$deadline = ($case['deadline'] ?? null);
		if (self::isFilled(value: $deadline) === false) {
			return;
		}

		$event->setModifiedData(array_merge($event->getModifiedData(), ['plannedEndDate' => substr((string)$deadline, 0, 10)]));
	}//end apply()

	/**
	 * Whether a date field holds a value.
	 *
	 * @param mixed $value The field's value.
	 *
	 * @return bool True for a non-empty string.
	 */
	private static function isFilled(mixed $value): bool {
		return is_string($value) === true && trim($value) !== '';
	}//end isFilled()
}//end class
