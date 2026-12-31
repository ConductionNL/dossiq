<?php

/**
 * FieldEvidenceController Unit Tests.
 *
 * Pins what a capture carries to the metadata service (its tags), the 500
 * when the register stores nothing it can read back, and the voice memo too
 * long to transcribe that stays stored with a manual-transcription note.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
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
 *
 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#task-8
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\Dossiq\Controller\FieldEvidenceController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\EvidenceMetadataServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TranscriptionServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for FieldEvidenceController.
 */
#[UsesClass(\OCA\Dossiq\Controller\EvidenceCaptureRun::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[CoversClass(\OCA\Dossiq\Controller\FieldEvidenceController::class)]
class FieldEvidenceControllerTest extends TestCase {

	/**
	 * Builds the evidence record.
	 *
	 * @var EvidenceMetadataServiceInterface&MockObject
	 */
	private EvidenceMetadataServiceInterface $metadata;

	/**
	 * Queues a voice memo.
	 *
	 * @var TranscriptionServiceInterface&MockObject
	 */
	private TranscriptionServiceInterface $transcription;

	/**
	 * What the register's saveObject answers.
	 *
	 * @var mixed
	 */
	private mixed $saveAnswer = null;

	/**
	 * Fresh doubles per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->metadata      = $this->createMock(EvidenceMetadataServiceInterface::class);
		$this->transcription = $this->createMock(TranscriptionServiceInterface::class);
	}//end setUp()

	/**
	 * A controller over one inspection on case-1, which the caller may handle.
	 *
	 * @param array<string, mixed> $params The request params.
	 *
	 * @return FieldEvidenceController
	 */
	private function controller(array $params): FieldEvidenceController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$test     = $this;
		$register = new class($test) {
			/**
			 * @param FieldEvidenceControllerTest $test The test, which says what a save answers.
			 */
			public function __construct(private FieldEvidenceControllerTest $test) {
			}

			/**
			 * @param int|string             $id      The id.
			 * @param ObjectFindOptions|null $options The options.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(int|string $id, ?ObjectFindOptions $options = null): ?array {
				return ($id === 'insp-1' ? ['id' => 'insp-1', 'caseRef' => 'case-1'] : null);
			}

			/**
			 * @param array<string, mixed> $object  The object.
			 * @param ObjectSaveOptions    $options The options.
			 *
			 * @return mixed
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): mixed {
				return $this->test->answerSave(object: $object);
			}
		};

		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($register);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => (['register' => 'dossiq', 'field_evidence_schema' => 'fieldEvidence', 'field_inspection_schema' => 'fieldInspection'][$key] ?? '')
		);

		$access = $this->createMock(CaseAccessQuestionInterface::class);
		$access->method('allowsHandle')->willReturn(true);

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));

		return new FieldEvidenceController($request, $this->metadata, $this->transcription, $settings, $access, $session);
	}//end controller()

	/**
	 * What the register answers to a save: the configured answer, or the object with an id.
	 *
	 * @param array<string, mixed> $object The object saved.
	 *
	 * @return mixed
	 */
	public function answerSave(array $object): mixed {
		return ($this->saveAnswer ?? ($object + ['id' => 'ev-1']));
	}//end answerSave()

	/**
	 * Tags sent as a list travel to the metadata service beside the other fields.
	 *
	 * @return void
	 */
	public function testTagsTravelWithTheCapture(): void {
		$this->metadata->expects($this->once())->method('buildEvidencePayload')
			->with('insp-1', 'photo', ['byteSize' => 1200, 'tags' => ['gevel', 'scheur']], ['caseAddress' => null, 'gpsReading' => null])
			->willReturn(['type' => 'photo', 'inspectionRef' => 'insp-1']);
		$this->transcription->expects($this->never())->method('queue');

		$response = $this->controller(params: ['type' => 'photo', 'byteSize' => 1200, 'tags' => ['gevel', 'scheur']])->capture('insp-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['type' => 'photo', 'inspectionRef' => 'insp-1', 'id' => 'ev-1'], $response->getData());
	}//end testTagsTravelWithTheCapture()

	/**
	 * Tags that are not a list are left out.
	 *
	 * @return void
	 */
	public function testTagsThatAreNotAListAreLeftOut(): void {
		$this->metadata->expects($this->once())->method('buildEvidencePayload')
			->with('insp-1', 'photo', [], ['caseAddress' => null, 'gpsReading' => null])
			->willReturn(['type' => 'photo']);

		$this->controller(params: ['type' => 'photo', 'tags' => 'gevel'])->capture('insp-1');
	}//end testTagsThatAreNotAListAreLeftOut()

	/**
	 * A save the register answers with nothing readable is a 500.
	 *
	 * @return void
	 */
	public function testEvidenceTheRegisterDoesNotReturnIsAServerError(): void {
		$this->saveAnswer = 'stored somewhere';
		$this->metadata->method('buildEvidencePayload')->willReturn(['type' => 'voice_memo']);
		$this->transcription->expects($this->never())->method('queue');

		$response = $this->controller(params: ['type' => 'voice_memo'])->capture('insp-1');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'The evidence could not be stored.'], $response->getData());
	}//end testEvidenceTheRegisterDoesNotReturnIsAServerError()

	/**
	 * A memo the transcriber refuses stays stored, marked for typing by hand with the reason.
	 *
	 * @return void
	 */
	public function testAMemoTheTranscriberRefusesStaysStoredForManualTranscription(): void {
		$this->metadata->method('buildEvidencePayload')->willReturn(['type' => 'voice_memo', 'durationSeconds' => 400]);
		$this->transcription->expects($this->once())->method('queue')
			->with(['type' => 'voice_memo', 'durationSeconds' => 400, 'id' => 'ev-1'])
			->willThrowException(new InvalidArgumentException('Memo is longer than five minutes'));

		$response = $this->controller(params: ['type' => 'voice_memo', 'durationSeconds' => 400])->capture('insp-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			[
				'type'                => 'voice_memo',
				'durationSeconds'     => 400,
				'id'                  => 'ev-1',
				'transcriptionStatus' => TranscriptionServiceInterface::STATUS_FALLBACK,
				'transcriptionNote'   => 'Memo is longer than five minutes',
			],
			$response->getData()
		);
	}//end testAMemoTheTranscriberRefusesStaysStoredForManualTranscription()
}//end class
