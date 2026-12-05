<?php

/**
 * Dossiq Portal Contribution Provider
 *
 * Dossiq's contribution to the shared Portaliq external portal (hydra ADR-046
 * + contribution contract v2.2). Portaliq — the ONE shared portal for people
 * WITHOUT Nextcloud accounts — discovers this class by convention FQCN
 * (`OCA\{Namespace}\Portal\PortalContributionProvider`) and duck-types it
 * (getAudiences/getAudience + getContribution) via method_exists(), never
 * instanceof. This class is therefore deliberately PLAIN: no portaliq imports,
 * no portaliq interface, no info.xml dependency, no constructor dependencies.
 * Without portaliq installed it is inert and Dossiq behaves exactly as before.
 *
 * It moves Dossiq's four former in-app portal surfaces (ADR-046, procest#162)
 * into Portaliq's declarative contract, across three audiences:
 *
 *  - `supplier`  — a supplier's tenders, contracts, invoices and message inbox,
 *                  scoped by `supplierRef` (unchanged from the v1 provider).
 *  - `citizen`   — a citizen's own cases ('Mijn gemeente'), their portal
 *                  message inbox (berichtenbox) and their requests/complaints,
 *                  scoped by the pseudonymous subject reference the record
 *                  carries (`portaalSubject` / `recipientRef` / `submitterRef`).
 *  - `inspector` — an EXTERNAL field inspector's assigned inspection reports and
 *                  checklist runs, scoped by `assignedInspectorRef`.
 *
 * All scoping uses the subject's server-derived pseudonymous subjectRef as the
 * scope VALUE (Portaliq's default) — never a Nextcloud user id, because a portal
 * subject has no Nextcloud account by premise, and never a raw BSN/KvK, which is
 * one-way hashed into the subjectRef upstream. Every read collection ships an
 * explicit `fields` whitelist so Portaliq (which projects rows AFTER per-row
 * verification — identifiers always survive) never hands a subject a
 * staff/internal column. The whitelist tables, the scoping map and the
 * claim-names contract (`claims.procest.{bsn, supplierRef, inspectorRef}`, the
 * forward path for verified-claim scoping) live in
 * openspec/changes/move-portals-to-portaliq/design.md.
 *
 * Deferred create-actions (write-IDOR, portaliq#16): a citizen bezwaar
 * (needs a `tegenZaakId` client cross-reference + AWB deadline validation) and
 * an inspector run submit (needs a `case`/`template` client cross-reference)
 * cannot be safely stamped by Portaliq's flat writer, which only server-stamps
 * the scope field. Only the standalone citizen complaint (`createKlacht`) is
 * safe and shipped. See design.md "Deferred creates".
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeCaseTypesInterface;
use OCA\Dossiq\Kernel\Contracts\PortalContributionProviderInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureReceivedAnswersInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureRequestIntakeInterface;
use OCA\Dossiq\Service\Transitions\StatusPublicLabels;
use OCP\L10N\IFactory;
use Throwable;

/**
 * Declares what an external Portaliq subject may see and do in Dossiq.
 *
 * The contribution is a declarative manifest (pure data — no I/O, no
 * callbacks). All subject identity (subjectRef, audience, organisation, trust)
 * is derived server-side by Portaliq's auth edge and MUST never be trusted from
 * the client (ADR-005). Returns null for any audience Dossiq does not serve
 * (fail-closed; the registry already filters by audience, but a provider must
 * not rely on that).
 *
 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
 */
class PortalContributionProvider implements PortalContributionProviderInterface {
	/**
	 * The OpenRegister register slug every collection/action below lives in.
	 *
	 * @var string
	 */
	// FROZEN: OpenRegister register SLUG, not this app's id, and unchanged by
	// the procest -> dossiq rename. The `claims.procest.*` claim names in the
	// docblock above are frozen for a different reason — they are a contract
	// the portal reads, so renaming them here would not rename them there.
	// Public because {@see CitizenManifest} declares the collections and
	// actions of this register and must name the same one.
	public const REGISTER = 'dossiq';

	/**
	 * The action a supplier answers a message in their inbox with.
	 *
	 * @var string
	 *
	 * @spec openspec/changes/archive/2026-11-29-supplier-portal-reads-its-collections/specs/supplier-portal/spec.md
	 */
	public const SUPPLIER_REPLY_ACTION = 'replyToSupplierMessage';

	/**
	 * What a supplier may attach: what a resident may ({@see PortalConversation::ATTACHMENTS_FIELD}).
	 *
	 * @var array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-29-supplier-portal-reads-its-collections/specs/supplier-portal/spec.md
	 */
	private const SUPPLIER_ATTACHMENTS_FIELD = PortalConversation::ATTACHMENTS_FIELD;

