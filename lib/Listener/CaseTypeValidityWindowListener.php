<?php

/**
 * Dossiq case type validity window check.
 *
 * A case type's `validUntil` is the last day it may be used and `validFrom`
 * the first; a window that ends before it starts would make the case type
 * valid on no day at all, which the New case form then hides without a word.
 * The save that writes such a window is refused, on every path that saves a
 * case type: the case type form as much as the object API or an import.
 *
 * The same day for both is a one-day window and is saved.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Refuses a case type save whose `validUntil` lies before its `validFrom`.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/case-types/spec.md
 */
class CaseTypeValidityWindowListener implements IEventListener {

	/**
	 * The refusal code, so a client can tell this refusal from others.
	 *
	 * @var string
	 */
	public const ERROR_CODE = 'caseType.validityWindow';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Config values (the case type schema).
	 * @param IL10N                    $l10n            Words the refusal.
	 * @param LoggerInterface          $logger          Logger.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Refuse the save when the window ends before it starts.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		(new PreSaveCheck(logger: $this->logger))->inspect(event: $event, inspect: $this->inspect(...));
	}//end handle()

	/**
	 * Check the window of the case type being saved.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-save event.
	 * @param ObjectEntity                            $entity The object being saved.
	 *
	 * @return void
	 */
	private function inspect(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): void {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: 'case type validity window check');
		if ($payload === null || (new CaseTypeSchema(settingsService: $this->settingsService))->contains(object: $payload) === false) {
			return;
		}

		$from = $this->day(value: ($payload['validFrom'] ?? null));
		$until = $this->day(value: ($payload['validUntil'] ?? null));
		if ($from === null || $until === null || $until >= $from) {
			return;
		}

		$event->setErrors(
			[
				'message' => $this->l10n->t("'Valid until' must be after 'Valid from'"),
				// An ARRAY, not a string: the shared form dialog prints every
				// string value of `errors` after the message.
				'codes'   => [self::ERROR_CODE],
			]
		);
		$event->stopPropagation();
		$this->logger->info(
			'Dossiq: refused a case type save whose validity ends before it starts',
			['caseType' => (string)($entity->getUuid() ?? ''), 'validFrom' => $from, 'validUntil' => $until]
		);
	}//end inspect()

	/**
	 * The calendar day of a date or date-time value, as YYYY-MM-DD, or null when it names none.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string|null
	 */
	private function day(mixed $value): ?string {
		if (is_string($value) === false) {
			return null;
		}

		$day = substr(trim($value), 0, 10);
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1) {
			return null;
		}

		return $day;
	}//end day()
}//end class
