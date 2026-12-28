<?php

/**
 * Unit tests for the rollback paths of Woo review batches.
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
 *
 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Review;

use OCA\Dossiq\Disclosure\DisclosureCaseDocuments;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Review\DocumentRelevance;
use OCA\Dossiq\Review\ReviewBatches;
use OCA\Dossiq\Review\ReviewConfiguration;
use OCA\Dossiq\Service\Access\CaseReviewerAccess;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCP\Files\IRootFolder;
use OCP\IL10N;
use OCP\IUserManager;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A refused batch whose rollback itself fails logs each failure and the refusal stands.
 */
#[UsesClass(\OCA\Dossiq\Review\ReviewDepth::class)]
#[UsesClass(\OCA\Dossiq\Review\ReviewConfiguration::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureCaseDocuments::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Review\DocumentRelevance::class)]
#[UsesClass(\OCA\Dossiq\Review\ReviewBatchStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\DossierRegister::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[CoversClass(\OCA\Dossiq\Review\ReviewBatches::class)]
class ReviewBatchesCoverageTest extends TestCase {

	/**
	 * The second review write fails, and so does every write after it: the review
	 * put back and the batch closed are both logged, and the create is refused.
	 *
	 * @return void
	 */
	public function testARollbackThatFailsTooIsLoggedAndTheRefusalStands(): void {
		$store = new class extends InMemoryRegister {
			/**
			 * Review writes let through before refusing.
			 *
			 * @var int
			 */
			public int $reviewWritesLeft = 1;

			/**
			 * Batch writes let through before refusing.
			 *
			 * @var int
			 */
			public int $batchWritesLeft = 1;

			/**
			 * Refuse after the budgets run out.
			 *
			 * @param array<string, mixed> $object        The object.
			 * @param ObjectSaveOptions    $options       The options.
			 * @param bool                 $_rbac         Ignored.
			 * @param bool                 $_multitenancy Ignored.
			 *
			 * @return array<string, mixed> The stored row.
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): array {
				$schema = (string)($options->target->schema ?? '');
				if ($schema === 'documentReview' && $this->reviewWritesLeft-- <= 0) {
					throw new \RuntimeException('review write refused');
				}

				if ($schema === 'reviewBatch' && $this->batchWritesLeft-- <= 0) {
					throw new \RuntimeException('batch write refused');
				}

				return parent::saveObject(object: $object, options: $options, _rbac: $_rbac, _multitenancy: $_multitenancy);
			}//end saveObject()
		};
		$store->seed(schema: 'document', uuid: 'doc-1', row: ['case' => 'case-x']);
		$store->seed(schema: 'document', uuid: 'doc-2', row: ['case' => 'case-x']);
		$store->seed(schema: 'documentReview', uuid: 'review-1', row: ['case' => 'case-x', 'documentRef' => 'doc-1', 'relevance' => 'in-scope']);
		$store->seed(schema: 'documentReview', uuid: 'review-2', row: ['case' => 'case-x', 'documentRef' => 'doc-2', 'relevance' => 'in-scope']);

		$warnings = [];
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context = []) use (&$warnings): void {
				$warnings[] = ['message' => $message, 'context' => $context];
			}
		);

		$tasks = $this->createMock(originalClassName: EngineTaskGateway::class);
		$tasks->expects($this->never())->method('mirrorImport');

		$batches = $this->batches(store: $store, logger: $logger, tasks: $tasks);

		try {
			$batches->create(caseId: 'case-x', name: 'Derde lezing', assignee: 'reviewer-a', documents: ['doc-1', 'doc-2'], userId: 'handler-h');
			$this->fail('A batch whose reviews cannot be written must be refused.');
		} catch (RefusedException $e) {
			$this->assertSame('review-unavailable', $e->getRule());
		}

		$byMessage = [];
		foreach ($warnings as $warning) {
			$byMessage[$warning['message']] = $warning['context'];
		}

		$this->assertArrayHasKey('Dossiq: a review of a refused batch could not be put back', $byMessage);
		$putBack = $byMessage['Dossiq: a review of a refused batch could not be put back'];
		$this->assertSame('doc-1', $putBack['document'], 'only the stamped review is put back');
		$this->assertSame('review_unavailable', $putBack['exception'], 'the review store names its own refusal');
		$this->assertSame('dossiq', $putBack['app']);

		$this->assertArrayHasKey('Dossiq: a refused Review batch could not be closed', $byMessage);
		$closed = $byMessage['Dossiq: a refused Review batch could not be closed'];
		$this->assertSame('review_batch_unavailable', $closed['exception'], 'the batch store names its own refusal');
		$stored = array_values($store->all('reviewBatch'));
		$this->assertCount(1, $stored);
		$this->assertSame($stored[0]['id'], $closed['batch']);
		$this->assertSame('open', ($stored[0]['status'] ?? 'open'), 'the close that failed left the batch as stored');
	}//end testARollbackThatFailsTooIsLoggedAndTheRefusalStands()

	/**
	 * The batches service on a store.
	 *
	 * @param InMemoryRegister  $store  The store.
	 * @param LoggerInterface   $logger The logger.
	 * @param EngineTaskGateway $tasks  The task seam.
	 *
	 * @return ReviewBatches The service.
	 */
	private function batches(InMemoryRegister $store, LoggerInterface $logger, EngineTaskGateway $tasks): ReviewBatches {
		$config = ['register' => 'dossiq', 'document_schema' => 'document', 'document_review_schema' => 'documentReview', 'review_batch_schema' => 'reviewBatch', 'case_schema' => 'case', 'case_type_schema' => 'caseType', 'dossier_informatieobject_schema' => 'informatieobject', 'dossier_zaakinformatieobject_schema' => 'zaakinformatieobject'];
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => ($config[$key] ?? $default));
		$userManager = $this->createMock(originalClassName: IUserManager::class);
		$userManager->method('userExists')->willReturn(true);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$l10n->method('n')->willReturnCallback(static fn (string $one, string $many, int $count): string => ($count === 1 ? $one : $many));
		$access = $this->createMock(originalClassName: CaseReviewerAccess::class);
		$access->method('isAdmittedReader')->willReturn(true);

		return new ReviewBatches(
			settingsService: $settings,
			reviews: new DocumentRelevance(settingsService: $settings, logger: $logger),
			caseDocuments: new DisclosureCaseDocuments(
				settingsService: $settings,
				rootFolder: $this->createMock(originalClassName: IRootFolder::class),
				logger: $logger
			),
			configuration: new ReviewConfiguration(settingsService: $settings),
			tasks: $tasks,
			userManager: $userManager,
			l10n: $l10n,
			reviewerAccess: $access,
			logger: $logger,
		);
	}//end batches()
}//end class
