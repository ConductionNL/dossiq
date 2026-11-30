<?php

/**
 * Dossiq Notifier.
 *
 * Renders Dossiq's Nextcloud notifications for the bell menu.
 * MentionNotificationService raises `note_mention` notifications when a
 * saved note contains an `@mention` (nc-vue #207, CnNotesTab); this
 * INotifier turns the stored subject key + parameters into localised
 * text with an icon.
 *
 * @category Notification
 * @package  OCA\Dossiq\Notification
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
 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Notification;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\NotifierInterface;
use OCA\Dossiq\Service\QuotaLimitLabel;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;

/**
 * Parses Dossiq notifications into localised, rendered form.
 *
 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md
 */
class Notifier implements INotifier, NotifierInterface {

	/**
	 * The subject key for an @mention in a note.
	 */
	public const SUBJECT_NOTE_MENTION = 'note_mention';

	/**
	 * The subject key a `notify` transition action dispatches.
	 */
	public const SUBJECT_CASE_STATUS_CHANGED = 'case_status_changed';

	/**
	 * The subject key a `notifyRole` automatic action dispatches.
	 */
	public const SUBJECT_CASE_ROLE_NOTIFIED = 'case_role_notified';

	/**
	 * The subject key MilestoneStallActs dispatches for a stalled milestone.
	 */
	public const SUBJECT_MILESTONE_BOTTLENECK = 'milestone_bottleneck';

	/**
	 * Advice was asked of the recipient. Two keys, one event: AdviceNotifier
	 * raises `advies_aangevraagd` on the status transition and
	 * `advice_requested` when the request object is created. Both are live
	 * senders, so both are rendered, and they read the same because they mean
	 * the same. Collapsing them into one key is a sender change, not a
	 * renderer change, and it belongs with whoever retires the duplicate.
	 */
	public const SUBJECT_ADVICE_REQUESTED_NL = 'advies_aangevraagd';

	/**
	 * Advice was asked of the recipient, raised at object creation.
	 *
	 * {@see self::SUBJECT_ADVICE_REQUESTED_NL} for why there are two.
	 */
	public const SUBJECT_ADVICE_REQUESTED = 'advice_requested';

	/**
	 * The advice the recipient asked for has come back.
	 */
	public const SUBJECT_ADVICE_RECEIVED = 'advies_ontvangen';

	/**
	 * An advice request the recipient owes an answer on is still open.
	 */
	public const SUBJECT_ADVICE_REMINDER = 'advies_herinnering';

	/**
	 * A Woo request is approaching its decision term.
	 */
	public const SUBJECT_WOO_DEADLINE_WARNING = 'woo_deadline_warning';

	/**
	 * A Woo request has run past its decision term.
	 */
	public const SUBJECT_WOO_DEADLINE_OVERDUE = 'woo_deadline_overdue';

	/**
	 * A permit case is approaching its decision term.
	 */
	public const SUBJECT_DSO_DEADLINE_WARNING = 'dso_deadline_warning';

	/**
	 * A permit case has little time left to decide.
	 */
	public const SUBJECT_DSO_DEADLINE_CRITICAL = 'dso_deadline_critical';

	/**
	 * A permit case has run past its decision term.
	 */
	public const SUBJECT_DSO_DEADLINE_OVERDUE = 'dso_deadline_overdue';

	/**
	 * Every subject key this notifier can render.
	 *
	 * A subject that is not on this list is refused in `prepare()`, and
	 * Nextcloud then drops the notification before the recipient sees it. A
	 * sender adding a subject key adds it here in the same change.
	 *
	 * @var array<int, string>
	 */
	/**
	 * The appconfig key prefix of an administrator's own notification text
	 * (REQ-CRS-13; the keys are ConfigKeys::NOTIFICATION_TEXT_KEYS).
	 *
	 * @var string
	 */
	public const TEXT_KEY_PREFIX = 'notification_text_';

