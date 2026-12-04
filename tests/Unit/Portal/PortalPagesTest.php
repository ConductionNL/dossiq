<?php

/**
 * Portal pages test
 *
 * One page per listable collection, opening with the create action that
 * writes its schema, and the case page that also mounts portaliq's case
 * screen so a resident can withdraw a case from the page it opens on.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-every-dossiq-portal-page-names-its-menu-group
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\CitizenCaseCollection;
use OCA\Dossiq\Portal\OverviewWords;
use OCA\Dossiq\Portal\PortalPages;
use OCA\Dossiq\Service\Transitions\StatusPublicLabels;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Portal\PortalPages
 */
class PortalPagesTest extends TestCase {

	/**
	 * A listable collection gets its create action, list and detail; an unlistable one no page.
	 *
	 * @return void
	 */
	public function testEveryListableCollectionGetsAPageInTheGroup(): void {
		$pages = (new PortalPages())->forCollections(
			collections: [
				['id' => 'zaken', 'schema' => 'case', 'label' => 'Zaken'],
				['id' => 'hidden', 'schema' => 'case', 'listable' => false],
				['id' => 'notes', 'schema' => 'note'],
			],
			actions: [
				['id' => 'updateCase', 'type' => 'update', 'schema' => 'case'],
				['id' => 'createCase', 'type' => 'create', 'schema' => 'case'],
				['id' => 'createCaseAgain', 'type' => 'create', 'schema' => 'case'],
			],
			group: 'Leverancier',
			labels: ['notes' => 'Notities']
		);

		$this->assertSame(
			expected: [
				[
					'id' => 'zaken',
					'label' => 'Zaken',
					'group' => 'Leverancier',
					'blocks' => [
						['type' => 'action', 'action' => 'createCase'],
						['type' => 'collection', 'collection' => 'zaken'],
						['type' => 'detail', 'collection' => 'zaken'],
					],
				],
				[
					'id' => 'notes',
					'label' => 'Notities',
					'group' => 'Leverancier',
					'blocks' => [
						['type' => 'collection', 'collection' => 'notes'],
						['type' => 'detail', 'collection' => 'notes'],
					],
				],
			],
			actual: $pages
		);
	}//end testEveryListableCollectionGetsAPageInTheGroup()

	/**
	 * A collection without a label is named by its id.
	 *
	 * @return void
	 */
	public function testACollectionWithoutALabelIsNamedByItsId(): void {
		$pages = (new PortalPages())->forCollections([['id' => 'notes']], [], 'G');

		$this->assertSame(expected: 'notes', actual: $pages[0]['label']);
	}//end testACollectionWithoutALabelIsNamedByItsId()

	/**
	 * Only the case page gets the case screen, after its own blocks.
	 *
	 * @return void
	 */
	public function testOnlyTheCasePageMountsTheCaseScreen(): void {
		$pages = (new PortalPages())->withCaseScreen(
			[
				['id' => 'overzicht', 'blocks' => [['type' => 'tasks']]],
				['id' => 'mijnZaken', 'blocks' => [['type' => 'detail', 'collection' => 'mijnZaken']]],
			]
		);

		$this->assertSame(expected: [['type' => 'tasks']], actual: $pages[0]['blocks']);
		$this->assertSame(
			expected: [
				['type' => 'detail', 'collection' => 'mijnZaken'],
				['type' => 'citizenCase', 'collection' => 'mijnZaken'],
			],
			actual: $pages[1]['blocks']
		);
	}//end testOnlyTheCasePageMountsTheCaseScreen()

