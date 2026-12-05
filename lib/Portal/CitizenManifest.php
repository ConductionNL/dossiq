<?php

/**
 * Dossiq Citizen Manifest
 *
 * What a resident's contribution declares: the collections they may read and
 * the actions they may start. Pure data, with no read in it.
 *
 * WHY IT IS NOT IN THE PROVIDER. It was, and the provider then held both the
 * declarations and the three readers portaliq calls per case, which took the
 * class past the length phpmd refuses. The split is along the seam that was
 * already there: this file answers "what does a resident get", the provider
 * answers "what does portaliq get when it asks about one case".
 *
 * The constants stay on {@see PortalContributionProvider}: they are the
 * contract portaliq reads, and moving them would rename them for everything
 * that cites them.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-resident-pages-are-declared-and-none-of-them-is-a-menu-entry-req-srpd-005
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

use OCA\Dossiq\Kernel\Contracts\CitizenManifestInterface;
use OCA\Dossiq\Woo\WooRequestIntake;

/**
 * The resident's collections and actions, as declared data.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-resident-pages-are-declared-and-none-of-them-is-a-menu-entry-req-srpd-005
 */
class CitizenManifest implements CitizenManifestInterface {

	/**
	 * The row action that answers a question of `vragenAanU`.
	 *
	 * @var string
	 */
	public const ANSWER_ACTION = 'beantwoordVraag';

	/**
	 * The icon of the Woo request's start tile: board zuiddrecht/MyOverview's
	 * "Woo-verzoek indienen" (a page with a pen), a path on the 24 grid.
	 */
	private const WOO_TILE_ICON = 'M8,12H16V14H8V12M10,20H6V4H13V9H18V12.1L20,10.1V8L14,2H6A2,2 0 0,0 4,4V20A2,2 0 0,0 6,22H10V20'
		.'M8,18H12.1L13,17.1V16H8V18'
		.'M20.2,13C20.3,13 20.5,13.1 20.6,13.2L21.9,14.5C22.1,14.7 22.1,15.1 21.9,15.3L20.9,16.3L18.8,14.2L19.8,13.2C19.9,13.1 20,13 20.2,13'
		.'M20.2,16.9L14.1,23H12V20.9L18.1,14.8L20.2,16.9Z';

	/**
	 * The pay action a case type names as its `portalFee.payAction`.
	 *
	 * @var string
	 */
	public const PAY_FEE_ACTION = 'payFee';

	/**
	 * The action portaliq's return page reads a fee's live payment state through.
	 *
	 * @var string
	 */
	public const FEE_STATUS_ACTION = 'feeStatus';

	/**
	 * The case field holding the branch number a company filed under.
	 */
	public const BRANCH_FIELD = 'portalBranch';

	/**
	 * The case field holding the party a case belongs to, in portaliq's typed form.
	 */
	public const PARTY_FIELD = 'portalParty';

	/**
	 * The action a resident proposes a correction to their case with.
	 */
	public const PROPOSE_ACTION = 'proposeCaseChange';

	/**
	 * The collection of permits a resident holds.
	 */
	public const PERMIT_COLLECTION = 'mijnVergunningen';

	/**
	 * The action a resident asks for a new licence plate with.
	 */
	public const PERMIT_PLATE_ACTION = 'changePermitPlate';

	/**
	 * The case fields a resident may propose a new value for.
	 */
	public const PROPOSABLE_CASE_FIELDS = ['title', 'description'];

	/**
	 * The case field holding the day the case's decision was sent (CaseRemedy::SENT_FIELD).
	 */
	public const DECISION_SENT_FIELD = 'decisionSentOn';

	/**
	 * The days after the decision was sent that a bezwaar stays open (Awb 6:7).
	 */
	public const OBJECTION_WINDOW_DAYS = 42;

	/**
	 * Constructor.
	 *
	 * @param array<string, string> $caseTypes The case type uuid each case-opening action
	 *                                         opens, by action id (`createBezwaar`, `createKlacht`),
	 *                                         resolved from the app settings by
	 *                                         {@see \OCA\Dossiq\Service\Intake\IntakeCaseTypes}. An action
	 *                                         whose case type is unknown is left out.
	 * @param string                $caseListIntro The text an organisation shows above Mijn zaken
	 *                                             (app setting `portal_intro_text`); empty shows none.
	 * @param array<int, array<string, mixed>> $startCaseTypes The case types a resident may start, each
	 *                                                       declaring `portalStart`.
	 * @param array<int, array<string, string>> $jointFilings The joint filings the current case types declare
	 *                                                        ({@see \OCA\Dossiq\Service\Intake\IntakeCaseTypes::jointFilings()}),
	 *                                                        one create action each.
	 *
	 * @spec openspec/changes/a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-a-portal-filing-must-not-be-held-in-an-intermediate-object
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
	 */
	public function __construct(
		private readonly array $caseTypes = [],
		private readonly string $caseListIntro = '',
		private readonly array $startCaseTypes = [],
		private readonly array $jointFilings = [],
	) {
	}//end __construct()

	/**
	 * What a Woo request asks, in the order the steps ask it. `collectionId`
	 * is not here: only the dossier variant carries it, and it is hidden.
	 */
	/**
	 * Where each Woo answer lands on the case: the subject and the question
	 * are the case's title and description, the rest is the request as sent.
	 */
	private const WOO_FIELD_MAP = [
		'onderwerp' => 'title',
		'omschrijving' => 'description',
		'periodeVan' => 'wooRequest.periodeVan',
		'periodeTot' => 'wooRequest.periodeTot',
		'documentSoorten' => 'wooRequest.documentSoorten',
		'toelichting' => 'wooRequest.toelichting',
		'verzoekerNaam' => 'wooRequest.verzoekerNaam',
		'verzoekerEmail' => 'wooRequest.verzoekerEmail',
		'verzoekerType' => 'wooRequest.verzoekerType',
	];

