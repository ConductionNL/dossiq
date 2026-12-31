<?php

/**
 * Tests for attaching a voice note or a screen capture to a case.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Conversation\CaptureFiling;
use OCA\Dossiq\Service\Conversation\CaseCaptureService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;

/**
 * A capture lands as a case document, and only a capture does.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class CaseCaptureTest extends TestCase {

	/**
	 * The stand-in OpenRegister store.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $register;

	/**
	 * The service under test.
	 *
	 * @var CaseCaptureService
	 */
	private CaseCaptureService $service;

	/**
	 * Build the service over an in-memory register.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->register = new InMemoryRegister();

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->register);
		$settings->method('getConfigValue')->willReturnCallback(
			static function (string $key): string {
				return match ($key) {
					'register' => 'dossiq',
					'document_schema' => 'document',
					'case_document_schema' => 'caseDocument',
					default => '',
				};
			}
		);

		$this->service = new CaseCaptureService(settingsService: $settings);
	}//end setUp()

	/**
	 * The case document names the stored document by its uri, which its schema declares.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testTheLinkIsTheStoredDocumentsUri(): void {
		$register = new class extends InMemoryRegister {
			/**
			 * Save as the in-memory register does, and give a document its address.
			 *
			 * @param array<string, mixed> $object        The object.
			 * @param ObjectSaveOptions    $options       Where it goes.
			 * @param bool                 $_rbac         Ignored.
			 * @param bool                 $_multitenancy Ignored.
			 *
			 * @return array<string, mixed> The stored object.
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): array {
				$saved = parent::saveObject(object: $object, options: $options, _rbac: $_rbac, _multitenancy: $_multitenancy);
				if ((string)($options->target->schema ?? '') === 'document') {
					$saved['@self'] = ['uri' => 'https://nc.example/index.php/apps/openregister/api/objects/1/2/' . $saved['id']];
				}

				return $saved;
			}//end saveObject()
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($register);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'document_schema' => 'document',
				'case_document_schema' => 'caseDocument',
				default => '',
			}
		);

		$result = (new CaseCaptureService(settingsService: $settings))->attachCapture(CaptureFiling::create(
			file: ['name' => 'foto.png', 'mimeType' => 'image/png', 'content' => 'Ynl0ZXM='],
			origin: ['caseId' => 'case-2'],
		));

		$this->assertSame('https://nc.example/index.php/apps/openregister/api/objects/1/2/generated-1', $result['document']['document']);
	}//end testTheLinkIsTheStoredDocumentsUri()

	/**
	 * A constatering ter plaatse is a photo and a voice note, and both land on the case.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testAVoiceNoteBecomesACaseDocument(): void {
		$result = $this->service->attachCapture(CaptureFiling::create(
			file: ['name' => 'constatering.ogg', 'mimeType' => 'audio/ogg', 'content' => base64_encode('bytes')],
			origin: ['caseId' => 'case-1', 'taskId' => null, 'author' => 'inspecteur'],
		));

		$this->assertTrue($result['ok']);
		$this->assertSame('case-1', $result['document']['case']);

		$documents = $this->register->all(schema: 'document');
		$this->assertCount(1, $documents);
		$this->assertSame('constatering.ogg', reset($documents)['fileName']);
		$this->assertSame('Spraaknotitie', reset($documents)['description']);
	}//end testAVoiceNoteBecomesACaseDocument()

	/**
	 * Both stored records carry every field, the same moment and the link between them.
	 *
	 * @return void
	 */
	public function testBothRecordsCarryEveryFieldAndTheLink(): void {
		$result = $this->service->attachCapture(CaptureFiling::create(
			file: ['name' => 'foto.jpg', 'mimeType' => 'image/jpeg', 'content' => 'Ynl0ZXM='],
			origin: ['caseId' => 'case-9', 'taskId' => 'task-1'],
		));

		$documents = $this->register->all(schema: 'document');
		$document = reset($documents);
		$this->assertSame(
			['foto.jpg', 'foto.jpg', 'image/jpeg', 'Ynl0ZXM=', '', 'Foto bij taak task-1'],
			[$document['title'], $document['fileName'], $document['format'], $document['content'], $document['author'], $document['description']]
		);
		$caseDocument = $result['document'];
		$this->assertSame((string)($document['id'] ?? ($document['uuid'] ?? '')), $caseDocument['document']);
		$this->assertSame(['foto.jpg', 'Foto bij taak task-1'], [$caseDocument['title'], $caseDocument['description']]);
		$this->assertSame($document['creationDate'], $caseDocument['registrationDate']);
		$this->assertSame(['ok', 'document'], array_keys($result));
	}//end testBothRecordsCarryEveryFieldAndTheLink()

	/**
	 * Without the document schemas the capture is refused with the configuration sentence, and nothing is stored.
	 *
	 * @return void
	 */
	public function testWithoutTheDocumentSchemasNothingIsStored(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->register);
		$settings->method('getConfigValue')->willReturn('');
		$service = new CaseCaptureService(settingsService: $settings);

		try {
			$service->attachCapture(CaptureFiling::create(file: ['name' => 'a.ogg', 'mimeType' => 'audio/ogg', 'content' => 'eA=='], origin: ['caseId' => 'case-1']));
			$this->fail('An unconfigured store must refuse.');
		} catch (\RuntimeException $e) {
			$this->assertSame('Document schema not configured', $e->getMessage());
		}

		$this->assertSame([], $this->register->all(schema: 'document'));
	}//end testWithoutTheDocumentSchemasNothingIsStored()

	/**
	 * A capture made for a task says which task, and still files on the case.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testACaptureOnATaskFollowsTheTaskOntoTheCase(): void {
		$result = $this->service->attachCapture(CaptureFiling::create(
			file: ['name' => 'scherm.webm', 'mimeType' => 'video/webm', 'content' => base64_encode('bytes')],
			origin: ['caseId' => 'case-1', 'taskId' => 'task-3', 'author' => 'anna'],
		));

		$this->assertTrue($result['ok']);
		$this->assertSame('case-1', $result['document']['case']);
		$this->assertStringContainsString('task-3', $result['document']['description']);
	}//end testACaptureOnATaskFollowsTheTaskOntoTheCase()

	/**
	 * What a recorder did not produce is not a capture, and is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testAPdfIsNotACapture(): void {
		$result = $this->service->attachCapture(CaptureFiling::create(
			file: ['name' => 'brief.pdf', 'mimeType' => 'application/pdf', 'content' => base64_encode('bytes')],
			origin: ['caseId' => 'case-1'],
		));

		$this->assertFalse($result['ok']);
		$this->assertSame(CaseCaptureService::REASON_NOT_A_CAPTURE, $result['reason']);
		$this->assertSame([], $this->register->all(schema: 'document'));
	}//end testAPdfIsNotACapture()

	/**
	 * A capture with no bytes is refused rather than filed empty.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testAnEmptyCaptureIsRefused(): void {
		$result = $this->service->attachCapture(CaptureFiling::create(
			file: ['name' => 'leeg.ogg', 'mimeType' => 'audio/ogg', 'content' => ''],
			origin: ['caseId' => 'case-1'],
		));

		$this->assertFalse($result['ok']);
		$this->assertSame(CaseCaptureService::REASON_EMPTY, $result['reason']);
	}//end testAnEmptyCaptureIsRefused()

	/**
	 * dossiq recognises what a platform recorder produces, and nothing else.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testOnlyRecorderOutputCountsAsACapture(): void {
		$this->assertTrue($this->service->isCapture(mimeType: 'audio/ogg'));
		$this->assertTrue($this->service->isCapture(mimeType: 'video/webm'));
		$this->assertTrue($this->service->isCapture(mimeType: 'image/jpeg'));
		$this->assertFalse($this->service->isCapture(mimeType: 'application/pdf'));
		$this->assertFalse($this->service->isCapture(mimeType: 'text/plain'));
	}//end testOnlyRecorderOutputCountsAsACapture()

}//end class
