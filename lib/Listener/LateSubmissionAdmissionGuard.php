<?php

/**
 * Dossiq late submission admission guard.
 *
 * A submission marked late stays out of the evaluation unless the buyer
 * admits it with a reason (board DqTender: "telt niet mee in de beoordeling,
 * tenzij de inkoper dat met reden anders beslist"; coordinator decision
 * 3 Dec 2026). So moving a late submission to admissible without an
 * admissibility note is refused; declaring it inadmissible needs nothing.
 * Generic over the submission schemas {@see SubmissionClosingDateMarker} marks.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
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
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Refuses admitting a late submission without a reason.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type
 */
class LateSubmissionAdmissionGuard implements IEventListener {

	/**
	 * The refusal code a client can recognise the refusal by.
	 */
	public const REFUSAL_CODE = 'late-submission-needs-a-reason';

	/**
	 * Per submission schema (by its config key): the lifecycle field, the
	 * state that admits it, and the field holding the reason.
	 *
	 * @var array<string, array{state: string, admitted: string, reason: string}>
	 */
	public const SUBMISSIONS = [
		'bid_schema' => ['state' => 'state', 'admitted' => 'admissible', 'reason' => 'admissibilityNotes'],
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Schema slug bridge.
	 * @param IL10N                    $l10n            The app's translations.
	 * @param LoggerInterface          $logger          Structured logger.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Refuse the update that admits a late submission without a reason.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectUpdatingEvent === false) {
			return;
		}

		try {
			$new = $event->getNewObject()->jsonSerialize();
			$old = ($event->getOldObject()?->jsonSerialize() ?? []);
		} catch (Throwable $e) {
			$this->logger->debug('Dossiq: late submission check could not read the payload: ' . $e->getMessage());
			return;
		}

		$fields = $this->fieldsFor(submission: $new);
		if ($fields === null || $this->admitsWithoutReason(old: $old, new: $new, fields: $fields) === false) {
			return;
		}

		$event->setErrors(
			[
				'message' => $this->l10n->t('This submission came in after the closing date. Say why it is admitted anyway.'),
				'code' => self::REFUSAL_CODE,
				'codes' => [self::REFUSAL_CODE],
			]
		);
		$event->stopPropagation();
	}//end handle()

	/**
	 * Whether the update moves a late submission into the admitted state with no reason.
	 *
	 * @param array<string, mixed>                                  $old    The stored submission.
	 * @param array<string, mixed>                                  $new    The submission as it will be saved.
	 * @param array{state: string, admitted: string, reason: string} $fields The submission's fields.
	 *
	 * @return bool
	 */
	private function admitsWithoutReason(array $old, array $new, array $fields): bool {
		$timeliness = ($new[SubmissionClosingDateMarker::TIMELINESS] ?? ($old[SubmissionClosingDateMarker::TIMELINESS] ?? ''));
		$late       = ($timeliness === SubmissionClosingDateMarker::LATE);
		$admitting = (($new[$fields['state']] ?? '') === $fields['admitted'] && ($old[$fields['state']] ?? '') !== $fields['admitted']);

		return $late === true && $admitting === true && trim((string)($new[$fields['reason']] ?? '')) === '';
	}//end admitsWithoutReason()

	/**
	 * The submission fields of the schema this record belongs to, or null when it is no submission.
	 *
	 * @param array<string, mixed> $submission The record (incl. `@self`).
	 *
	 * @return array{state: string, admitted: string, reason: string}|null
	 */
	private function fieldsFor(array $submission): ?array {
		foreach (self::SUBMISSIONS as $configKey => $fields) {
			if ((new SchemaMembership())->belongsTo(object: $submission, expected: $this->settingsService->getConfigValue($configKey)) === true) {
				return $fields;
			}
		}

		return null;
	}//end fieldsFor()
}//end class