	private const WOO_FIELDS = [
		'onderwerp',
		'omschrijving',
		'periodeVan',
		'periodeTot',
		'documentSoorten',
		'toelichting',
		'verzoekerNaam',
		'verzoekerEmail',
		'verzoekerType',
	];

	/**
	 * The words of each field, from the mockup (DossiqWoo.dc.html).
	 *
	 * NO `required` HERE, on purpose. Portaliq takes a required marker from a
	 * written schema's own `required` list or from the action's
	 * `requiredFields`, and drops `required` on a field config in silence
	 * (REQ-SMF-023/024). A `required` written here would read as a promise the
	 * form does not keep. Only `onderwerp` is required, because it is the only
	 * one dossiq's own route refuses a request without; whether the other five
	 * should be refused there too is decision 0.1 of this change.
	 */
	private const WOO_FIELD_CONFIGS = [
		'onderwerp' => ['label' => 'Waar gaat uw verzoek over?'],
		'omschrijving' => ['label' => 'Welke informatie wilt u hebben?', 'size' => 'large'],
		// DATES ARE ASKED AS DATES: portaliq renders `input: date` as day,
		// month and year (REQ-SMF-003) and sends `jjjj-mm-dd`. As free text a
		// resident wrote "01-01-2026", which the route refused.
		'periodeVan' => ['label' => 'Vanaf welke datum zoekt u informatie?', 'input' => 'date'],
		'periodeTot' => ['label' => 'Tot en met welke datum?', 'input' => 'date'],
		// The answer cards, not a dropdown: `widget: choices` with the options
		// in `optionsProviders` below. Portaliq reads the options from there
		// and nowhere else, so a `choices` list written inline here is dropped
		// in silence (measured through its own resolvers).
		'documentSoorten' => ['label' => 'Welke documenten zoekt u?', 'widget' => 'choices'],
		'toelichting' => ['label' => 'Wilt u nog iets toelichten?', 'size' => 'large'],
		// Portaliq starts these two from the signed-in resident's own name
		// and e-mail address; the resident can still change them.
		'verzoekerNaam' => ['label' => 'Uw naam', 'prefill' => 'name'],
		'verzoekerEmail' => ['label' => 'Uw e-mailadres', 'prefill' => 'email'],
		'verzoekerType' => ['label' => 'U vraagt dit als', 'widget' => 'choices'],
	];

	/**
	 * Where the two multiple-choice fields get their options. The values are
	 * the ones `DisclosureRequestForm` accepts and the case keeps; the labels are
	 * what the resident reads.
	 */
	private const WOO_OPTIONS = [
		'documentSoorten' => [
			'type' => 'static',
			'options' => [
				['value' => 'besluiten', 'label' => 'Besluiten en vergunningen'],
				['value' => 'rapporten', 'label' => 'Rapporten en adviezen'],
				['value' => 'correspondentie', 'label' => 'E-mails en brieven'],
				['value' => 'alles', 'label' => 'Alles wat de gemeente hierover heeft'],
			],
		],
		'verzoekerType' => [
			'type' => 'static',
			'options' => [
				['value' => 'burger', 'label' => 'Inwoner'],
				['value' => 'journalist', 'label' => 'Journalist'],
				['value' => 'organisatie', 'label' => 'Organisatie'],
			],
		],
	];

	/**
	 * The three steps of the request, as the portal boards draw them. Every
	 * field of `WOO_FIELDS` sits in exactly one of them, which is what
	 * portaliq requires to keep a step at all, and the last one reviews the
	 * answers instead of asking for more. The first step asks the request
	 * itself, the period and the kinds of document included.
	 */
	private const WOO_STEPS = [
		[
			'id' => 'vraag',
			'title' => 'Uw verzoek',
			'description' => 'Vertel ons welke informatie u zoekt. Hoe preciezer uw vraag, hoe sneller u antwoord krijgt.',
			'fields' => ['onderwerp', 'omschrijving', 'periodeVan', 'periodeTot', 'documentSoorten', 'toelichting'],
		],
		[
			'id' => 'gegevens',
			'title' => 'Uw gegevens',
			'description' => 'Wij gebruiken deze gegevens alleen voor uw verzoek.',
			'fields' => ['verzoekerNaam', 'verzoekerEmail', 'verzoekerType'],
		],
		['id' => 'controleren', 'title' => 'Controleren en versturen', 'review' => true],
	];

	/**
	 * Save and come back: portaliq keeps the answers per signed-in resident
	 * for this many days and says so in the form. Dossiq stores nothing until
	 * the request is sent, so a draft never becomes a case, never starts a
	 * term and never reaches a handler's queue.
	 */
	private const WOO_DRAFT = ['retentionDays' => 30];