	/**
	 * What the citizen inbox projects, and where it keeps what portaliq's
	 * inbox shows.
	 *
	 * THE INBOX READS ITS OWN NAMES. portaliq's inbox shows `body`, sorts on
	 * `receivedAt` and counts `read`; `portaalBericht` keeps them as
	 * `content`, `sentAt` and `readByRecipientAt`. Without this map a
	 * handler's letter arrived as a subject line, dated nowhere, sorted last
	 * and never read (portaliq#702). Each name must also be in the
	 * `fields` whitelist below: portaliq projects before it maps. The files a
	 * handler attaches to a message are listed and downloadable for the
	 * resident who received it (`filesDownload`).
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-req-portal-005-an-inbox-collection-must-name-the-fields-that-carry-its-message
	 */
	public const CITIZEN_INBOX = [
		'fields' => [
			'caseReference',
			'senderType',
			'senderName',
			'subject',
			'content',
			'attachments',
			'direction',
			'sentAt',
			'readByRecipientAt',
			// The resident's own case, so a reply can carry it
			// (PortalConversation::inboxReply()): portaliq keeps a carried
			// field only when the inbox projects it.
			'caseId',
		],
		'messageFields' => [
			'body' => 'content',
			'receivedAt' => 'sentAt',
			'readAt' => 'readByRecipientAt',
			'attachments' => 'attachments',
		],
		'filesDownload' => true,
		// Which fields hold who wrote it and the case number it is about, so
		// the message page writes "Van {sender}, over zaak {nummer}" instead
		// of falling back to the menu group's label (portaliq
		// a-resident-opens-one-message T11).
		'senderRoleField' => 'senderName',
		'aboutField' => 'caseReference',
		// The case a message is about, so its case card and "Naar uw zaak"
		// open the case page in Mijn zaken.
		'recordField' => 'caseId',
		'recordCollection' => 'mijnZaken',
	];

	/**
	 * The case fields a citizen may see.
	 *
	 * 🔴 THE ONE LIST, AND THE REASON IT IS A CONSTANT. The portal projects a
	 * case down to these fields, and the ontvangstbevestiging quotes a case
	 * back to the same person. Written twice, the two lists agree on the day
	 * they are written and diverge silently afterwards, and the first time
	 * anyone notices the divergence is a data-protection incident rather than a
	 * bug. So the acknowledgement reads this constant through
	 * {@see self::citizenCaseFields()} instead of keeping a second one.
	 *
	 * 🔑 `status` STAYS, AND IT IS NOT WHAT THE CITIZEN READS. It is the
	 * statusType's uuid, which the portal needs to tell one status from another
	 * and which says nothing to a person. The words come from
	 * `statusPublicLabel`, the case schema's own calculation over the linked
	 * statusType: its publicLabel, or its name when the status declares none
	 * (citizen-status-labels, REQ-CT-25). Both are named from
	 * {@see StatusPublicLabels} so the page and the portal cannot spell them
	 * differently.
	 *
	 * @var array<int, string>
	 */
	public const CITIZEN_CASE_FIELDS = [
		'identifier',
		'title',
		'caseType',
		'status',
		StatusPublicLabels::CASE_LABEL_FIELD,
		StatusPublicLabels::CASE_DESCRIPTION_FIELD,
		// THE OUTCOME IN WORDS, NOT ITS UUID. `result` is a uuid reference to
		// the result record and says nothing to a person, so a resident read
		// their outcome as a long code (dossiq#3143). The case schema carries
		// the result's name and its public explanation as calculations over
		// the result record, the way it carries the status label.
		'resultPublicLabel',
		'resultPublicDescription',
		'startDate',
		'endDate',
		'deadline',
		// WHO IS AT TURN, as the resident is told it. `portalTurn` is the one
		// field portaliq's case card reads (`turnField`); the two facts it is
		// calculated from travel with it, so a page can say the same thing
		// without a second read (site-resident-portal-design D2).
		'portalTurn',
		'waitingOnApplicant',
		'waitingOn',
		// THE TEAM, in words a resident can place. The internal name stays
		// internal; a team without a public name shows no team at all.
		'assignedGroupPublicName',
		// THE ORGANISATION, in words a resident can place, for a portal that
		// shows cases of more than one organisation (board
		// rijkshuisstijl/PtOverview: "Dienst Voorbeeldregelingen · DVR-...").
		// Written by a person, never an OIN; empty leaves the part out.
		'organisationPublicName',
		// WHETHER THE CASE HAS ENDED, as "Mijn zaken" reads it (`closedField`).
		// A yes or no, calculated from the status type; nothing internal.
		'isFinalStatus',
		// WHEN THE CLOCK STARTS, not only when it ends. A case filed on a
		// Sunday evening does not start counting on Sunday evening, and until
		// these three were on this list nothing anywhere told the person who
		// filed it: they counted eight weeks from the moment they pressed send
		// and the municipality counted eight weeks from Monday
		// (intake-says-when-the-term-starts, row Q8.21). The portal projects a
		// case down to this list and the ontvangstbevestiging quotes it back,
		// so adding them here is what puts the answer on BOTH surfaces from
		// one definition.
		'receivedAt',
		'termStartsAt',
		'receivedOutsideWorkingHours',
		// WHERE THE DECISION ON A WOO REQUEST CAN BE READ. Set by dossiq when
		// the decision is published (woo-publish-decision-from-the-case D-8);
		// the change rule `dossiq.wooRequest.published` fires on it, so the
		// notice links to a case that shows the link. A public URL, nothing
		// internal.
		'wooPublicationUrl',
		// THE TERM IN WORDS AND WHERE THE RESULT IS PUBLIC, in the shapes of
		// portaliq's portalCase (woo-dossier-shared-with-the-requester
		// REQ-WDS-002 and REQ-WDS-003). All three are written by dossiq only.
		// `legalDecisionDate` is the day the decision is due, empty while the
		// term stands still; `termNote` then says why.
		'termNote',
		'legalDecisionDate',
		'resultLink',
		// THE DAY THE HANDLER PLANS TO DECIDE, as the case page shows it
		// ("Verwacht besluit"; portal-case-page-next-step REQ-PCN-002). The
		// date part of `plannedEndDate`, written by dossiq on every save.
		'plannedDecisionDate',
		// The words above in the other languages; the portal reads, never shows it.
		'portalTranslations',
	];

