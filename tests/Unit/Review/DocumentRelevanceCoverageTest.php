<?php

/**
 * DocumentRelevance::saveFields() refusal tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Review
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Review;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Review\DocumentRelevance;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A stored review whose fields cannot be written.
 */
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[CoversClass(\OCA\Dossiq\Review\DocumentRelevance::class)]
class DocumentRelevanceCoverageTest extends TestCase {

	/**
	 * The relevance over the given store, or none.
	 *
	 * @param object|null          $store  The ObjectService.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return DocumentRelevance
	 */
	private function relevance(?object $store, ?LoggerInterface $logger = null): DocumentRelevance {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['register' => 'dossiq', 'document_review_schema' => 'documentReview'][$key] ?? ''
		);

		return new DocumentRelevance(settingsService: $settings, logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)));
	}//end relevance()

	/**
	 * Without OpenRegister a stored review cannot be changed, and says so as indeterminate.
	 *
	 * @return void
	 */
	public function testWithoutAStoreTheChangeIsIndeterminate(): void {
		try {
			$this->relevance(store: null)->saveFields(review: ['id' => 'rev-1'], fields: ['relevance' => 'relevant']);
			$this->fail(message: 'Expected a refusal');
		} catch (RefusedException $e) {
			$this->assertSame(expected: 'review-unavailable', actual: $e->getRule());
			$this->assertSame(expected: RefusedException::STATUS_INDETERMINATE, actual: $e->getStatus());
			$this->assertNull(actual: $e->getPrevious());
		}
	}//end testWithoutAStoreTheChangeIsIndeterminate()

	/**
	 * A failing patch is logged and refused, carrying its cause.
	 *
	 * @return void
	 */
	public function testAFailingPatchIsLoggedAndRefused(): void {
		$cause = new RuntimeException('locked');
		$store = new class ($cause) {
			/**
			 * @param RuntimeException $cause The failure to throw.
			 */
			public function __construct(private readonly RuntimeException $cause) {
			}

			/**
			 * Patch an object.
			 *
			 * @param mixed ...$args The arguments.
			 *
			 * @return mixed
			 */
			public function patchObject(mixed ...$args): mixed {
				throw $this->cause;
			}
		};
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Dossiq: a Document review could not be written',
			['app' => 'dossiq', 'document' => 'doc-1', 'exception' => 'locked']
		);

		try {
			$this->relevance(store: $store, logger: $logger)->saveFields(
				review: ['id' => 'rev-1', 'documentRef' => 'doc-1'],
				fields: ['relevance' => 'relevant']
			);
			$this->fail(message: 'Expected a refusal');
		} catch (RefusedException $e) {
			$this->assertSame(expected: 'review-unavailable', actual: $e->getRule());
			$this->assertSame(expected: $cause, actual: $e->getPrevious());
		}
	}//end testAFailingPatchIsLoggedAndRefused()
}//end class
