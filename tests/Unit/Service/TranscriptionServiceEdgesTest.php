<?php

/**
 * TranscriptionService edge-case unit tests
 *
 * The persist path through OpenRegister: missing register or schema config,
 * the save carrying the record's own uuid (or none), a failing save being
 * logged, and the fallback after the last retry being written back.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#Task-9
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TranscriberInterface;
use OCA\Dossiq\Service\TranscriptionService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Edge cases of TranscriptionService's persistence.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\TranscriptionService::class)]
class TranscriptionServiceEdgesTest extends TestCase {

	/**
	 * Records every saveObject call.
	 *
	 * @var object
	 */
	private object $objectService;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up a recording object service and a logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = new class {
			/** @var list<array{object: array<string, mixed>, options: ObjectSaveOptions}> */
			public array $calls = [];
			public ?\Throwable $throw = null;

			/**
			 * Record the save.
			 *
			 * @param array<string, mixed> $object  The record.
			 * @param ObjectSaveOptions    $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options): array {
				$this->calls[] = ['object' => $object, 'options' => $options];
				if ($this->throw !== null) {
					throw $this->throw;
				}

				return $object;
			}
		};
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * Build the service with a settings mock answering the given config.
	 *
	 * @param string                    $register    The register config value.
	 * @param string                    $schema      The schema config value.
	 * @param TranscriberInterface|null $transcriber The transcriber.
	 *
	 * @return TranscriptionService
	 */
	private function service(string $register, string $schema, ?TranscriberInterface $transcriber=null): TranscriptionService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objectService);
		$settings->method('getConfigValue')->willReturnMap(
			[
				['register', '', $register],
				['field_evidence_schema', '', $schema],
			]
		);

		return new TranscriptionService(settingsService: $settings, logger: $this->logger, transcriber: $transcriber);
	}//end service()

	/**
	 * An empty register config skips the save but still returns the record.
	 *
	 * @return void
	 */
	public function testEmptyRegisterSkipsSave(): void {
		$result = $this->service(register: '', schema: 'evidence')->manualTranscribe(evidence: ['id' => 'u1'], text: 'hallo');

		$this->assertSame('hallo', $result['transcription']);
		$this->assertSame(TranscriptionService::STATUS_DONE, $result['transcriptionStatus']);
		$this->assertSame([], $this->objectService->calls);
	}//end testEmptyRegisterSkipsSave()

	/**
	 * An empty schema config skips the save.
	 *
	 * @return void
	 */
	public function testEmptySchemaSkipsSave(): void {
		$result = $this->service(register: 'dossiq', schema: '')->manualTranscribe(evidence: ['id' => 'u1'], text: 'x');

		$this->assertSame('Manual transcription.', $result['transcriptionNote']);
		$this->assertSame([], $this->objectService->calls);
	}//end testEmptySchemaSkipsSave()

	/**
	 * The save carries the record, register, schema and the trimmed uuid.
	 *
	 * @return void
	 */
	public function testSaveCarriesRecordAndUuid(): void {
		$result = $this->service(register: 'dossiq', schema: 'evidence')->manualTranscribe(evidence: ['id' => '  abc-123  '], text: 'tekst');

		$this->assertCount(1, $this->objectService->calls);
		$call = $this->objectService->calls[0];
		$this->assertSame($result, $call['object']);
		$this->assertSame('tekst', $call['object']['transcription']);
		$this->assertSame('dossiq', $call['options']->target->register);
		$this->assertSame('evidence', $call['options']->target->schema);
		$this->assertSame('abc-123', $call['options']->uuid);
	}//end testSaveCarriesRecordAndUuid()

	/**
	 * A record without an id (or a blank one) is saved with a null uuid.
	 *
	 * @return void
	 */
	public function testSaveWithoutIdPassesNullUuid(): void {
		$service = $this->service(register: 'dossiq', schema: 'evidence');
		$service->manualTranscribe(evidence: [], text: 'a');
		$service->manualTranscribe(evidence: ['id' => '   '], text: 'b');

		$this->assertCount(2, $this->objectService->calls);
		$this->assertNull($this->objectService->calls[0]['options']->uuid);
		$this->assertNull($this->objectService->calls[1]['options']->uuid);
	}//end testSaveWithoutIdPassesNullUuid()

	/**
	 * A failing save is logged and the in-memory record is still returned.
	 *
	 * @return void
	 */
	public function testFailingSaveIsLogged(): void {
		$this->objectService->throw = new RuntimeException('db down');
		$this->logger->expects($this->once())
			->method('error')
			->with('TranscriptionService::persist failed: db down', ['app' => 'dossiq']);

		$result = $this->service(register: 'dossiq', schema: 'evidence')->manualTranscribe(evidence: ['id' => 'u9'], text: 'z');

		$this->assertSame('z', $result['transcription']);
		$this->assertCount(1, $this->objectService->calls);
	}//end testFailingSaveIsLogged()

	/**
	 * The last failed retry falls back to manual and writes that state back.
	 *
	 * @return void
	 */
	public function testLastRetryFallbackIsPersisted(): void {
		$transcriber = $this->createMock(TranscriberInterface::class);
		$transcriber->method('transcribe')->willThrowException(new RuntimeException('llm down'));

		$result = $this->service(register: 'dossiq', schema: 'evidence', transcriber: $transcriber)->process(
			evidence: ['id' => 'e1', 'transcriptionStatus' => 'queued', 'transcriptionAttempts' => 2]
		);

		$this->assertSame(TranscriptionService::STATUS_FALLBACK, $result['transcriptionStatus']);
		$this->assertSame(3, $result['transcriptionAttempts']);
		$this->assertCount(1, $this->objectService->calls);
		$this->assertSame('manual', $this->objectService->calls[0]['object']['transcriptionStatus']);
		$this->assertSame('e1', $this->objectService->calls[0]['options']->uuid);
	}//end testLastRetryFallbackIsPersisted()
}//end class
