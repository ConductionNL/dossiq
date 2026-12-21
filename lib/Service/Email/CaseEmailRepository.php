<?php

/**
 * Dossiq case-email OpenRegister repository.
 *
 * Owns every OpenRegister read and write that case-integrated email performs:
 * loading templates, flattening a case into template variables, resolving a
 * case identifier back to its UUID, and handing out the message id a sent or
 * received mail carries on the case timeline. The mail itself is not copied:
 * it lives in Nextcloud Mail (#3454).
 *
 * Split out of CaseEmailService so that service keeps only the concerns that
 * are actually about *mail* — from-address policy, recipient policy,
 * attachment resolution, dispatch and template rendering — while the knowledge
 * of which register/schema holds which record, and how a raw OpenRegister row
 * is shaped, lives here.
 *
 * A missing ObjectService or an unconfigured register/schema is a
 * pass-through, not an error: dossiq runs against instances where the email
 * registers are simply not provisioned, and callers treat the empty/null
 * return as "nothing recorded".
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Email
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Email;

use OCA\Dossiq\Kernel\Contracts\CaseEmailRepositoryInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ConfiguredSchemaRows;
use OCA\Dossiq\Service\Support\SearchesObjects;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Override;
/**
 * OpenRegister persistence and lookup for case-integrated email.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/case-management/spec.md
 */
class CaseEmailRepository implements CaseEmailRepositoryInterface {

	use SearchesObjects;

