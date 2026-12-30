<?php

/**
 * Unit tests for the Woo pages seen.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Review
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Review;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Review\DocumentRelevance;
use OCA\Dossiq\Review\PagesSeen;
use OCA\Dossiq\Review\ReviewDepth;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Recording displayed pages, and the unseen required pages a verdict, decision or publication waits on.
 *
 *
 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
 */
#[CoversClass(\OCA\Dossiq\Review\PagesSeen::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Listener\LinkMarkerListener::class)]
#[UsesTrait(\OCA\Dossiq\Listener\Support\ReadsEventObjects::class)]
#[UsesClass(\OCA\Dossiq\Review\DocumentRelevance::class)]
#[UsesClass(\OCA\Dossiq\Review\ReviewDepth::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class PagesSeenTest extends TestCase {

	/**
	 * The store.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * Three reviews on case X: in scope with page 7 unseen, in scope all seen, out of scope unseen.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->seeded(store: new InMemoryRegister());
	}//end setUp()

	/**
	 * Seed the three reviews into this store and use it.
	 *
	 * @param InMemoryRegister $store The store.
	 *
	 * @return void
	 */
	private function seeded(InMemoryRegister $store): void {
		$this->store = $store;
		$this->store->seed(schema: 'documentReview', uuid: 'r-1', row: ['case' => 'case-x', 'documentRef' => 'doc-1', 'relevance' => 'in-scope', 'pagesRequired' => [6, 7], 'pagesSeen' => [['page' => 6, 'by' => 'a']]]);
		$this->store->seed(schema: 'documentReview', uuid: 'r-2', row: ['case' => 'case-x', 'documentRef' => 'doc-2', 'relevance' => 'in-scope', 'pagesRequired' => [1], 'pagesSeen' => [['page' => 1, 'by' => 'b']]]);
		$this->store->seed(schema: 'documentReview', uuid: 'r-3', row: ['case' => 'case-x', 'documentRef' => 'doc-3', 'relevance' => 'out-of-scope', 'pagesRequired' => [1, 2]]);
	}//end seeded()

	/**
	 * The service on the store, or without a review schema.
	 *
	 * @param bool $configured Whether the review schema is configured.
	 *
	 * @return PagesSeen The service.
	 */
	private function pagesSeen(bool $configured = true): PagesSeen {
		$config = ['register' => 'dossiq'];
		if ($configured === true) {
			$config['document_review_schema'] = 'documentReview';
		}

		return new PagesSeen(reviews: new DocumentRelevance(settingsService: $this->settingsFor(config: $config), logger: $this->createMock(LoggerInterface::class)), depth: new ReviewDepth());
	}//end pagesSeen()

	/**
	 * Settings on the store.
	 *
	 * @param array<string, string> $config The config values.
	 *
	 * @return SettingsService The settings.
	 */
	private function settingsFor(array $config = ['register' => 'dossiq', 'document_review_schema' => 'documentReview']): SettingsService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => ($config[$key] ?? $default));

		return $settings;
	}//end settingsFor()

	/**
	 * Only in-scope documents with unseen required pages are named, with those pages.
	 *
	 * @return void
	 */
	public function testTheCaseNamesTheInScopeDocumentsWithUnseenPages(): void {
		$pagesSeen = $this->pagesSeen();

		$this->assertSame(['doc-1' => [7]], $pagesSeen->unseenInCase(caseId: 'case-x'));
		$this->assertSame([7], $pagesSeen->unseenFor(caseId: 'case-x', documentRef: 'doc-1'));
		$this->assertSame([], $pagesSeen->unseenFor(caseId: 'case-x', documentRef: 'doc-3'));
		$this->assertSame([], $pagesSeen->unseenFor(caseId: 'case-x', documentRef: 'doc-unknown'));
		$this->assertSame([], $this->pagesSeen(configured: false)->unseenInCase(caseId: 'case-x'));
	}//end testTheCaseNamesTheInScopeDocumentsWithUnseenPages()

	/**
	 * A verdict on doc-1 is refused naming page 7; a verdict on doc-2 and an assessment without a verdict pass.
	 *
	 * @return void
	 */
	public function testAVerdictIsRefusedNamingTheUnseenPages(): void {
		$pagesSeen = $this->pagesSeen();

		$this->assertSame(['pagesSeen' => 'Open these pages before giving a verdict: 7.'], $pagesSeen->refusalFor(caseId: 'case-x', assessment: ['documentRef' => 'doc-1', 'classification' => 'openbaar']));
		$this->assertSame([], $pagesSeen->refusalFor(caseId: 'case-x', assessment: ['documentRef' => 'doc-2', 'classification' => 'openbaar']));
		$this->assertSame([], $pagesSeen->refusalFor(caseId: 'case-x', assessment: ['documentRef' => 'doc-1']));
	}//end testAVerdictIsRefusedNamingTheUnseenPages()

	/**
	 * Recording appends each new page once per reviewer, sets the page count once, and refuses an empty report.
	 *
	 * @return void
	 */
	public function testRecordingAppendsOncePerReviewerAndPage(): void {
		$pagesSeen = $this->pagesSeen();

		$saved = $pagesSeen->record(caseId: 'case-x', documentRef: 'doc-1', view: ['pages' => [6, 7, 7, 0], 'pageCount' => 9, 'by' => 'a']);

		$this->assertSame([6, 7], array_column($saved['pagesSeen'], 'page'));
		$this->assertSame(9, $saved['pageCount']);
		$this->assertSame(range(1, 9), $saved['pagesRequired']);
		$this->assertSame([1, 2, 3, 4, 5, 8, 9], $pagesSeen->unseenPages(review: $saved));

		$again = $pagesSeen->record(caseId: 'case-x', documentRef: 'doc-1', view: ['pages' => [7], 'pageCount' => 4, 'by' => 'b']);
		$this->assertSame(9, $again['pageCount']);
		$this->assertSame([6, 7, 7], array_column($again['pagesSeen'], 'page'));

		$this->expectException(RefusedException::class);
		$pagesSeen->record(caseId: 'case-x', documentRef: 'doc-1', view: ['pages' => [0], 'pageCount' => null, 'by' => 'a']);
	}//end testRecordingAppendsOncePerReviewerAndPage()

	/**
	 * A pages-seen report read before a marking does not put the old relevance back (dossiq#8642's race, two writers).
	 *
	 * @return void
	 */
	public function testAReportReadBeforeAMarkingKeepsTheMarking(): void {
		$this->seeded(store: new class extends InMemoryRegister {
			/**
			 * The rows every search answers while set: a read taken before the other write.
			 *
			 * @var array<int, array<string, mixed>>|null
			 */
			public ?array $stale = null;

			/**
			 * The stale rows while set, else the store's own search.
			 *
			 * @param string               $register      Ignored.
			 * @param string               $schema        The schema slug.
			 * @param array<string, mixed> $filters       Equality filters.
			 * @param bool                 $_rbac         Ignored.
			 * @param bool                 $_multitenancy Ignored.
			 *
			 * @return array<int, array<string, mixed>> The rows.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
				return ($this->stale ?? parent::searchObjectsBySlug($register, $schema, $filters, $_rbac, $_multitenancy));
			}//end searchObjectsBySlug()
		});
		$pagesSeen = $this->pagesSeen();
		$reviews   = new DocumentRelevance(settingsService: $this->settingsFor(), logger: $this->createMock(LoggerInterface::class));

		$this->store->stale = $this->store->searchObjectsBySlug('dossiq', 'documentReview', ['case' => 'case-x']);
		$reviews->mark(caseId: 'case-x', documentRef: 'doc-1', relevance: 'out-of-scope', userId: 'a');
		$pagesSeen->record(caseId: 'case-x', documentRef: 'doc-1', view: ['pages' => [7], 'pageCount' => null, 'by' => 'a']);
		$this->store->stale = null;

		$row = $this->store->row(schema: 'documentReview', uuid: 'r-1');
		$this->assertSame('out-of-scope', $row['relevance']);
		$this->assertSame('a', $row['markedBy']);
		$this->assertSame([6, 7], array_column($row['pagesSeen'], 'page'));
	}//end testAReportReadBeforeAMarkingKeepsTheMarking()

	/**
	 * The decision guard refuses with 409 while page 7 is unseen, and passes once it is seen.
	 *
	 * @return void
	 */
	public function testTheDecisionWaitsForTheLastPage(): void {
		$pagesSeen = $this->pagesSeen();
		try {
			$pagesSeen->assertAllSeen(caseId: 'case-x');
			$this->fail('The decision did not wait for page 7.');
		} catch (RefusedException $e) {
			$this->assertSame('review-pages-unseen', $e->getRule());
			$this->assertSame(409, $e->getStatus());
		}

		$pagesSeen->record(caseId: 'case-x', documentRef: 'doc-1', view: ['pages' => [7], 'pageCount' => null, 'by' => 'a']);
		$pagesSeen->assertAllSeen(caseId: 'case-x');
		$this->assertSame([], $pagesSeen->unseenInCase(caseId: 'case-x'));
	}//end testTheDecisionWaitsForTheLastPage()

	/**
	 * A review is private to the case, so the caller may read none of them: the decision still
	 * waits for the unseen page, and recording a page makes no second review.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-rule-of-the-case-reads-the-whole-case-req-cra-011
	 */
	public function testTheDecisionWaitsForPagesOnReviewsTheCallerCannotRead(): void {
		$this->store->hiddenFromCaller = ['documentReview'];
		$pagesSeen = $this->pagesSeen();
		$before = count($this->store->all('documentReview'));

		try {
			$pagesSeen->assertAllSeen(caseId: 'case-x');
			$this->fail('A decision went ahead because the caller reads no review.');
		} catch (RefusedException $e) {
			$this->assertSame('review-pages-unseen', $e->getRule());
		}

		$pagesSeen->record(caseId: 'case-x', documentRef: 'doc-1', view: ['pages' => [7], 'pageCount' => null, 'by' => 'a']);
		$pagesSeen->assertAllSeen(caseId: 'case-x');
		$this->assertCount($before, $this->store->all('documentReview'));
	}//end testTheDecisionWaitsForPagesOnReviewsTheCallerCannotRead()
}//end class
