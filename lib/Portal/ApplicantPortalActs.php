<?php

/**
 * What dossiq does when an applicant acts on their own case in the portal.
 *
 * Portaliq raises one typed fact per act a resident takes on their own case:
 * `portal.write.client` for an amended answer, an added document or an
 * answered task, and `portal.withdraw.client` for a withdrawal. portaliq is
 * the source and does nothing further with either by design; the case app is
 * the one that has to tell the handler (dossiq#3142).
 *
 * This class is that telling, built from the two mechanisms dossiq already
 * has for inbound work rather than a third:
 *
 *  - an INTERNAL timeline entry of the `reactie-indiener` kind through
 *    {@see CaseTimeline}, the one seam that writes entries. The kind carries
 *    a follow-up, the way inbound mail does, so the case surfaces in the
 *    handler's queue until someone has looked at it; and the entry is an
 *    OpenRegister record, which is what a workflow rule reacts to.
 *  - a bell notification to the case's assignee through Nextcloud's
 *    notification manager, rendered by {@see Notifier}, the way a `notify`
 *    transition action reaches the assignee.
 *
 * A FACT ABOUT A CASE THAT IS NOT DOSSIQ'S IS LEFT ALONE. portaliq raises the
 * fact for whichever app owns the case, so the filter is the case itself: it
 * is looked up in dossiq's own register and case schema, and an id that does
 * not answer there is not ours. That is not an error and is not logged as one.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

use DateTime;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\ApplicantPortalActsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Kernel\Contracts\NotifierInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TimelineKindsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Tells the handler what the applicant did in the portal.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
class ApplicantPortalActs implements ApplicantPortalActsInterface {

	/**
	 * The act a withdrawal is recorded under. portaliq's write acts are its
	 * own constants; this one is dossiq's, because portaliq raises the
	 * withdrawal as a separate event rather than as a fourth act.
	 *
	 * @var string
	 */
	public const ACT_WITHDRAWAL = 'withdrawal';

	/**
	 * The write acts portaliq declares on `PortalClientWriteEvent`, with the
	 * sentence the timeline entry carries for each.
	 *
	 * @var array<string, string>
	 */
	private const WRITE_ACTS = [
		'amendment' => 'The applicant changed an answer in the portal',
		'document' => 'The applicant added a document in the portal',
		'task-answer' => 'The applicant answered a task in the portal',
		'answer' => 'The applicant answered your question in the portal',
	];

	/**
	 * What the represented person reads on their case for each act done for
	 * them, after "Namens {party}: " (site-business-and-authorisation D4).
	 */
	private const ACTING_FOR_ACTS = [
		'amendment' => 'gegevens aangepast in het portaal',
		'document' => 'document toegevoegd in het portaal',
		'task-answer' => 'vraag beantwoord in het portaal',
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface      $settings            Resolves the object service, register and case schema.
	 * @param CaseTimelineInterface         $timeline            The one seam that writes a timeline entry.
	 * @param INotificationManager $notificationManager Nextcloud's notification manager.
	 * @param LoggerInterface      $logger              Logger.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settings,
		private readonly CaseTimelineInterface $timeline,
		private readonly INotificationManager $notificationManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record a write the applicant made on their case and tell the assignee.
	 *
	 * @param string               $caseId The case the write landed on.
	 * @param array<string, mixed> $write  The write: `act` (`amendment`, `document`, `task-answer` or `answer`),
	 *                                     `fields` (the field names the act touched), `occurredAt` (the moment of
	 *                                     the write, ISO 8601) and optionally `mandate` (the mandate the write ran
	 *                                     under: `actingFor`, `actingForLabel`, or none).
	 *
	 * @return boolean True when the case is dossiq's and the act was recorded.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	#[Override]
	public function recordWrite(string $caseId, array $write): bool {
		if ($this->isKnownAct(caseId: $caseId, act: $write['act']) === false) {
			return false;
		}

		$case = $this->case(caseId: $caseId);
		if ($case === null) {
			return false;
		}

		$applicantWrite = new ApplicantWrite(
			caseId: $caseId,
			act: $write['act'],
			fields: $write['fields'],
			occurredAt: $write['occurredAt'],
			mandate: ($write['mandate'] ?? [])
		);
		$this->announceWrite(write: $applicantWrite, case: $case);

		return true;
	}//end recordWrite()

	/**
	 * Put a recorded write on the timeline, tell the represented party and notify the assignee.
	 *
	 * @param ApplicantWrite       $write The write the applicant made.
	 * @param array<string, mixed> $case  The case it landed on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function announceWrite(ApplicantWrite $write, array $case): void {
		$this->recordOnTimeline(write: $write);

		$this->tellTheRepresented(write: $write);

		$this->notifyAssignee(
			case: $case,
			caseId: $write->caseId,
			subject: NotifierInterface::SUBJECT_APPLICANT_RESPONDED,
			parameters: ['act' => $write->act],
		);
	}//end announceWrite()

	/**
	 * Whether the act is one this app records, warning when it is not.
	 *
	 * @param string $caseId The case the write landed on.
	 * @param string $act    The act.
	 *
	 * @return boolean
	 */
	private function isKnownAct(string $caseId, string $act): bool {
		if (isset(self::WRITE_ACTS[$act]) === false) {
			$this->logger->warning(
				'Dossiq: a portal write on case {case} names an act this app does not know, {act}',
				['app' => AppIdentity::APP_ID, 'case' => $caseId, 'act' => $act],
			);
			return false;
		}

		return true;
	}//end isKnownAct()

	/**
	 * Record the applicant's write on the case's internal timeline.
	 *
	 * @param ApplicantWrite $write The case, the act, the fields it touched and its moment.
	 *
	 * @return void
	 */
	private function recordOnTimeline(ApplicantWrite $write): void {
		$touched = self::touchedFields(fields: $write->fields);

		$this->timeline->record(
			caseId: $write->caseId,
			kind: TimelineKindsInterface::APPLICANT_RESPONSE,
			message: self::writeMessage(act: $write->act, touched: $touched),
			options: [
				'fields' => ['act' => $write->act, 'fields' => $touched, 'occurredAt' => $write->occurredAt],
				'visibility' => CaseTimelineInterface::INTERNAL,
			],
		);
	}//end recordOnTimeline()

	/**
	 * The fields a write touched, as one comma-separated line without empty names.
	 *
	 * @param array<array-key, mixed> $fields The fields the write touched.
	 *
	 * @return string The line, or '' when it touched none.
	 */
	private static function touchedFields(array $fields): string {
		return implode(', ', array_filter(array_map('strval', $fields), static fn (string $field): bool => $field !== ''));
	}//end touchedFields()

	/**
	 * The timeline sentence of a write: the act, and the fields it touched when there are any.
	 *
	 * @param string $act     The act, a key of WRITE_ACTS.
	 * @param string $touched The fields it touched, or ''.
	 *
	 * @return string The sentence.
	 */
	private static function writeMessage(string $act, string $touched): string {
		if ($touched === '') {
			return self::WRITE_ACTS[$act];
		}

		return self::WRITE_ACTS[$act] . ': ' . $touched;
	}//end writeMessage()

	/**
	 * A write made for someone else under a mandate is told to that person on
	 * the case's public history: "Namens {party}: ...". The mandate's label
	 * names the party; without one the party reference does. Portaliq does not
	 * hand over the acting person's name, so the entry names the party only.
	 *
	 * @param ApplicantWrite $write The case, the act, the mandate it ran under and its moment.
	 *
	 * @return void
	 */
	private function tellTheRepresented(ApplicantWrite $write): void {
		$party = trim((string)($write->mandate['actingFor'] ?? ''));
		if ($party === '') {
			return;
		}

		$this->timeline->record(
			caseId: $write->caseId,
			kind: TimelineKindsInterface::APPLICANT_RESPONSE,
			message: 'Namens ' . self::partyLabel(mandate: $write->mandate, party: $party) . ': ' . self::ACTING_FOR_ACTS[$write->act],
			options: [
				'fields' => ['act' => $write->act, 'actingFor' => $party, 'occurredAt' => $write->occurredAt],
				'visibility' => CaseTimelineInterface::PUBLIC_ENTRY,
			],
		);
	}//end tellTheRepresented()

	/**
	 * The name of the represented party: the mandate's label, else its reference.
	 *
	 * @param array<string, mixed> $mandate The mandate the write ran under.
	 * @param string               $party   The party reference, not empty.
	 *
	 * @return string The name.
	 */
	private static function partyLabel(array $mandate, string $party): string {
		$label = trim((string)($mandate['actingForLabel'] ?? ''));
		if ($label === '') {
			return $party;
		}

		return $label;
	}//end partyLabel()

	/**
	 * Record a withdrawal the applicant made from the portal and tell the assignee.
	 *
	 * @param string $caseId     The case that was withdrawn.
	 * @param string $status     The status the withdrawal landed on.
	 * @param string $reason     What the applicant said, or ''.
	 * @param string $occurredAt The moment of the withdrawal, ISO 8601.
	 *
	 * @return boolean True when the case is dossiq's and the withdrawal was recorded.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	#[Override]
	public function recordWithdrawal(string $caseId, string $status, string $reason, string $occurredAt): bool {
		$case = $this->case(caseId: $caseId);
		if ($case === null) {
			return false;
		}

		$this->recordWithdrawalOnTimeline(
			caseId: $caseId,
			fields: ['act' => self::ACT_WITHDRAWAL, 'status' => $status, 'reason' => $reason, 'occurredAt' => $occurredAt],
		);

		$this->notifyAssignee(
			case: $case,
			caseId: $caseId,
			subject: NotifierInterface::SUBJECT_APPLICANT_WITHDREW,
			parameters: ['reason' => $reason],
		);

		return true;
	}//end recordWithdrawal()

	/**
	 * Write the applicant's withdrawal on the case's internal timeline.
	 *
	 * @param string               $caseId The case that was withdrawn.
	 * @param array<string, mixed> $fields The act, the status, the reason and the moment.
	 *
	 * @return void
	 */
	private function recordWithdrawalOnTimeline(string $caseId, array $fields): void {
		$this->timeline->record(
			caseId: $caseId,
			kind: TimelineKindsInterface::APPLICANT_RESPONSE,
			message: 'The applicant withdrew the request in the portal',
			options: [
				'fields' => $fields,
				'visibility' => CaseTimelineInterface::INTERNAL,
			],
		);
	}//end recordWithdrawalOnTimeline()

	/**
	 * The case in dossiq's own register and case schema, or null when it is not ours.
	 *
	 * @param string $caseId The case id portaliq named.
	 *
	 * @return array<string, mixed>|null The case data, or null.
	 */
	private function case(string $caseId): ?array {
		if (trim($caseId) === '') {
			return null;
		}

		$object = $this->caseObject(caseId: $caseId);
		if (is_object($object) === false || method_exists($object, 'jsonSerialize') === false) {
			return null;
		}

		$data = $object->jsonSerialize();
		if (is_array($data) === false) {
			return null;
		}

		return $data;
	}//end case()

	/**
	 * Read the case object as the app, or null when the case register or schema is not configured.
	 *
	 * The portal raised this act after OpenRegister admitted the resident's
	 * write; the listener runs with no Nextcloud user and no active
	 * organisation, so a read under RBAC and multitenancy finds nothing
	 * ("not found in any magic table", found live 29 Nov 2026). The case
	 * is read as the app, only to record the act and tell its handler.
	 *
	 * @param string $caseId The case id portaliq named.
	 *
	 * @return mixed The found object, or null.
	 */
	private function caseObject(string $caseId): mixed {
		$objectService = $this->settings->getObjectService();
		$register = $this->settings->getConfigValue('register');
		$schema = $this->settings->getConfigValue('case_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return $objectService->find($caseId, new ObjectFindOptions(register: $register, schema: $schema), _rbac: false, _multitenancy: false);
	}//end caseObject()

	/**
	 * Put a bell notification in front of the case's assignee.
	 *
	 * A case nobody is assigned to notifies nobody; the follow-up the entry
	 * opened is what surfaces it then.
	 *
	 * @param array<string, mixed> $case       The case data.
	 * @param string               $caseId     The case id.
	 * @param string               $subject    The Notifier subject key.
	 * @param array<string, mixed> $parameters The act-specific subject parameters.
	 *
	 * @return void
	 */
	private function notifyAssignee(array $case, string $caseId, string $subject, array $parameters): void {
		$assignee = trim((string)($case['assignee'] ?? ''));
		if ($assignee === '') {
			return;
		}

		$notification = $this->notificationManager->createNotification();
		$notification->setApp(AppIdentity::APP_ID)
			->setUser($assignee)
			->setDateTime(new DateTime())
			->setObject('case', $caseId)
			->setSubject(
				$subject,
				array_merge(
					[
						'caseId' => $caseId,
						'identifier' => (string)($case['identifier'] ?? ''),
					],
					$parameters,
				)
			);

		$this->notificationManager->notify($notification);
	}//end notifyAssignee()
}//end class