	/**
	 * The columns of the resident's case list, in portaliq's `{field, label, render}` shape.
	 *
	 * Every field is on {@see self::CITIZEN_CASE_FIELDS}; no uuid is a column.
	 *
	 * @var array<int, array<string, string>>
	 */
	public const CITIZEN_CASE_COLUMNS = [
		['field' => 'identifier', 'label' => 'Zaaknummer', 'render' => 'text'],
		['field' => 'title', 'label' => 'Onderwerp', 'render' => 'text'],
		['field' => StatusPublicLabels::CASE_LABEL_FIELD, 'label' => 'Status', 'render' => 'badge'],
		['field' => 'resultPublicLabel', 'label' => 'Uitkomst', 'render' => 'text'],
		['field' => 'startDate', 'label' => 'Gestart op', 'render' => 'date'],
		['field' => 'deadline', 'label' => 'Uiterlijk klaar op', 'render' => 'date'],
		['field' => 'termStartsAt', 'label' => 'Termijn loopt vanaf', 'render' => 'date'],
		['field' => 'receivedOutsideWorkingHours', 'label' => 'Ontvangen buiten kantoortijd', 'render' => 'boolean'],
	];

	/**
	 * The fields a resident reads when they open one case. No uuid.
	 *
	 * @var array<int, string>
	 */
	public const CITIZEN_CASE_DETAIL_FIELDS = [
		'identifier',
		'assignedGroupPublicName',
		'title',
		StatusPublicLabels::CASE_LABEL_FIELD,
		StatusPublicLabels::CASE_DESCRIPTION_FIELD,
		'resultPublicLabel',
		'resultPublicDescription',
		'startDate',
		'endDate',
		// The day the handler plans to decide, above the day it is due, as
		// board Case draws both in Gegevens (portaliq
		// case-page-tasks-decision-dates-and-next-step T08).
		'plannedDecisionDate',
		'deadline',
		'receivedAt',
		'termStartsAt',
		'receivedOutsideWorkingHours',
		'wooPublicationUrl',
	];

	/**
	 * The resident's labels for the detail fields that are not a column.
	 *
	 * Portaliq labels a detail field by the column that shows it, then by the
	 * collection's `fieldConfigs.<field>.label`, and only then by the field's
	 * key as words. So a resident read "Status public description" and "End
	 * date" next to "Zaaknummer" and "Uitkomst". The labels live here, in
	 * portaliq's `fieldConfigs` shape, rather than on the schema's property
	 * titles, which the case screens of a colleague read too.
	 *
	 * @var array<string, array<string, string>>
	 */
	public const CITIZEN_CASE_DETAIL_LABELS = [
		'assignedGroupPublicName' => ['label' => 'Behandeld door'],
		StatusPublicLabels::CASE_DESCRIPTION_FIELD => ['label' => 'Toelichting op de status'],
		'resultPublicDescription' => ['label' => 'Toelichting op de uitkomst'],
		'endDate' => ['label' => 'Einddatum'],
		'plannedDecisionDate' => ['label' => 'Verwacht besluit op'],
		'receivedAt' => ['label' => 'Ontvangen op'],
		'wooPublicationUrl' => ['label' => 'Gepubliceerd besluit'],
	];

	/**
	 * The menu heading a resident reads above dossiq's pages (portaliq's `group`).
	 *
	 * Pages of several apps with the same group share one heading in the
	 * site's menu, so a resident sees what the pages are about, not which app
	 * made them.
	 *
	 * @var string
	 */
	public const CITIZEN_GROUP = 'Mijn zaken en verzoeken';

	/**
	 * The menu heading a supplier reads above dossiq's pages.
	 *
	 * @var string
	 */
	public const SUPPLIER_GROUP = 'Opdrachten en facturen';

	/**
	 * The menu heading an inspector reads above dossiq's pages.
	 *
	 * @var string
	 */
	public const INSPECTOR_GROUP = 'Inspecties';

	/**
	 * The page names that differ from their collection's label.
	 *
	 * THE SITE ALREADY HAS "MIJN ZAKEN" AND "BERICHTEN". Its own case list
	 * merges every app's cases and its own inbox merges every app's messages,
	 * so dossiq's pages under those names read as the same item twice. The
	 * pages stay: opening a case from the site's case list, or from the link
	 * in a notice, needs a page that shows `mijnZaken`, and only the
	 * `berichten` page offers the reply. They carry what they add instead.
	 *
	 * @var array<string, string>
	 */
	private const CITIZEN_PAGE_LABELS = [
		'overzicht' => 'Overzicht',
		'mijnZaken' => 'Uw zaak',
		'berichten' => 'Berichten',
		'verzoeken' => 'Mijn verzoeken',
		SharedCaseCollection::ID => 'Gedeelde zaken',
	];

	/**
	 * The group a company's pages sit in (site-business-and-authorisation D1).
	 */
	public const BUSINESS_GROUP = 'Uw bedrijf';

	/**
	 * The resident's page labels, with the running cases named as the company's.
	 */
	private const BUSINESS_PAGE_LABELS = [
		'overzicht' => 'Overzicht',
		'mijnZaken' => 'Uw zaak',
		'berichten' => 'Berichten',
		'verzoeken' => 'Verzoeken van uw bedrijf',
		'lopendeZaken' => 'Lopende zaken van uw bedrijf',
		SharedCaseCollection::ID => 'Gedeelde zaken',
	];