	/**
	 * With dossiq's translations the overview reads in the language of the
	 * call: every word is asked by its English key, and a portal's own label
	 * still wins. Without them it reads Dutch, as before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-overview-reads-in-the-portals-language
	 */
	public function testTheOverviewReadsInTheLanguageOfTheCall(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $key): string => 'EN '.$key);
		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->method('get')->with('dossiq')->willReturn($l10n);

		$collections = [
			['id' => 'vragenAanU', 'schema' => 'request'],
			['id' => 'mijnZaken', 'schema' => 'case'],
			['id' => 'berichten', 'schema' => 'message'],
		];
		$labelsOf = static function (array $pages): array {
			$overview = $pages[0];
			$blocks   = array_values(array_filter($overview['blocks'], static fn (array $block): bool => isset($block['label'])));
			return [$overview['label'], array_column($blocks, 'label'), $overview['blocks'][1]['buttonLabel'] ?? null];
		};

		$this->assertSame(
			expected: ['EN Overview', ['EN What you still have to do', 'EN Open cases', 'EN New messages', 'EN Recent'], 'EN Add document'],
			actual: $labelsOf((new PortalPages(l10n: $factory))->forResident(collections: $collections, actions: [], group: 'Zaken'))
		);
		$this->assertSame(
			expected: ['Overzicht', ['Wat u nog moet doen', 'Lopende zaken', 'Nieuwe berichten', 'Recent'], 'Document toevoegen'],
			actual: $labelsOf((new PortalPages())->forResident(collections: $collections, actions: [], group: 'Zaken'))
		);
		$own = (new PortalPages(l10n: $factory))->forResident(
			collections: $collections,
			actions: [],
			group: 'Zaken',
			labels: ['lopendeZaken' => 'Onze lopende dossiers']
		);
		$this->assertContains(needle: 'Onze lopende dossiers', haystack: array_column($own[0]['blocks'], 'label'));
	}//end testTheOverviewReadsInTheLanguageOfTheCall()

	/**
	 * The case page's headings and the case collection's labels and value words
	 * read in the language of the call; without a translator they stay Dutch.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-case-page-reads-in-the-portals-language
	 */
	public function testTheCasePageReadsInTheLanguageOfTheCall(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $key): string => 'EN '.$key);
		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->method('get')->with('dossiq')->willReturn($l10n);

		$collections = [
			['id' => 'vragenAanU', 'schema' => 'request'],
			['id' => 'mijnZaken', 'schema' => 'case'],
		];
		$caseLabels  = static function (array $pages): array {
			$labels = [];
			foreach ($pages as $page) {
				foreach (($page['blocks'] ?? []) as $block) {
					$onCase = (($block['type'] ?? '') === 'tasks' && ($block['recordField'] ?? null) === 'case');
					if ($onCase === true || in_array($block['type'] ?? '', ['detail', 'documents'], true) === true) {
						$labels[] = $block['label'];
					}
				}
			}

			return $labels;
		};

		$this->assertSame(
			expected: ['EN Your tasks on this case', 'EN Details of your case', 'EN Documents of your case'],
			actual: $caseLabels((new PortalPages(l10n: $factory))->forResident(collections: $collections, actions: [], group: 'Zaken'))
		);
		$this->assertSame(
			expected: ['Uw taken bij deze zaak', 'Gegevens', 'Stukken'],
			actual: $caseLabels((new PortalPages())->forResident(collections: $collections, actions: [], group: 'Zaken'))
		);

		$case = (new OverviewWords(l10n: $factory))->sayCollections(collections: [(new CitizenCaseCollection())->declaration()])[0];
		$this->assertSame(expected: 'EN My cases', actual: $case['label']);
		$this->assertSame(expected: 'EN Case number', actual: $case['columns'][0]['label']);
		$this->assertSame(expected: 'EN Status explanation', actual: $case['fieldConfigs'][StatusPublicLabels::CASE_DESCRIPTION_FIELD]['label']);
		$this->assertSame(expected: 'EN Waiting for you', actual: $case['fieldConfigs']['portalTurn']['valueLabels']['applicant']);
		$this->assertSame(expected: 'EN In progress', actual: $case['valueLabels']['portalTurn']['us']);

		$dutch = (new OverviewWords())->sayCollections(collections: [(new CitizenCaseCollection())->declaration()])[0];
		$this->assertSame(expected: 'Zaaknummer', actual: $dutch['columns'][0]['label']);
		$this->assertSame(expected: 'Wacht op u', actual: $dutch['valueLabels']['portalTurn']['applicant']);
	}//end testTheCasePageReadsInTheLanguageOfTheCall()

	/**
	 * The page labels and the group dossiq writes in Dutch for a company
	 * ("Lopende zaken van uw bedrijf", "Uw bedrijf") read in the language of
	 * the call too; a label dossiq has no word for stays as written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-overview-reads-in-the-portals-language
	 */
	public function testTheCompanysLabelsReadInTheLanguageOfTheCall(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $key): string => 'EN '.$key);
		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->method('get')->with('dossiq')->willReturn($l10n);
		$collections = [
			['id' => 'mijnZaken', 'schema' => 'case'],
			['id' => 'berichten', 'schema' => 'message'],
		];
		$labels = ['overzicht' => 'Overzicht', 'mijnZaken' => 'Uw zaak', 'lopendeZaken' => 'Lopende zaken van uw bedrijf', 'eigen' => 'Eigen woorden'];

		$pages = (new PortalPages(l10n: $factory))->forResident(collections: $collections, actions: [], group: 'Uw bedrijf', labels: $labels);
		$this->assertSame(expected: 'EN Overview', actual: $pages[0]['label']);
		$this->assertSame(expected: 'EN Your company', actual: $pages[0]['group']);
		$this->assertContains(needle: 'EN Open cases of your company', haystack: array_column($pages[0]['blocks'], 'label'));
		$this->assertSame(expected: 'EN Your case', actual: $pages[1]['label']);
		$this->assertSame(expected: 'Eigen woorden', actual: (new PortalPages(l10n: $factory))->words->sayWritten(written: 'Eigen woorden'));

		$dutch = (new PortalPages())->forResident(collections: $collections, actions: [], group: 'Uw bedrijf', labels: $labels);
		$this->assertSame(expected: 'Uw bedrijf', actual: $dutch[0]['group']);
		$this->assertContains(needle: 'Lopende zaken van uw bedrijf', haystack: array_column($dutch[0]['blocks'], 'label'));
	}//end testTheCompanysLabelsReadInTheLanguageOfTheCall()
}//end class