	/**
	 * What the resident reads once the request is in. `{identifier}`,
	 * `{termStartsDay}` and `{deadlineDay}` come from the answer the route
	 * gives (decision 179: the case is stamped inside its create), the dates as
	 * a letter writes them ("14 oktober 2026", WrittenCase). A sentence whose
	 * placeholder has no value is left out, so a case whose deadline is not
	 * computed yet promises no date.
	 */
	private const WOO_CONFIRMATION = [
		'title' => 'Wij hebben uw Woo-verzoek ontvangen',
		'body' => 'Uw zaaknummer is {identifier}. Wij tellen de termijn vanaf {termStartsDay}. U krijgt uiterlijk op {deadlineDay} antwoord.',
		'next' => 'U vindt uw verzoek onder Zaken. U krijgt ook een ontvangstbevestiging in uw berichten.',
	];
	/**
	 * The collections a citizen may list, and what each one is scoped by.
	 *
	 * @return array<int, array<string, mixed>> The collections.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-req-portal-005-an-inbox-collection-must-name-the-fields-that-carry-its-message
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-req-portal-022-mijn-zaken-must-show-the-status-in-words
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-case-list-says-what-is-a-case-and-when-it-is-closed-req-portal-010
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-reads-the-cases-shared-with-them-req-portal-031
	 */
	public function collections(): array {
		return [
			$this->caseCollection(),
			$this->questionsCollection(),
			$this->messagesCollection(),
			$this->requestsCollection(),
			$this->permitCollection(),
			(new SharedCaseCollection())->declaration(),
			// The cases and requests per theme page (portal-parking-theme-collections).
			...(new PortalThemes())->collections(cases: $this->caseCollection(), questions: $this->questionsCollection()),
		];
	}//end collections()

	/**
	 * The resident's inbox: the organisation's letters, which also go to
	 * their government message box, and the replies they send.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function messagesCollection(): array {
		return [
			'id' => 'berichten',
			'kind' => 'inbox',
			// A letter from the organisation to the applicant also goes to
			// their government message box. Portaliq holds no BSN, so it
			// asks this method for the recipient per message (dossiq#3192).
			'messageBox' => ['recipientProvider' => 'messageBoxRecipient'],
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'portaalBericht',
			'scopeField' => 'recipientRef',
			'label' => 'Berichten',
			'listable' => true,
			'minTrust' => 'low',
			...PortalContributionProvider::CITIZEN_INBOX,
			// A reply carries the case of the message it answers, so the
			// resident never types a case number (PortalConversation).
			'reply' => (new PortalConversation())->inboxReply(),
		];
	}//end messagesCollection()

	/**
	 * The requests the resident submitted.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function requestsCollection(): array {
		return [
			'id' => 'verzoeken',
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'portaalVerzoek',
			'scopeField' => 'submitterRef',
			'label' => 'Mijn verzoeken',
			'listable' => true,
			'minTrust' => 'low',
			'fields' => [
				'kind',
				'category',
				'subject',
				'rationale',
				'reference',
				'status',
				'submittedAt',
				'deadline',
				'withinTerm',
			],
		];
	}//end requestsCollection()

	/**
	 * The permits a resident holds, as portaliq's products on the theme page.
	 *
	 * Portaliq renders a `kind: products` collection on the page of its
	 * `theme` (life-domain-theme-pages): the title, the validity it computes
	 * from the two dates, and the meta fields. The meta fields are plain
	 * fields because portaliq drops a dotted path. A revoked permit is filtered
	 * out by default, so a resident does not read it as theirs
	 * (portal-permits-as-held-products D1).
	 *
	 * @return array<string, mixed> The collection.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function permitCollection(): array {
		return [
			'id' => self::PERMIT_COLLECTION,
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'permit',
			'scopeField' => 'portalSubject',
			'label' => 'Vergunningen',
			'listable' => true,
			'minTrust' => 'low',
			'kind' => 'products',
			'theme' => PortalThemes::PARKING,
			'fields' => ['title', 'kind', 'theme', 'validFrom', 'validUntil', 'status', 'kenteken', 'adres', 'bezoekersurenOver'],
			'titleField' => 'title',
			'validFromField' => 'validFrom',
			'validUntilField' => 'validUntil',
			'metaFields' => ['kenteken', 'adres', 'bezoekersurenOver', 'validFrom'],
			'fieldConfigs' => [
				// The plate is stored without dashes; portaliq writes it with
				// them (GZ-482-K), as board ThemeOverview does.
				'kenteken' => ['label' => 'Kenteken', 'format' => 'nl-licence-plate'],
				// The address stands in the meta line without a label, as
				// board ThemeOverview writes it: an empty label says so,
				// otherwise portaliq writes the schema's title before it.
				'adres' => ['label' => ''],
				'bezoekersurenOver' => ['label' => 'Bezoekersuren over', 'template' => 'Nog {value} bezoekersuren over'],
				'validFrom' => ['label' => 'Ingegaan op'],
				'validUntil' => ['label' => 'Geldig tot en met'],
			],
			'countLabel' => ['singular' => 'vergunning', 'plural' => 'vergunningen'],
			// What one permit's page shows under its title (PortalPages
			// mijnVergunning): the facts a resident asks about.
			'detail' => [
				'layout' => 'card',
				'fields' => ['kenteken', 'adres', 'bezoekersurenOver', 'validFrom', 'validUntil'],
			],
			'defaultFilters' => ['status' => 'active'],
			'rowActions' => [self::PERMIT_PLATE_ACTION],
		];
	}//end permitCollection()

	/**
	 * "Kenteken wijzigen": the new plate goes to dossiq, which opens a change
	 * case; the permit is not written from the portal (D3). An endpoint row
	 * action, so portaliq carries the permit's id in `permitId`.
	 *
	 * @return array<string, mixed> The action.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function permitPlateAction(): array {
		return [
			'id' => self::PERMIT_PLATE_ACTION,
			'label' => 'Kenteken wijzigen',
			'summary' => 'Rijdt u in een andere auto? Zet het nieuwe kenteken op uw vergunning.',
			'endpoint' => '/index.php/apps/dossiq/api/portal/vergunning/kenteken',
			'method' => 'POST',
			'rowField' => 'permitId',
			'theme' => PortalThemes::PARKING,
			'when' => ['field' => 'kind', 'op' => 'eq', 'value' => 'parkeren-bewoner'],
			'minTrust' => 'low',
			'fields' => ['permitId', 'nieuwKenteken'],
			'requiredFields' => ['nieuwKenteken'],
			'fieldConfigs' => [
				'permitId' => ['visible' => false],
				'nieuwKenteken' => ['label' => 'Nieuw kenteken', 'placeholder' => 'GZ-482-K'],
			],
			'submitLabel' => 'Kenteken doorgeven',
			'successMessage' => 'Wij hebben uw nieuwe kenteken ontvangen. U vindt de aanvraag onder Mijn zaken.',
		];
	}//end permitPlateAction()

	/**
	 * What the organisation still needs from the resident
	 * (site-resident-portal-design D1).
	 *
	 * Its own method rather than one more literal in
	 * {@see self::collections()}: that method is already at the length
	 * phpmd refuses, and this is the collection a reader comes looking for
	 * when they ask what of an aanvullingsverzoek a resident may see.
	 *
	 * @return array<string, mixed> The collection.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-resident-sees-what-the-organisation-still-needs-from-them-req-srpd-001
	 * @spec openspec/changes/portal-case-page-next-step/tasks.md#t01
	 */
	private function questionsCollection(): array {
		return [
			// WHAT THE ORGANISATION STILL NEEDS FROM THE RESIDENT. An
			// aanvullingsverzoek the handler sent, scoped by the portal
			// subject the request copied from its case: a request on a
			// case without one reaches nobody (site-resident-portal-design
			// D1). Only the summary and the missing items are projected.
			// `rationale`, `party`, `recipient`, `requestedBy`,
			// `pauseReason` and the deadline internals are written for a
			// colleague and stay at the desk.
			'id' => 'vragenAanU',
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'aanvullingsverzoek',
			'scopeField' => 'portalSubject',
			'label' => 'Wat wij nog van u nodig hebben',
			'listable' => true,
			'minTrust' => 'low',
			'fields' => [
				'case',
				// The case's name for the task's case line, copied onto the
				// row because the portal cannot follow `case` to it.
				'caseTitle',
				// The case's number, for the theme page's task line.
				'caseIdentifier',
				'summary',
				'missingItems',
				'hersteltermijn',
				'state',
				'requestedAt',
				// Aanvulling or verduidelijking: the task type a case type's
				// `portalStatusActions` names as the `target` of a `task`
				// button (portal-case-page-status-button).
				'kind',
				// What the answering button says (Betalen, Ondertekenen);
				// empty keeps the task card's own label.
				'actionLabel',
				// What a payment request asks, in euros, for the theme
				// page's task line ("€ 38,50").
				'amountDue',
			],
			// HOW A TASK READS WHEREVER THE PORTAL LISTS IT, the theme page
			// included: the summary as its title, its case under it. The
			// overview block says the same; a theme collection narrowed
			// from this one carries no block, only these.
			'titleFields' => ['summary'],
			'subtitleFields' => ['caseTitle'],
			// The day the request asks the answer by: the banner on the
			// case page names it (portal-case-page-status-button).
			'dueField' => 'hersteltermijn',
			// Answered and withdrawn requests are not tasks. Presentation
			// only (portaliq "Manifest UI configuration is
			// presentation-only"), which is enough: every row is the
			// resident's own, so an answered one showing is untidy rather
			// than a leak.
			'defaultFilters' => ['state' => 'open'],
			// THE CASE THE REQUEST BELONGS TO (portal-case-page-next-step
			// REQ-PCN-001): the portal's case page lists the open requests
			// whose `case` holds the case's id above its status steps.
			'caseField' => 'case',
			// THE ANSWER GOES ON THE ROW IT ANSWERS (woo-dossier-shared-with-the-requester
			// REQ-WDS-001). portaliq proves the row is the resident's before it
			// forwards, and offers the action only on an open request.
			'rowActions' => [self::ANSWER_ACTION],
			'columns' => [
				['field' => 'summary', 'label' => 'Wat wij nodig hebben', 'render' => 'text'],
				['field' => 'hersteltermijn', 'label' => 'Graag voor', 'render' => 'date'],
				['field' => 'requestedAt', 'label' => 'Gevraagd op', 'render' => 'date'],
			],
		];
	}//end questionsCollection()

