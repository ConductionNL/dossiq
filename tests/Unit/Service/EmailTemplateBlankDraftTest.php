<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * EmailTemplateService::prefillDraft for the E-mail tab's empty draft and the
 * recipient it carries: `blank` is no template (it was refused as "Template
 * not found", so Blank draft and Write mail failed), and `to` is the case's
 * contact address.
 *
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/case-email-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Email\EmailTemplateRepository;
use OCA\Dossiq\Service\EmailTemplateService;
use OCA\Dossiq\Service\IntegrationStatusService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The empty draft and the draft's recipient.
 *
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/case-email-integration/spec.md
 */
class EmailTemplateBlankDraftTest extends TestCase {

	/**
	 * A service whose repository holds one case and one template.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return EmailTemplateService
	 */
	private function service(array $case): EmailTemplateService {
		$repository = $this->createMock(EmailTemplateRepository::class);
		$repository->method('findCase')->willReturn($case);
		$repository->method('findTemplate')->willReturnCallback(
			static fn (string $id): ?array => ($id === 'tpl-1' ? ['subject' => 'Zaak {{zaakNummer}}', 'body' => 'Beste {{contactNaam}}'] : null)
		);

		return new EmailTemplateService(
			repository: $repository,
			logger: new NullLogger(),
			integrationStatus: $this->createMock(IntegrationStatusService::class),
		);
	}//end service()

	/**
	 * The blank id is the empty draft, addressed to the case's contact.
	 *
	 * @return void
	 */
	public function testBlankIsTheEmptyDraft(): void {
		$draft = $this->service(['identifier' => 'Z-1', 'contactEmail' => 'burger@example.test'])->prefillDraft(caseId: 'c1', templateId: 'blank');

		$this->assertSame('', $draft['subject']);
		$this->assertSame('', $draft['body']);
		$this->assertSame([], $draft['unresolved']);
		$this->assertSame('burger@example.test', $draft['to']);
	}//end testBlankIsTheEmptyDraft()

	/**
	 * A template draft renders and carries the contact address too.
	 *
	 * @return void
	 */
	public function testATemplateDraftCarriesTheContact(): void {
		$draft = $this->service(['identifier' => 'Z-1', 'contact' => ['name' => 'Sanne', 'email' => 'sanne@example.test']])->prefillDraft(caseId: 'c1', templateId: 'tpl-1');

		$this->assertSame('Zaak Z-1', $draft['subject']);
		$this->assertSame('Beste Sanne', $draft['body']);
		$this->assertSame('sanne@example.test', $draft['to']);
	}//end testATemplateDraftCarriesTheContact()

	/**
	 * An unknown template is still refused.
	 *
	 * @return void
	 */
	public function testAnUnknownTemplateIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->service(['identifier' => 'Z-1'])->prefillDraft(caseId: 'c1', templateId: 'nope');
	}//end testAnUnknownTemplateIsRefused()

	/**
	 * A final case drafts nothing, blank or not.
	 *
	 * @return void
	 */
	public function testAFinalCaseDraftsNoBlank(): void {
		$this->expectException(RuntimeException::class);
		$this->service(['identifier' => 'Z-1', '_isFinal' => true])->prefillDraft(caseId: 'c1', templateId: 'blank');
	}//end testAFinalCaseDraftsNoBlank()
}//end class
