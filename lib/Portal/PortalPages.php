<?php

/**
 * Dossiq Portal Pages
 *
 * Builds the pages dossiq declares in its portal contribution: one per
 * listable collection, as portaliq would build them itself, with a `group`
 * (portaliq's group contract) and, on the resident's case page, portaliq's
 * case screen. Split from PortalContributionProvider to keep that class
 * readable. Plain: no dependencies, no portaliq imports.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-every-dossiq-portal-page-names-its-menu-group
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

use OCP\L10N\IFactory;

/**
 * Builds dossiq's declared portal pages.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-every-dossiq-portal-page-names-its-menu-group
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class PortalPages {

	/**
	 * The keys of a start action's icon that its tile on the overview carries
	 * (portaliq: a cta's `icon` and `iconPath`, board MyOverview).
	 *
	 * @var array<int, string>
	 */
	private const TILE_ICON_KEYS = ['icon', 'iconPath'];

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
	public const CITIZEN_PAGE_LABELS = [
		'overzicht' => 'Overzicht',
		'mijnZaken' => 'Uw zaak',
		'berichten' => 'Berichten',
		'verzoeken' => 'Mijn verzoeken',
		SharedCaseCollection::ID => 'Gedeelde zaken',
	];

	/**
	 * The resident's page labels, with the running cases named as the company's.
	 *
	 * @var array<string, string>
	 */
	public const BUSINESS_PAGE_LABELS = [
		'overzicht' => 'Overzicht',
		'mijnZaken' => 'Uw zaak',
		'berichten' => 'Berichten',
		'verzoeken' => 'Verzoeken van uw bedrijf',
		'lopendeZaken' => 'Lopende zaken van uw bedrijf',
		SharedCaseCollection::ID => 'Gedeelde zaken',
	];

	/**
	 * Builds the page of each listable collection.
	 *
	 * @var CollectionPages
	 */
	private readonly CollectionPages $collectionPages;

	/**
	 * The overview's words in the language of the call.
	 *
	 * @var OverviewWords
	 */
	public readonly OverviewWords $words;

	/**
	 * Looks up a declared collection or action by its id.
	 *
	 * @var DeclaredRows
	 */
	private readonly DeclaredRows $rows;

	/**
	 * Constructor: builds the collection pages, which read nothing.
	 *
	 * @param IFactory|null $l10n Dossiq's translations, asked on every call so
	 *                            the overview reads in the language portaliq
	 *                            forces for the call; null keeps the Dutch.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-overview-reads-in-the-portals-language
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(?IFactory $l10n=null) {
		$this->collectionPages = new CollectionPages();
		$this->words           = new OverviewWords(l10n: $l10n);
		$this->rows            = new DeclaredRows();
	}//end __construct()

	/**
	 * One page per listable collection, under one menu group; see CollectionPages::forCollections().
	 *
	 * @param array<int, array<string, mixed>> $collections The audience's collections.
	 * @param array<int, array<string, mixed>> $actions     The audience's actions.
	 * @param string                           $group       The menu heading.
	 * @param array<string, string>            $labels      Page names that differ from the collection label, by collection id.
	 *
	 * @return array<int, array<string, mixed>> The pages.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-every-dossiq-portal-page-names-its-menu-group
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function forCollections(array $collections, array $actions, string $group, array $labels=[]): array {
		return $this->collectionPages->forCollections(collections: $collections, actions: $actions, group: $group, labels: $labels);
	}//end forCollections()

	/**
	 * The four pages a resident reads (site-resident-portal-design D4), in
	 * place of one page per collection.
	 *
	 * WHY THESE ARE WRITTEN OUT. `forCollections()` gives every listable
	 * collection the same three blocks, which is the right default for a
	 * supplier's four lists. A resident reads something else: an overview
	 * that opens with what they still have to do, a case page that shows
	 * where the case stands, and two pages that stay as they were. Each page
	 * carries `menu: false`, so the route keeps working while the portal's
	 * own menu names them (portaliq REQ-SMO-020), and the group of #3245.
	 *
	 * Every key here is one portaliq's resolvers accept today. Portaliq drops
	 * an unknown key in silence, so a key invented here would read as
	 * declared for ever and do nothing.
	 *
	 * After the four come the start pages: one per action a resident starts
	 * from nothing, which no other page offers (see startPages()).
	 *
	 * @param array<int, array<string, mixed>> $collections The citizen collections.
	 * @param array<int, array<string, mixed>> $actions The citizen actions.
	 * @param string $group The group every page sits in.
	 * @param array<string, string> $labels The label per page id.
	 *
	 * @return array<int, array<string, mixed>> The pages.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-resident-pages-are-declared-and-none-of-them-is-a-menu-entry-req-srpd-005
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-every-start-point-has-a-page-and-a-tile-on-the-overview-req-rsp-001
	 */
	public function forResident(array $collections, array $actions, string $group, array $labels = []): array {
		// The group and labels are written in Dutch; the pages speak the portal's language.
		$labels = array_map(fn (string $label): string => $this->words->sayWritten(written: $label), $labels);

		$group  = $this->words->sayWritten(written: $group);

		return $this->residentPages(portal: new ResidentPortal(collections: $collections, actions: $actions, group: $group, labels: $labels));
	}//end forResident()

	/**
	 * The overview, the case page, the two list pages and the start pages.
	 *
	 * @param ResidentPortal $portal The citizen collections and actions, the page group and the label per page id.
	 *
	 * @return array<int, array<string, mixed>> The pages.
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function residentPages(ResidentPortal $portal): array {
		$listPages  = $this->residentListPages(portal: $portal);
		$startPages = $this->startPages(portal: $portal, offered: $this->offeredActions(pages: $listPages));
		$pages      = [
			$this->overviewPage(portal: $portal, startPages: $startPages),
			$this->casePage(portal: $portal),
		];

		// A start page's icon is for its tile on the overview, not a page key.
		$startPages = array_map(static fn (array $page): array => array_diff_key($page, array_flip(self::TILE_ICON_KEYS)), $startPages);

		$documentsPage = (new ResidentDocumentsPage(words: $this->words))->page(group: $portal->group, labels: $portal->labels);

		return array_merge($pages, $listPages, $startPages, $this->permitPages(portal: $portal), [$documentsPage]);
	}//end residentPages()

	/**
	 * The overview page a resident lands on.
	 *
	 * Portaliq gathers the rows of every `tasks` block on a home page under
	 * "Dit moet u nog doen" and renders the rest below it.
	 *
	 * @param ResidentPortal                   $portal     The resident portal's configuration.
	 * @param array<int, array<string, mixed>> $startPages The start pages, whose tiles the overview shows.
	 *
	 * @return array<string, mixed> The page.
	 */
	private function overviewPage(ResidentPortal $portal, array $startPages): array {
		return [
			'id' => 'overzicht',
			'label' => ($portal->labels['overzicht'] ?? $this->words->say(name: 'overview')),
			'group' => $portal->group,
			'home' => true,
			'menu' => false,
			'blocks' => $this->residentOverviewBlocks(portal: $portal, startPages: $startPages),
		];
	}//end overviewPage()

	/**
	 * The page a case opens on.
	 *
	 * `steps`, `documents` and `timeline` render only on a record page whose
	 * collection names that provider, and portaliq finds this page by its `record`
	 * key whenever a case is opened from a list, a card or a notice. The case's own
	 * title is the page heading, and the way back passes through Mijn zaken, as on
	 * the board (portaliq#1253).
	 *
	 * @param ResidentPortal $portal The resident portal's configuration.
	 *
	 * @return array<string, mixed> The page.
	 */
	private function casePage(ResidentPortal $portal): array {
		return [
			'id' => 'mijnZaken',
			'label' => ($portal->labels['mijnZaken'] ?? $this->words->say(name: 'yourCase')),
			'group' => $portal->group,
			'menu' => false,
			'record' => ['collection' => 'mijnZaken', 'titleFields' => ['title'], 'heading' => 'record', 'under' => 'cases'],
			'blocks' => $this->residentCaseBlocks(collections: $portal->collections, actions: $portal->actions),
		];
	}//end casePage()

	/**
	 * The page one permit opens on, so a permit's title on the theme page is a
	 * link, as board ThemeOverview draws it: the permit's own title as the
	 * heading and its facts under it. None when the permits are not declared.
	 *
	 * @param ResidentPortal $portal The citizen collections and actions, the page group and the label per page id.
	 *
	 * @return array<int, array<string, mixed>> The page, or none.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function permitPages(ResidentPortal $portal): array {
		if ($this->rows->declares(rows: $portal->collections, id: CitizenManifest::PERMIT_COLLECTION) === false) {
			return [];
		}

		return [
			[
				'id' => 'mijnVergunning',
				'label' => ($portal->labels['mijnVergunning'] ?? $this->words->say(name: 'yourPermit')),
				'group' => $portal->group,
				'menu' => false,
				'record' => ['collection' => CitizenManifest::PERMIT_COLLECTION, 'titleFields' => ['title'], 'heading' => 'record'],
				'blocks' => [
					['type' => 'detail', 'collection' => CitizenManifest::PERMIT_COLLECTION, 'label' => $this->words->say(name: 'caseDetails'), 'timeline' => false],
				],
			],
		];
	}//end permitPages()

	/**
	 * The list pages: the messages, the requests and the cases shared with the resident.
	 *
	 * @param ResidentPortal $portal The citizen collections and actions, the page group and the label per page id.
	 *
	 * @return array<int, array<string, mixed>> The pages, those whose collection is declared.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-resident-pages-are-declared-and-none-of-them-is-a-menu-entry-req-srpd-005
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-reads-the-cases-shared-with-them-req-portal-031
	 */
	private function residentListPages(ResidentPortal $portal): array {
		$collections = $portal->collections;
		$pages = [];
		foreach (['berichten', 'verzoeken'] as $id) {
			if ($this->rows->declares(rows: $collections, id: $id) === false) {
				continue;
			}

			$page = [
				'id' => $id,
				'label' => ($portal->labels[$id] ?? $id),
				'group' => $portal->group,
				'menu' => false,
				'blocks' => [],
			];
			$start = (new PageStartAction())->forPage(page: $id, actions: $portal->actions, collections: $collections);
			if ($start !== null) {
				$page['blocks'][] = ['type' => 'action', 'action' => $start];
			}

			$page['blocks'][] = ['type' => 'collection', 'collection' => $id];
			$page['blocks'][] = ['type' => 'detail', 'collection' => $id];
			$pages[] = $page;
		}//end foreach

		if ($this->rows->declares(rows: $collections, id: SharedCaseCollection::ID) === true) {
			$pages[] = $this->sharedCasesPage(portal: $portal);
		}

		return $pages;
	}//end residentListPages()

	/**
	 * The page of the cases shared with the resident: the list and the case,
	 * and no start point. A create action on the case schema starts on its own
	 * page, never here, because a shared case is somebody else's application.
	 *
	 * @param ResidentPortal $portal The citizen collections and actions, the page group and the label per page id.
	 *
	 * @return array<string, mixed> The page.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-reads-the-cases-shared-with-them-req-portal-031
	 */
	private function sharedCasesPage(ResidentPortal $portal): array {
		$id = SharedCaseCollection::ID;

		return [
			'id' => $id,
			'label' => ($portal->labels[$id] ?? $this->words->say(name: 'sharedCases')),
			'group' => $portal->group,
			'menu' => false,
			'blocks' => [
				['type' => 'collection', 'collection' => $id],
				['type' => 'detail', 'collection' => $id],
			],
		];
	}//end sharedCasesPage()

	/**
	 * One page for every start point no page offers yet.
	 *
	 * WHY A PAGE OF ITS OWN. Portaliq makes a start tile only for an action a
	 * page of the contribution offers through an `action` block, and routes
	 * the tile to that page (StartTileCollector). An `action` block renders
	 * the whole form, so the start point gets a page that holds only its
	 * form, as the boards draw a request form on a page of its own. Without
	 * it an action that starts from nothing had no tile and no way in.
	 *
	 * @param ResidentPortal      $portal  The citizen actions and the group every page sits in.
	 * @param array<string, true> $offered The action ids a page already offers.
	 *
	 * @return array<int, array<string, mixed>> The pages; the page id is the action id.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-every-start-point-has-a-page-and-a-tile-on-the-overview-req-rsp-001
	 */
	private function startPages(ResidentPortal $portal, array $offered): array {
		$pages = [];
		foreach ($portal->actions as $action) {
			$id = (string)($action['id'] ?? '');
			if ($id === '' || isset($offered[$id]) === true || $this->isStartPoint(action: $action) === false) {
				continue;
			}

			$pages[] = [
				'id' => $id,
				'label' => (string)$action['label'],
				'group' => $portal->group,
				'menu' => false,
				'blocks' => [['type' => 'action', 'action' => $id]],
			] + array_intersect_key($action, array_flip(self::TILE_ICON_KEYS));
		}

		return $pages;
	}//end startPages()

	/**
	 * Whether an action is one a resident starts from nothing.
	 *
	 * It offers itself as a start tile (a `summary` and its `audiences`,
	 * REQ-SRPD-006) and needs nothing to start from: no case it is about
	 * (`recordField`), no row it acts on (`rowField`) and nothing it is
	 * attached to (`attachTo`). A bezwaar or a klacht is about one case, so it
	 * stays on the case page.
	 *
	 * @param array<string, mixed> $action The action.
	 *
	 * @return bool True for a start point.
	 */
	private function isStartPoint(array $action): bool {
		foreach (['recordField', 'rowField', 'attachTo'] as $key) {
			if (isset($action[$key]) === true) {
				return false;
			}
		}

		$audiences = ($action['audiences'] ?? null);

		return $this->isFilled(value: ($action['label'] ?? null)) === true
			&& $this->isFilled(value: ($action['summary'] ?? null)) === true
			&& is_array($audiences) === true && $audiences !== [];
	}//end isStartPoint()

	/**
	 * Whether a value is a string with something in it.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a non-blank string.
	 */
	private function isFilled(mixed $value): bool {
		return is_string($value) === true && trim($value) !== '';
	}//end isFilled()

	/**
	 * The action ids the pages offer through an `action` block.
	 *
	 * @param array<int, array<string, mixed>> $pages The pages.
	 *
	 * @return array<string, true> The action ids, as keys.
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function offeredActions(array $pages): array {
		$offered = [];
		foreach ($pages as $page) {
			foreach ($page['blocks'] as $block) {
				if (($block['type'] ?? '') === 'action') {
					$offered[(string)$block['action']] = true;
				}
			}
		}

		return $offered;
	}//end offeredActions()

	/**
	 * The overview's blocks: what the resident still has to do, their running
	 * cases and the newest messages.
	 *
	 * @param ResidentPortal                   $portal     The citizen collections, and the label per page id
	 *                                                     and `lopendeZaken` for the running cases.
	 * @param array<int, array<string, mixed>> $startPages The start pages, each a tile after what the resident still has to do.
	 *
	 * @return array<int, array<string, mixed>> The blocks, in order.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-resident-pages-are-declared-and-none-of-them-is-a-menu-entry-req-srpd-005
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-overview-greets-and-names-its-lists-req-rod-001
	 * @spec openspec/specs/portal-contribution/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-resident-pages-are-declared-and-none-of-them-is-a-menu-entry-req-srpd-005
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-overview-greets-and-names-its-lists-req-rod-001
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-every-start-point-has-a-page-and-a-tile-on-the-overview-req-rsp-001
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-overview-ends-with-recent-req-rod-002
	 */
	private function residentOverviewBlocks(ResidentPortal $portal, array $startPages = []): array {
		$collections = $portal->collections;
		$labels = $portal->labels;
		// THE OVERVIEW OPENS WITH THE TIME OF DAY AND THE RESIDENT'S FIRST NAME
		// ("Goedemiddag, Sanne"), as the Zuiddrecht design draws it. Portaliq's
		// `greeting` block says that itself and takes the place of the plain
		// "Welkom" heading (site-school-blocks); without it the page opened on
		// a heading the design does not have. The date stays off: the design
		// shows none.
		$blocks   = [];
		$blocks[] = ['type' => 'greeting', 'showDate' => false];
		if ($this->rows->declares(rows: $collections, id: 'vragenAanU') === true) {
			$blocks[] = $this->tasksBlock();
		}

		$blocks = array_merge($blocks, $this->startTiles(startPages: $startPages));

		$blocks[] = $this->casesBlock(labels: $labels);
		// The messages as a plain list: a title and the day, no badge.
		$blocks[] = ['type' => 'inbox', 'collection' => 'berichten', 'limit' => 3, 'label' => $this->words->say(name: 'messages'), 'display' => 'list'];
		// The changes to her cases, as the board's last section (portaliq#3325).
		$blocks[] = ['type' => 'inbox', 'collection' => 'berichten', 'limit' => 5, 'label' => $this->words->say(name: 'recent'), 'display' => 'recent'];
		// "Bezwaar maken" and "Klacht indienen" act on one case, so portaliq
		// lists them on the case page through their `onCase`, not here.

		return $blocks;
	}//end residentOverviewBlocks()

	/**
	 * The tiles that lead to the start points a resident can arrange online.
	 *
	 * @param array<int, array<string, mixed>> $startPages The start points' pages.
	 *
	 * @return array<int, array<string, mixed>> The tile blocks, the first carrying the group heading.
	 */
	private function startTiles(array $startPages): array {
		// WHAT THE RESIDENT CAN ARRANGE, between what they still have to do and
		// their running cases, as the overview board orders it: a tile to the
		// page of each start point (portaliq REQ-SMO-024), not the form itself.
		// The first tile carries the heading and line the run stands under
		// (board MyOverview: "Wat kan ik regelen", "Dit kunt u meteen online
		// regelen."); portaliq groups the tiles after it under them.
		$tiles = [];
		foreach (array_values($startPages) as $index => $page) {
			// The tile draws the start point's icon before its label (board
			// MyOverview); the page itself does not need it.
			$tile = ['type' => 'cta', 'page' => (string)$page['id'], 'label' => (string)$page['label']]
				+ array_intersect_key($page, array_flip(self::TILE_ICON_KEYS));
			if ($index === 0) {
				$tile['groupHeading'] = $this->words->say(name: 'arrange');
				$tile['groupLead']    = $this->words->say(name: 'arrangeIt');
			}

			$tiles[] = $tile;
		}

		return $tiles;
	}//end startTiles()

	/**
	 * The questions the resident still has to answer, as the board's highlighted card.
	 *
	 * LABELLED AS THE DESIGN READS THEM. Every list block takes a `label`
	 * (portaliq ListBlockNormaliser); without one the lists ran into each
	 * other with no heading between them.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-every-start-point-has-a-page-and-a-tile-on-the-overview-req-rsp-001
	 */
	private function tasksBlock(): array {
		return [
			'type' => 'tasks',
			'collection' => 'vragenAanU',
			'dueField' => 'hersteltermijn',
			'titleFields' => ['summary'],
			// THE CASE LINE under the question ("Voor uw aanvraag ..." on
			// the board): the title of the case the request was sent on.
			'subtitleFields' => ['caseTitle'],
			'label' => $this->words->say(name: 'todo'),
			// THE BOARD'S CARD (portaliq#1253 board keys): one highlighted
			// question in the warning tone, the due day in its sub line
			// and the button that answers it. Portaliq drops a key it does
			// not know, so these are the names in its BoardKeys and
			// SchoolBlockKeys, read from fb7a5203.
			'display' => 'highlight',
			'tone' => 'warning',
			'dueInLine' => true,
			'buttonLabel' => $this->words->say(name: 'addDoc'),
			// A request that says what its button reads (a fee: Betalen)
			// says it from its own row; the label above is the fallback.
			'buttonLabelField' => 'actionLabel',
		];
	}//end tasksBlock()

	/**
	 * The resident's running cases, compact.
	 *
	 * The board draws the running cases compact, with "Alle zaken" beside
	 * the heading, and tags a case the resident must act on with the
	 * turn's words in the warning tone.
	 *
	 * @param array<string, string> $labels The configured labels.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-every-start-point-has-a-page-and-a-tile-on-the-overview-req-rsp-001
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function casesBlock(array $labels): array {
		return [
			'type' => 'cases',
			'collection' => 'mijnZaken',
			'open' => true,
			'limit' => 5,
			'label' => ($labels['lopendeZaken'] ?? $this->words->say(name: 'cases')),
			'display' => 'compact',
			'showAll' => true,
			'yourTurn' => ['applicant'],
		];
	}//end casesBlock()

	/**
	 * The case page's blocks, in the order the design reads them: what the
	 * case still needs or how it ended, where it stands, the requests on THIS
	 * case, the facts, its documents, what happened, a way to write, and the
	 * case screen, which lists the bezwaar and the klacht placed on the case.
	 *
	 * @param array<int, array<string, mixed>> $collections The citizen collections.
	 * @param array<int, array<string, mixed>> $actions     The citizen actions.
	 *
	 * @return array<int, array<string, mixed>> The blocks, in order.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-resident-pages-are-declared-and-none-of-them-is-a-menu-entry-req-srpd-005
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-case-page-offers-bezwaar-and-klacht-for-the-case-on-screen
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-case-page-must-place-the-outcome-above-its-steps
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function residentCaseBlocks(array $collections, array $actions): array {
		// WHAT WAS DECIDED AND WHY, above where the case stands, as board
		// CaseCompleted draws it: portaliq's case screen as the outcome only.
		// It renders nothing until the case has ended; on a running case it
		// draws the banner of what the case still needs from the resident.
		// The case screen at the bottom keeps `display: actions`, which shows
		// no outcome.
		$blocks = [
			['type' => 'citizenCase', 'collection' => 'mijnZaken', 'display' => 'outcome'],
			['type' => 'steps', 'collection' => 'mijnZaken'],
		];
		$blocks = array_merge($blocks, $this->caseTaskBlocks(collections: $collections));

		// "Gegevens" over the facts without a second history under them, then
		// "Stukken" with the add button beside it, as the Zaak board orders
		// them (portaliq#1253).
		$blocks[] = ['type' => 'detail', 'collection' => 'mijnZaken', 'label' => $this->words->say(name: 'caseDetails'), 'timeline' => false];
		$blocks[] = ['type' => 'documents', 'collection' => 'mijnZaken', 'label' => $this->words->say(name: 'caseDocuments'), 'upload' => true];
		$blocks[] = ['type' => 'timeline', 'collection' => 'mijnZaken'];
		$blocks   = array_merge($blocks, $this->caseReplyBlocks(actions: $actions));

		// The case screen as the board's notice: the closed-window sentence,
		// no second status block and no second documents list.
		$blocks[] = ['type' => 'citizenCase', 'collection' => 'mijnZaken', 'display' => 'actions'];

		return $blocks;
	}//end residentCaseBlocks()

	/**
	 * "Uw taken bij deze zaak" below the steps, as board Zaak draws it
	 * (portal-case-page-status-button): only the requests on THIS case.
	 *
	 * @param array<string, mixed> $collections The declared collections.
	 *
	 * @return array<int, array<string, mixed>> The tasks block, or none when no requests are declared.
	 */
	private function caseTaskBlocks(array $collections): array {
		if ($this->rows->declares(rows: $collections, id: 'vragenAanU') === false) {
			return [];
		}

		return [
			[
				'type' => 'tasks',
				'collection' => 'vragenAanU',
				'recordField' => 'case',
				'dueField' => 'hersteltermijn',
				'titleFields' => ['summary'],
				'label' => $this->words->say(name: 'caseTasks'),
			],
		];
	}//end caseTaskBlocks()

	/**
	 * A way to write, landing the open case in the reply's recordField.
	 * The bezwaar and the klacht declare `onCase`, so portaliq lists them
	 * in the case screen below with their window.
	 *
	 * @param array<string, mixed> $actions The declared actions.
	 *
	 * @return array<int, array<string, mixed>> The write button, or none when no reply action is declared.
	 */
	private function caseReplyBlocks(array $actions): array {
		if ($this->rows->declares(rows: $actions, id: 'replyToMessage') === false) {
			return [];
		}

		return [['type' => 'cta', 'action' => 'replyToMessage', 'label' => $this->words->say(name: 'caseWrite'), 'withRecord' => true]];
	}//end caseReplyBlocks()

	/**
	 * The case page also mounts portaliq's case screen (development #3247).
	 *
	 * Portaliq's case screen (status, amend, documents, withdraw) mounts only
	 * through a `citizenCase` block. A resident opened a Woo request from
	 * "Mijn zaken", read its fields and found no way to withdraw it, although
	 * the server would have accepted the withdrawal. So the `mijnZaken` page
	 * gets that block after its detail.
	 *
	 * @param array<int, array<string, mixed>> $pages The citizen pages.
	 *
	 * @return array<int, array<string, mixed>> The pages, the case page with the case screen.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-req-portal-021-a-resident-must-open-their-own-case-on-a-page-that-can-withdraw-it
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function withCaseScreen(array $pages): array {
		foreach ($pages as $index => $page) {
			if ($page['id'] === 'mijnZaken') {
				// What the detail card does not carry: the status in words,
				// the answers the resident may still change, the documents
				// and the withdrawal the case type declares.
				$pages[$index]['blocks'][] = ['type' => 'citizenCase', 'collection' => 'mijnZaken'];
			}
		}

		return $pages;
	}//end withCaseScreen()
}//end class