	/**
	 * Subjects that share another subject's text: the Dutch-named advice
	 * request is the same notification as the English-named one.
	 *
	 * @var array<string, string>
	 */
	private const TEXT_KEY_ALIASES = [
		self::SUBJECT_ADVICE_REQUESTED_NL => self::SUBJECT_ADVICE_REQUESTED,
	];

	private const KNOWN_SUBJECTS = [
		self::SUBJECT_NOTE_MENTION,
		self::SUBJECT_CASE_STATUS_CHANGED,
		self::SUBJECT_CASE_ROLE_NOTIFIED,
		self::SUBJECT_MILESTONE_BOTTLENECK,
		self::SUBJECT_CASES_REASSIGNED,
		self::SUBJECT_SUBSTITUTION_REGISTERED,
		self::SUBJECT_ADVICE_REQUESTED_NL,
		self::SUBJECT_ADVICE_REQUESTED,
		self::SUBJECT_ADVICE_RECEIVED,
		self::SUBJECT_ADVICE_REMINDER,
		self::SUBJECT_WOO_DEADLINE_WARNING,
		self::SUBJECT_WOO_DEADLINE_OVERDUE,
		self::SUBJECT_DSO_DEADLINE_WARNING,
		self::SUBJECT_DSO_DEADLINE_CRITICAL,
		self::SUBJECT_DSO_DEADLINE_OVERDUE,
		self::SUBJECT_TERM_NEARING,
		self::SUBJECT_TERM_EXCEEDED,
		self::SUBJECT_STUF_CIRCUIT_OPEN,
		self::SUBJECT_STUF_TIMEOUT,
		self::SUBJECT_STUF_PERMANENT_ERROR,
		self::SUBJECT_APPLICANT_RESPONDED,
		self::SUBJECT_APPLICANT_WITHDREW,
		self::SUBJECT_BACKGROUND_ACCOUNT_MISSING,
		self::SUBJECT_QUOTA_SOFT_LIMIT,
	];

	/**
	 * Constructor.
	 *
	 * @param IFactory $l10nFactory Resolves the localisation for the recipient's language.
	 * @param IURLGenerator $urlGenerator Builds the notification icon URL.
	 * @param QuotaLimitLabel $quotaLabels Words a quota limit.
	 * @param IAppConfig|null $appConfig The administrator's own notification texts (REQ-CRS-13); null keeps the shipped wording.
	 */
	public function __construct(
		private readonly IFactory $l10nFactory,
		private readonly IURLGenerator $urlGenerator,
		private readonly QuotaLimitLabel $quotaLabels = new QuotaLimitLabel(),
		private readonly ?IAppConfig $appConfig = null,
	) {
	}//end __construct()

	/**
	 * Identifier of the notifier, only use [a-z0-9_].
	 *
	 * @return string
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md
	 */
	public function getID(): string {
		return AppIdentity::APP_ID;
	}//end getID()

	/**
	 * Human-readable name describing the notifier.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md
	 */
	public function getName(): string {
		return 'Dossiq';
	}//end getName()