	/**
	 * The supplier's record collections, by id: each scoped by `supplierRef`
	 * and listable, in the order portaliq shows them.
	 *
	 * @var array<string, array{schema: string, label: string}>
	 */
	private const SUPPLIER_COLLECTIONS = [
		'tenders' => [
			'schema' => 'supplierTender',
			'label' => 'Aanbestedingen',
		],
		'contracts' => [
			'schema' => 'supplierContract',
			'label' => 'Contracten',
		],
		'invoices' => [
			'schema' => 'caseSupplierInvoice',
			'label' => 'Facturen',
		],
		// The supplier's own performance figures. `supplierKpi`
		// shipped with the portal's schema foundation and no
		// surface, so an instance computed a supplier's payment
		// record and showed it to nobody, least of all the
		// supplier it was about. Scoped by `supplierRef` like
		// every collection here, so a supplier reads their own
		// row and no one else's.
		'performance' => [
			'schema' => 'supplierKpi',
			'label' => 'Prestaties',
		],
	];

	/**
	 * The inspector's collections, by id: each scoped by `assignedInspectorRef`,
	 * listable at trust `low`, with the fields an inspector reads.
	 *
	 * @var array<string, array{schema: string, label: string, fields: array<int, string>}>
	 */
	private const INSPECTOR_COLLECTIONS = [
		'inspectieRapporten' => [
			'schema' => 'inspectieRapport',
			'label' => 'Mijn inspecties',
			'fields' => [
				'case',
				'checklist',
				'inspectionDate',
				'location',
				'result',
				'failedItems',
				'remarks',
				'followUpRequired',
			],
		],
		'checklistRuns' => [
			'schema' => 'inspectionChecklistRun',
			'label' => 'Mijn checklists',
			'fields' => [
				'case',
				'template',
				'templateVersion',
				'startedAt',
				'completedAt',
				'submittedAt',
				'status',
				'overallResult',
				'followUpType',
				'syncState',
			],
		],
	];

	/**
	 * The fields an inspector's checklist submission may write.
	 *
	 * @var array<int, string>
	 */
	private const SUBMITTED_CHECKLIST_FIELDS = [
		'responses',
		'overallResult',
		'followUpType',
		'photos',
		'completedAt',
		'status',
	];

	/**
	 * Builds the declared pages (no dependencies, so `new` still works).
	 *
	 * @var PortalPages
	 */
	private readonly PortalPages $pages;

	/**
	 * Constructor.
	 *
	 * THE ONE DEPENDENCY, AND WHY IT IS OPTIONAL. Portaliq discovers this
	 * class by FQCN and may build it with `new`, so a required constructor
	 * argument would make the provider undiscoverable on exactly the
	 * instances it exists to serve. Defaulting to null keeps `new
	 * PortalContributionProvider()` working: the manifest below is still pure
	 * data, and only {@see self::caseTimeline()} needs the reader.
	 *
	 * {@see self::caseDocuments()} needs the documents reader, optional for
	 * the same reason.
	 *
	 * {@see self::messageBoxRecipient()} needs the recipient reader, optional
	 * for the same reason.
	 *
	 * {@see self::caseMessages()} needs the messages reader, optional for the
	 * same reason.
	 *
	 * @param CaseTimelineInterface|null              $timeline   The one reader of the public feed, or null.
	 * @param PortalCaseDocuments|null       $documents  The documents a resident may see on a case, or null.
	 * @param PortalMessageBoxRecipient|null $messageBox Who a portal letter goes to in the message box, or null.
	 * @param PortalCaseSteps|null           $steps      Where a case stands in its type's public steps, or null.
	 * @param PortalCaseMessages|null        $messages   The resident's messages on a case, or null.
	 * @param DisclosureRequestIntakeInterface|null          $wooRequests Opens the case for a Woo request a portal form sent, or null.
	 * @param IntakeCaseTypesInterface|null           $caseTypes  The case type each case-opening action opens and the joint filings, or
	 *                                                   null, which leaves those actions out.
	 * @param SettingsServiceInterface|null           $settings   Reads the text shown above Mijn zaken.
	 * @param PortalReportFacts|null                  $reportFacts What a reporter sees about the case of a report, or null.
	 * @param IFactory|null                           $l10n       Dossiq's translations, so the overview reads in the portal's language, or null.
	 */
	public function __construct(
		private readonly ?CaseTimelineInterface $timeline = null,
		private readonly ?PortalCaseDocuments $documents = null,
		private readonly ?PortalMessageBoxRecipient $messageBox = null,
		private readonly ?PortalCaseSteps $steps = null,
		private readonly ?PortalCaseMessages $messages = null,
		private readonly ?DisclosureRequestIntakeInterface $wooRequests = null,
		private readonly ?IntakeCaseTypesInterface $caseTypes = null,
		private readonly ?SettingsServiceInterface $settings = null,
		private readonly ?PortalReportFacts $reportFacts = null,
		?IFactory $l10n = null,
	) {
		$this->pages = new PortalPages(l10n: $l10n);
	}//end __construct()

	/**
	 * Receive a Woo request a resident sent through a portal form.
	 *
	 * The same name, arguments and first five answer keys as opencatalogi's
	 * `PortalContributionProvider::receiveWooRequest()`, so portaliq's form
	 * delivery swaps one app id to reach dossiq (REQ-WTO-001). The form
	 * creates the Woo case directly; nothing is queued in between
	 * (decision 179).
	 *
	 * @param array<string, mixed> $answers    The resident's answers, in opencatalogi's keys.
	 * @param string               $receivedAt When the resident sent it (ISO 8601).
	 *
	 * @return array{outcome: string, requestId: string, reference: string, dueAt: string, message: string, caseUrl: string}
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-dossiq-receives-a-woo-request-in-opencatalogis-shape-req-wto-001
	 */
	public function receiveWooRequest(array $answers, string $receivedAt = ''): array {
		if ($this->wooRequests === null) {
			return array_merge(
				DisclosureReceivedAnswersInterface::EMPTY_ANSWER,
				['outcome' => 'unavailable', 'message' => 'The Woo request intake is not available.']
			);
		}

		return $this->wooRequests->receive(answers: $answers, receivedAt: $receivedAt, origin: 'portal-form');
	}//end receiveWooRequest()