	/**
	 * Reads a configured schema, or answers an empty list when it cannot.
	 *
	 * @var ConfiguredSchemaRows
	 */
	private readonly ConfiguredSchemaRows $rows;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Settings service (register/schema resolution)
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
	) {
		$this->rows = new ConfiguredSchemaRows(settingsService: $settingsService);
	}//end __construct()

	/**
	 * Load an email template.
	 *
	 * @param string $templateId The template UUID
	 *
	 * @return array<string, mixed>|null The template data
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function findTemplate(string $templateId): ?array {
		return (new ConfiguredSchemaRows(settingsService: $this->settingsService))->find(schemaKey: 'email_template_schema', id: $templateId);
	}//end findTemplate()

	/**
	 * Get email templates for a case type.
	 *
	 * @param string $caseTypeId The case type UUID
	 *
	 * @return array<int, array<string, mixed>> List of templates
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function findTemplatesForCaseType(string $caseTypeId): array {
		return $this->rows->search(
			schemaKey: 'email_template_schema',
			filters: ['caseType' => $caseTypeId, '_limit' => 100]
		);
	}//end findTemplatesForCaseType()

	/**
	 * Load the raw case object as OpenRegister serialises it.
	 *
	 * The case is loaded through OpenRegister with RBAC enabled, so a case the
	 * caller may not read comes back as an empty array — which the caller
	 * treats as 403.
	 *
	 * Callers that need the whole record — the recipient policy, which reads
	 * whichever contact fields the case carries — MUST use this rather than
	 * `loadCaseVariables()`, whose six-key projection drops every other field.
	 * Feeding that projection to a contact reader is exactly how the recipient
	 * allow-list came to be permanently empty (see `CaseContactDirectory`).
	 *
	 * @param string $caseId The case UUID
	 *
	 * @return array<string, mixed> The raw case object, or [] when unreadable
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function loadCaseRecord(string $caseId): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return [];
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('case_schema');

		return self::recordArray(
			found: $objectService->find($caseId, new ObjectFindOptions(register: $register, schema: $schema))
		);
	}//end loadCaseRecord()

	/**
	 * The found case as an array: serialised when it is an entity, [] when there is none.
	 *
	 * @param mixed $found What the object service found.
	 *
	 * @return array<string, mixed> The case record.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private static function recordArray(mixed $found): array {
		if (is_object($found) === true && method_exists($found, 'jsonSerialize') === true) {
			$found = $found->jsonSerialize();
		}

		if (is_array($found) === false) {
			return [];
		}

		return $found;
	}//end recordArray()

	/**
	 * Project a raw case object onto the template variable names.
	 *
	 * Pure: it reads the record it is handed and performs no OpenRegister call,
	 * so a caller that already holds the record projects it without a second
	 * read.
	 *
	 * @param array<string, mixed> $caseObj The raw case object
	 *
	 * @return array<string, mixed> Case data flattened for variable resolution
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	/**
	 * Spellings this projection answered before it was aligned.
	 *
	 * `title` and `startdatum` are in templates authored against the old
	 * six-key projection, so the map still fills them. They are NOT what the
	 * editor offers and NOT what a new template should use.
	 *
	 * @var array<string, string> Old spelling to the canonical one.
	 */
	public const DEPRECATED_ALIASES = [
		'title' => 'titel',
		'startdatum' => 'startDate',
	];

	/**
	 * The case, flattened to the variable names a template author writes.
	 *
	 * @param array<string, mixed> $caseObj The case as OpenRegister stored it.
	 *
	 * @return array<string, string> The variables, by the name the editor offers.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	public function flattenCaseVariables(array $caseObj): array {
		if ($caseObj === []) {
			return [];
		}

		// 🔴 THE SAME NAMES THE TEMPLATE EDITOR OFFERS, because these render
		// templates out of the SAME store. `EmailTemplateService` owns the
		// catalogue an administrator authors against — `titel`, `contactNaam`,
		// `startDate` — and this projection answered `title`, `startdatum` and
		// nothing about a contact. A template written in that editor and sent
		// through `CaseEmailService::sendFromTemplate()` therefore reached the
		// recipient with `{{titel}}` and `{{contactNaam}}` still in it, which
		// is the same defect dossiq#2950 fixed in the other renderer.
		//
		// The old spellings stay as aliases for the same reason the other
		// renderer keeps its own: templates written against this projection are
		// stored on instances and are not ours to rewrite.
		$map = self::caseVariables(caseObj: $caseObj) + self::contactVariables(caseObj: $caseObj) + [
			'zaaktypeNaam' => $caseObj['caseTypeTitle'] ?? '',
			'zaaktypeOmschrijving' => $caseObj['caseTypeDescription'] ?? '',
		];

		foreach (self::DEPRECATED_ALIASES as $was => $now) {
			$map[$was] = $map[$now];
		}

		return $map;
	}//end flattenCaseVariables()

	/**
	 * The case's own fields as template variables.
	 *
	 * @param array<string, mixed> $caseObj The case as OpenRegister stored it.
	 *
	 * @return array<string, mixed> Number, title, dates, deadline, status and handler.
	 */
	private static function caseVariables(array $caseObj): array {
		return [
			'zaakNummer' => $caseObj['identifier'] ?? '',
			'titel' => $caseObj['title'] ?? '',
			'startDate' => $caseObj['startDate'] ?? '',
			'endDate' => $caseObj['endDate'] ?? '',
			'deadline' => $caseObj['deadline'] ?? '',
			'status' => $caseObj['status'] ?? '',
			'handler' => $caseObj['assignee'] ?? '',
		];
	}//end caseVariables()

	/**
	 * The case's contact as template variables: its own contact fields, else the nested contact's.
	 *
	 * @param array<string, mixed> $caseObj The case as OpenRegister stored it.
	 *
	 * @return array<string, mixed> `contactNaam`, `contactEmail` and `contactTelefoon`.
	 */
	private static function contactVariables(array $caseObj): array {
		return [
			'contactNaam' => ($caseObj['contactName'] ?? ($caseObj['contact']['name'] ?? '')),
			'contactEmail' => ($caseObj['contactEmail'] ?? ($caseObj['contact']['email'] ?? '')),
			'contactTelefoon' => ($caseObj['contactPhone'] ?? ($caseObj['contact']['phone'] ?? '')),
		];
	}//end contactVariables()

	/**
	 * Load case data for template variable resolution.
	 *
	 * @param string $caseId The case UUID
	 *
	 * @return array<string, mixed> Case data flattened for variable resolution
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function loadCaseVariables(string $caseId): array {
		return $this->flattenCaseVariables(
			caseObj: $this->loadCaseRecord(caseId: $caseId)
		);
	}//end loadCaseVariables()

	/**
	 * Give a sent email its message id.
	 *
	 * The mail itself lives in Nextcloud Mail (the account it left through
	 * files it there); dossiq keeps no copy of it. The id ties the case
	 * timeline line to this send. Decision on #3454: no `emailMessage`
	 * schema, sending and threading stay in Nextcloud Mail.
	 *
	 * @param string $caseId      Case UUID
	 * @param string $fromAddress The resolved envelope from-address
	 * @param string $to          Recipient
	 * @param string $subject     Subject
	 * @param string $body        Body
	 *
	 * @return string The message ID
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Callers pass the mail; it is filed in Nextcloud Mail, not here.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function recordSentEmail(
		string $caseId,
		string $fromAddress,
		string $to,
		string $subject,
		string $body,
	): string {
		return self::newMessageId();
	}//end recordSentEmail()

	/**
	 * Give a received email its message id.
	 *
	 * The mail stays in the Nextcloud Mail mailbox it arrived in; dossiq
	 * keeps no copy (see {@see self::recordSentEmail()}).
	 *
	 * @param string $caseId    Case UUID
	 * @param string $from      Sender
	 * @param string $recipient Recipient (the mailbox the message arrived on)
	 * @param string $subject   Subject
	 * @param string $body      Body
	 * @param string $inReplyTo Threading header
	 *
	 * @return string The message ID
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Callers pass the mail; it is filed in Nextcloud Mail, not here.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[Override]
	public function recordReceivedEmail(
		string $caseId,
		string $from,
		string $recipient,
		string $subject,
		string $body,
		string $inReplyTo,
	): string {
		return self::newMessageId();
	}//end recordReceivedEmail()

	/**
	 * A fresh message id.
	 *
	 * @return string The id.
	 */
	private static function newMessageId(): string {
		return 'msg-' . uniqid();
	}//end newMessageId()

	/**
	 * Find a case UUID by its human-readable identifier.
	 *
	 * @param string $identifier The case identifier (e.g., 2026-0042)
	 *
	 * @return string|null The case UUID or null
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[Override]
	public function findCaseIdByIdentifier(string $identifier): ?string {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('case_schema');

		$results = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			filters: ['identifier' => $identifier, '_limit' => 1],
		);

		return ($results[0]['id'] ?? $results[0]['uuid'] ?? null);
	}//end findCaseIdByIdentifier()
}//end class