	/**
	 * The things a citizen may start from the portal.
	 *
	 * @return array<int, array<string, mixed>> The actions.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
	 */
	public function actions(): array {
		$conversation = new PortalConversation();

		$actions = [
			$this->complaintAction(),
			$this->objectionAction(),
			$conversation->replyAction(),
			$conversation->askAction(),
			$this->amendCaseAction(),
			$this->proposeCaseChangeAction(),
			$this->startWooVerzoekAction(),
			// THE SAME REQUEST WITHOUT A DOSSIER: what the home tile and the
			// overview start (site-woo-request-in-steps D2). Same route, same
			// steps, no `attachTo`, so portaliq offers it anywhere a resident
			// is signed in rather than only on a dossier page.
			$this->startWooVerzoekAlgemeenAction(),
			$this->permitPlateAction(),
			$this->answerQuestionAction(),
			$this->payFeeAction(),
			$this->feeStatusAction(),
			// What a resident can start from the portal, per case type that
			// declares `portalStart` (portal-parking-theme-collections).
			...(new PortalStarts())->actions(caseTypes: $this->startCaseTypes, filing: $this->residentCaseFiling()),
		];

		// One start point per case type that declares a joint filing.
		$joint = new JointFilingAction();
		foreach ($this->jointFilings as $filing) {
			$actions[] = $joint->declaration(filing: $filing, base: $this->residentCaseFiling());
		}

		// A filing whose case type is unknown on this instance is not offered:
		// every send would be refused for the missing case type.
		return array_values(array_filter($actions, static fn (?array $action): bool => $action !== null));
	}//end actions()

