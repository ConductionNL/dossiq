<?php

/**
 * Unit tests for VendorRenderRecorder: a settled vendor render lands on the
 * beschikking that waits on its job, and only there.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DocumentVendor;

use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\DocumentVendor\VendorRenderRecorder;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md
 */
final class VendorRenderRecorderTest extends TestCase {

	/**
	 * The beschikkingen the case holds.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $onTheCase = [];

	/**
	 * What was saved.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The recorder over a recording repository.
	 *
	 * @return VendorRenderRecorder
	 */
	private function recorder(): VendorRenderRecorder {
		$repository = $this->createMock(originalClassName: DecisionDocumentRepository::class);
		$repository->method('findByCase')->willReturnCallback(fn (string $caseId): array => $this->onTheCase);
		$repository->method('save')->willReturnCallback(
			function (array $decision): array {
				$this->saved[] = $decision;
				return $decision;
			}
		);

		return new VendorRenderRecorder(repository: $repository);
	}//end recorder()

	/**
	 * A beschikking composed on a vendor engine, waiting on a job.
	 *
	 * @param string $jobId  The vendor job.
	 * @param string $status The composition status.
	 *
	 * @return array<string, mixed>
	 */
	private static function waiting(string $jobId, string $status = 'pending'): array {
		return [
			'id' => 'besch-' . $jobId,
			'caseId' => 'case-1',
			'currentStatus' => 'draft',
			'compositeContent' => [
				'format' => 'pdf',
				'engine' => 'vendor:smartdocuments',
				'vendorJobId' => $jobId,
				'status' => $status,
				'paginas' => 0,
			],
		];
	}//end waiting()

	/**
	 * A settled outcome.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array<string, mixed>
	 */
	private static function outcome(array $overrides = []): array {
		$outcome = [
			'caseId' => 'case-1',
			'jobId' => 'job-2',
			'status' => 'generated',
			'fileId' => 118,
			'checksumSha256' => str_repeat('a', 64),
			'error' => '',
		];

		return array_merge($outcome, $overrides);
	}//end outcome()

	/**
	 * The filed document and its checksum land on the beschikking waiting on that job.
	 *
	 * @return void
	 */
	public function testAFiledRenderGivesTheWaitingBeschikkingItsDocument(): void {
		$this->onTheCase = [self::waiting(jobId: 'job-1'), self::waiting(jobId: 'job-2')];

		$this->assertTrue(condition: $this->recorder()->record(outcome: self::outcome()));

		$this->assertCount(expectedCount: 1, haystack: $this->saved);
		$this->assertSame(expected: 'besch-job-2', actual: $this->saved[0]['id']);
		$expected = [
			'format' => 'pdf',
			'engine' => 'vendor:smartdocuments',
			'vendorJobId' => 'job-2',
			'status' => 'generated',
			'paginas' => 0,
			'fileId' => '118',
			'checksumSha256' => str_repeat('a', 64),
		];
		$this->assertSame(expected: $expected, actual: $this->saved[0]['compositeContent']);
	}//end testAFiledRenderGivesTheWaitingBeschikkingItsDocument()

	/**
	 * A failed render keeps the vendor's reason and gives the beschikking no file.
	 *
	 * @return void
	 */
	public function testAFailedRenderKeepsTheReasonAndNoFile(): void {
		$this->onTheCase = [self::waiting(jobId: 'job-2')];
		$failed = ['status' => 'failed', 'fileId' => null, 'checksumSha256' => null, 'error' => 'Xential is niet bereikbaar'];

		$this->assertTrue(condition: $this->recorder()->record(outcome: self::outcome(overrides: $failed)));

		$composition = $this->saved[0]['compositeContent'];
		$this->assertSame(expected: 'failed', actual: $composition['status']);
		$this->assertSame(expected: 'Xential is niet bereikbaar', actual: $composition['error']);
		$this->assertArrayNotHasKey(key: 'fileId', array: $composition);
	}//end testAFailedRenderKeepsTheReasonAndNoFile()

	/**
	 * A job no beschikking waits on, one already settled, or an outcome
	 * without a case or job is ignored and writes nothing.
	 *
	 * @return void
	 */
	public function testAJobNoBeschikkingWaitsOnIsIgnored(): void {
		$this->onTheCase = [self::waiting(jobId: 'job-1'), self::waiting(jobId: 'job-2', status: 'generated')];
		$recorder = $this->recorder();

		$this->assertFalse(condition: $recorder->record(outcome: self::outcome()));
		$this->assertFalse(condition: $recorder->record(outcome: self::outcome(overrides: ['jobId' => 'job-9'])));
		$this->assertFalse(condition: $recorder->record(outcome: self::outcome(overrides: ['caseId' => ''])));
		$this->assertFalse(condition: $recorder->record(outcome: self::outcome(overrides: ['jobId' => ''])));
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testAJobNoBeschikkingWaitsOnIsIgnored()
}//end class
