<?php

/**
 * DisclosureDocumentAssessmentService saveRedaction coverage tests.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/document-redaction/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\DisclosureDocumentAssessmentService;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A checked redaction is written onto the existing assessment, with its redacted copy when named.
 *
 * @covers \OCA\Dossiq\Service\DisclosureDocumentAssessmentService
 * @uses   \OCA\Dossiq\Service\AssessmentBatchTarget
 * @uses   \OCA\Dossiq\Service\Assessment\PartlyPublicRows
 * @uses   \OCA\Dossiq\Disclosure\DisclosureRefusalGrounds
 * @uses   \OCA\Dossiq\Review\OutstandingDocuments
 * @uses   \OCA\Dossiq\Review\DisclosureAssessmentValidator
 * @uses   \OCA\Dossiq\Review\DocumentRelevance
 * @uses   \OCA\Dossiq\Review\PagesSeen
 * @uses   \OCA\Dossiq\Service\DisclosureAssessmentLocation
 * @uses   \OCA\Dossiq\Review\CaseDocumentScope
 * @uses   \OCA\Dossiq\Service\Assessment\AssessmentBatchWriter
 * @uses   \OCA\Dossiq\Service\Assessment\AssessmentRecords
 * @uses   \OCA\Dossiq\Service\DossierCompiler
 * @uses   \OCA\Dossiq\Service\Support\ObjectSearch
 */
class DisclosureDocumentAssessmentServiceCoverageTest extends TestCase {

	/**
	 * The patches written.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $patches = [];

	/**
	 * The service over a store holding one assessment of doc-1 in case-1.
	 *
	 * @return DisclosureDocumentAssessmentService
	 */
	private function service(): DisclosureDocumentAssessmentService {
		$store = new class($this->patches) {
			/**
			 * Constructor.
			 *
			 * @param array<int, array{0: string, 1: array<string, mixed>}> $patches The patches written.
			 */
			public function __construct(private array &$patches) {
			}//end __construct()

			/**
			 * Search.
			 *
			 * @param string               $register      The register.
			 * @param string               $schema        The schema.
			 * @param array<string, mixed> $filters       The filters.
			 * @param boolean              $_rbac         RBAC.
			 * @param boolean              $_multitenancy Multitenancy.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
				return [['id' => 'assessment-1', 'caseRef' => 'case-1', 'documentRef' => 'doc-1', 'classification' => 'deels_openbaar']];
			}//end searchObjectsBySlug()

			/**
			 * Patch.
			 *
			 * @param ObjectPatch $patch The patch.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch): array {
				$this->patches[] = [$patch->objectId, $patch->data];
				return ['id' => $patch->objectId] + $patch->data;
			}//end patchObject()
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'woo_assessment_schema' => 'wooAssessment'][$key] ?? $default)
		);

		return new DisclosureDocumentAssessmentService(
			settingsService: $settings,
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end service()

	/**
	 * A redaction with its redacted copy writes both.
	 *
	 * @return void
	 */
	public function testRedactionWithItsCopyWritesBoth(): void {
		$saved = $this->service()->saveRedaction(
			caseId: 'case-1',
			documentRef: 'doc-1',
			redaction: ['checkedBy' => 'officer'],
			redactedDocumentRef: 'doc-1-redacted'
		);

		$changes = ['redaction' => ['checkedBy' => 'officer'], 'redactedDocumentRef' => 'doc-1-redacted'];
		$this->assertSame(expected: [['assessment-1', $changes]], actual: $this->patches);
		$this->assertSame(expected: ['id' => 'assessment-1'] + $changes, actual: $saved);
	}//end testRedactionWithItsCopyWritesBoth()

	/**
	 * A redaction without a copy leaves the redacted copy as it is.
	 *
	 * @return void
	 */
	public function testRedactionWithoutCopyLeavesTheCopyAlone(): void {
		$this->service()->saveRedaction(caseId: 'case-1', documentRef: 'doc-1', redaction: ['checkedBy' => 'officer']);

		$this->assertSame(expected: [['assessment-1', ['redaction' => ['checkedBy' => 'officer']]]], actual: $this->patches);
	}//end testRedactionWithoutCopyLeavesTheCopyAlone()
}//end class