	/**
	 * The identity an inbox message goes to in the resident's government
	 * message box, or null to keep it in the portal (dossiq#3192).
	 *
	 * Portaliq calls this server-side, passes the value into integriq's send
	 * event and writes it nowhere. Who is named is decided in
	 * {@see PortalMessageBoxRecipient}, once.
	 *
	 * @param string $messageId The portaalBericht uuid.
	 *
	 * @return string|null The applicant's BSN, or null.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function messageBoxRecipient(string $messageId): ?string {
		if ($this->messageBox === null) {
			return null;
		}

		return $this->messageBox->forMessage(messageId: $messageId);
	}//end messageBoxRecipient()

	/**
	 * The documents a resident may see on one case (dossiq#3205).
	 *
	 * Portaliq calls this only after it proved the case is the resident's,
	 * never sends the `file` reference to the browser, and on a download asks
	 * again and streams only an entry this returned. What is published is
	 * decided in {@see PortalCaseDocuments}, once.
	 *
	 * @param string $caseId The case the resident is looking at.
	 *
	 * @return array<int, array<string, mixed>> `{id, title, kind, date, file, mimeType?, size?}` per document.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function caseDocuments(string $caseId): array {
		if ($this->documents === null) {
			return [];
		}

		return $this->documents->forCase(caseId: $caseId);
	}//end caseDocuments()

	/**
	 * What the reporter of a report filed without an account sees about its
	 * case on the portal thread: the fields the case type declares in
	 * portalReportDeclaration.reporterFields. Portaliq calls this with the id
	 * of a report on one of this app's report case types.
	 *
	 * @param string $reportId The report.
	 *
	 * @return array<int, array{key: string, label: string, value: string, kind: string}>
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	public function reportThreadFacts(string $reportId): array {
		if ($this->reportFacts === null) {
			return [];
		}

		return $this->reportFacts->forReport(reportId: $reportId);
	}//end reportThreadFacts()

	/**
	 * The resident's messages about one case, both directions, newest first
	 * (communication-portal-conversation-on-the-case D-4).
	 *
	 * Portaliq calls this only after it proved the case is the resident's.
	 * Which messages are the resident's is decided in
	 * {@see PortalCaseMessages}, once.
	 *
	 * @param string $caseId The case the resident is looking at.
	 *
	 * @return array<int, array<string, mixed>> The messages, or [] without a reader.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function caseMessages(string $caseId): array {
		if ($this->messages === null) {
			return [];
		}

		return $this->messages->forCase(caseId: $caseId);
	}//end caseMessages()

	/**
	 * Where the case stands, in the public steps of its own case type
	 * (site-resident-portal-design D3). Named on the collection rather than
	 * embedded in it, for the reason the timeline is: the manifest is built
	 * once per subject and the steps are read once per case.
	 *
	 * @param string $caseId The case the resident opened.
	 *
	 * @return array<int, array<string, string>> The steps, or [] when they cannot be read.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-hands-the-portal-its-steps-req-srpd-003
	 */
	public function caseSteps(string $caseId): array {
		if ($this->steps === null) {
			return [];
		}

		return $this->steps->forCase(caseId: $caseId);
	}//end caseSteps()

	/**
	 * The public entries on one case, as the portal's case timeline.
	 *
	 * THE PROVIDER DOES NOT DECIDE WHAT IS PUBLIC. It asks
	 * {@see CaseTimeline::publicEntries()}, which is the same call
	 * `#PublicStatus` makes, so the portal and the status page cannot come to
	 * show different histories of the same case. A provider that filtered for
	 * itself would be the second reader this design exists to avoid.
	 *
	 * @param string $caseId The case the subject is looking at.
	 *
	 * @return array<int, array<string, mixed>> The public entries, newest first.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function caseTimeline(string $caseId): array {
		if ($this->timeline === null) {
			return [];
		}

		try {
			$entries = $this->timeline->publicEntries(caseId: $caseId);
		} catch (Throwable $e) {
			// THE BOUNDARY OWNS THIS DECISION, AND IT IS MADE ONCE. The reader
			// logs at warning and rethrows rather than reporting an empty
			// timeline it did not establish. Here, at the edge of a foreign
			// app that renders our contribution, a timeline that could not be
			// read must cost the citizen the history and not the page. The
			// null branch above answers the same empty list for the same
			// reason, so the two absences a portal can meet are handled in one
			// place instead of two.
			return [];
		}//end try

		// An entry written with its message in other languages reads in the
		// portal's language, as the case's labels and steps do.
		return $this->pages->words->entriesSpoken(entries: $entries);
	}//end caseTimeline()

	/**
	 * The audiences this provider contributes to (contract v2, preferred).
	 *
	 * The registry probes for this method first. Dossiq serves suppliers, the
	 * resident ('Mijn gemeente') and external field inspectors.
	 *
	 * A RESIDENT ARRIVES AS `client`. Portaliq maps a DigiD or eIDAS login to
	 * audience `client` (its OidcClaimMapperService presets), and asks only the
	 * providers that advertise the session's audience, so a provider serving
	 * `citizen` alone was never asked about a DigiD session (dossiq#3152).
	 * `citizen` stays for sessions minted before `client` existed; both read
	 * the same manifest.
	 *
	 * @return array<int, string> The audience identifiers.
	 *
	 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
	 * @spec openspec/changes/archive/2026-11-28-portal-case-list-declarations/tasks.md#1.1
	 */
	public function getAudiences(): array {
		return ['supplier', 'citizen', 'client', 'business', 'inspector'];
	}//end getAudiences()

