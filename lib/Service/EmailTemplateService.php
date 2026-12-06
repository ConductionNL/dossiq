<?php

/**
 * Dossiq Email Template Service
 *
 * Owns the per-zaaktype emailTemplate registry: list / create / version-bump
 * update / variable catalog / draft prefill. Per ADR-022 / case-email-integration
 * design.md this is the ONLY net-new mail logic in dossiq — sending and
 * threading are owned by NC Mail via the `email` integration leaf.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\Contracts\EmailTemplateServiceInterface;
use OCA\Dossiq\Service\Email\EmailTemplateRepository;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Override;

/**
 * CRUD + prefill for emailTemplate records.
 *
 * OpenRegister access is delegated to EmailTemplateRepository; what stays here
 * is the template domain itself — versioning, seeding and placeholder
 * resolution.
 *
 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
 */
class EmailTemplateService implements EmailTemplateServiceInterface {

	/**
	 * The template id the case E-mail tab sends for an empty draft.
	 *
	 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/case-email-integration/spec.md
	 */
	public const BLANK_TEMPLATE_ID = 'blank';

	/**
	 * Default templates seeded when a caseType has no email templates.
	 *
	 * @var array<int, array<string, string>>
	 */
	/**
	 * Placeholder names answered only for templates written before 2026-08-14.
	 *
	 * 🔴 ANSWERED, BUT NEVER SHIPPED AND NEVER OFFERED. These are the keys this
	 * map used before the English rename, and they are in bodies administrators
	 * have been editing since June, so the map still fills them. A template
	 * dossiq SHIPS must not use one: `TemplatePlaceholdersTest` checks the
	 * shipped bodies against the canonical keys with these subtracted, because
	 * a gate that accepted them would have waved the original defect through.
	 *
	 * @var array<string, string> Deprecated name to the canonical one.
	 */
	public const DEPRECATED_ALIASES = [
		'startDatum' => 'startDate',
		'einddatum' => 'endDate',
		'behandelaar' => 'handler',
	];

	/**
	 * Constructor.
	 *
	 * @param EmailTemplateRepository $repository OpenRegister persistence for templates and cases.
	 * @param LoggerInterface $logger Logger.
	 * @param IntegrationStatusService $integrationStatus Records what a mailbox test found.
	 */
	public function __construct(
		private readonly EmailTemplateRepository $repository,
		private readonly LoggerInterface $logger,
		private readonly IntegrationStatusService $integrationStatus,
	) {
	}//end __construct()

	/**
	 * Record what a shared-mailbox connection test found.
	 *
	 * Lives here rather than in the controller that runs the probe: that
	 * controller sits at PHPMD's coupling ceiling, and this service is already
	 * the one collaborator it has for everything mailbox-shaped.
	 *
	 * @param string $status One of the four integration states.
	 * @param string $message What the test reported.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	#[Override]
	public function recordMailboxStatus(string $status, string $message): void {
		$this->integrationStatus->record(key: 'mailbox', status: $status, message: $message);
	}//end recordMailboxStatus()

	/**
	 * Persist a new template (version 1).
	 *
	 * @param string $caseTypeId Owning caseType id/slug.
	 * @param array<string, mixed> $data Template payload (name/subject/body).
	 *
	 * @return array<string, mixed> The saved object.
	 *
	 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
	 */
	#[Override]
	public function createTemplate(string $caseTypeId, array $data): array {
		$payload = [
			'caseType' => $caseTypeId,
			'name' => (string)($data['name'] ?? 'Untitled'),
			'subject' => (string)($data['subject'] ?? ''),
			'body' => (string)($data['body'] ?? ''),
			'version' => 1,
			'isActive' => true,
		];

		return $this->repository->saveTemplate(payload: $this->withDelivery(payload: $payload, delivery: $data));
	}//end createTemplate()

	/**
	 * Bump-version update.
	 *
	 * Creates a NEW object with `version + 1` rather than overwriting the
	 * existing one — old versions remain queryable for audit.
	 *
	 * @param string $templateId Existing template id/slug.
	 * @param array<string, mixed> $data New payload.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
	 */
	#[Override]
	public function updateTemplate(string $templateId, array $data): array {
		$existing = $this->repository->findTemplate(templateId: $templateId);
		if ($existing === null) {
			throw new RuntimeException('Template not found');
		}

		$this->deactivate(existing: $existing, templateId: $templateId);

		$payload = $this->nextVersion(existing: $existing, data: $data);

		return $this->repository->saveTemplate(payload: $this->withDelivery(payload: $payload, delivery: array_replace($existing, $data)));
	}//end updateTemplate()

