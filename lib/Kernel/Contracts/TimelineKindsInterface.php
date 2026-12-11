<?php

/**
 * Contract of TimelineKinds
 *
 * The public surface of TimelineKinds that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Dossiq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Kernel\Contracts;

/**
 * Contract of TimelineKinds.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface TimelineKindsInterface {

	/**
	 * A call, a visit or a counter conversation a handler logged by hand.
	 *
	 * @var string
	 */
	public const CONTACTMOMENT = 'contactmoment';

	/**
	 * A message that arrived and was filed on this case.
	 *
	 * @var string
	 */
	public const MAIL_IN = 'mail-inkomend';

	/**
	 * A message this organisation sent from the case.
	 *
	 * @var string
	 */
	public const MAIL_OUT = 'mail-uitgaand';

	/**
	 * A message delivered to the citizen's government inbox.
	 *
	 * @var string
	 */
	public const PORTAL_MESSAGE = 'portaalbericht';

	/**
	 * A message the applicant sent about this case through the portal.
	 *
	 * Its own kind beside {@see self::PORTAL_MESSAGE}, the way inbound mail
	 * has its own beside outbound: a follow-up is declared per kind, and a
	 * question from the applicant is open until a handler answers it, while a
	 * message the handler sent is not.
	 *
	 * @var string
	 */
	public const PORTAL_MESSAGE_IN = 'portaalbericht-inkomend';

	/**
	 * The Awb 4:3a acknowledgement of receipt.
	 *
	 * @var string
	 */
	public const ACKNOWLEDGEMENT = 'ontvangstbevestiging';

	/**
	 * A move from one status to another.
	 *
	 * @var string
	 */
	public const STATUS_CHANGE = 'statuswijziging';

	/**
	 * A term starting, pausing, resuming or falling due.
	 *
	 * @var string
	 */
	public const TERM_EVENT = 'termijngebeurtenis';

	/**
	 * A signed beschikking that left the counter.
	 *
	 * @var string
	 */
	public const DECISION_SENT = 'beschikking-verzonden';

	/**
	 * An act on a data subject request: a preview taken, an erasure run, an export asked for.
	 *
	 * One kind rather than three, because a handler reading the case wants the
	 * AVG story in one strand, and `act` already says which of the three it
	 * was. Three kinds would put the preview and the run it approved in
	 * different filters.
	 *
	 * @var string
	 */
	public const DATA_SUBJECT_REQUEST = 'avg-verzoek';

	/**
	 * Something the applicant did on their own case through the portal.
	 *
	 * One kind for the four acts portaliq raises (an amended answer, an added
	 * document, an answered task, a withdrawal), for the reason the AVG kind
	 * is one: a handler reading the case wants what the applicant did in one
	 * strand, and `act` already says which it was.
	 *
	 * @var string
	 */
	public const APPLICANT_RESPONSE = 'reactie-indiener';

	/**
	 * A document review's stopping rule was met by a recall estimate.
	 *
	 * Internal: the handler reads that the review found enough, with the
	 * numbers it rests on; the handler still decides to stop.
	 *
	 * @var string
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-meeting-the-stopping-rule-is-recorded-req-wrs-003
	 */
	public const STOPPING_RULE_MET = 'stopregel-gehaald';

	/**
	 * A document linked to, reviewed on or removed from the case.
	 * The board's history chip "Documenten". One kind for every document act,
	 * as the AVG kind is one for its acts: `act` says which it was.
	 * @var string
	 * @spec openspec/specs/case-history-surface/spec.md
	 */
	public const DOCUMENT = 'document';

	/**
	 * A message sent or received in a channel no writer of its own covers,
	 * such as a message logged afterwards. The board's chip "Berichten". The
	 * mail and portal writers keep their own kinds, which carry a follow-up
	 * where every entry needs an answer; this kind never does.
	 * @var string
	 * @spec openspec/specs/case-history-surface/spec.md
	 */
	public const MESSAGE = 'bericht';

	/**
	 * A task on the case created, finished or handed on. The board's chip "Taken".
	 * @var string
	 * @spec openspec/specs/case-history-surface/spec.md
	 */
	public const TASK = 'taak';

	/**
	 * The case picked up, handed over or put with a team. The board's chip "Toewijzing".
	 * @var string
	 * @spec openspec/specs/case-history-surface/spec.md
	 */
	public const ASSIGNMENT = 'toewijzing';

	/**
	 * A session the case type declares (a hearing, a committee sitting) planned, held or waived.
	 * @var string
	 * @spec openspec/specs/complaint-management/spec.md
	 */
	public const SESSION = 'sessie';

	/**
	 * A custodian allowed the reveal of who made a report filed without an
	 * account: who asked, why, which fields were shown, when. Never the
	 * values. Written for the custodian group alone (a-report-without-an-account-is-a-case-type T04).
	 *
	 * @var string
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	public const REPORTER_REVEALED = 'melder-onthuld';

	/**
	 * The entry field that carries an entry's message in other languages,
	 * `{<language>: {message: string}}`, declared on every kind. The portal's
	 * case timeline reads the message in its reader's language from it
	 * ({@see \OCA\Dossiq\Portal\OverviewWords::entriesSpoken()}).
	 *
	 * @var string
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-case-timeline-reads-in-the-portals-language
	 */
	public const TRANSLATIONS_FIELD = 'portalTranslations';

	/**
	 * Every declaration, in the shape `TimelineKindService::declareKind()` takes.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public const DECLARATIONS = [
		[
			'slug' => self::CONTACTMOMENT,
			'title' => 'Contactmoment',
			'description' => 'A call, a visit or a counter conversation, logged by the handler who took it.',
			'properties' => [
				'channel' => [
					'type' => 'string',
					'enum' => ['phone', 'email', 'webformulier', 'chat', 'social_media', 'balie', 'brief'],
				],
				'direction' => [
					'type' => 'string',
					'enum' => ['inbound', 'outbound'],
				],
				'nature' => ['type' => 'string'],
				'contactmomentId' => ['type' => 'string'],
			],
			'required' => ['channel', 'direction'],
			'followUp' => false,
		],
		[
			'slug' => self::MAIL_IN,
			'title' => 'Inkomende e-mail',
			'description' => 'A message that arrived and was filed on this case. Open until a handler closes it.',
			'properties' => [
				'sender' => ['type' => 'string'],
				'subject' => ['type' => 'string'],
				'outcome' => ['type' => 'string'],
				'intakeEntryId' => ['type' => 'string'],
			],
			'required' => ['sender'],
			'followUp' => true,
		],
		[
			'slug' => self::MAIL_OUT,
			'title' => 'Uitgaande e-mail',
			'description' => 'A message this organisation sent from the case.',
			'properties' => [
				'recipient' => ['type' => 'string'],
				'subject' => ['type' => 'string'],
				'documentId' => ['type' => 'string'],
				// Delivery is sent, sent-not-filed or queued (inbound-mail-filters REQ-IMF-11):
				// a message the mail account took but could not send yet stays
				// visible on the case as queued, never silently dropped.
				'delivery' => ['type' => 'string'],
				'sender' => ['type' => 'string'],
			],
			'required' => ['recipient'],
			'followUp' => false,
		],
		[
			'slug' => self::PORTAL_MESSAGE,
			'title' => 'Bericht in de berichtenbox',
			'description' => 'A message delivered to the citizen inbox. The recipient identifier is deliberately not a field.',
			'properties' => [
				'subject' => ['type' => 'string'],
				'messageId' => ['type' => 'string'],
				'status' => ['type' => 'string'],
			],
			'required' => ['subject'],
			'followUp' => false,
		],
		[
			'slug' => self::PORTAL_MESSAGE_IN,
			'title' => 'Bericht van de indiener',
			'description' => 'A message the applicant sent about this case through the portal. Open until a handler answers it.',
			'properties' => [
				'subject' => ['type' => 'string'],
				'messageId' => ['type' => 'string'],
				'sender' => ['type' => 'string'],
				'sentAt' => ['type' => 'string'],
			],
			'required' => ['subject', 'messageId'],
			'followUp' => true,
		],
		[
			'slug' => self::ACKNOWLEDGEMENT,
			'title' => 'Ontvangstbevestiging',
			'description' => 'The Awb 4:3a acknowledgement of receipt, and how it was sent.',
			'properties' => [
				'channel' => ['type' => 'string'],
				'recipient' => ['type' => 'string'],
				'template' => ['type' => 'string'],
				'sentAt' => ['type' => 'string'],
			],
			'required' => ['channel'],
			'followUp' => false,
		],
		[
			'slug' => self::STATUS_CHANGE,
			'title' => 'Status',
			'description' => 'A move from one status to another, who made it and why. The audit sidebar still holds the change history.',
			'properties' => [
				'from' => ['type' => 'string'],
				'to' => ['type' => 'string'],
				'actor' => ['type' => 'string'],
				'explanation' => ['type' => 'string'],
				'label' => ['type' => 'string'],
				'statusRecordId' => ['type' => 'string'],
			],
			'required' => ['to'],
			'followUp' => false,
		],
		[
			'slug' => self::TERM_EVENT,
			'title' => 'Termijn',
			'description' => 'A term starting, pausing, resuming or falling due, with the dates it moved.',
			'properties' => [
				'event' => ['type' => 'string'],
				'term' => ['type' => 'string'],
				'occurredAt' => ['type' => 'string'],
				'dueAt' => ['type' => 'string'],
				'startedAt' => ['type' => 'string'],
				'basis' => ['type' => 'string'],
				'termijnId' => ['type' => 'string'],
			],
			'required' => ['event'],
			'followUp' => false,
		],
		[
			'slug' => self::DECISION_SENT,
			'title' => 'Beschikking verzonden',
			'description' => 'A signed beschikking that left the counter, with the day it went and the way it went.',
			'properties' => [
				'channel' => ['type' => 'string'],
				'sentOn' => ['type' => 'string'],
				'decisionType' => ['type' => 'string'],
				'reference' => ['type' => 'string'],
				'beschikkingId' => ['type' => 'string'],
			],
			'required' => ['channel'],
			'followUp' => false,
		],
		[
			'slug' => self::DATA_SUBJECT_REQUEST,
			'title' => 'AVG-verzoek',
			'description' => 'What OpenRegister was asked on behalf of a data subject, and what it answered.',
			'properties' => [
				'act' => [
					'type' => 'string',
					'enum' => ['preview', 'run', 'export'],
				],
				'previewId' => ['type' => 'string'],
				'exportId' => ['type' => 'string'],
				'erasable' => ['type' => 'integer'],
				'pseudonymised' => ['type' => 'integer'],
				'protected' => ['type' => 'integer'],
				'withheld' => ['type' => 'integer'],
				'complete' => ['type' => 'boolean'],
			],
			'required' => ['act'],
			'followUp' => false,
		],
		[
			// A FOLLOW-UP ON EVERY ENTRY, for the reason inbound mail carries
			// one: something the applicant sent is open until a handler has
			// looked at it. An amended answer, a new document, an answered task
			// or a withdrawal each asks the handler to act, and the follow-up
			// is what puts the case back in the handler's queue.
			'slug' => self::APPLICANT_RESPONSE,
			'title' => 'Reactie van de indiener',
			'description' => 'Something the applicant did on their own case through the portal. Open until a handler has looked at it.',
			'properties' => [
				'act' => [
					'type' => 'string',
					'enum' => ['amendment', 'document', 'task-answer', 'answer', 'withdrawal'],
				],
				'fields' => ['type' => 'string'],
				'status' => ['type' => 'string'],
				'reason' => ['type' => 'string'],
				'occurredAt' => ['type' => 'string'],
			],
			'required' => ['act'],
			'followUp' => true,
		],
		[
			'slug' => self::STOPPING_RULE_MET,
			'title' => 'Stopregel gehaald',
			'description' => 'A recall estimate of the document review reached the stopping rule declared before review.',
			'properties' => [
				'sample' => ['type' => 'string'],
				'targetRecall' => ['type' => 'number'],
				'confidence' => ['type' => 'number'],
				'recallEstimate' => ['type' => 'number'],
				'recallLowerBound' => ['type' => 'number'],
				'n' => ['type' => 'integer'],
				'k' => ['type' => 'integer'],
			],
			'required' => ['sample', 'targetRecall', 'recallLowerBound'],
			'followUp' => false,
		],
		[
			'slug' => self::DOCUMENT,
			'title' => 'Documenten',
			'description' => 'A document linked to, reviewed on or removed from the case.',
			'properties' => [
				'act' => [
					'type' => 'string',
					'enum' => ['linked', 'reviewed', 'removed', 'added'],
				],
				'documentId' => ['type' => 'string'],
				'title' => ['type' => 'string'],
				'count' => ['type' => 'integer'],
			],
			'required' => ['act'],
			'followUp' => false,
		],
		[
			'slug' => self::MESSAGE,
			'title' => 'Berichten',
			'description' => 'A message sent or received in a channel no writer of its own covers.',
			'properties' => [
				'direction' => [
					'type' => 'string',
					'enum' => ['inbound', 'outbound'],
				],
				'channel' => ['type' => 'string'],
				'subject' => ['type' => 'string'],
				'counterpart' => ['type' => 'string'],
			],
			'required' => ['direction'],
			'followUp' => false,
		],
		[
			'slug' => self::TASK,
			'title' => 'Taken',
			'description' => 'A task on the case created, finished or handed on.',
			'properties' => [
				'act' => [
					'type' => 'string',
					'enum' => ['created', 'completed', 'reassigned', 'cancelled'],
				],
				'taskId' => ['type' => 'string'],
				'title' => ['type' => 'string'],
			],
			'required' => ['act'],
			'followUp' => false,
		],
		[
			'slug' => self::ASSIGNMENT,
			'title' => 'Toewijzing',
			'description' => 'The case picked up, handed over or put with a team.',
			'properties' => [
				'act' => [
					'type' => 'string',
					'enum' => ['picked-up', 'handed-over', 'team'],
				],
				'from' => ['type' => 'string'],
				'to' => ['type' => 'string'],
			],
			'required' => ['act'],
			'followUp' => false,
		],
		[
			'slug' => self::SESSION,
			'title' => 'Sessies',
			'description' => 'A session the case type declares, such as a hearing, planned, held or waived.',
			'properties' => [
				'act' => [
					'type' => 'string',
					'enum' => ['planned', 'held', 'waived'],
				],
				'sessionId' => ['type' => 'string'],
				'sessionKey' => ['type' => 'string'],
				'scheduledDate' => ['type' => 'string'],
			],
			'required' => ['act'],
			'followUp' => false,
		],
		[
			'slug' => self::REPORTER_REVEALED,
			'title' => 'Melder onthuld',
			'description' => 'A custodian allowed the reveal of who made a report filed without an account. Names who asked, why and '
				.'which fields were shown, never their values; read by the custodian group alone.',
			'properties' => [
				'requestedBy' => ['type' => 'string'],
				'custodian' => ['type' => 'string'],
				'motivation' => ['type' => 'string'],
				'revealedFields' => ['type' => 'array', 'items' => ['type' => 'string']],
				'revealedAt' => ['type' => 'string'],
			],
			'required' => ['requestedBy', 'custodian'],
			'followUp' => false,
		],
	];

	/**
	 * The standard notes, in the shape `TextBlockService::declareBlock()` takes.
	 *
	 * A placeholder OpenRegister cannot fill is LEFT STANDING rather than
	 * emptied, which is what makes a half-filled block visible to the handler
	 * before they send it instead of after.
	 *
	 * @var array<int, array<string, string>>
	 */
	public const TEXT_BLOCKS = [
		[
			'slug' => 'dossiq-terugbelverzoek',
			'title' => 'Terugbelverzoek',
			'body' => 'Verzoek om terug te bellen over zaak {{identifier}}. Bereikbaar op: ',
		],
		[
			'slug' => 'dossiq-stukken-opgevraagd',
			'title' => 'Stukken opgevraagd',
			'body' => 'Voor zaak {{identifier}} zijn aanvullende stukken opgevraagd bij de aanvrager. Gevraagd is: ',
		],
		[
			'slug' => 'dossiq-telefonisch-toegelicht',
			'title' => 'Telefonisch toegelicht',
			'body' => 'De stand van zaak {{identifier}} is telefonisch toegelicht aan de aanvrager.',
		],
		[
			'slug' => 'dossiq-doorgezet-naar-collega',
			'title' => 'Doorgezet naar collega',
			'body' => 'Zaak {{identifier}} is inhoudelijk doorgezet. Reden: ',
		],
	];
}//end interface