	/**
	 * "Pay {amount} now": the pay action a case type names as its
	 * `portalFee.payAction` (portal-fee-pay-action D1).
	 *
	 * Portaliq calls it itself after a form with a fee is sent, with the
	 * body it builds on its server (`reference`, `amount`, `currency`,
	 * `description`, `returnUrl`); the browser cannot set the amount.
	 * Dossiq raises the fee in shillinq on the resident's own case and
	 * answers with the checkout. No theme: it is not something a resident
	 * starts from a page.
	 *
	 * @return array<string, mixed> The action.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-pays-the-fee-of-the-case-they-filed-through-dossiqs-pay-action-req-pfp-001
	 */
	private function payFeeAction(): array {
		return [
			'id' => self::PAY_FEE_ACTION,
			'label' => 'Betalen',
			'audiences' => ['citizen', 'client'],
			'endpoint' => '/index.php/apps/dossiq/api/portal/fee/pay',
			'method' => 'POST',
			'minTrust' => 'substantial',
			'fields' => ['reference', 'amount', 'currency', 'description', 'returnUrl'],
			'requiredFields' => ['reference', 'amount'],
			'fieldConfigs' => [
				'reference' => ['visible' => false],
				'amount' => ['visible' => false],
				'currency' => ['visible' => false],
				'description' => ['visible' => false],
				'returnUrl' => ['visible' => false],
			],
			'submitLabel' => 'Betalen',
		];
	}//end payFeeAction()

	/**
	 * The live payment state of the resident's own case, for the page the
	 * payer returns to after the checkout (coordinator 29 Nov 2026, option c).
	 *
	 * Portaliq's status asks it with the reference it showed; dossiq reads
	 * the state from shillinq live through `CasePaymentReader::stateOf()`,
	 * so "paid" shows without waiting for the hourly projection. Same
	 * audiences and trust as `payFee`. No theme, no visible field: it is
	 * not something a resident starts.
	 *
	 * @return array<string, mixed> The action.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-portal-reads-the-live-payment-state-of-the-residents-own-case-req-pfp-002
	 * @spec openspec/changes/archive/2026-11-29-portal-fee-pay-action/tasks.md#5-1
	 */
	private function feeStatusAction(): array {
		return [
			'id' => self::FEE_STATUS_ACTION,
			'label' => 'Betaalstatus',
			'audiences' => ['citizen', 'client'],
			'endpoint' => '/index.php/apps/dossiq/api/portal/fee/status',
			'method' => 'POST',
			'minTrust' => 'substantial',
			'fields' => ['reference'],
			'requiredFields' => ['reference'],
			'fieldConfigs' => [
				'reference' => ['visible' => false],
			],
			'submitLabel' => 'Betaalstatus',
		];
	}//end feeStatusAction()

	/**
	 * The requester answers a question of `vragenAanU` (woo-dossier-shared-with-the-requester REQ-WDS-001).
	 *
	 * An endpoint row action: portaliq stamps the proven row's id under
	 * `requestId` and forwards only `antwoord`. dossiq records the answer on
	 * the open request and tells the handler; the request stays open until the
	 * handler says it is complete. Documents go through the case's own upload,
	 * because portaliq's row forward carries no files.
	 *
	 * @return array<string, mixed> The action.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-requester-answers-a-question-from-mijn-zaken-and-the-answer-lands-on-the-open-request-req-wds-001
	 */
	private function answerQuestionAction(): array {
		return [
			'id' => self::ANSWER_ACTION,
			'label' => 'Beantwoorden',
			'audiences' => ['citizen', 'client'],
			'endpoint' => '/index.php/apps/dossiq/api/portal/vragen/antwoord',
			'method' => 'POST',
			'rowField' => 'requestId',
			'rowWhen' => ['field' => 'state', 'in' => ['open']],
			'minTrust' => 'low',
			'fields' => ['antwoord'],
			'requiredFields' => ['antwoord'],
			'files' => ['field' => self::ANSWER_FILES_FIELD, 'max' => self::ANSWER_FILES_MAX, 'maxBytes' => self::ANSWER_FILES_MAX_BYTES],
			'fieldConfigs' => [
				'antwoord' => ['label' => 'Uw antwoord', 'size' => 'large', 'maxLength' => 4000],
			],
			'submitLabel' => 'Antwoord versturen',
			'successMessage' => 'Wij hebben uw antwoord ontvangen. U hoort van ons of wij nog iets nodig hebben.',
		];
	}//end answerQuestionAction()