	/**
	 * Mark the prior version inactive so the active filter only sees the new copy; a failure is logged.
	 *
	 * @param array<string, mixed> $existing   The current version.
	 * @param string               $templateId Existing template id/slug.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
	 */
	private function deactivate(array $existing, string $templateId): void {
		$previous = $existing;
		$previous['isActive'] = false;
		try {
			$this->repository->saveTemplate(payload: $previous);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Could not deactivate previous email template version',
				['template' => $templateId, 'error' => $e->getMessage()]
			);
		}
	}//end deactivate()

	/**
	 * The next version's payload: the edit over the current version, one version up and active.
	 *
	 * @param array<string, mixed> $existing The current version.
	 * @param array<string, mixed> $data     New payload.
	 *
	 * @return array<string, mixed> The new version, before its delivery fields.
	 *
	 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
	 */
	private function nextVersion(array $existing, array $data): array {
		$currentVersion = (int)($existing['version'] ?? 1);

		return [
			'caseType' => $existing['caseType'] ?? '',
			'name' => (string)($data['name'] ?? ($existing['name'] ?? '')),
			'subject' => (string)($data['subject'] ?? ($existing['subject'] ?? '')),
			'body' => (string)($data['body'] ?? ($existing['body'] ?? '')),
			'version' => ($currentVersion + 1),
			'isActive' => true,
			'previousVersion' => $existing['id'] ?? null,
		];
	}//end nextVersion()

	/**
	 * Add when and how a template goes out: `moment` (a case event),
	 * `channel` and `messageCategory`, from the edit or else the version it
	 * replaces. An edit that names a field as null or empty clears it; a field
	 * neither names is left out.
	 *
	 * @param array<string, mixed> $payload  The template to save.
	 * @param array<string, mixed> $delivery The edit, laid over the version it replaces when there is one.
	 *
	 * @return array<string, mixed> The payload with the delivery fields.
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-says-when-and-how-it-goes-out
	 */
	private function withDelivery(array $payload, array $delivery): array {
		foreach (['moment', 'channel', 'messageCategory'] as $field) {
			$value = ($delivery[$field] ?? null);
			if (is_string($value) === true && $value !== '') {
				$payload[$field] = $value;
			}
		}

		return $payload;
	}//end withDelivery()

	/**
	 * List active templates for a caseType.
	 *
	 * @param string $caseTypeId CaseType id/slug.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
	 */
	#[Override]
	public function listTemplates(string $caseTypeId): array {
		return $this->repository->findActiveByCaseType(caseTypeId: $caseTypeId);
	}//end listTemplates()

	/**
	 * Variable catalog grouped by source.
	 *
	 * The keys returned here are the supported `{{placeholder}}` names; the
	 * frontend renders them in the editor sidebar.
	 *
	 * @param string $caseTypeId CaseType id/slug (reserved for future per-type
	 *                           extension of the catalog).
	 *
	 * @return array<string, array<int, string>>
	 *
	 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 */
	#[Override]
	public function getAvailableVariables(string $caseTypeId): array {
		return [
			'case' => [
				'zaakNummer',
				'titel',
				'startDate',
				'endDate',
				'deadline',
				'status',
				'handler',
			],
			'contact' => [
				'contactNaam',
				'contactEmail',
				'contactTelefoon',
			],
			'caseType' => [
				'zaaktypeNaam',
				'zaaktypeOmschrijving',
			],
		];
	}//end getAvailableVariables()

	/**
	 * Prefill a draft from a template against a case.
	 *
	 * Returns the rendered subject/body plus any unresolved variable names.
	 * Does NOT send mail — handing the draft off to NC Mail is the leaf's
	 * responsibility.
	 *
	 * @param string $caseId Case UUID.
	 * @param string $templateId Template id/slug.
	 *
	 * The template id `blank` (EmailTemplateService::BLANK_TEMPLATE_ID) is the
	 * empty draft: no subject, no body, nothing unresolved. `to` is the case's
	 * contact address, or '' when it has none.
	 *
	 * @return array{subject: string, body: string, unresolved: array<int, string>, to: string, caseId: string, templateId: string}
	 *
	 * @throws \RuntimeException When the case is final or inputs are missing.
	 *
	 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
	 */
	#[Override]
	public function prefillDraft(string $caseId, string $templateId): array {
		$template = ['subject' => '', 'body' => ''];
		if ($templateId !== self::BLANK_TEMPLATE_ID) {
			$template = $this->repository->findTemplate(templateId: $templateId);
			if ($template === null) {
				throw new RuntimeException('Template not found');
			}
		}

		$case = $this->draftableCase(caseId: $caseId);

		return $this->rendered(template: $template, case: $case) + [
			'to' => $this->buildVariableMap(case: $case)['contactEmail'],
			'caseId' => $caseId,
			'templateId' => $templateId,
		];
	}//end prefillDraft()

	/**
	 * The case a draft is written for, refused when it is missing or final.
	 *
	 * @param string $caseId Case UUID.
	 *
	 * @return array<string, mixed> The case.
	 *
	 * @throws \RuntimeException When the case is missing or final.
	 *
	 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
	 */
	private function draftableCase(string $caseId): array {
		$case = $this->repository->findCase(caseId: $caseId);
		if ($case === null) {
			throw new RuntimeException('Case not found');
		}

		if (($case['_isFinal'] ?? false) === true) {
			throw new RuntimeException('Case is in a final state — drafting is disabled');
		}

		return $case;
	}//end draftableCase()

	/**
	 * The template's subject and body resolved against the case.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $case     The case.
	 *
	 * @return array{subject: string, body: string, unresolved: array<int, string>}
	 *
	 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
	 */
	private function rendered(array $template, array $case): array {
		$vars = $this->buildVariableMap(case: $case);
		$rawSubject = (string)($template['subject'] ?? '');
		$rawBody = (string)($template['body'] ?? '');
		$subject = $this->resolve(text: $rawSubject, vars: $vars);
		$body = $this->resolve(text: $rawBody, vars: $vars);
		$unresolved = $this->unresolvedIn(texts: [$rawSubject, $rawBody], vars: $vars);

		return [
			'subject' => $subject,
			'body' => $body,
			'unresolved' => $unresolved,
		];
	}//end rendered()

	/**
	 * The variable names the subject and body name but the map does not hold.
	 *
	 * @param array<int, string>    $texts The template subject and body.
	 * @param array<string, string> $vars  Variable map.
	 *
	 * @return array<int, string> The unresolved names, each once.
	 *
	 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
	 */
	private function unresolvedIn(array $texts, array $vars): array {
		$names = [];
		foreach ($texts as $text) {
			$names = array_merge($names, $this->collectUnresolved(text: $text, vars: $vars));
		}

		return array_values(array_unique($names));
	}//end unresolvedIn()

	/**
	 * Resolve `{{name}}` placeholders against the variable map.
	 *
	 * @param string $text Source text.
	 * @param array<string, string> $vars Variable map.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
	 */
	public function resolve(string $text, array $vars): string {
		return (string)preg_replace_callback(
			'/{{\s*([a-zA-Z][a-zA-Z0-9_]*)\s*}}/',
			static function (array $match) use ($vars): string {
				$name = $match[1];
				if (isset($vars[$name]) === true) {
					return $vars[$name];
				}

				return $match[0];
			},
			$text,
		);
	}//end resolve()

	/**
	 * Collect placeholder names left unresolved after a render pass.
	 *
	 * @param string $text Source text.
	 * @param array<string, string> $vars Variable map.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
	 */
	public function collectUnresolved(string $text, array $vars): array {
		if (preg_match_all('/{{\s*([a-zA-Z][a-zA-Z0-9_]*)\s*}}/', $text, $matches) === false) {
			return [];
		}

		$unresolved = [];
		foreach ($matches[1] as $name) {
			if (isset($vars[$name]) === false) {
				$unresolved[] = $name;
			}
		}

		return $unresolved;
	}//end collectUnresolved()

	/**
	 * Build the variable map for a single case.
	 *
	 * @param array<string, mixed> $case Case data.
	 *
	 * @return array<string, string>
	 */
	private function buildVariableMap(array $case): array {
		$map = [
			'zaakNummer' => (string)($case['identifier'] ?? ''),
			'titel' => (string)($case['title'] ?? ''),
			'startDate' => (string)($case['startDate'] ?? ''),
			'endDate' => (string)($case['endDate'] ?? ''),
			'deadline' => (string)($case['deadline'] ?? ''),
			'status' => (string)($case['status'] ?? ''),
			'handler' => (string)($case['assignee'] ?? ''),
			'contactNaam' => (string)($case['contactName'] ?? ($case['contact']['name'] ?? '')),
			'contactEmail' => (string)($case['contactEmail'] ?? ($case['contact']['email'] ?? '')),
			'contactTelefoon' => (string)($case['contactPhone'] ?? ($case['contact']['phone'] ?? '')),
			'zaaktypeNaam' => (string)($case['caseTypeTitle'] ?? ''),
			'zaaktypeOmschrijving' => (string)($case['caseTypeDescription'] ?? ''),
		];

		// 🔴 THE NAMES THIS MAP ANSWERED BEFORE 2026-08-14, POINTING AT THE
		// SAME FIELDS. `75f578d2` translated the map's keys to English and
		// could not see the template BODIES, which are strings, so every
		// shipped template has carried a `{{behandelaar}}` nothing answers
		// since. The bodies above are fixed, but an instance's STORED
		// templates are not ours to rewrite: they were seeded in June and
		// administrators have edited them since, and a migration that rewrote
		// one would be editing somebody's letter behind their back. So the map
		// answers the old names as well and those templates work again with
		// nobody touching them.
		//
		// They are deliberately ABSENT from getAvailableVariables(): the
		// aliases are a door out of the past, not a second vocabulary. A
		// template authored tomorrow is offered `handler` and never
		// `behandelaar`.
		foreach (self::DEPRECATED_ALIASES as $was => $now) {
			$map[$was] = $map[$now];
		}

		return $map;
	}//end buildVariableMap()
}//end class