	/**
	 * The administrator's own text for this kind of notification, or ''.
	 *
	 * Read on every prepare, so a saved text reaches the next notification of
	 * that kind without a restart. It replaces the message under the subject;
	 * the subject keeps the shipped wording, because it is what the bell lists
	 * and what a reader scans by. `{name}` in the text is filled with the
	 * notification's own parameter of that name when that parameter is a
	 * scalar, and left as written otherwise, so a placeholder the kind does
	 * not carry stays visible rather than disappearing into a blank.
	 *
	 * @param NotificationText $text The notification being worded.
	 *
	 * @return string The text, or '' to keep the shipped wording.
	 *
	 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-notification-req-crs-13
	 */
	private function customText(NotificationText $text): string {
		if ($this->appConfig === null) {
			return '';
		}

		$subjectKey = (self::TEXT_KEY_ALIASES[$text->subjectKey] ?? $text->subjectKey);
		$custom     = trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::TEXT_KEY_PREFIX.$subjectKey, ''));
		if ($custom === '') {
			return '';
		}

		$fill = [];
		foreach ($text->parameters as $name => $value) {
			if (is_string($name) === true && is_scalar($value) === true) {
				$fill['{'.$name.'}'] = (string)$value;
			}
		}

		return strtr($custom, $fill);
	}//end customText()

	/**
	 * Prepare a Dossiq notification for display.
	 *
	 * @param INotification $notification The raw notification.
	 * @param string $languageCode The recipient's language code.
	 *
	 * @return INotification The prepared notification.
	 *
	 * @throws UnknownNotificationException When the notification is not a Dossiq one.
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md
	 */
	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== AppIdentity::APP_ID) {
			throw new UnknownNotificationException('Notification not handled by Dossiq');
		}

		$subjectKey = $notification->getSubject();
		if (in_array($subjectKey, self::KNOWN_SUBJECTS, true) === false) {
			throw new UnknownNotificationException('Unknown Dossiq notification subject');
		}

		$text = new NotificationText();
		$text->subjectKey = $subjectKey;
		$text->l = $this->l10nFactory->get(AppIdentity::APP_ID, $languageCode);
		$text->parameters = $notification->getSubjectParameters();

		[$subject, $message] = $this->wording(text: $text);

		$custom = $this->customText(text: $text);
		if ($custom !== '') {
			$message = $custom;
		}

		$notification->setParsedSubject($subject);
		$notification->setParsedMessage($message);
		$notification->setIcon(
			$this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(AppIdentity::APP_ID, 'app-dark.svg'))
		);

		return $notification;
	}//end prepare()

	/**
	 * The [subject, message] pair of a known subject.
	 *
	 * @param NotificationText $text The notification being worded.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md
	 */
	private function wording(NotificationText $text): array {
		$subjectRaw = $text->parameters;
		$l = $text->l;

		return match ($text->subjectKey) {
			self::SUBJECT_CASE_STATUS_CHANGED => $this->caseStatusChangedText(subjectRaw: $subjectRaw, l: $l),
			self::SUBJECT_CASE_ROLE_NOTIFIED => $this->caseRoleNotifiedText(subjectRaw: $subjectRaw, l: $l),
			self::SUBJECT_MILESTONE_BOTTLENECK => $this->milestoneBottleneckText(subjectRaw: $subjectRaw, l: $l),
			self::SUBJECT_CASES_REASSIGNED => $this->casesReassignedText(subjectRaw: $subjectRaw, l: $l),
			self::SUBJECT_SUBSTITUTION_REGISTERED => $this->substitutionRegisteredText(subjectRaw: $subjectRaw, l: $l),
			self::SUBJECT_ADVICE_REQUESTED_NL,
			self::SUBJECT_ADVICE_REQUESTED,
			self::SUBJECT_ADVICE_RECEIVED,
			self::SUBJECT_ADVICE_REMINDER => $this->adviceText(text: $text),
			default => $this->deadlineWording(text: $text),
		};
	}//end wording()

	/**
	 * The [subject, message] pair of a deadline subject, or of any later subject.
	 *
	 * @param NotificationText $text The notification being worded.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md
	 */
	private function deadlineWording(NotificationText $text): array {
		$l = $text->l;

		return match ($text->subjectKey) {
			self::SUBJECT_WOO_DEADLINE_WARNING,
			self::SUBJECT_WOO_DEADLINE_OVERDUE => $this->wooDeadlineText(text: $text),
			self::SUBJECT_TERM_NEARING,
			self::SUBJECT_TERM_EXCEEDED => $this->termDeadlineText(text: $text),
			self::SUBJECT_DSO_DEADLINE_WARNING,
			self::SUBJECT_DSO_DEADLINE_CRITICAL,
			self::SUBJECT_DSO_DEADLINE_OVERDUE => $this->permitDeadlineText(subjectKey: $text->subjectKey, l: $l),
			default => $this->systemWording(text: $text),
		};
	}//end deadlineWording()

	/**
	 * The [subject, message] pair of a system, applicant or quota subject, or of a note mention.
	 *
	 * @param NotificationText $text The notification being worded.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md
	 */
	private function systemWording(NotificationText $text): array {
		$subjectRaw = $text->parameters;
		$l = $text->l;

		return match ($text->subjectKey) {
			self::SUBJECT_STUF_CIRCUIT_OPEN,
			self::SUBJECT_STUF_TIMEOUT,
			self::SUBJECT_STUF_PERMANENT_ERROR => $this->stufText(subjectKey: $text->subjectKey, l: $l),
			self::SUBJECT_APPLICANT_RESPONDED,
			self::SUBJECT_APPLICANT_WITHDREW => $this->applicantText(text: $text),
			self::SUBJECT_BACKGROUND_ACCOUNT_MISSING => $this->backgroundAccountText(l: $l),
			self::SUBJECT_QUOTA_SOFT_LIMIT => $this->quotaSoftLimitText(subjectRaw: $subjectRaw, l: $l),
			default => $this->noteMentionText(subjectRaw: $subjectRaw, l: $l),
		};
	}//end systemWording()

	/**
	 * The `note_mention` wording.
	 *
	 * @param array<string,mixed> $subjectRaw The stored subject parameters
	 *                                        (`actorDisplayName`, `register`, `schema`, `objectId`, `noteId`).
	 * @param \OCP\IL10N $l The recipient-language localisation.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md
	 */
	private function noteMentionText(array $subjectRaw, \OCP\IL10N $l): array {
		$actorDisplayName = (string)($subjectRaw['actorDisplayName'] ?? '');

		$subject = $l->t('You were mentioned in a note');
		if ($actorDisplayName !== '') {
			$subject = $l->t('%s mentioned you in a note', [$actorDisplayName]);
		}

		return [$subject, $l->t('Open the record to see the full note.')];
	}//end noteMentionText()

	/**
	 * The `case_status_changed` wording.
	 *
	 * The `message` parameter is written by whoever configured the `notify`
	 * action on the transition, so it is shown as given. When they left it
	 * empty the recipient still gets the one thing worth doing next.
	 *
	 * @param array<string,mixed> $subjectRaw The stored subject parameters
	 *                                        (`caseId`, `transitionLabel`, `message`).
	 * @param \OCP\IL10N $l The recipient-language localisation.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function caseStatusChangedText(array $subjectRaw, \OCP\IL10N $l): array {
		$transitionLabel = trim((string)($subjectRaw['transitionLabel'] ?? ''));

		$subject = $l->t('A case you handle changed status');
		if ($transitionLabel !== '') {
			$subject = $l->t('A case you handle changed status: %s', [$transitionLabel]);
		}

		$message = trim((string)($subjectRaw['message'] ?? ''));
		if ($message === '') {
			$message = $l->t('Open the case to see what changed.');
		}

		return [$subject, $message];
	}//end caseStatusChangedText()

	/**
	 * The `case_role_notified` wording.
	 *
	 * The `message` parameter is written by whoever configured the
	 * `notifyRole` action, so it is shown as given. The role slug is NOT in
	 * the wording: it is workflow-configuration vocabulary, and a recipient
	 * who never opened the workflow editor cannot read it.
	 *
	 * @param array<string,mixed> $subjectRaw The stored subject parameters
	 *                                        (`caseId`, `roleSlug`, `message`).
	 * @param \OCP\IL10N $l The recipient-language localisation.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/automatic-actions/spec.md
	 */
	private function caseRoleNotifiedText(array $subjectRaw, \OCP\IL10N $l): array {
		$subject = $l->t('A case you handle needs your attention');

		$message = trim((string)($subjectRaw['message'] ?? ''));
		if ($message === '') {
			$message = $l->t('Open the case to see what to do next.');
		}

		return [$subject, $message];
	}//end caseRoleNotifiedText()

	/**
	 * The `milestone_bottleneck` wording.
	 *
	 * MilestoneStallActs also stores a raw `plain` message in hardcoded
	 * Dutch. Whatever `prepare()` parses wins on screen, so from here the
	 * recipient reads their own language. The raw message is left where it is:
	 * it sits in stored notification rows, and rewriting those is a data
	 * migration, not a rendering change.
	 *
	 * @param array<string,mixed> $subjectRaw The stored subject parameters
	 *                                        (`milestone`, `daysOverdue`).
	 * @param \OCP\IL10N $l The recipient-language localisation.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md#REQ-W2L-005
	 */
	private function milestoneBottleneckText(array $subjectRaw, \OCP\IL10N $l): array {
		$milestone = trim((string)($subjectRaw['milestone'] ?? ''));

		$subject = $l->t('A case is stuck on a milestone');
		if ($milestone !== '') {
			$subject = $l->t('A case is stuck on %s', [$milestone]);
		}

		// The count goes after a colon rather than into a sentence. This
		// catalogue has no plural pipeline: nothing writes `_one_::_many_`
		// entries and no tool builds them, so an `IL10N::n()` here would look
		// up a key that is not there and hand every Dutch reader the English
		// string. A label reads correctly at one and at twenty.
		$daysOverdue = (int)($subjectRaw['daysOverdue'] ?? 0);
		if ($daysOverdue > 0) {
			return [
				$subject,
				$l->t('Days past the planned date: %s. Open the case and move it on.', [$daysOverdue]),
			];
		}

		return [$subject, $l->t('Open the case and move it on.')];
	}//end milestoneBottleneckText()

	/**
	 * The `cases_reassigned` wording.
	 *
	 * @param array<string,mixed> $subjectRaw The stored subject parameters
	 *                                        (`fromUser`, `count`).
	 * @param \OCP\IL10N $l The recipient-language localisation.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md#REQ-W2L-005
	 */
	private function casesReassignedText(array $subjectRaw, \OCP\IL10N $l): array {
		$count = (int)($subjectRaw['count'] ?? 0);
		$fromUser = trim((string)($subjectRaw['fromUser'] ?? ''));

		$subject = $l->t('Cases were transferred to you');

		if ($fromUser !== '' && $count > 0) {
			return [
				$subject,
				$l->t(
					'Cases from %1$s: %2$s. Open your case list to see them.',
					[$fromUser, $count],
				),
			];
		}

		return [$subject, $l->t('Open your case list to see what is new.')];
	}//end casesReassignedText()

	/**
	 * The wording of a registered substitution, for whichever party receives it.
	 *
	 * `role` says who is reading: the substitute learns whom they cover and
	 * until when, the absentee learns who covers them. Every parameter can be
	 * missing, and the message then still says where to look.
	 *
	 * @param array<string, mixed> $subjectRaw The subject parameters (`role`, `absentee`, `substitute`, `startDate`, `endDate`).
	 * @param \OCP\IL10N           $l          The recipient-language localisation.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#handler-registers-their-own-substitution
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#coordinator-registers-a-substitution-on-behalf-of-an-absent-handler
	 */
	private function substitutionRegisteredText(array $subjectRaw, \OCP\IL10N $l): array {
		$absentee = trim((string)($subjectRaw['absentee'] ?? ''));
		$substitute = trim((string)($subjectRaw['substitute'] ?? ''));
		$start = trim((string)($subjectRaw['startDate'] ?? ''));
		$end = trim((string)($subjectRaw['endDate'] ?? ''));
		$hasPeriod = ($start !== '' && $end !== '');

		if (($subjectRaw['role'] ?? '') === 'absentee') {
			$subject = $l->t('A substitute was registered for you');
			if ($substitute !== '' && $hasPeriod === true) {
				return [$subject, $l->t('%1$s covers your work from %2$s through %3$s.', [$substitute, $start, $end])];
			}

			return [$subject, $l->t('Open your substitution settings to see who covers your work.')];
		}

		$subject = $l->t('You were registered as substitute');
		if ($absentee !== '' && $hasPeriod === true) {
			return [
				$subject,
				$l->t('You cover %1$s from %2$s through %3$s. Their open work shows in your My work.', [$absentee, $start, $end]),
			];
		}

		return [$subject, $l->t('Open My work to see the work you cover.')];
	}//end substitutionRegisteredText()

	/**
	 * The four advice wordings.
	 *
	 * `message` carries the advice subject on the request keys, so it is shown
	 * as given. When it is empty the recipient still gets the next step.
	 *
	 * @param NotificationText $text The notification being worded (`object`, and a
	 *                               `message` the sender may have set separately).
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md#REQ-W2L-005
	 */
	private function adviceText(NotificationText $text): array {
		$l = $text->l;

		[$subject, $fallback] = match ($text->subjectKey) {
			self::SUBJECT_ADVICE_RECEIVED => [
				$l->t('Your advice request was answered'),
				$l->t('Open the request to read the advice.'),
			],
			self::SUBJECT_ADVICE_REMINDER => [
				$l->t('An advice request is still open'),
				$l->t('Open the request and send your advice.'),
			],
			default => [
				$l->t('You were asked for advice'),
				$l->t('Open the request to see what is asked.'),
			],
		};

		$message = trim((string)($text->parameters['message'] ?? ''));
		if ($message === '') {
			$message = $fallback;
		}

		return [$subject, $message];
	}//end adviceText()

	/**
	 * The two Woo deadline wordings.
	 *
	 * The Woo keys carry `daysRemaining`; the permit keys carry only the case,
	 * because DsoDeadlineTimerFiredListener decides the tier itself and sends the tier rather
	 * than the count. So the Woo warning names a number and the permit warning
	 * does not, which is the honest split: inventing a count the sender never
	 * measured would read as precision the notification does not have.
	 *
	 * @param NotificationText $text The notification being worded (`caseId`, `daysRemaining`).
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md#REQ-W2L-005
	 */
	private function wooDeadlineText(NotificationText $text): array {
		$l = $text->l;
		if ($text->subjectKey === self::SUBJECT_WOO_DEADLINE_OVERDUE) {
			return [
				$l->t('A Woo deadline has passed'),
				$l->t('The legal term has run out. Decide on this request now.'),
			];
		}

		$daysRemaining = (int)($text->parameters['daysRemaining'] ?? 0);
		$subject = $l->t('A Woo request is nearing its deadline');
		if ($daysRemaining > 0) {
			return [
				$subject,
				$l->t('Days left to decide: %s. Open the request.', [$daysRemaining]),
			];
		}

		return [$subject, $l->t('Open the request and plan the decision.')];
	}//end wooDeadlineText()

	/**
	 * The two case term wordings.
	 *
	 * @param NotificationText $text The notification being worded (`caseId`, `daysRemaining`).
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md#REQ-W2L-005
	 */
	private function termDeadlineText(NotificationText $text): array {
		$l = $text->l;
		if ($text->subjectKey === self::SUBJECT_TERM_EXCEEDED) {
			return [
				$l->t('A case deadline has passed'),
				$l->t('The legal term has run out. Decide on this case now.'),
			];
		}

		return [
			$l->t('A case is nearing its deadline'),
			$l->t('Days left to decide: %s. Open the case.', [(int)($text->parameters['daysRemaining'] ?? 0)]),
		];
	}//end termDeadlineText()

	/**
	 * The three permit deadline wordings; the permit keys carry the tier, not a count.
	 *
	 * @param string     $subjectKey The subject key being rendered.
	 * @param \OCP\IL10N $l          The recipient-language localisation.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md#REQ-W2L-005
	 */
	private function permitDeadlineText(string $subjectKey, \OCP\IL10N $l): array {
		if ($subjectKey === self::SUBJECT_DSO_DEADLINE_OVERDUE) {
			return [
				$l->t('A permit deadline has passed'),
				$l->t('The legal term has run out. Decide on this case now.'),
			];
		}

		if ($subjectKey === self::SUBJECT_DSO_DEADLINE_CRITICAL) {
			return [
				$l->t('A permit deadline is close'),
				$l->t('Little time is left. Open the case and decide.'),
			];
		}

		return [
			$l->t('A permit case is nearing its deadline'),
			$l->t('Open the case and plan the decision.'),
		];
	}//end permitDeadlineText()

	/**
	 * The text for an admin while the background jobs have no service account.
	 *
	 * @param \OCP\IL10N $l The recipient's localisation.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 */
	private function backgroundAccountText(\OCP\IL10N $l): array {
		return [
			$l->t('Dossiq background jobs have no service account'),
			$l->t('Reminders on suspended terms are not sent and nothing is saved until you choose an account in the Dossiq settings.'),
		];
	}//end backgroundAccountText()

	/**
	 * The text for a tenant administrator when the tenant nears a quota limit.
	 *
	 * @param array<string,mixed> $subjectRaw The stored subject parameters.
	 * @param \OCP\IL10N          $l          The recipient's localisation.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/changes/tenant-quotas-enforced-and-billing-shown/specs/tenant-quotas/spec.md#requirement-a-tenant-past-its-hard-quota-cannot-create-more-req-tq-enf-01
	 */
	private function quotaSoftLimitText(array $subjectRaw, \OCP\IL10N $l): array {
		$label = $this->quotaLabels->label(
			l: $l,
			quotaType: (string)($subjectRaw['quotaType'] ?? ''),
			limit: (int)($subjectRaw['limit'] ?? 0)
		);

		return [
			$l->t('Your organisation is close to its limit of %s', [$label]),
			$l->t('Used this period: %1$s of %2$s.', [(string)(int)($subjectRaw['used'] ?? 0), $label]),
		];
	}//end quotaSoftLimitText()

	/**
	 * The three StUF wordings.
	 *
	 * These go to every member of the admin group, so they name the thing an
	 * administrator can act on: the endpoint. The endpoint id travels as a
	 * subject parameter and stays out of the wording, because a UUID in a bell
	 * notification is noise.
	 *
	 * @param string $subjectKey The subject key being rendered.
	 * @param \OCP\IL10N $l The recipient-language localisation.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md#REQ-W2L-005
	 */
	private function stufText(string $subjectKey, \OCP\IL10N $l): array {
		if ($subjectKey === self::SUBJECT_STUF_TIMEOUT) {
			return [
				$l->t('A StUF message timed out'),
				$l->t('The other system did not answer. Check the endpoint and try again.'),
			];
		}

		if ($subjectKey === self::SUBJECT_STUF_PERMANENT_ERROR) {
			return [
				$l->t('A StUF message was refused'),
				$l->t('The other system rejected it. Open the endpoint log to see why.'),
			];
		}

		return [
			$l->t('A StUF connection was switched off'),
			$l->t('Too many failures in a row. Check the endpoint settings.'),
		];
	}//end stufText()

	/**
	 * The two wordings for what the applicant did in the portal.
	 *
	 * The act decides the sentence, so the handler knows before opening the
	 * case whether to look for a changed answer, a new document or a task
	 * answer. A withdrawal carries what the applicant said, shown as given
	 * because it is their words; without it the handler still gets the next
	 * step.
	 *
	 * @param NotificationText $text The notification being worded (`caseId`, `identifier`, `act`, `reason`).
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function applicantText(NotificationText $text): array {
		$l = $text->l;

		if ($text->subjectKey === self::SUBJECT_APPLICANT_WITHDREW) {
			$reason = trim((string)($text->parameters['reason'] ?? ''));
			if ($reason !== '') {
				return [
					$l->t('The applicant withdrew a case you handle'),
					$l->t('Reason given: %s', [$reason]),
				];
			}

			return [
				$l->t('The applicant withdrew a case you handle'),
				$l->t('Open the case to close it the way its case type prescribes.'),
			];
		}

		$message = match ((string)($text->parameters['act'] ?? '')) {
			'amendment' => $l->t('The applicant changed an answer in the portal. Open the case to see what changed.'),
			'document' => $l->t('The applicant added a document in the portal. Open the case to read it.'),
			'task-answer' => $l->t('The applicant answered a task in the portal. Open the case to see the answer.'),
			'answer' => $l->t('The applicant answered your question in the portal. Open the case to read the answer and say whether the request is complete.'),
			default => $l->t('Open the case to see what the applicant did.'),
		};

		return [$l->t('The applicant responded on a case you handle'), $message];
	}//end applicantText()
}//end class