	/**
	 * The primary audience this provider contributes to (contract v1 fallback).
	 *
	 * Kept alongside getAudiences() so the provider also works against a v1
	 * registry that predates multi-audience support.
	 *
	 * @return string The primary audience identifier.
	 *
	 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
	 */
	public function getAudience(): string {
		return 'supplier';
	}//end getAudience()

	/**
	 * The case fields a citizen may see, for a surface that quotes a case back.
	 *
	 * The ontvangstbevestiging names what was received, so it reads this rather
	 * than deciding for itself what a citizen may be shown.
	 *
	 * @return array<int, string> The field names.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md
	 */
	public function citizenCaseFields(): array {
		return self::CITIZEN_CASE_FIELDS;
	}//end citizenCaseFields()

	/**
	 * Build the declarative portal manifest for one resolved subject.
	 *
	 * @param array<string, mixed> $subject The resolved portal subject
	 *                                      (subjectRef, audience, organisation,
	 *                                      trust).
	 *
	 * @return array<string, mixed>|null The manifest, or null when not serving.
	 *
	 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
	 */
	public function getContribution(array $subject): ?array {
		$audience = ($subject['audience'] ?? '');

		return match ($audience) {
			'supplier' => $this->supplierContribution(),
			'citizen', 'client' => $this->citizenContribution(),
			// A COMPANY ON A MUNICIPAL PORTAL: the resident's manifest, worded for
			// a company (site-business-and-authorisation D1). A portal that keeps
			// portaliq's eHerkenning preset gets `supplier` instead, with the
			// procurement pages and the case collection beside them.
			'business' => $this->citizenContribution(group: self::BUSINESS_GROUP, labels: self::BUSINESS_PAGE_LABELS),
			'inspector' => $this->inspectorContribution(),
			// Any audience Dossiq does not serve → null (fail-closed; ADR-005).
			default => null,
		};
	}//end getContribution()

	/**
	 * Manifest for the `supplier` audience (unchanged from the v1 provider).
	 *
	 * The supplier's tenders, contracts, invoices, performance figures and
	 * message inbox, all scoped by the DEFAULT subjectRef == the record's
	 * `supplierRef`. Portaliq reads
	 * them RBAC-scoped to the subject; Dossiq exposes no portal endpoints of
	 * its own here.
	 *
	 * @return array<string, mixed> The supplier manifest.
	 *
	 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-req-portal-005-an-inbox-collection-must-name-the-fields-that-carry-its-message
	 */
	private function supplierContribution(): array {
		$contribution = [
			'label' => self::SUPPLIER_GROUP,
			'collections' => $this->supplierCollections(),
			'actions' => [$this->supplierReplyAction()],
			'notifications' => ['tenderPublished', 'contractExpiring', 'invoiceDue'],
		];
		// A COMPANY THAT SIGNS IN WITH eHERKENNING GETS `supplier` from
		// portaliq's preset, and follows its own permit case there too. The
		// case collection is the resident's declaration, scoped by the same
		// `portalSubject`, so a company reads only what it filed itself
		// (portal-case-list-declarations D1).
		$contribution['collections'][] = (new CitizenManifest())->caseCollection();
		$contribution['pages'] = $this->pages->forCollections(
			collections: $contribution['collections'],
			actions: $contribution['actions'],
			group: self::SUPPLIER_GROUP
		);

		return $contribution;

	}//end supplierContribution()

	/**
	 * The supplier's record collections, then its message inbox.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
	 */
	private function supplierCollections(): array {
		$collections = [];
		foreach (self::SUPPLIER_COLLECTIONS as $id => $collection) {
			$collections[] = [
				'id' => $id,
				'register' => self::REGISTER,
				'schema' => $collection['schema'],
				'scopeField' => 'supplierRef',
				'label' => $collection['label'],
				'listable' => true,
			];
		}

		$collections[] = $this->supplierInbox();

		return $collections;

	}//end supplierCollections()

	/**
	 * The supplier's message inbox, scoped by `supplierRef`.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-req-portal-005-an-inbox-collection-must-name-the-fields-that-carry-its-message
	 */
	private function supplierInbox(): array {
		return [
			'id' => 'messages',
			'kind' => 'inbox',
			'register' => self::REGISTER,
			'schema' => 'supplierMessage',
			'scopeField' => 'supplierRef',
			'label' => 'Berichten',
			'listable' => true,
			// The inbox reads its own names (portaliq#702). Mark-read
			// writes the time to `readAt`'s field; without it a
			// supplier's message stayed unread forever.
			'messageFields' => [
				'receivedAt' => 'sentAt',
				'readAt' => 'readByRecipientAt',
				'attachments' => 'attachmentRefs',
			],
			// A supplier answers a message as a resident does in the berichtenbox.
			'reply' => [
				'action' => self::SUPPLIER_REPLY_ACTION,
				'subjectFrom' => 'subject',
			],
		];

	}//end supplierInbox()

