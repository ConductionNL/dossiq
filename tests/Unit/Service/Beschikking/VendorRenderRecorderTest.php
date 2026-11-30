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

namespace OCA\Dossiq\Tests\Unit\Service\Beschikking;

use OCA\Dossiq\Service\Beschikking\BeschikkingRepository;
use OCA\Dossiq\Service\Beschikking\VendorRenderRecorder;
use PHPUnit\Framework\MockObject\MockObject;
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
		/** @var BeschikkingRepository&MockObject $repository */
		$repository = $this->createMock(BeschikkingRepository::class);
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
			'compositeContent' => ['format' => 'pdf', 'engine' => 'vendor:smartdocuments', 'vendorJobId' => $jobId, 'status' => $status, 'paginas' => 0],
		];
	}//end waiting()

	/**
	 * A settled outcome.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array{caseId: string, jobId: string, status: string, fileId: int|null, checksumSha256: string|null, error: string}
	 */
	private static function outcome(array $overrides = []): array {
		return array_merge(
			['caseId' => 'case-1', 'jobId' => 'job-2', 'status' => 'generated', 'fileId' => 118, 'checksumSha256' => str_repeat('a', 64), 'error' => ''],
			$overrides
		);
	}//end outcome()

	/**
	 * The filed document and its checksum land on the beschikking waiting on that job.
	 *
	 * @return void
	 */
	public function testAFiledRenderGivesTheWaitingBeschikkingItsDocument(): void {
		$this->onTheCase = [self::waiting(jobId: 'job-1'), self::waiting(jobId: 'job-2')];

		$this->assertTrue($this->recorder()->record(outcome: self::outcome()));

		$this->assertCount(1, $this->saved);
		$this->assertSame('besch-job-2', $this->saved[0]['id']);
		$this->assertSame(
			['format' => 'pdf', 'engine' => 'vendor:smartdocuments', 'vendorJobId' => 'job-2', 'status' => 'generated', 'paginas' => 0, 'fileId' => '118', 'checksumSha256' => str_repeat('a', 64)],
			$this->saved[0]['compositeContent']
		);
	}//end testAFiledRenderGivesTheWaitingBeschikkingItsDocument()

	/**
	 * A failed render keeps the vendor's reason and gives the beschikking no file.
	 *
	 * @return void
	 */
	public function testAFailedRenderKeepsTheReasonAndNoFile(): void {
		$this->onTheCase = [self::waiting(jobId: 'job-2')];

		$this->assertTrue($this->recorder()->record(outcome: self::outcome(overrides: ['status' => 'failed', 'fileId' => null, 'checksumSha256' => null, 'error' => 'Xential is niet bereikbaar'])));

		$composition = $this->saved[0]['compositeContent'];
		$this->assertSame('failed', $composition['status']);
		$this->assertSame('Xential is niet bereikbaar', $composition['error']);
		$this->assertArrayNotHasKey('fileId', $composition);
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

		$this->assertFalse($recorder->record(outcome: self::outcome()));
		$this->assertFalse($recorder->record(outcome: self::outcome(overrides: ['jobId' => 'job-9'])));
		$this->assertFalse($recorder->record(outcome: self::outcome(overrides: ['caseId' => ''])));
		$this->assertFalse($recorder->record(outcome: self::outcome(overrides: ['jobId' => ''])));
		$this->assertSame([], $this->saved);
	}//end testAJobNoBeschikkingWaitsOnIsIgnored()
}//end class
