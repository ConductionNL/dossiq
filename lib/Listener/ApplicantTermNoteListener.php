<?php

/**
 * Dossiq applicant term note listener.
 *
 * Puts what the applicant is told about the term into every save of a case:
 * `termNote` and `legalDecisionDate`, from
 * {@see \OCA\Dossiq\Service\Term\ApplicantTermNote}, and
 * `plannedDecisionDate`, the day the handler plans to decide. The portal projects
 * the case to a field list and cannot follow the term, the open request or
 * the journal, so the words live on the case.
 *
 * Runs on the PRE-persist create and update events (a case an example set
 * or an import creates with its dates is never updated), below
 * {@see CaseDeadlineFollowsTermListener}: it reads the deadline that
 * listener just put into the save, so it reads no term itself. Its values go
 * back through `setModifiedData`, and only the ones that differ from what
 * the case already carries, so a save that changes nothing about the term
 * writes nothing extra.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-decision-date-and-the-state-of-the-term-req-wds-002
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\ApplicantTermNoteInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeReaderInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Keep the applicant's term note on a case about to be written.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-decision-date-and-the-state-of-the-term-req-wds-002
 */
class ApplicantTermNoteListener implements IEventListener {
	/**
	 * The case field that holds the day the handler plans to decide.
	 *
	 * @var string
	 */
	public const PLANNED_FIELD = 'plannedDecisionDate';

	/**
	 * The case field holding the applicant's words in other languages:
	 * `{"en": {"statusPublicLabel": "In progress", "termNote": "..."}}`. The
	 * portal reads a field in the reader's language from it (portaliq
	 * PortalFieldProjector); the Dutch stays in the fields themselves.
	 *
	 * @var string
	 */
	public const TRANSLATIONS_FIELD = 'portalTranslations';