	/**
	 * The supplier's reply: a `supplierMessage` from the supplier to the buyer.
	 *
	 * Scoped by `supplierRef`, so portaliq stamps the signed-in supplier and
	 * no supplier writes as another. The `direction` is the server's, so a
	 * reply never arrives dressed as the buyer's message. `caseRef` is not
	 * whitelisted: no supplier collection can guard the case it names.
	 * `sentAt` is the server's moment of the reply (portaliq's
	 * `createdAtField`), so the buyer reads when the supplier wrote; the live
	 * pass of 29 Nov 2026 stored replies without it.
	 *
	 * @return array<string, mixed> The action.
	 *
	 * @spec openspec/changes/archive/2026-11-29-supplier-portal-reads-its-collections/specs/supplier-portal/spec.md
	 * @spec openspec/changes/archive/2026-11-29-supplier-portal-reads-its-collections/tasks.md#3
	 */
	private function supplierReplyAction(): array {
		return [
			'id' => self::SUPPLIER_REPLY_ACTION,
			'type' => 'create',
			'label' => 'Antwoorden',
			'register' => self::REGISTER,
			'schema' => 'supplierMessage',
			'scopeField' => 'supplierRef',
			'fields' => ['subject', 'body', 'attachmentRefs'],
			'defaults' => ['direction' => 'inbound'],
			'createdAtField' => 'sentAt',
			'requiredFields' => ['body'],
			'fieldConfigs' => [
				'subject' => ['label' => 'Onderwerp'],
				'body' => ['label' => 'Uw bericht', 'size' => 'large'],
				'attachmentRefs' => self::SUPPLIER_ATTACHMENTS_FIELD,
			],
		];

	}//end supplierReplyAction()

	/**
	 * Manifest for the `citizen` audience (the 'Mijn gemeente' portal).
	 *
	 * `subject.subjectRef` is the citizen's pseudonymous, one-way subject
	 * reference. Every collection is scoped by the DEFAULT subjectRef against
	 * the reference the record already stores — never a raw BSN, which is
	 * hashed into the subjectRef upstream (so a `scopeClaim: 'bsn'` indirection
	 * would not match; see design.md):
	 *
	 *  - `mijnZaken` (`case`, scope `portaalSubject`) — the citizen's own cases,
	 *    field-projected to citizen-safe columns (case identity, type, status,
	 *    result, dates, deadline); assignee, confidentiality, workflow internals
	 *    and quality scores are dropped.
	 *  - `berichten` (`portaalBericht`, scope `recipientRef`, `kind: 'inbox'`) —
	 *    the citizen's berichtenbox: messages addressed to them.
	 *  - `verzoeken` (`portaalVerzoek`, scope `submitterRef`) — the citizen's own
	 *    requests/complaints/objections and their lifecycle status.
	 *
	 * Three creates ship. `createKlacht` (a standalone complaint) stamps
	 * `submitterRef` == subjectRef and whitelists only the citizen's own
	 * content, so it can never name another party's case at all.
	 *
	 * `createBezwaar` and `replyToMessage` DO name a case, and both declare it
	 * as a `crossRefs` reference to the citizen's own cases. Portaliq resolves
	 * that reference through the same scoped read it uses to show the citizen
	 * one of their cases, before anything is written, and refuses the whole
	 * write with 403 `cross_ref_refused` when it does not resolve. That guard
	 * is what these two were deferred on; without it a uuid in the body was
	 * accepted as typed.
	 *
	 * None lets the sender choose what the write IS. The `kind` of a klacht or bezwaar
	 * and the `direction` of a reply come from `defaults`, stamped server-side
	 * over the whitelisted body: a bezwaar and a klacht run different statutory
	 * clocks, and a form that let the sender pick would let one arrive dressed
	 * as the other.
	 *
	 * `againstDecisionId` stays OUT of the bezwaar's whitelist. A decision
	 * carries no portal scope of its own, so no reference to one can be guarded
	 * yet; the case it belongs to can be, and is.
	 *
	 * minTrust is `low` (Portaliq's password edge); raise to `substantial` once
	 * the DigiD broker lands and cases carry Wdo-level assurance.
	 *
	 * 🔴 THE DUPLICATE RULES ARE NOT CONTRIBUTED HERE, AND THAT IS THE POINT.
	 * `duplicate-warning-at-intake` asks the portal intake to carry the same
	 * rules as the desk. A `dedup` key on one of these entries would read as
	 * having done that, and nothing in Portaliq reads such a key: the manifest
	 * normaliser passes unknown keys through untouched, so it would sit in the
	 * contract for ever, look enforced, and enforce nothing.
	 *
	 * What actually carries the rules is the WRITE. `PortalObjectWriter` creates
	 * through OpenRegister's `ObjectService::saveObject()`, which is the same
	 * path the desk uses and the one `x-openregister-dedup` is evaluated on. So
	 * `createKlacht` is already scored against the rules `portaalVerzoek`
	 * declares in `register.d/50-zaakportaal.json`: the same applicant filing
	 * the same kind of request with the same subject is one pair the sweep finds
	 * and one the applicant can be warned about.
	 *
	 * What is still missing is the WARNING, not the rule. Showing a citizen the
	 * matches before they submit is a Portaliq surface, and Portaliq has none
	 * today. Until it does, a second complaint is filed and found rather than
	 * refused, which is the `onCreate: warn` the schema declares.
	 *
	 * @param string                $group  The group every page sits in.
	 * @param array<string, string> $labels The label per page id.
	 *
	 * @return array<string, mixed> The citizen manifest.
	 *
	 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
	 * @spec openspec/specs/friendly-case-create-form/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function citizenContribution(string $group=self::CITIZEN_GROUP, array $labels=self::CITIZEN_PAGE_LABELS): array {
		$manifest = new CitizenManifest(
			caseTypes: $this->filingCaseTypes(),
			caseListIntro: ($this->settings?->getConfigValue(key: 'portal_intro_text') ?? ''),
			startCaseTypes: ($this->caseTypes?->startable() ?? []),
			jointFilings: ($this->caseTypes?->jointFilings() ?? []),
		);
		$collections = $this->pages->words->collectionsSpoken(collections: $manifest->collections());
		$actions = $this->pages->words->actionsSpoken(actions: $manifest->actions());

		return [
			// The menu group in the portal's language (it is written in Dutch).
			'label' => $this->pages->words->sayWritten(written: $group),
			'collections' => $collections,
			'actions' => $actions,
			// THE FOUR PAGES OF THE DESIGN, not one page per collection: an
			// overview that opens with what the resident still has to do, a
			// case page that shows where the case stands, and the two pages
			// that stay as they were (site-resident-portal-design D4). The
			// case screen is a block of the case page here, so there is no
			// second pass that adds it.
			'pages' => $this->pages->forResident(
				collections: $collections,
				actions: $actions,
				group: $group,
				labels: $labels
			),
			// A declared rule key, not a change rule: dossiq writes the
			// message itself (DisclosureDecisionNotice), so portaliq sends its
			// e-mail. A change rule would add a generic "is bijgewerkt"
			// notice for the same publish.
			'notifications' => [self::RULE_WOO_REQUEST_PUBLISHED],
			// The case types that take a report filed without an account:
			// portaliq offers them when an author places a report block
			// (REQ-RWA-CT-003). Configuration only; the intake checks the
			// declaration again when a report arrives.
			'reportCaseTypes' => ($this->caseTypes?->reportable() ?? []),
			// What the reporter sees about the case on the thread, the
			// fields its case type declares (reporterFields).
			'reportThreadFacts' => 'reportThreadFacts',
		];
	}//end citizenContribution()

	/**
	 * Manifest for the `inspector` audience (an EXTERNAL field inspector).
	 *
	 * `subject.subjectRef` is the external inspector's pseudonymous portal
	 * reference — they have no Nextcloud account, so scoping is by the additive
	 * `assignedInspectorRef` (DEFAULT subjectRef), NOT the internal `inspector`
	 * NC-user-UID column. Two read collections, field-projected to the
	 * inspector's own result-level data (large/internal columns — the frozen
	 * `templateSnapshot`, raw per-item `responses`, `photos` blobs — are
	 * dropped):
	 *
	 *  - `inspectieRapporten` (`inspectieRapport`, scope `assignedInspectorRef`)
	 *    — the inspector's assigned/completed inspection reports.
	 *  - `checklistRuns` (`inspectionChecklistRun`, scope `assignedInspectorRef`)
	 *    — their checklist runs and lifecycle/result state.
	 *
	 * One write ships: `submitChecklistRun`. It is an UPDATE on a run the
	 * inspector is already assigned, not a create, and that is what removes the
	 * write-IDOR the submit was deferred over rather than guarding it. The old
	 * shape had the client send `case` and `template`, which the flat writer
	 * could not verify against the assignment; this one accepts neither. What
	 * arrives is the inspector's own answers, and the status is stamped by the
	 * server through `set`, so a run cannot be submitted as anything else.
	 *
	 * minTrust is `low` (Portaliq's password edge) pending an inspector identity
	 * broker.
	 *
	 * A run given to an external inspector is now an OpenRegister portal task
	 * (inspection-checklists-onto-task 4.3): it shows in their portal task
	 * list, and `completeChecklistTask` completes it. The two collections and
	 * `submitChecklistRun` stay until the run schemas retire (task 5).
	 *
	 * @return array<string, mixed> The inspector manifest.
	 *
	 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
	 */
	private function inspectorContribution(): array {
		$contribution = [
			'label' => self::INSPECTOR_GROUP,
			'collections' => $this->inspectorCollections(),
			'actions' => [$this->submitChecklistRunAction(), ChecklistTaskAction::DEFINITION],
			'notifications' => [],
		];
		$contribution['pages'] = $this->pages->forCollections(
			collections: $contribution['collections'],
			actions: $contribution['actions'],
			group: self::INSPECTOR_GROUP
		);

		return $contribution;

	}//end inspectorContribution()

