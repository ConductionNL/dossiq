<?php

/**
 * Unit tests for VendorRenderSettledListener: filinq's settled vendor render
 * is recorded as the background service account, and anything else is ignored.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\VendorRenderSettledListener;
use OCA\Dossiq\Service\DocumentVendor\VendorRenderRecorder;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Service\ServiceAccount\ServiceAccountUnavailableException;
use OCA\Filinq\Event\VendorRenderSettledEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md
 */
final class VendorRenderSettledListenerTest extends TestCase {

	/**
	 * The recorder double.
	 *
	 * @var VendorRenderRecorder&MockObject
	 */
	private VendorRenderRecorder $recorder;

	/**
	 * The service account double.
	 *
	 * @var BackgroundServiceAccount&MockObject
	 */
	private BackgroundServiceAccount $account;

	/**
	 * Fresh doubles; the account runs the operation it is given.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->recorder = $this->createMock(originalClassName: VendorRenderRecorder::class);
		$this->account = $this->createMock(originalClassName: BackgroundServiceAccount::class);
	}//end setUp()

	/**
	 * The listener over the doubles.
	 *
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return VendorRenderSettledListener
	 */
	private function listener(?LoggerInterface $logger = null): VendorRenderSettledListener {
		return new VendorRenderSettledListener(
			recorder: $this->recorder,
			serviceAccount: $this->account,
			logger: ($logger ?? new NullLogger())
		);
	}//end listener()

	/**
	 * Let the account run what it is given.
	 *
	 * @return void
	 */
	private function accountRuns(): void {
		$this->account->method('runAs')->willReturnCallback(static fn (callable $operation): mixed => $operation());
	}//end accountRuns()

	/**
	 * A settled-render event.
	 *
	 * @param array<string, mixed> $entry    The settled entry.
	 * @param string|null          $checksum The checksum.
	 *
	 * @return VendorRenderSettledEvent
	 */
	private static function settled(array $entry, ?string $checksum = null): VendorRenderSettledEvent {
		return new VendorRenderSettledEvent(entry: $entry, checksumSha256: $checksum);
	}//end settled()

	/**
	 * The event names filinq's class, the one registered by name.
	 *
	 * @return void
	 */
	public function testItListensForFilinqsSettledRenderEvent(): void {
		$this->assertSame(expected: VendorRenderSettledEvent::class, actual: VendorRenderSettledListener::EVENT);
	}//end testItListensForFilinqsSettledRenderEvent()

	/**
	 * A filed render is handed to the recorder as the background service account.
	 *
	 * @return void
	 */
	public function testAFiledRenderIsRecordedAsTheServiceAccount(): void {
		$this->accountRuns();
		$this->account->expects($this->once())->method('runAs');
		$expected = [
			'caseId' => 'case-1',
			'jobId' => 'job-1',
			'status' => 'generated',
			'fileId' => 118,
			'checksumSha256' => str_repeat('b', 64),
			'error' => '',
		];
		$this->recorder->expects($this->once())->method('record')->with($expected)->willReturn(true);
		$entry = [
			'vendorJobId' => 'job-1',
			'status' => 'generated',
			'fileId' => 118,
			'filePath' => '/a/b.pdf',
			'caseId' => 'case-1',
			'engine' => 'vendor:smartdocuments',
		];

		$this->listener()->handle(event: self::settled(entry: $entry, checksum: str_repeat('b', 64)));
	}//end testAFiledRenderIsRecordedAsTheServiceAccount()

	/**
	 * A failed render carries its reason and no file.
	 *
	 * @return void
	 */
	public function testAFailedRenderCarriesItsReason(): void {
		$this->accountRuns();
		$expected = [
			'caseId' => 'case-1',
			'jobId' => 'job-1',
			'status' => 'failed',
			'fileId' => null,
			'checksumSha256' => null,
			'error' => 'Xential is niet bereikbaar',
		];
		$this->recorder->expects($this->once())->method('record')->with($expected)->willReturn(true);
		$entry = ['vendorJobId' => 'job-1', 'status' => 'failed', 'errorMessage' => 'Xential is niet bereikbaar', 'caseId' => 'case-1'];

		$this->listener()->handle(event: self::settled(entry: $entry));
	}//end testAFailedRenderCarriesItsReason()

	/**
	 * Any other event is ignored.
	 *
	 * @return void
	 */
	public function testAnyOtherEventIsIgnored(): void {
		$this->account->expects($this->never())->method('runAs');
		$this->recorder->expects($this->never())->method('record');

		$this->listener()->handle(event: new Event());
	}//end testAnyOtherEventIsIgnored()

	/**
	 * Without a usable service account nothing is written and the outcome is logged.
	 *
	 * @return void
	 */
	public function testWithoutAServiceAccountNothingIsWrittenAndItIsLogged(): void {
		$refusal = new ServiceAccountUnavailableException(message: 'No usable background service account (unset).');
		$this->account->method('runAs')->willThrowException($refusal);
		$this->recorder->expects($this->never())->method('record');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Dossiq: a settled vendor render could not be recorded on its beschikking',
			$this->callback(callback: static fn (array $context): bool => $context['vendorJob'] === 'job-1' && $context['case'] === 'case-1')
		);
		$entry = ['vendorJobId' => 'job-1', 'status' => 'generated', 'fileId' => 7, 'caseId' => 'case-1'];

		$this->listener(logger: $logger)->handle(event: self::settled(entry: $entry));
	}//end testWithoutAServiceAccountNothingIsWrittenAndItIsLogged()
}//end class
