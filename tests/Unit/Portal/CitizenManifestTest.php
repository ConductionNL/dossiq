<?php

/**
 * The citizen manifest offers an answer on the questions the organisation asks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-requester-answers-a-question-from-mijn-zaken-and-the-answer-lands-on-the-open-request-req-wds-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\CitizenManifest;
use OCA\Dossiq\Portal\PortalContributionProvider;
use OCA\Dossiq\Service\Intake\RequestCaseIntake;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * REQ-WDS-001 and REQ-WDS-003 through the contribution portaliq reads.
 */
#[CoversClass(\OCA\Dossiq\Portal\CitizenManifest::class)]
#[UsesClass(\OCA\Dossiq\Portal\CitizenCaseCollection::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalContributionProvider::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalPages::class)]
#[UsesClass(\OCA\Dossiq\Portal\DeclaredRows::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalConversation::class)]
#[UsesClass(\OCA\Dossiq\Portal\OverviewWords::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalStarts::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalThemes::class)]
#[UsesClass(\OCA\Dossiq\Portal\ResidentDocumentsPage::class)]
#[UsesClass(\OCA\Dossiq\Portal\ResidentPortal::class)]
#[UsesClass(\OCA\Dossiq\Portal\SharedCaseCollection::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\StandardProtocolPaths::class)]
#[UsesClass(\OCA\Dossiq\Portal\PageStartAction::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\FoldedApiRoute::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\RouteOrder::class)]
class CitizenManifestTest extends TestCase {

	/**
	 * One item of a list by its id.
	 *
	 * @param array<int, array<string, mixed>> $rows The list.
	 * @param string                           $id   The id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function byId(array $rows, string $id): ?array {
		foreach ($rows as $row) {
			if (($row['id'] ?? '') === $id) {
				return $row;
			}
		}

		return null;
	}//end byId()

	/**
	 * `vragenAanU` offers `beantwoordVraag` on an open row, forwarding the answer to a route that exists.
	 *
	 * @return void
	 */
	public function testTheQuestionsCollectionOffersAnAnswer(): void {
		foreach (['citizen', 'client'] as $audience) {
			$contribution = (new PortalContributionProvider())->getContribution(['audience' => $audience]);
			$this->assertNotNull($contribution, $audience);

			$questions = $this->byId(rows: $contribution['collections'], id: 'vragenAanU');
			$this->assertNotNull($questions, $audience);
			$this->assertSame([CitizenManifest::ANSWER_ACTION], $questions['rowActions'], $audience);

			$action = $this->byId(rows: $contribution['actions'], id: CitizenManifest::ANSWER_ACTION);
			$this->assertNotNull($action, $audience . ' gets the answer action');
			$this->assertSame('requestId', $action['rowField']);
			$this->assertSame(['field' => 'state', 'in' => ['open']], $action['rowWhen']);
			$this->assertSame(['antwoord'], $action['fields']);
			$this->assertSame(['antwoord'], $action['requiredFields']);
			$this->assertSame('POST', $action['method']);
			$this->assertSame(4000, $action['fieldConfigs']['antwoord']['maxLength']);
			// portaliq row-action-carries-files REQ-RAF-001: the answer carries up to five files.
			$this->assertSame(['field' => 'bijlagen', 'max' => 5, 'maxBytes' => 10485760], $action['files']);
		}

		$routes = (new \OCA\Dossiq\Middleware\Support\ApiPathAliases())->expanded(routes: include __DIR__ . '/../../../appinfo/routes.php');
		$answerRoute = array_values(array_filter(
			$routes['routes'],
			static fn (array $route): bool => ($route['name'] ?? '') === 'portalWooAnswer#answer' && str_starts_with($route['url'], '/api/v1/') === false
		));
		$this->assertCount(1, $answerRoute);
		$this->assertSame('POST', $answerRoute[0]['verb']);
		$this->assertSame('/index.php/apps/dossiq' . $answerRoute[0]['url'], $action['endpoint']);
	}//end testTheQuestionsCollectionOffersAnAnswer()

	/**
	 * Mijn zaken carries the term note and the result link the case declares.
	 *
	 * @return void
	 */
	public function testTheCaseCollectionCarriesTheTermNoteAndTheResultLink(): void {
		$contribution = (new PortalContributionProvider())->getContribution(['audience' => 'citizen']);
		$cases = $this->byId(rows: $contribution['collections'], id: 'mijnZaken');

		$this->assertContains('termNote', $cases['fields']);
		$this->assertContains('resultLink', $cases['fields']);
	}//end testTheCaseCollectionCarriesTheTermNoteAndTheResultLink()

	/**
	 * A Woo request without a dossier opens the current version the provider resolved, else the seeded one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-a-request-is-filed-on-the-current-version-of-the-case-type
	 */
	public function testTheWooRequestOpensTheCurrentVersion(): void {
		$caseTypeOf = static function (CitizenManifest $manifest): string {
			foreach ($manifest->actions() as $action) {
				if (($action['id'] ?? '') === 'startWooVerzoekAlgemeen') {
					return (string)($action['defaults']['caseType'] ?? '');
				}
			}

			return '';
		};

		$this->assertSame(expected: 'ct-woo-v2', actual: $caseTypeOf(new CitizenManifest(caseTypes: ['startWooVerzoekAlgemeen' => ' ct-woo-v2 '])));
		$this->assertSame(expected: RequestCaseIntake::CASE_TYPE_ID, actual: $caseTypeOf(new CitizenManifest()));
	}//end testTheWooRequestOpensTheCurrentVersion()
	/**
	 * site-business-and-authorisation D2 / 2.1: every case a resident or a
	 * company files names the party portaliq writes (`kvk:<n>` for an
	 * eHerkenning company, else `subject:<ref>`), so the company's cases list
	 * for the company and a mandate reaches them.
	 *
	 * @spec openspec/changes/archive/2026-12-04-site-business-and-authorisation/tasks.md#2-party-and-branch
	 *
	 * @return void
	 */
	public function testEveryCaseFilingNamesThePartyField(): void {
		$manifest = new CitizenManifest(caseTypes: ['createBezwaar' => 'ct-bezwaar', 'createKlacht' => 'ct-klacht']);
		$filings  = array_filter(
			$manifest->actions(),
			static fn (array $action): bool => (($action['type'] ?? '') === 'create' && ($action['schema'] ?? '') === 'case')
		);

		$ids = array_column($filings, 'id');
		sort($ids);
		$named = ['createBezwaar', 'createKlacht', 'startWooVerzoekAlgemeen'];
		$this->assertSame(expected: $named, actual: array_values(array_intersect($ids, $named)));
		foreach ($filings as $action) {
			$this->assertSame(expected: CitizenManifest::PARTY_FIELD, actual: ($action['partyField'] ?? null), message: (string)$action['id']);
		}
	}//end testEveryCaseFilingNamesThePartyField()
}//end class