	/**
	 * A resident starts a Woo request from their dossier (hydra woo-citizen-journey C5).
	 *
	 * AN ENDPOINT ACTION, NOT A FLAT CREATE. The request writes a case, one
	 * case object per dossier item and a link back on the dossier, which
	 * portaliq's writer cannot do in one object. portaliq forwards the form to
	 * dossiq with a signed `X-Portal-Subject` assertion; dossiq takes the
	 * resident from that assertion, checks the dossier is theirs and calls
	 * {@see \OCA\Dossiq\Woo\WooRequestIntake}, the one path pipelinq's
	 * conversion uses too. No `type`, `register` or `schema`, the vocabulary of
	 * the fleet's reference endpoint action, so the flat writer never takes it
	 * for one of its own creates.
	 *
	 * `fields` is the whitelist portaliq rebuilds the body from. `subjectRef`
	 * and `origin` are not on it: the first comes from the assertion, the
	 * second is always `portal` here.
	 *
	 * @return array<string, mixed> The action.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-woo-request-from-the-portal-req-portal-020
	 */
	private function startWooVerzoekAction(): array {
		// THE DOSSIER GOES IN THE FIRST STEP, hidden. Portaliq gathers every
		// whitelisted field that no step names into a loose step of its own
		// ("more", with no title), so leaving `collectionId` out gave the
		// dossier variant a titleless extra step holding one invisible field.
		// Measured through portaliq's own resolvers.
		$steps = self::WOO_STEPS;
		$steps[0]['fields'] = array_merge(['collectionId'], $steps[0]['fields']);

		return [
			'id' => 'startWooVerzoek',
			'label' => 'Start een Woo-verzoek',
			'endpoint' => '/index.php/apps/dossiq/api/portal/woo-verzoek',
			'method' => 'POST',
			// ON THE DOSSIER PAGE (hydra woo-citizen-journey C7): portaliq shows
			// the action on opencatalogi's collection detail, proves the dossier
			// is the resident's through opencatalogi's own scope and forwards it
			// with `collectionId` set. WooRequestIntake checks ownership again.
			'attachTo' => ['app' => 'opencatalogi', 'schema' => 'collection'],
			'rowField' => 'collectionId',
			'minTrust' => 'low',
			'fields' => array_merge(['collectionId'], self::WOO_FIELDS),
			// WHICH FIELDS THE FORM REFUSES TO SEND EMPTY. Declared here, not
			// as `required` on the field: portaliq reads a required marker
			// only from the written schema's own `required` list and from an
			// action's `requiredFields` (REQ-SMF-023/024), and this action
			// forwards to dossiq's endpoint rather than writing a schema, so
			// nothing else could mark it. A `fieldConfigs.*.required` is
			// dropped in silence, which is how the marker was lost before.
			'requiredFields' => ['onderwerp'],
			'fieldConfigs' => (['collectionId' => ['visible' => false]] + self::WOO_FIELD_CONFIGS),
			'optionsProviders' => self::WOO_OPTIONS,
			'steps' => $steps,
			'draft' => self::WOO_DRAFT,
			'confirmation' => self::WOO_CONFIRMATION,
			'submitLabel' => 'Verzoek versturen',
			// Still here for a portal that renders no confirmation page: it
			// reads this one line instead (portaliq REQ-SMF-022).
			'successMessage' => 'Uw Woo-verzoek is ontvangen. U vindt het onder Mijn zaken.',
		];
	}//end startWooVerzoekAction()

	/**
	 * The same Woo request, started without a dossier
	 * (site-woo-request-in-steps D2).
	 *
	 * It posts to the same route, declares the same steps and is the action
	 * the home tile names. It carries no `attachTo` and no `collectionId`:
	 * `WooRequestIntake::start()` already opens a case without case objects
	 * when no dossier is given (REQ-WRI-002). The dossier variant keeps its
	 * `attachTo`, because on a dossier page that is what proves the dossier is
	 * the resident's before anything is forwarded.
	 *
	 * @return array<string, mixed> The action.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-woo-request-without-a-dossier-req-sws-002
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-dossiq-offers-its-start-points-to-the-signed-out-home-req-srpd-006
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-woo-request-without-a-dossier-req-sws-002
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-dossiq-offers-its-start-points-to-the-signed-out-home-req-srpd-006
	 */
	private function startWooVerzoekAlgemeenAction(): array {
		return [
			'id' => 'startWooVerzoekAlgemeen',
			'label' => 'Informatie opvragen (Woo-verzoek)',
			// The icon its tile draws under "Wat kan ik regelen", as board
			// MyOverview draws "Woo-verzoek indienen" (a page with a pen).
			'iconPath' => self::WOO_TILE_ICON,
			// The sentence the home tile reads. The mockup's "binnen vijf
			// werkdagen belt een medewerker u" is a service promise dossiq
			// cannot know holds for an instance, so an editor adds that on the
			// page instead.
			'summary' => 'Vraag documenten van de gemeente op. Dit kan dankzij de Wet open overheid (Woo).',
			'audiences' => ['citizen', 'client'],
			// A plain create, so the half-filled request is a draft of the case
			// itself (decision 180, Ruben's a1). What the endpoint did on top of
			// the write is the case type's own intake now (`portalIntake` on
			// the Woo case type, CaseTypeIntakeListener), and the answers land
			// where the case keeps them through `fieldMap` (portaliq
			// create-action-field-map).
			'type' => 'create',
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'case',
			'scopeField' => 'portalSubject',
			// The party the session files for, written by portaliq (as residentCaseFiling()).
			'partyField' => self::PARTY_FIELD,
			// The current version of the Woo case type when the provider found
			// one, else the seeded first version (woo-request-intake: a request
			// is filed on the version nothing has superseded).
			'defaults' => ['caseType' => $this->wooCaseType(), 'intakeChannel' => 'website'],
			'fieldMap' => self::WOO_FIELD_MAP,
			'minTrust' => 'low',
			'fields' => self::WOO_FIELDS,
			'requiredFields' => ['onderwerp'],
			'fieldConfigs' => self::WOO_FIELD_CONFIGS,
			'optionsProviders' => self::WOO_OPTIONS,
			'steps' => self::WOO_STEPS,
			'draft' => self::WOO_DRAFT,
			'confirmation' => self::WOO_CONFIRMATION,
			'submitLabel' => 'Verzoek versturen',
			'successMessage' => 'Uw Woo-verzoek is ontvangen. U vindt het onder Mijn zaken.',
		];
	}//end startWooVerzoekAlgemeenAction()