	/**
	 * The inspector's collections, scoped by `assignedInspectorRef` at trust `low`.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
	 */
	private function inspectorCollections(): array {
		$collections = [];
		foreach (self::INSPECTOR_COLLECTIONS as $id => $collection) {
			$collections[] = [
				'id' => $id,
				'register' => self::REGISTER,
				'schema' => $collection['schema'],
				'scopeField' => 'assignedInspectorRef',
				'label' => $collection['label'],
				'listable' => true,
				'minTrust' => 'low',
				'fields' => $collection['fields'],
			];
		}

		return $collections;

	}//end inspectorCollections()

	/**
	 * The inspector's one write: submit a checklist run they are assigned.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
	 */
	private function submitChecklistRunAction(): array {
		return [
			'id' => 'submitChecklistRun',
			'type' => 'update',
			'label' => 'Checklist indienen',
			'register' => self::REGISTER,
			'schema' => 'inspectionChecklistRun',
			'scopeField' => 'assignedInspectorRef',
			'minTrust' => 'low',
			'fields' => self::SUBMITTED_CHECKLIST_FIELDS,
			// The transition is the server's. `status` is whitelisted only
			// so this may write it; the value comes from here and never from
			// the request.
			'set' => ['status' => 'submitted'],
		];

	}//end submitChecklistRunAction()

	/**
	 * The case type each filing action opens (decision 179, Q8).
	 *
	 * @return array<string, string> Action id to case type uuid; an unknown one is left out.
	 *
	 * @spec openspec/changes/a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-a-portal-filing-must-not-be-held-in-an-intermediate-object
	 */
	private function filingCaseTypes(): array {
		if ($this->caseTypes === null) {
			return [];
		}

		return $this->caseTypes->caseTypes();
	}//end filingCaseTypes()
}//end class
