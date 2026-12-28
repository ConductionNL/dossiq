<?php

/**
 * Signing Concluded Listener Coverage Test
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-signing-request-that-ends-unsigned-is-shown-as-not-concluded
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\SigningConcludedListener;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Service\Signing\SigningConclusionRecorder;
use OCA\Filinq\Event\SigningConcludedEvent;
use OCA\Filinq\Event\SigningProvenance;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A conclusion without an id, a recorder that fails, and one no decision waits on.
 */
#[CoversClass(\OCA\Dossiq\Listener\SigningConcludedListener::class)]
#[UsesClass(\OCA\Dossiq\Service\Signing\SigningConclusion::class)]
final class SigningConcludedListenerCoverageTest extends TestCase {
	/**
	 * Filinq's conclusion event for dossiq.
	 *
	 * @param string|null $subjectId The decision id.
	 * @param string      $requestId The signing request id.
	 *
	 * @return SigningConcludedEvent
	 */
	private static function concluded(?string $subjectId, string $requestId = 'sr-1'): SigningConcludedEvent {
		return new SigningConcludedEvent(
			signingRequestId: $requestId,
			status: 'signed',
			signedDocumentRef: '9001',
			signers: ['signer-1'],
			signedAt: '2026-10-14T10:00:00+02:00',
			provenance: new SigningProvenance(sourceApp: 'dossiq', subjectId: $subjectId, externalReference: 'x', correlationId: 'c-1'),
		);
	}//end concluded()

	/**
	 * The listener over a service account that runs the operation as given.
	 *
	 * @param SigningConclusionRecorder $recorder The recorder.
	 * @param LoggerInterface           $logger   The logger.
	 *
	 * @return SigningConcludedListener
	 */
	private function listener(SigningConclusionRecorder $recorder, LoggerInterface $logger): SigningConcludedListener {
		$account = $this->createMock(originalClassName: BackgroundServiceAccount::class);
		$account->method('runAs')->willReturnCallback(static fn (callable $operation): mixed => $operation());

		return new SigningConcludedListener(recorder: $recorder, serviceAccount: $account, logger: $logger);
	}//end listener()

	/**
	 * A conclusion without a decision id or without a request id records nothing.
	 *
	 * @return void
	 */
	public function testAConclusionWithoutIdsRecordsNothing(): void {
		$recorder = $this->createMock(originalClassName: SigningConclusionRecorder::class);
		$recorder->expects($this->never())->method('record');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method($this->anything());

		$listener = $this->listener(recorder: $recorder, logger: $logger);
		$listener->handle(self::concluded(subjectId: null));
		$listener->handle(self::concluded(subjectId: ''));
		$listener->handle(self::concluded(subjectId: 'decision-1', requestId: ''));
	}//end testAConclusionWithoutIdsRecordsNothing()

	/**
	 * A recorder that throws is logged as an error naming the decision, and does not escape.
	 *
	 * @return void
	 */
	public function testAFailingRecorderIsLoggedAndSwallowed(): void {
		$recorder = $this->createMock(originalClassName: SigningConclusionRecorder::class);
		$recorder->expects($this->once())->method('record')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('info');
		$logger->expects($this->once())->method('error')->with(
			'Dossiq: a signing conclusion could not be recorded',
			['decision' => 'decision-1', 'signingRequest' => 'sr-1', 'error' => 'db down'],
		);

		$this->listener(recorder: $recorder, logger: $logger)->handle(self::concluded(subjectId: 'decision-1'));
	}//end testAFailingRecorderIsLoggedAndSwallowed()

	/**
	 * A conclusion no decision waits on is logged at info and nothing else.
	 *
	 * @return void
	 */
	public function testAConclusionNoDecisionWaitsOnIsLoggedAtInfo(): void {
		$recorder = $this->createMock(originalClassName: SigningConclusionRecorder::class);
		$recorder->expects($this->once())->method('record')->willReturn(false);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$logger->expects($this->once())->method('info')->with(
			'Dossiq: a signing conclusion for a request no decision waits on was ignored',
			['decision' => 'decision-1', 'signingRequest' => 'sr-1'],
		);

		$this->listener(recorder: $recorder, logger: $logger)->handle(self::concluded(subjectId: 'decision-1'));
	}//end testAConclusionNoDecisionWaitsOnIsLoggedAtInfo()

	/**
	 * A conclusion that was taken logs nothing.
	 *
	 * @return void
	 */
	public function testATakenConclusionLogsNothing(): void {
		$recorder = $this->createMock(originalClassName: SigningConclusionRecorder::class);
		$recorder->expects($this->once())->method('record')->willReturn(true);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method($this->anything());

		$this->listener(recorder: $recorder, logger: $logger)->handle(self::concluded(subjectId: 'decision-1'));
	}//end testATakenConclusionLogsNothing()
}//end class