	/**
	 * The case type a Woo request without a dossier opens: the current version the provider resolved, else the seeded one.
	 *
	 * @return string The case type uuid.
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-a-request-is-filed-on-the-current-version-of-the-case-type
	 */
	private function wooCaseType(): string {
		$resolved = trim((string)($this->caseTypes['startWooVerzoekAlgemeen'] ?? ''));
		if ($resolved === '') {
			return WooRequestIntake::CASE_TYPE_ID;
		}

		return $resolved;
	}//end wooCaseType()
	/**
	 * The one update a resident may make on their own case.
	 *
	 * Portaliq's case screen (read the case with its documents, amend an
	 * answer, add a document, withdraw) runs only under a `type: update`
	 * action on the case's register and schema that carries `citizenWrite`;
	 * without one every dossiq case answered 403 `portal-writes-not-declared`
	 * (dossiq#3152). Portaliq takes the FIRST such action, so there is exactly
	 * one.
	 *
	 * `fields` IS THE CEILING. Whatever a case type opens in `portalWritable`,
	 * portaliq narrows it to this list. `description` is the resident's own
	 * account of what they asked; nothing a handler decides (status, result,
	 * deadlines, assignee) is on it. A withdrawal writes the status, but the
	 * status it lands on comes from the case type's `portalWithdrawal`, never
	 * from the request.
	 *
	 * `citizenWrite` names where the case type lives; portaliq reads the
	 * windows there and records each write in `portalWrites` on the case (its
	 * default `recordField`).
	 *
	 * @return array<string, mixed> The action.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function amendCaseAction(): array {
		return [
			'id' => 'amendCase',
			'type' => 'update',
			'label' => 'Uw zaak aanpassen',
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'case',
			'scopeField' => 'portalSubject',
			'minTrust' => 'low',
			'fields' => ['description'],
			'citizenWrite' => [
				'typeField' => 'caseType',
				'typeRegister' => PortalContributionProvider::REGISTER,
				'typeSchema' => 'caseType',
			],
		];
	}//end amendCaseAction()
	/**
	 * The resident's own cases: the collection "Mijn zaken" reads, the fields
	 * it projects, who is at turn, where it stands and what a card shows.
	 *
	 * Its own method because {@see self::collections()} is at the length
	 * phpmd refuses, and because this is the declaration a reader opens the
	 * file for.
	 *
	 * @return array<string, mixed> The collection.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-says-who-must-act-req-srpd-002
	 */
	public function caseCollection(): array {
		return (new CitizenCaseCollection(caseListIntro: $this->caseListIntro))->declaration();
	}//end caseCollection()

	/**
	 * Proposing a correction to the case: the resident names a field and the
	 * value it should have, and the handler accepts or rejects it on the case
	 * page. Portaliq holds the queue, the diff and the write as the reviewer;
	 * dossiq only says which fields may be proposed (portal-change-proposals-on-the-case D1).
	 *
	 * Only what the applicant supplied and can know to be wrong is proposable.
	 * Status, result, deadlines, the assignee and the case type are the
	 * organisation's and never are.
	 *
	 * @return array<string, mixed> The action.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function proposeCaseChangeAction(): array {
		return [
			'id' => self::PROPOSE_ACTION,
			'type' => 'propose-change',
			'label' => 'Wijziging voorstellen',
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'case',
			'scopeField' => 'portalSubject',
			'minTrust' => 'low',
			'proposable' => self::PROPOSABLE_CASE_FIELDS,
		];
	}//end proposeCaseChangeAction()

	/**
	 * Making an objection: the start point a resident reads on the home page
	 * and starts from their case.
	 *
	 * Its own method because {@see self::actions()} is at the length phpmd
	 * refuses.
	 *
	 * 🔴 IT OPENS A CASE, NOT A REQUEST OBJECT (decision 179, Q8). The objection
	 * is a case of the case type the app setting names, written in the
	 * resident's own request, with the contested case as a cross-reference.
	 * It used to write a `portaalVerzoek` that nothing ever turned into a case.
	 *
	 * @return array<string, mixed>|null The action, or null when no case type is configured.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-dossiq-offers-its-start-points-to-the-signed-out-home-req-srpd-006
	 * @spec openspec/changes/a-request-form-opens-the-case-at-once/specs/zaakportaal-mijngemeente/spec.md#requirement-bezwaar-objection-filing-within-legal-deadline
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-case-page-offers-bezwaar-and-klacht-for-the-case-on-screen
	 */
	private function objectionAction(): ?array {
		$caseType = trim((string)($this->caseTypes['createBezwaar'] ?? ''));
		if ($caseType === '') {
			return null;
		}

		return [
			'id' => 'createBezwaar',
			'type' => 'create',
			// The case a resident objects to: portaliq's cta with
			// `withRecord: true` on the case page presets it to the case on
			// screen, and `crossRefs` below checks it is theirs.
			'recordField' => 'contestedCase',
			'label' => 'Bezwaar maken',
			'summary' => 'Bent u het niet eens met een besluit? Maak binnen zes weken bezwaar.',
			// The resident's own cases are scoped by `portalSubject`, so the
			// new case is under "Mijn zaken" the moment it exists.
			...$this->residentCaseFiling(),
			// The case type is not the citizen's to choose. An objection and a
			// complaint run different statutory clocks, and a form that let the
			// sender pick would let one arrive dressed as the other.
			'defaults' => ['caseType' => $caseType, 'intakeChannel' => 'website'],
			// The case is the one on screen, not a box the resident fills in;
			// the other fields ask in the resident's words.
			'requiredFields' => ['title', 'description'],
			'fieldConfigs' => $this->filingFieldConfigs(
				title: 'Waar gaat uw bezwaar over?',
				description: 'Waarom bent u het niet eens met het besluit?'
			),
			'crossRefs' => $this->contestedCaseRef(required: true),
			// On the page of the case it objects to, open from the day after
			// the decision went out through the six weeks; portaliq computes
			// the window and fills in the case.
			'onCase' => [
				'crossRef' => 'contestedCase',
				'order' => 10,
				'window' => ['from' => self::DECISION_SENT_FIELD, 'days' => self::OBJECTION_WINDOW_DAYS],
				'closedText' => 'De termijn voor bezwaar is voorbij. Neem contact met ons op als u toch bezwaar wilt maken.',
			],
			'successMessage' => 'Uw bezwaar is ontvangen.',
		];
	}//end objectionAction()

