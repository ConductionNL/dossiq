<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * EmailTemplateService edges: the mailbox status record, a missing template or
 * case, a failed deactivation, listing, and placeholders nothing answers.
 *
 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Email\EmailTemplateRepository;
use OCA\Dossiq\Service\EmailTemplateService;
use OCA\Dossiq\Service\IntegrationStatusService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Template CRUD and rendering edges.
 *
 * @spec openspec/changes/archive/2026-06-13-case-email-integration/tasks.md#T04
 */
#[CoversClass(\OCA\Dossiq\Service\EmailTemplateService::class)]
class EmailTemplateServiceCoverageTest extends TestCase {

	private EmailTemplateRepository&MockObject $repository;

	private LoggerInterface&MockObject $logger;

	private IntegrationStatusService&MockObject $status;

	private EmailTemplateService $service;

	/**
	 * Build the service over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->repository = $this->createMock(EmailTemplateRepository::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->status = $this->createMock(IntegrationStatusService::class);
		$this->service = new EmailTemplateService(
			repository: $this->repository,
			logger: $this->logger,
			integrationStatus: $this->status,
		);
	}//end setUp()

	/**
	 * The mailbox test result is recorded under the mailbox key.
	 *
	 * @return void
	 */
	public function testRecordMailboxStatusRecordsUnderMailbox(): void {
		$this->status->expects($this->once())->method('record')
			->with('mailbox', 'error', 'IMAP login refused')
			->willReturn(true);

		$this->service->recordMailboxStatus(status: 'error', message: 'IMAP login refused');
	}//end testRecordMailboxStatusRecordsUnderMailbox()

	/**
	 * Updating a template that does not exist is refused and writes nothing.
	 *
	 * @return void
	 */
	public function testUpdateOfMissingTemplateIsRefused(): void {
		$this->repository->method('findTemplate')->willReturn(null);
		$this->repository->expects($this->never())->method('saveTemplate');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Template not found');
		$this->service->updateTemplate(templateId: 'tpl-x', data: []);
	}//end testUpdateOfMissingTemplateIsRefused()

	/**
	 * A failed deactivation of the old version is logged and the new version still saved.
	 *
	 * @return void
	 */
	public function testFailedDeactivationIsLoggedAndNewVersionSaved(): void {
		$this->repository->method('findTemplate')->willReturn(
			['id' => 'tpl-1', 'caseType' => 'ct', 'name' => 'Oud', 'subject' => 'S', 'body' => 'B', 'version' => 3]
		);
		$saved = [];
		$this->repository->method('saveTemplate')->willReturnCallback(
			static function (array $payload) use (&$saved): array {
				if ($payload['isActive'] === false) {
					throw new RuntimeException('locked');
				}
				$saved[] = $payload;
				return $payload + ['id' => 'tpl-2'];
			}
		);
		$this->logger->expects($this->once())->method('warning')->with(
			'Could not deactivate previous email template version',
			['template' => 'tpl-1', 'error' => 'locked']
		);

		$result = $this->service->updateTemplate(templateId: 'tpl-1', data: ['name' => 'Nieuw']);

		$this->assertSame('tpl-2', $result['id']);
		$this->assertCount(1, $saved);
		$this->assertSame(4, $saved[0]['version']);
		$this->assertSame('Nieuw', $saved[0]['name']);
		$this->assertSame('tpl-1', $saved[0]['previousVersion']);
	}//end testFailedDeactivationIsLoggedAndNewVersionSaved()

	/**
	 * An update keeps the old version with its content and saves a new version one higher.
	 *
	 * @return void
	 */
	public function testUpdateKeepsTheOldVersionAndSavesTheNextOne(): void {
		$old = ['id' => 'tpl-1', 'caseType' => 'ct', 'name' => 'Ontvangstbevestiging', 'subject' => 'S', 'body' => 'Oud', 'version' => 1, 'isActive' => true];
		$this->repository->method('findTemplate')->willReturn($old);
		$saved = [];
		$this->repository->method('saveTemplate')->willReturnCallback(
			static function (array $payload) use (&$saved): array {
				$saved[] = $payload;
				return $payload + ['id' => 'tpl-' . count($saved)];
			}
		);

		$this->service->updateTemplate(templateId: 'tpl-1', data: ['body' => 'Nieuw']);

		$this->assertCount(2, $saved);
		$this->assertSame(['tpl-1', 'Oud', 1, false], [$saved[0]['id'], $saved[0]['body'], $saved[0]['version'], $saved[0]['isActive']]);
		$this->assertSame(['Nieuw', 2, true, 'tpl-1'], [$saved[1]['body'], $saved[1]['version'], $saved[1]['isActive'], $saved[1]['previousVersion']]);
	}//end testUpdateKeepsTheOldVersionAndSavesTheNextOne()

	/**
	 * Listing answers the repository's active templates for the case type.
	 *
	 * @return void
	 */
	public function testListTemplatesAnswersTheActiveOnes(): void {
		$rows = [['id' => 'tpl-1'], ['id' => 'tpl-2']];
		$this->repository->expects($this->once())->method('findActiveByCaseType')->with('ct-1')->willReturn($rows);

		$this->assertSame($rows, $this->service->listTemplates(caseTypeId: 'ct-1'));
	}//end testListTemplatesAnswersTheActiveOnes()

	/**
	 * A draft for a case that does not exist is refused.
	 *
	 * @return void
	 */
	public function testDraftForMissingCaseIsRefused(): void {
		$this->repository->method('findCase')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Case not found');
		$this->service->prefillDraft(caseId: 'c-x', templateId: 'blank');
	}//end testDraftForMissingCaseIsRefused()

	/**
	 * A placeholder nothing answers stays in the text and is reported once.
	 *
	 * @return void
	 */
	public function testUnknownPlaceholderStaysAndIsReportedOnce(): void {
		$this->repository->method('findTemplate')->willReturn(
			['subject' => 'Zaak {{zaakNummer}} {{onbekend}}', 'body' => 'Beste {{ onbekend }}, {{behandelaar}}']
		);
		$this->repository->method('findCase')->willReturn(['identifier' => 'Z-7', 'assignee' => 'jan']);

		$draft = $this->service->prefillDraft(caseId: 'c1', templateId: 'tpl-1');

		$this->assertSame('Zaak Z-7 {{onbekend}}', $draft['subject']);
		$this->assertSame('Beste {{ onbekend }}, jan', $draft['body']);
		$this->assertSame(['onbekend'], $draft['unresolved']);
	}//end testUnknownPlaceholderStaysAndIsReportedOnce()

	/**
	 * A template stored with the old placeholder name renders the assignee and leaves no placeholder behind.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 *
	 * @return void
	 */
	public function testATemplateStoredBeforeTheRenameRendersWithNoPlaceholderLeft(): void {
		$this->repository->method('findTemplate')->willReturn(
			['subject' => 'Zaak {{zaakNummer}}', 'body' => 'Uw behandelaar is {{behandelaar}}.']
		);
		$this->repository->method('findCase')->willReturn(['identifier' => 'Z-7', 'assignee' => 'jan']);

		$draft = $this->service->prefillDraft(caseId: 'c1', templateId: 'tpl-1');

		$this->assertSame('Uw behandelaar is jan.', $draft['body']);
		$this->assertStringNotContainsString('{{', $draft['subject'] . $draft['body']);
		$this->assertSame([], $draft['unresolved']);
	}//end testATemplateStoredBeforeTheRenameRendersWithNoPlaceholderLeft()
}//end class
