<?php

/**
 * Sends a case type's message templates for one moment a case reached.
 *
 * Queued by {@see \OCA\Dossiq\Listener\MessageTemplateMomentListener} after a
 * case save, so a slow or failing mail never holds up or rolls back the save.
 * It reads the case, takes its case type's active templates whose `moment` is
 * this one, and sends each through the `sendMessage` action handler, which
 * renders it, keeps the opt-out (a template of category `case-update` is not
 * sent to an applicant who opted out; `besluit` and `statutory` are), files
 * the mail on the case and claims the send once per case, template, moment
 * and occurrence.
 *
 * Channels (DECISION, helper-dossiq-2, 4 Dec 2026): `email`, and
 * `mailbox-then-email` and a template without a channel by e-mail, because no
 * government message box transport is commissioned (dossiq-delivers-nothing)
 * and e-mail is how a template went out by hand before. `mailbox`, `portal` and
 * `post` have no transport on this path and are not sent automatically.
 *
 * @category BackgroundJob
 * @package  OCA\Dossiq\BackgroundJob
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
 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Kernel\Contracts\EmailTemplateServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SendTemplateMessageHandlerInterface;
use OCA\Dossiq\Service\Notification\InstanceNoticeFallback;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ReferenceId;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Sends the templates of one reached moment.
 *
 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
 */
class MessageMomentJob extends QueuedJob {

	/**
	 * The channels this path sends by e-mail; '' is a template without a channel.
	 *
	 * @var array<int, string>
	 */
	public const EMAIL_CHANNELS = ['email', 'mailbox-then-email', ''];

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory               $time        The time factory.
	 * @param CaseStatusStore            $cases       Reads the case.
	 * @param EmailTemplateServiceInterface       $templates   The case type's active templates.
	 * @param SendTemplateMessageHandlerInterface $sender      Renders, sends once and files a template.
	 * @param SettingsService            $settings    Gives OpenRegister's object service, for the system scope.
	 * @param IUserSession               $userSession Cleared for the run, so the system scope holds.
	 * @param LoggerInterface            $logger      The logger.
	 * @param InstanceNoticeFallback|null $fallback   The instance text for a declared moment without a template.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly CaseStatusStore $cases,
		private readonly EmailTemplateServiceInterface $templates,
		private readonly SendTemplateMessageHandlerInterface $sender,
		private readonly SettingsService $settings,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly ?InstanceNoticeFallback $fallback = null,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Send the templates of the moment, in the system scope.
	 *
	 * @param mixed $argument `{caseId, moment, occurrence}`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
	 */
	#[Override]
	protected function run($argument): void {
		$previous = $this->userSession->getUser();
		$this->userSession->setVolatileActiveUser(null);
		try {
			$objectService = $this->settings->getObjectService();
			if ($objectService !== null && method_exists($objectService, 'runAsSystem') === true) {
				$objectService->runAsSystem(fn () => $this->send(argument: $argument));
				return;
			}

			$this->send(argument: $argument);
		} finally {
			$this->userSession->setVolatileActiveUser($previous);
		}
	}//end run()

	/**
	 * Send every active template of the case type on this moment.
	 *
	 * @param mixed $argument `{caseId, moment, occurrence}`.
	 *
	 * @return array<int, string> The ids of the templates sent (or already sent before).
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
	 * @spec openspec/changes/instance-notice-texts/specs/burger-notifications/spec.md#requirement-a-declared-moment-without-a-case-type-template-gets-the-instance-text-req-ntx-002
	 */
	public function send(mixed $argument): array {
		if (is_array($argument) === false) {
			return [];
		}

		$caseId = (string)($argument['caseId'] ?? '');
		$moment = (string)($argument['moment'] ?? '');
		$occurrence = (string)($argument['occurrence'] ?? '');
		if ($caseId === '' || $moment === '') {
			return [];
		}

		$case = $this->cases->loadCase(caseId: $caseId);
		$caseTypeId = (new ReferenceId())->idOf(value: ($case['caseType'] ?? null));
		if ($case === null || $caseTypeId === '') {
			return [];
		}

		$onMoment = $this->templatesOnMoment(caseTypeId: $caseTypeId, moment: $moment);
		if ($onMoment === []) {
			// No template of its own on this moment, on any channel: the
			// instance text, when the case type declares the moment
			// (instance-notice-texts). A template on another channel still
			// wins, so nothing goes out beside it.
			return $this->sendInstanceText(case: $case, moment: $moment, occurrence: $occurrence);
		}

		$sent = [];
		foreach ($this->byEmail(templates: $onMoment) as $templateId) {
			if ($this->sendOne(case: $case, templateId: $templateId, once: $moment . ':' . $templateId . ':' . $occurrence) === true) {
				$sent[] = $templateId;
			}
		}

		return $sent;
	}//end send()

