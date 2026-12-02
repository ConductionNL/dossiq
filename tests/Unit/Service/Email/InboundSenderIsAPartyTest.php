<?php

/**
 * A filed message names the party it came from, not just the address.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/document-correspondents/specs/document-zaakdossier/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\EmailArchivalService;
use OCA\Dossiq\Service\Email\InboundMessageDocument;
use OCA\Dossiq\Service\People\PersonLinkReader;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\CaseDocuments\CorrespondentWriter;
use OCA\Dossiq\Service\CaseDocuments\DocumentCorrespondents;
use OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore;
use OCA\Dossiq\Service\CaseDocuments\DocumentListingLabels;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * @covers \OCA\Dossiq\Service\EmailArchivalService
 * @uses \OCA\Dossiq\Service\CaseDocuments\CorrespondentWriter
 * @uses \OCA\Dossiq\Service\CaseDocuments\DocumentListingLabels
 * @uses \OCA\Dossiq\Service\CaseDocuments\DocumentCorrespondents
 * @uses \OCA\Dossiq\Service\CaseDocuments\CasePartyIndex
 * @uses \OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore
 * @uses \OCA\Dossiq\Service\Custody\DossierRegister
 */
class InboundSenderIsAPartyTest extends TestCase {
	private const PARTIES = [
		['partyUuid' => 'party-jan', 'displayName' => 'Jan Jansen', 'email' => 'jan@example.org'],
	];

	/** @var object The stub object service, recording what was filed. */
	private object $objects;

	/** @var EmailArchivalService The service under test. */
	private EmailArchivalService $archival;

	/** @var string The informatieobject id the message document answers. */
	private string $filedId = 'info-1';

	/** @var array<int, array{caseId: string, sender: string}> Every filing of a message source. */
	private array $filings = [];

	/**
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new class {
			/** @var array<int, array<string, mixed>> Every object saved. */
			public array $saves = [];

			/**
			 * @param array<string, mixed> $object The object.
			 * @param string|int|null $register The register.
			 * @param string|int|null $schema The schema.
			 * @param string|null $uuid The uuid.
			 *
			 * @return array<string, mixed> The saved object.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->saves[] = $object;
				return ['id' => 'archival-' . count($this->saves)] + $object;
			}

			/**
			 * @param string $register The register.
			 * @param string $schema The schema.
			 * @param array<string, mixed> $filters The filters.
			 *
			 * @return array<int, array<string, mixed>> Nothing is stored yet.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters): array {
				return [];
			}
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => [
				'register' => 'dossiq',
				'case_document_schema' => 'caseDocument',
			][$key] ?? $default
		);

		$people = $this->createMock(originalClassName: PersonLinkReader::class);
		$people->method('peopleOn')->willReturnCallback(
			static function (string $caseId): array {
				if ($caseId === 'case-1') {
					return self::PARTIES;
				}

				return [];
			}
		);

		$message = $this->createMock(originalClassName: InboundMessageDocument::class);
		$message->method('file')->willReturnCallback(
			function (string $caseId, array $metadata, string $sender): string {
				$this->filings[] = ['caseId' => $caseId, 'sender' => $sender];
				return $this->filedId;
			}
		);

		$this->archival = new EmailArchivalService(
			settingsService: $settings,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			correspondents: new CorrespondentWriter(
				rules: new DocumentCorrespondents(),
				people: $people,
				settingsService: $settings,
				store: new DocumentRecordStore(settingsService: $settings),
				labels: new DocumentListingLabels(settingsService: $settings),
			),
			message: $message,
		);
	}//end setUp()

	/**
	 * A message from an address a party of the case holds names that party,
	 * whatever the header's casing and display name.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/document-correspondents/specs/document-zaakdossier/spec.md#requirement-req-zak-013-the-writers-set-the-correspondent-not-the-person
	 */
	public function testAFiledMessageNamesThePartyItCameFrom(): void {
		$this->archival->archiveLinkedEmail(
			caseId: 'case-1',
			metadata: ['from' => 'JAN@example.org', 'subject' => 'Aanvulling'],
		);

		$filed = $this->objects->saves[0];
		$this->assertSame(expected: 'party-jan', actual: $filed['sender']);
		$this->assertSame(expected: 'incoming', actual: $filed['direction']);
		// The raw address stays: it is what the message actually said, and
		// the party is what somebody can open.
		$this->assertSame(expected: 'JAN@example.org', actual: $filed['from']);
	}//end testAFiledMessageNamesThePartyItCameFrom()

	/**
	 * 🔴 An address nobody on the case holds leaves the sender empty. The
	 * intake does NOT create a party for every stranger who mails the case,
	 * which is how a People tab fills up with one row per newsletter.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/document-correspondents/specs/document-zaakdossier/spec.md#requirement-req-zak-013-the-writers-set-the-correspondent-not-the-person
	 */
	public function testAnAddressNobodyHoldsLeavesTheSenderEmpty(): void {
		$this->archival->archiveLinkedEmail(
			caseId: 'case-1',
			metadata: ['from' => 'nieuwsbrief@example.com'],
		);

		$this->assertSame(expected: '', actual: $this->objects->saves[0]['sender']);
		$this->assertSame(expected: 'incoming', actual: $this->objects->saves[0]['direction']);
	}//end testAnAddressNobodyHoldsLeavesTheSenderEmpty()

	/**
	 * The parties of another case are not this case's correspondents.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/document-correspondents/specs/document-zaakdossier/spec.md#requirement-req-zak-011-a-document-names-its-sender-and-its-recipients-and-both-are-parties
	 */
	public function testThePartiesOfAnotherCaseDoNotAnswer(): void {
		$this->archival->archiveLinkedEmail(
			caseId: 'case-other',
			metadata: ['from' => 'jan@example.org'],
		);

		$this->assertSame(expected: '', actual: $this->objects->saves[0]['sender']);
	}//end testThePartiesOfAnotherCaseDoNotAnswer()

	/**
	 * The join links the message the intake filed as its document, which the
	 * `caseDocument` schema requires, and the message is filed as its sender.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
	 */
	public function testTheJoinLinksTheFiledMessage(): void {
		$result = $this->archival->archiveLinkedEmail(
			caseId: 'case-1',
			metadata: ['from' => 'jan@example.org', 'subject' => 'Aanvulling', 'source' => 'Subject: Aanvulling'],
		);

		$this->assertSame(expected: [['caseId' => 'case-1', 'sender' => 'party-jan']], actual: $this->filings);
		$this->assertSame(expected: 'info-1', actual: $this->objects->saves[0]['document']);
		$this->assertSame(expected: 'case-1', actual: $this->objects->saves[0]['case']);
		$this->assertSame(expected: 'pending', actual: $result['pdfStatus']);
	}//end testTheJoinLinksTheFiledMessage()

	/**
	 * 🔴 A message with nothing to file writes no join: a row without its
	 * document is what the schema refused, every time, for every message.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
	 */
	public function testAMessageWithNothingToFileWritesNoJoin(): void {
		$this->filedId = '';

		$result = $this->archival->archiveLinkedEmail(
			caseId: 'case-1',
			metadata: ['from' => 'jan@example.org', 'subject' => 'Aanvulling'],
		);

		$this->assertSame(expected: [], actual: $this->objects->saves);
		$this->assertSame(expected: 'skipped', actual: $result['pdfStatus']);
	}//end testAMessageWithNothingToFileWritesNoJoin()
}//end class
