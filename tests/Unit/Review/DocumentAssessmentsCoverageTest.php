<?php

/**
 * DocumentAssessments saveRedaction coverage tests.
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

namespace OCA\Dossiq\Tests\Unit\Review;

use OCA\Dossiq\Review\DocumentAssessments;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A checked redaction is written onto the existing assessment, with its redacted copy when named.
 */
#[CoversClass(\OCA\Dossiq\Review\DocumentAssessments::class)]
#[UsesClass(\OCA\Dossiq\Service\AssessmentBatchTarget::class)]
#[UsesClass(\OCA\Dossiq\Service\Assessment\PartlyPublicRows::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureRefusalGrounds::class)]
#[UsesClass(\OCA\Dossiq\Review\OutstandingDocuments::class)]
#[UsesClass(\OCA\Dossiq\Review\DisclosureAssessmentValidator::class)]
#[UsesClass(\OCA\Dossiq\Review\DocumentRelevance::class)]
#[UsesClass(\OCA\Dossiq\Review\PagesSeen::class)]
#[UsesClass(\OCA\Dossiq\Service\DisclosureAssessmentLocation::class)]
#[UsesClass(\OCA\Dossiq\Review\CaseDocumentScope::class)]
#[UsesClass(\OCA\Dossiq\Service\Assessment\AssessmentBatchWriter::class)]
#[UsesClass(\OCA\Dossiq\Service\Assessment\AssessmentRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\DossierCompiler::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class DocumentAssessmentsCoverageTest extends TestCase {

	/**
	 * The patches written.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $patches = [];

	/**
	 * The service over a store holding one assessment of doc-1 in case-1.
	 *
	 * @return DocumentAssessments
	 */
	private function service(): DocumentAssessments {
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

		return new DocumentAssessments(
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