	/**
	 * The languages besides Dutch the term note is written in.
	 *
	 * @var array<int, string>
	 */
	private const NOTE_LANGUAGES = ['en'];

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface   $settingsService Schema id bridge.
	 * @param ApplicantTermNoteInterface $note            The sentence and the date.
	 * @param CaseTypeReaderInterface    $caseTypes       The case type's extension period.
	 * @param LoggerInterface   $logger          Structured logger.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly ApplicantTermNoteInterface $note,
		private readonly CaseTypeReaderInterface $caseTypes,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write the note and the date into the save when they changed.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-decision-date-and-the-state-of-the-term-req-wds-002
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatingEvent) === false && ($event instanceof ObjectCreatingEvent) === false) {
			return;
		}

		$payload = $this->casePayload(event: $event);
		if ($payload === null) {
			return;
		}

		$this->writeNote(event: $event, payload: $payload);
	}//end handle()

	/**
	 * The object a create or an update carries.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The create or the update.
	 *
	 * @return ObjectEntity The object as it will be stored.
	 */
	private function entityOf(ObjectCreatingEvent|ObjectUpdatingEvent $event): ObjectEntity {
		if ($event instanceof ObjectCreatingEvent) {
			return $event->getObject();
		}

		return $event->getNewObject();
	}//end entityOf()

	/**
	 * The payload being saved, when it is a case.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The create or the update.
	 *
	 * @return array<string, mixed>|null The payload, or null when it is unreadable or not a case.
	 */
	private function casePayload(ObjectCreatingEvent|ObjectUpdatingEvent $event): ?array {
		try {
			$entity = $this->entityOf(event: $event);

			$payload = $entity->jsonSerialize();
		} catch (Throwable $e) {
			$this->logger->debug('Dossiq: the applicant term note listener could not read the payload: ' . $e->getMessage());
			return null;
		}

		if ($this->isCaseSchema(object: $payload) === false) {
			return null;
		}

		return $payload;
	}//end casePayload()

	/**
	 * Write the note fields that changed into the save.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event   The create or the update.
	 * @param array<string, mixed>                    $payload The case payload.
	 *
	 * @return void
	 */
	private function writeNote(ObjectCreatingEvent|ObjectUpdatingEvent $event, array $payload): void {
		// What the save will hold: the payload with what earlier listeners
		// (the calculation, the statutory term's deadline) already changed.
		$modified = $event->getModifiedData();
		$changes = $this->noteChanges(case: array_merge($payload, $modified));
		if ($changes === []) {
			return;
		}

		$event->setModifiedData(array_merge($modified, $changes));
	}//end writeNote()

	/**
	 * The note fields whose value differs from what the case holds.
	 *
	 * @param array<string, mixed> $case What the save will hold.
	 *
	 * @return array<string, mixed> The changed fields; none when the note cannot be worked out.
	 */
	private function noteChanges(array $case): array {
		$fields = $this->noteFields(case: $case);
		if ($fields === null) {
			return [];
		}

		$changes = [];
		foreach ($fields as $field => $value) {
			$stored = ($case[$field] ?? null);
			if ($field === self::TRANSLATIONS_FIELD) {
				if (json_encode($stored) !== json_encode($value)) {
					$changes[$field] = $value;
				}

				continue;
			}

			if ((string)($stored ?? '') !== (string)($value ?? '')) {
				$changes[$field] = $value;
			}
		}

		return $changes;
	}//end noteChanges()

	/**
	 * The note and the date for the case, or null when they cannot be worked out.
	 *
	 * @param array<string, mixed> $case What the save will hold.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-30-portal-case-page-next-step/tasks.md#t02
	 */
	private function noteFields(array $case): ?array {
		try {
			$period = fn (string $caseTypeId): string => $this->caseTypes->read(caseTypeId: $caseTypeId)['extensionPeriod'];
			$fields = $this->note->fieldsFor(
				case: $case,
				deadline: (string)($case['deadline'] ?? ''),
				extensionPeriod: $period,
			);
			return array_merge(
				$fields,
				[
					self::PLANNED_FIELD      => $this->plannedDay(case: $case),
					self::TRANSLATIONS_FIELD => $this->translations(case: $case, extensionPeriod: $period),
				]
			);
		} catch (Throwable $e) {
			// The save goes on with what it carried; the next save puts the
			// note right. A sentence is never a reason to refuse a save.
			$this->logger->warning(
				'Dossiq termijn: the applicant term note could not be worked out, so it was left as the save carried it',
				['error' => $e->getMessage()]
			);
			return null;
		}
	}//end noteFields()

	/**
	 * The applicant's words in the languages besides Dutch: the status label
	 * and description the statusType carries in that language, and the term
	 * note.
	 *
	 * @param array<string, mixed>     $case            What the save will hold.
	 * @param callable(string): string $extensionPeriod Answers the extension period of a case type id.
	 *
	 * @return array<string, array<string, string>>|null Language => field => text, or null when there is none.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-case-in-the-portals-language
	 */
	private function translations(array $case, callable $extensionPeriod): ?array {
		$status       = $this->statusId(case: $case);
		$translations = $this->besidesDutch(texts: $this->caseTypes->statusPublicLabels(statusTypeId: $status), field: 'statusPublicLabel');
		$translations = array_replace_recursive(
			$translations,
			$this->besidesDutch(texts: $this->caseTypes->statusPublicDescriptions(statusTypeId: $status), field: 'statusPublicDescription'),
			$this->termNotes(case: $case, extensionPeriod: $extensionPeriod)
		);

		ksort($translations);
		if ($translations === []) {
			return null;
		}

		return $translations;
	}//end translations()

	/**
	 * Texts keyed by language, without Dutch, as language => [field => text].
	 *
	 * @param array<string, string> $texts Language => text.
	 * @param string                   $field The field the text fills.
	 *
	 * @return array<string, array<string, string>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-case-in-the-portals-language
	 */
	private function besidesDutch(array $texts, string $field): array {
		$translations = [];
		foreach ($texts as $language => $text) {
			if ($language !== 'nl') {
				$translations[$language][$field] = $text;
			}
		}

		return $translations;
	}//end besidesDutch()

	/**
	 * The term note in each note language that has one, as language => [termNote => text].
	 *
	 * @param array<string, mixed>     $case            What the save will hold.
	 * @param callable(string): string $extensionPeriod Answers the extension period of a case type id.
	 *
	 * @return array<string, array<string, string>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-case-in-the-portals-language
	 */
	private function termNotes(array $case, callable $extensionPeriod): array {
		$translations = [];
		foreach (self::NOTE_LANGUAGES as $language) {
			$note = $this->note->noteIn(case: $case, extensionPeriod: $extensionPeriod, language: $language);
			if ($note !== '') {
				$translations[$language]['termNote'] = $note;
			}
		}

		return $translations;
	}//end termNotes()

	/**
	 * The id of the status the case sits in, a uuid or a reference.
	 *
	 * @param array<string, mixed> $case What the save will hold.
	 *
	 * @return string The statusType id, or ''.
	 */
	private function statusId(array $case): string {
		$status = ($case['status'] ?? '');
		if (is_array($status) === true) {
			$status = ($status['id'] ?? ($status['uuid'] ?? ($status['@self']['id'] ?? '')));
		}

		if (is_string($status) === false) {
			return '';
		}

		return trim($status);
	}//end statusId()

	/**
	 * The day the handler plans to decide: the date part of `plannedEndDate`.
	 *
	 * The portal shows it as "Verwacht besluit" beside the day the decision
	 * is due. No date is planned when the handler set no end date.
	 *
	 * @param array<string, mixed> $case What the save will hold.
	 *
	 * @return string|null The day as `Y-m-d`, or null when none is planned.
	 *
	 * @spec openspec/changes/archive/2026-11-30-portal-case-page-next-step/tasks.md#t02
	 */
	private function plannedDay(array $case): ?string {
		$planned = ($case['plannedEndDate'] ?? null);
		if (is_string($planned) === false || preg_match('/^\d{4}-\d{2}-\d{2}/', trim($planned)) !== 1) {
			return null;
		}

		return substr(trim($planned), 0, 10);
	}//end plannedDay()

	/**
	 * Whether the supplied payload belongs to the `case` schema.
	 *
	 * @param array<string, mixed> $object Object payload (incl. `@self`).
	 *
	 * @return bool True when this is a case.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function isCaseSchema(array $object): bool {
		return (new SchemaMembership())->belongsTo(object: $object, expected: (string)$this->settingsService->getConfigValue('case_schema'));
	}//end isCaseSchema()
}//end class