	/**
	 * Send the instance text for a moment the case type has no template on.
	 *
	 * @param array<string, mixed> $case       The case.
	 * @param string               $moment     The moment.
	 * @param string               $occurrence The occurrence.
	 *
	 * @return array<int, string> ['instance:<moment>'] when it was sent, else [].
	 *
	 * @spec openspec/changes/instance-notice-texts/specs/burger-notifications/spec.md#requirement-a-declared-moment-without-a-case-type-template-gets-the-instance-text-req-ntx-002
	 */
	private function sendInstanceText(array $case, string $moment, string $occurrence): array {
		if ($this->fallback === null) {
			return [];
		}

		try {
			$sent = $this->fallback->send(case: $case, moment: $moment, occurrence: $occurrence);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq message moment: the instance text was not sent', ['moment' => $moment, 'error' => $e->getMessage()]);
			return [];
		}

		if ($sent === true) {
			return ['instance:' . $moment];
		}

		return [];
	}//end sendInstanceText()

	/**
	 * The case type's active templates on this moment, on any channel.
	 *
	 * @param string $caseTypeId The case type.
	 * @param string $moment     The moment.
	 *
	 * @return array<int, array<string, mixed>> The templates.
	 */
	private function templatesOnMoment(string $caseTypeId, string $moment): array {
		$onMoment = [];
		foreach ($this->templates->listTemplates(caseTypeId: $caseTypeId) as $template) {
			$id = (string)($template['id'] ?? ($template['@self']['id'] ?? ''));
			if ($id === '' || (string)($template['moment'] ?? '') !== $moment) {
				continue;
			}

			$template['id'] = $id;
			$onMoment[]     = $template;
		}

		return $onMoment;
	}//end templatesOnMoment()

	/**
	 * The ids of the templates that go by e-mail; the others are logged and skipped.
	 *
	 * @param array<int, array<string, mixed>> $templates The templates on the moment.
	 *
	 * @return array<int, string> The template ids.
	 */
	private function byEmail(array $templates): array {
		$ids = [];
		foreach ($templates as $template) {
			$id = (string)$template['id'];
			$channel = (string)($template['channel'] ?? '');
			if (in_array($channel, self::EMAIL_CHANNELS, true) === false) {
				$this->logger->info(
					'Dossiq message moment: template {template} goes out through {channel}, which has no transport on this path; not sent',
					['template' => $id, 'channel' => $channel]
				);
				continue;
			}

			$ids[] = $id;
		}

		return $ids;
	}//end byEmail()

	/**
	 * Send one template to the applicant, once for this claim.
	 *
	 * @param array<string, mixed> $case       The case.
	 * @param string               $templateId The template.
	 * @param string               $once       The claim: moment, template and occurrence.
	 *
	 * @return boolean TRUE when it was sent now or before.
	 */
	private function sendOne(array $case, string $templateId, string $once): bool {
		try {
			$result = $this->sender->handle(
				actionConfig: ['emailTemplate' => $templateId, 'onceKey' => 'message-moment:' . $once],
				case: $case,
				transitionContext: []
			);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq message moment: the template was not sent', ['template' => $templateId, 'error' => $e->getMessage()]);
			return false;
		}

		if ($result->succeeded === false) {
			$this->logger->info('Dossiq message moment: the template was not sent', ['template' => $templateId, 'reason' => $result->error]);
		}

		return $result->succeeded;
	}//end sendOne()
}//end class
