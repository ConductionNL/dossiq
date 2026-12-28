<?php

/**
 * CaseDocumentGenerationService refusal tests.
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
 * @spec openspec/specs/document-zaakdossier/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseDocumentGenerationService;
use OCA\Dossiq\Service\CaseDocuments\GeneratedDocumentFiler;
use OCA\Dossiq\Service\DocumentTemplating;
use OCA\Dossiq\Service\Flow\RetiredTemplateSyntax;
use OCA\Dossiq\Service\Flow\UnmappableStep;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TemplateLibraryService;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A filinq letter for a missing case, and a library template the syntax cannot map, are refused.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseDocumentGenerationService::class)]
#[UsesClass(\OCA\Dossiq\Service\DocumentTemplating::class)]
#[UsesClass(\OCA\Dossiq\Service\Actions\ActionResult::class)]
#[UsesClass(\OCA\Dossiq\Service\GeneratedDocumentRun::class)]
class CaseDocumentGenerationServiceCoverageTest extends TestCase {

	/**
	 * The service over a case store and a template library.
	 *
	 * @param array<string, mixed>|null $case     The case, or null when it is gone.
	 * @param array<string, mixed>|null $template The library template.
	 * @param RetiredTemplateSyntax     $syntax   The template syntax.
	 *
	 * @return CaseDocumentGenerationService The service.
	 */
	private function service(?array $case, ?array $template, RetiredTemplateSyntax $syntax): CaseDocumentGenerationService {
		$cases = $this->createMock(originalClassName: CaseStatusStore::class);
		$cases->method('loadCase')->willReturn($case);
		$templates = $this->createMock(originalClassName: TemplateLibraryService::class);
		$templates->method('loadTemplate')->willReturn($template);
		$events = $this->createMock(originalClassName: IEventDispatcher::class);
		$events->expects($this->never())->method('dispatchTyped');

		return new CaseDocumentGenerationService(
			cases: $cases,
			templating: new DocumentTemplating(
				templates: $templates,
				filer: $this->createMock(originalClassName: GeneratedDocumentFiler::class),
				syntax: $syntax
			),
			settingsService: $this->createMock(originalClassName: SettingsService::class),
			events: $events,
			l10n: $this->createMock(originalClassName: IL10N::class),
		);
	}//end service()

	/**
	 * A filinq letter for a case that is gone is refused as case_not_found.
	 *
	 * @return void
	 */
	public function testAFilinqLetterForAMissingCaseIsRefused(): void {
		$result = $this->service(case: null, template: null, syntax: $this->createMock(originalClassName: RetiredTemplateSyntax::class))
			->generateFromFilinqSlug(caseId: 'case-1', template: ['slug' => 'brief', 'namespace' => 'dossiq'], data: []);

		self::assertFalse(condition: $result->succeeded);
		self::assertSame(expected: 'case_not_found', actual: $result->error);
	}//end testAFilinqLetterForAMissingCaseIsRefused()

	/**
	 * A template the syntax cannot map is refused with the reason.
	 *
	 * @return void
	 */
	public function testAnUnmappableTemplateIsRefused(): void {
		$syntax = $this->createMock(originalClassName: RetiredTemplateSyntax::class);
		$syntax->expects($this->once())->method('forDocument')->with('Beste aanvrager', 'template')
			->willThrowException(new UnmappableStep(message: 'loops are not supported'));

		$template = ['name' => 'Brief', 'body' => 'Beste aanvrager', 'documentType' => 'brief'];
		$result   = $this->service(case: ['id' => 'case-1'], template: $template, syntax: $syntax)->generate(caseId: 'case-1', templateId: 'tpl-1');

		self::assertFalse(condition: $result->succeeded);
		self::assertSame(expected: 'template_not_supported: loops are not supported', actual: $result->error);
	}//end testAnUnmappableTemplateIsRefused()
}//end class