	/**
	 * The klacht a citizen files, about one of their cases or about the
	 * municipality in general.
	 *
	 * Pressed on a case page it carries that case (`recordField`), guarded
	 * against the citizen's own cases like the bezwaar's; filed from the
	 * "Klacht indienen" page it carries none, so the reference is not
	 * required. Its own method because {@see self::actions()} is at the
	 * length phpmd refuses.
	 *
	 * It opens a case of the case type the app setting names (decision 179,
	 * Q8), like the objection.
	 *
	 * @return array<string, mixed>|null The action, or null when no case type is configured.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-case-page-offers-bezwaar-and-klacht-for-the-case-on-screen
	 * @spec openspec/changes/a-request-form-opens-the-case-at-once/specs/zaakportaal-mijngemeente/spec.md#requirement-klacht-complaint-filing-and-optional-subsidie-aanvragen
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-case-page-offers-bezwaar-and-klacht-for-the-case-on-screen
	 */
	private function complaintAction(): ?array {
		$caseType = trim((string)($this->caseTypes['createKlacht'] ?? ''));
		if ($caseType === '') {
			return null;
		}

		return [
			'id' => 'createKlacht',
			'type' => 'create',
			'recordField' => 'contestedCase',
			'label' => 'Klacht indienen',
			// WHAT A VISITOR READS ON THE TILE before they sign in. One
			// sentence, from the approved mockup (DossiqHome.dc.html), and
			// the audiences it is offered to (site-resident-portal-design
			// D5). The mockup's service promise is left out: dossiq cannot
			// know it is true for an instance, so an editor adds it on the
			// page instead of the app claiming it.
			'summary' => 'Vertel ons wat er misging.',
			...$this->residentCaseFiling(),
			// Stamped server-side, like the objection's.
			'defaults' => ['caseType' => $caseType, 'intakeChannel' => 'website'],
			// The case is the one on screen, not a box the resident fills in;
			// the "Klacht indienen" page leaves it empty.
			'requiredFields' => ['title', 'description'],
			'fieldConfigs' => $this->filingFieldConfigs(
				title: 'Waar gaat uw klacht over?',
				description: 'Wat ging er mis?'
			),
			'crossRefs' => $this->contestedCaseRef(required: false),
			// On the page of the case it is about, after the bezwaar. The
			// "Klacht indienen" page keeps the klacht about no case.
			'onCase' => [
				'crossRef' => 'contestedCase',
				'order' => 20,
			],
			'successMessage' => 'Uw klacht is ontvangen.',
		];
	}//end complaintAction()

	/**
	 * What a resident's filing that opens a case shares: offered to residents
	 * and clients, written as a `case` in their own scope at trust `low`, with
	 * a title, a description, attachments and the case it is about.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-case-page-offers-bezwaar-and-klacht-for-the-case-on-screen
	 */
	private function residentCaseFiling(): array {
		return [
			'audiences' => ['citizen', 'client'],
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'case',
			'scopeField' => 'portalSubject',
			// Portaliq writes the party the session files for here:
			// `kvk:<n>` for a company signed in with eHerkenning, else
			// `subject:<ref>`, so a company's cases list for the company and a
			// mandate reaches them (site-business-and-authorisation D2;
			// portaliq session-party-reaches-the-case-app).
			'partyField' => self::PARTY_FIELD,
			'minTrust' => 'low',
			'fields' => [
				'title',
				'description',
				'attachments',
				'contestedCase',
			],
		];
	}//end residentCaseFiling()

	/**
	 * How a filing's form asks: the case on screen hidden, the title and the
	 * description in the resident's words, the attachments named.
	 *
	 * @param string $title       What the title field asks.
	 * @param string $description What the description field asks.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-case-page-offers-bezwaar-and-klacht-for-the-case-on-screen
	 */
	private function filingFieldConfigs(string $title, string $description): array {
		return [
			'contestedCase' => ['visible' => false],
			'title' => ['label' => $title],
			'description' => ['label' => $description, 'size' => 'large'],
			'attachments' => ['label' => 'Stukken die u meestuurt'],
		];
	}//end filingFieldConfigs()

	/**
	 * The guard on the case a filing is about: one of the resident's own cases.
	 *
	 * @param bool $required Whether the filing must name a case.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-case-page-offers-bezwaar-and-klacht-for-the-case-on-screen
	 */
	private function contestedCaseRef(bool $required): array {
		return [
			'contestedCase' => [
				'register' => PortalContributionProvider::REGISTER,
				'schema' => 'case',
				'scopeField' => 'portalSubject',
				'required' => $required,
			],
		];
	}//end contestedCaseRef()

}//end class
