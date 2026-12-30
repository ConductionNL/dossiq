<?php

/**
 * Requests Are Filed Cases Test
 *
 * "Mijn verzoeken" lists the resident's bezwaar and klacht cases. The portal
 * files both as a case from the first request, and the `portaalVerzoek`
 * schema the page read before is drained and removed
 * (a-request-form-opens-the-case-at-once task 3.3).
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
 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/tasks.md#task-3.3
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\CitizenManifest;
use OCA\Dossiq\Portal\PortalPages;
use OCA\Dossiq\Service\Settings\ConfigKeys;
use OCA\Dossiq\Service\Settings\SchemaSlugMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Portal\CitizenManifest::class)]
#[CoversClass(\OCA\Dossiq\Portal\PortalPages::class)]
#[CoversClass(\OCA\Dossiq\Portal\PageStartAction::class)]
#[UsesClass(\OCA\Dossiq\Portal\DeclaredRows::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalContributionProvider::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalConversation::class)]
#[UsesClass(\OCA\Dossiq\Portal\CitizenCaseCollection::class)]
#[UsesClass(\OCA\Dossiq\Portal\SharedCaseCollection::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalThemes::class)]
#[UsesClass(\OCA\Dossiq\Portal\OverviewWords::class)]
#[UsesClass(\OCA\Dossiq\Portal\ResidentDocumentsPage::class)]
#[UsesClass(\OCA\Dossiq\Portal\ResidentPortal::class)]
class RequestsAreFiledCasesTest extends TestCase {

	/**
	 * The collection with the given id, or null.
	 *
	 * @param array<int, array<string, mixed>> $collections The declared collections.
	 * @param string                           $id          The collection id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function collection(array $collections, string $id): ?array {
		foreach ($collections as $collection) {
			if (($collection['id'] ?? null) === $id) {
				return $collection;
			}
		}

		return null;
	}//end collection()

	/**
	 * The requests are the resident's own cases of the two filing case types.
	 *
	 * @return void
	 */
	public function testTheRequestsAreTheResidentsBezwaarAndKlachtCases(): void {
		$manifest = new CitizenManifest(caseTypes: ['createBezwaar' => ' ct-bezwaar ', 'createKlacht' => 'ct-klacht']);

		$requests = $this->collection(collections: $manifest->collections(), id: 'verzoeken');

		$this->assertNotNull(actual: $requests);
		$this->assertSame(expected: 'case', actual: $requests['schema']);
		$this->assertSame(expected: 'portalSubject', actual: $requests['scopeField']);
		$this->assertSame(expected: ['caseType' => ['ct-bezwaar', 'ct-klacht']], actual: $requests['filter']);
		$this->assertSame(expected: 'Mijn verzoeken', actual: $requests['label']);
	}//end testTheRequestsAreTheResidentsBezwaarAndKlachtCases()

	/**
	 * One case type for both filings is filtered once.
	 *
	 * @return void
	 */
	public function testOneCaseTypeForBothFilingsIsNamedOnce(): void {
		$manifest = new CitizenManifest(caseTypes: ['createBezwaar' => 'ct-awb', 'createKlacht' => 'ct-awb']);

		$requests = $this->collection(collections: $manifest->collections(), id: 'verzoeken');

		$this->assertSame(expected: ['caseType' => ['ct-awb']], actual: $requests['filter']);
	}//end testOneCaseTypeForBothFilingsIsNamedOnce()

	/**
	 * Without a filing case type nothing is filed, so there is no requests list.
	 *
	 * An empty list filter would read every case of the resident; the
	 * collection is left out instead, and with it the page.
	 *
	 * @return void
	 */
	public function testWithoutAFilingCaseTypeThereIsNoRequestsList(): void {
		$collections = (new CitizenManifest())->collections();

		$this->assertNull(actual: $this->collection(collections: $collections, id: 'verzoeken'));
		$this->assertSame(expected: range(0, (count($collections) - 1)), actual: array_keys($collections));
		$pages = (new PortalPages())->forResident(collections: $collections, actions: [], group: 'G');
		$this->assertNotContains(needle: 'verzoeken', haystack: array_column($pages, 'id'));
	}//end testWithoutAFilingCaseTypeThereIsNoRequestsList()

	/**
	 * The complaint starts "Mijn verzoeken", although the objection is declared first.
	 *
	 * Both create on the case schema the page now lists.
	 *
	 * @return void
	 */
	public function testTheComplaintStartsTheRequestsPage(): void {
		$collections = [['id' => 'verzoeken', 'schema' => 'case']];
		$actions = [
			['id' => 'createBezwaar', 'type' => 'create', 'schema' => 'case', 'label' => 'Bezwaar maken'],
			['id' => 'createKlacht', 'type' => 'create', 'schema' => 'case', 'label' => 'Klacht indienen'],
		];

		$pages = (new PortalPages())->forResident(collections: $collections, actions: $actions, group: 'G');
		$requests = array_values(array_filter($pages, static fn (array $page): bool => $page['id'] === 'verzoeken'))[0];

		$this->assertSame(expected: ['type' => 'action', 'action' => 'createKlacht'], actual: $requests['blocks'][0]);
	}//end testTheComplaintStartsTheRequestsPage()

	/**
	 * The schema is gone from the slug map and the setting keys.
	 *
	 * @return void
	 */
	public function testTheRequestSchemaIsNoLongerMapped(): void {
		$this->assertNotContains(needle: 'portaal_verzoek_schema', haystack: ConfigKeys::ALL);
		$this->assertArrayNotHasKey(key: 'portaalVerzoek', array: SchemaSlugMap::SLUG_TO_CONFIG_KEY);
	}//end testTheRequestSchemaIsNoLongerMapped()
}//end class
