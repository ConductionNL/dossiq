<?php

/**
 * Dossiq planned end listener.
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

use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCP\EventDispatcher\IEventListener;
use OCP\EventDispatcher\Event;
use Override;
use Psr\Log\LoggerInterface;

/**
 * A case created without a planned end date plans to end on its deadline.
 *
 * The deadline is already in the save when this runs (dossiq#5327): the
 * calculation (startDate plus the case type's processing term), an inherited
 * or anchored deadline, or a bound statutory term's end. A planned end date
 * the person typed is kept. Registered for creates only: on a stored case an
 * empty planned end date is a choice someone made.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-012-a-new-case-plans-to-end-on-its-deadline
 */
class CasePlannedEndListener implements IEventListener {

	/**
	 * Wire the case schema setting and the log the unreadable payloads go to.
	 *
	 * @param LoggerInterface          $logger   Where an unreadable payload is noted.
	 * @param SettingsServiceInterface $settings Names the case schema.
	 *
	 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-012-a-new-case-plans-to-end-on-its-deadline
	 */
	public function __construct(private readonly LoggerInterface $logger, private readonly SettingsServiceInterface $settings) {
	}//end __construct()

	/**
	 * Plan a new case's end on its deadline.
	 *
	 * @param Event $event A create of some object; anything else is ignored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-012-a-new-case-plans-to-end-on-its-deadline
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent === true) {
			$this->planOn(event: $event);
		}
	}//end handle()

	/**
	 * Write `plannedEndDate` as the date part of the deadline the save stores, when the new case has none.
	 *
	 * @param ObjectCreatingEvent $event The create, with what earlier listeners put in the save.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-012-a-new-case-plans-to-end-on-its-deadline
	 */
	private function planOn(ObjectCreatingEvent $event): void {
		$stored = (new PreSaveCheck(logger: $this->logger))->read(entity: $event->getObject(), check: 'planned end listener');
		$isCase = $stored !== null
			&& (new SchemaMembership())->belongsTo(object: $stored, expected: $this->settings->getConfigValue('case_schema'));
		if ($isCase === false) {
			return;
		}

		$case = array_merge($stored, $event->getModifiedData());
		$deadline = ($case['deadline'] ?? null);
		if (self::isFilled(value: ($case['plannedEndDate'] ?? null)) === true || self::isFilled(value: $deadline) === false) {
			return;
		}

		$event->setModifiedData(array_merge($event->getModifiedData(), ['plannedEndDate' => substr((string)$deadline, 0, 10)]));
	}//end planOn()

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
