<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The writer's OpenRegister calls, against a stub object service that records
 * every dispatch row it was asked to store.
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\People\PersonLinkReader;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\CaseDocuments\CorrespondentWriter;
use OCA\Dossiq\Service\CaseDocuments\DocumentCorrespondents;
use OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore;
use OCA\Dossiq\Service\CaseDocuments\DocumentListingLabels;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

class CorrespondentWriterTest extends TestCase {
	private const CONFIG = [
		'register' => 'dossiq',
		'dispatch_schema' => 'dispatch',
		'dossier_zaakinformatieobject_schema' => 'zaakinformatieobject',
	];

	private const PARTIES = [
		['partyUuid' => 'party-jan', 'displayName' => 'Jan Jansen', 'email' => 'jan@example.org'],
		['partyUuid' => 'party-council', 'displayName' => 'Gemeente Utrecht', 'email' => ''],
	];

	/** @var object The stub object service. */
	private object $objects;

	/** @var PersonLinkReader&MockObject The parties reader. */
	private PersonLinkReader&MockObject $people;

	/** @var CorrespondentWriter The writer under test. */
	private CorrespondentWriter $writer;

	/**
	 * A writer over a stub object service and a case with two parties.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new class {
			/** @var array<int, array<string, mixed>> Every dispatch row stored. */
			public array $saves = [];

			/** @var array<int, array<string, mixed>> The rows a search answers. */
			public array $answers = [];

			/**
			 * @param string $register The register slug.
			 * @param string $schema The schema slug.
			 * @param array<string, mixed> $filters The filters.
			 *
			 * @return array<int, array<string, mixed>> The matching rows.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters): array {
				$fields = array_filter(
					$filters,
					static fn (string $key): bool => str_starts_with($key, '_') === false,
					ARRAY_FILTER_USE_KEY
				);

				return array_values(array_filter(
					$this->answers,
					static function (array $row) use ($fields): bool {
						foreach ($fields as $key => $value) {
							if (($row[$key] ?? null) !== $value) {
								return false;
							}
						}

						return true;
					}
				));
			}

			/**
			 * @param array<string, mixed> $object The object.
			 * @param string|int|null $register The register.
			 * @param string|int|null $schema The schema.
			 * @param string|null $uuid The uuid on an update.
			 *
			 * @return array<string, mixed> The saved row.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->saves[] = $object;
				$this->answers[] = $object;
				return ['id' => 'dispatch-' . count($this->saves)] + $object;
			}
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (self::CONFIG[$key] ?? $default)
		);

		$this->people = $this->createMock(originalClassName: PersonLinkReader::class);
		$this->people->method('peopleOn')->willReturn(self::PARTIES);

		$this->writer = new CorrespondentWriter(
			rules: new DocumentCorrespondents(),
			people: $this->people,
			settingsService: $settings,
			store: new DocumentRecordStore(settingsService: $settings),
			labels: new DocumentListingLabels(settingsService: $settings),
		);
	}//end setUp()

	/**
	 * Two addressees give two rows, each naming one party in the addressee
	 * role, on this document and this case, with the date of the send.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-014-a-dispatch-record-is-written-per-correspondent
	 */
	public function testTwoAddresseesGiveTwoDispatchRows(): void {
		$written = $this->writer->recordDispatches(
			caseId: 'case-1',
			documentId: 'doc-1',
			correspondents: ['sender' => '', 'recipients' => ['party-jan', 'party-council']],
		);

		$this->assertSame(expected: 2, actual: $written);
		$this->assertCount(expectedCount: 2, haystack: $this->objects->saves);
		foreach ($this->objects->saves as $row) {
			$this->assertSame(expected: 'doc-1', actual: $row['document']);
			$this->assertSame(expected: 'case-1', actual: $row['case']);
			$this->assertSame(expected: 'geadresseerde', actual: $row['relationshipType']);
			$this->assertSame(expected: date('Y-m-d'), actual: $row['sendDate']);
			$this->assertArrayNotHasKey(key: 'receiveDate', array: $row);
			// 🔴 The field this change exists to stop being written.
			$this->assertArrayNotHasKey(key: 'contactPersonName', array: $row);
		}

		$this->assertSame(
			expected: ['party-jan', 'party-council'],
			actual: array_column($this->objects->saves, 'involvedParty'),
		);
	}//end testTwoAddresseesGiveTwoDispatchRows()

	/**
	 * A sender gives a row in the sender role, with a receive date and no
	 * send date: only one of the two acts happened.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-014-a-dispatch-record-is-written-per-correspondent
	 */
	public function testASenderGivesARowWithAReceiveDateAndNoSendDate(): void {
		$this->writer->recordDispatches(
			caseId: 'case-1',
			documentId: 'doc-2',
			correspondents: ['sender' => 'party-jan', 'recipients' => []],
		);

		$this->assertCount(expectedCount: 1, haystack: $this->objects->saves);
		$row = $this->objects->saves[0];
		$this->assertSame(expected: 'afzender', actual: $row['relationshipType']);
		$this->assertSame(expected: date('Y-m-d'), actual: $row['receiveDate']);
		$this->assertArrayNotHasKey(key: 'sendDate', array: $row);
	}//end testASenderGivesARowWithAReceiveDateAndNoSendDate()

	/**
	 * Saving the same document twice is a correction, not a second send.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-014-a-dispatch-record-is-written-per-correspondent
	 */
	public function testTheSameCorrespondentIsNotRecordedTwice(): void {
		$first = $this->writer->recordDispatches(
			caseId: 'case-1',
			documentId: 'doc-3',
			correspondents: ['sender' => '', 'recipients' => ['party-jan']],
		);
		$second = $this->writer->recordDispatches(
			caseId: 'case-1',
			documentId: 'doc-3',
			correspondents: ['sender' => '', 'recipients' => ['party-jan']],
		);

		$this->assertSame(expected: 1, actual: $first);
		$this->assertSame(expected: 0, actual: $second);
		$this->assertCount(expectedCount: 1, haystack: $this->objects->saves);
	}//end testTheSameCorrespondentIsNotRecordedTwice()

	/**
	 * A document with no correspondents writes nothing at all.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-014-a-dispatch-record-is-written-per-correspondent
	 */
	public function testNoCorrespondentsWritesNothing(): void {
		$this->assertSame(
			expected: 0,
			actual: $this->writer->recordDispatches(
				caseId: 'case-1',
				documentId: 'doc-4',
				correspondents: ['sender' => '', 'recipients' => []],
			),
		);
		$this->assertSame(
			expected: 0,
			actual: $this->writer->recordDispatches(
				caseId: 'case-1',
				documentId: '',
				correspondents: ['sender' => 'party-jan', 'recipients' => []],
			),
		);
		$this->assertSame(expected: [], actual: $this->objects->saves);
	}//end testNoCorrespondentsWritesNothing()

	/**
	 * An edit naming neither sender nor recipients changes nothing and records nothing.
	 *
	 * @return void
	 */
	public function testAnEditNamingNoCorrespondentIsIgnored(): void {
		$this->assertSame([], $this->writer->applyEdit('doc-1', ['sender' => 'party-jan'], ['title' => 'Nieuw'], 'uitgaand'));
		$this->assertSame([], $this->objects->saves);
	}//end testAnEditNamingNoCorrespondentIsIgnored()

	/**
	 * An edit of only the recipients keeps the stored sender, resolves both
	 * against the parties of the case the document is filed on, and records
	 * the dispatches on that case.
	 *
	 * @return void
	 */
	public function testAnEditResolvesAgainstTheDocumentsCase(): void {
		$this->objects->answers[] = ['informatieobject' => 'doc-1', 'case' => ''];
		$this->objects->answers[] = ['informatieobject' => 'doc-1', 'case' => ' case-1 '];

		$patch = $this->writer->applyEdit(
			'doc-1',
			['sender' => 'party-jan', 'recipients' => []],
			['recipients' => ['party-council']],
			'inkomend'
		);

		$this->assertSame(['sender' => 'party-jan', 'recipients' => ['party-council']], $patch);
		$this->assertSame(['case-1', 'case-1'], array_column($this->objects->saves, 'case'));
		$this->assertSame(['party-jan', 'party-council'], array_column($this->objects->saves, 'involvedParty'));
	}//end testAnEditResolvesAgainstTheDocumentsCase()

	/**
	 * A new sender replaces the stored one and the stored recipients stay.
	 *
	 * @return void
	 */
	public function testAnEditOfTheSenderKeepsTheRecipients(): void {
		$this->objects->answers[] = ['informatieobject' => 'doc-3', 'case' => 'case-1'];

		$patch = $this->writer->applyEdit(
			'doc-3',
			['sender' => 'party-council', 'recipients' => ['party-jan']],
			['sender' => 'party-jan'],
			'inkomend'
		);

		$this->assertSame(['sender' => 'party-jan', 'recipients' => ['party-jan']], $patch);
	}//end testAnEditOfTheSenderKeepsTheRecipients()

	/**
	 * The writer resolves against the case's own parties, so a typed name is
	 * dropped here too and the mail intake's address finds its party.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-013-the-writers-set-the-correspondent-not-the-person
	 */
	public function testTheWriterResolvesAgainstTheCasesOwnParties(): void {
		$resolved = $this->writer->resolveFor(
			caseId: 'case-1',
			sender: 'Jan Jansen',
			recipients: ['party-council'],
			direction: DocumentCorrespondents::DIRECTION_INTERNAL,
		);
		$this->assertSame(expected: '', actual: $resolved['sender']);
		$this->assertSame(expected: ['party-council'], actual: $resolved['recipients']);

		$this->assertSame(
			expected: 'party-jan',
			actual: $this->writer->partyHolding(caseId: 'case-1', address: 'Jan@example.org'),
		);
		$this->assertSame(
			expected: '',
			actual: $this->writer->partyHolding(caseId: 'case-1', address: '   '),
		);
	}//end testTheWriterResolvesAgainstTheCasesOwnParties()

	/**
	 * A listing carries the names and can be narrowed to one party.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-015-the-correspondents-are-on-screen-and-can-be-filtered
	 */
	public function testAListingIsNamedAndCanBeNarrowedToOneParty(): void {
		$documents = [
			['id' => 'doc-a', 'sender' => '', 'recipients' => ['party-council']],
			['id' => 'doc-b', 'sender' => 'party-jan', 'recipients' => []],
		];

		$all = $this->writer->describeAll(caseId: 'case-1', documents: $documents);
		$this->assertCount(expectedCount: 2, haystack: $all);
		$this->assertSame(expected: ['Gemeente Utrecht'], actual: $all[0]['recipientNames']);
		$this->assertSame(expected: 'Jan Jansen', actual: $all[1]['senderName']);

		$narrowed = $this->writer->describeAll(
			caseId: 'case-1',
			documents: $documents,
			correspondent: 'party-jan',
		);
		$this->assertSame(expected: ['doc-b'], actual: array_column($narrowed, 'id'));
	}//end testAListingIsNamedAndCanBeNarrowedToOneParty()

	/**
	 * The parties are read ONCE for a listing, not once per document. Forty
	 * letters must not make forty identical reads to draw one column.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-015-the-correspondents-are-on-screen-and-can-be-filtered
	 */
	public function testTheListingReadsThePartiesOnce(): void {
		$people = $this->createMock(originalClassName: PersonLinkReader::class);
		$people->expects($this->once())->method('peopleOn')->willReturn(self::PARTIES);

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (self::CONFIG[$key] ?? $default)
		);

		$writer = new CorrespondentWriter(
			rules: new DocumentCorrespondents(),
			people: $people,
			settingsService: $settings,
			store: new DocumentRecordStore(settingsService: $settings),
			labels: new DocumentListingLabels(settingsService: $settings),
		);

		$writer->describeAll(
			caseId: 'case-1',
			documents: [
				['id' => 'doc-a', 'sender' => 'party-jan'],
				['id' => 'doc-b', 'sender' => 'party-council'],
				['id' => 'doc-c', 'sender' => 'party-jan'],
			],
		);
	}//end testTheListingReadsThePartiesOnce()

	/**
	 * A letter goes to the addressee when the case names one, and to the
	 * requester only when it does not. The roles are not merged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-013-the-writers-set-the-correspondent-not-the-person
	 */
	public function testTheFirstRoleThatAnswersWinsAndTheRolesAreNotMerged(): void {
		$people = $this->createMock(originalClassName: PersonLinkReader::class);
		$people->method('peopleOn')->willReturn([
			['partyUuid' => 'party-jan', 'role' => 'aanvrager'],
			['partyUuid' => 'party-council', 'role' => 'geadresseerde'],
		]);

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (self::CONFIG[$key] ?? $default)
		);

		$writer = new CorrespondentWriter(
			rules: new DocumentCorrespondents(),
			people: $people,
			settingsService: $settings,
			store: new DocumentRecordStore(settingsService: $settings),
			labels: new DocumentListingLabels(settingsService: $settings),
		);

		$this->assertSame(
			expected: ['party-council'],
			actual: $writer->addressedParties(caseId: 'case-1', roles: ['geadresseerde', 'aanvrager']),
		);
		$this->assertSame(
			expected: ['party-jan'],
			actual: $writer->addressedParties(caseId: 'case-1', roles: ['aanvrager']),
		);
		$this->assertSame(
			expected: [],
			actual: $writer->addressedParties(caseId: 'case-1', roles: ['belanghebbende']),
		);
	}//end testTheFirstRoleThatAnswersWinsAndTheRolesAreNotMerged()

	/**
	 * A party linked twice in the same role is addressed once, in the order
	 * first linked, and a link without an identifier is left out.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-013-the-writers-set-the-correspondent-not-the-person
	 */
	public function testAPartyLinkedTwiceInOneRoleIsAddressedOnce(): void {
		$people = $this->createMock(originalClassName: PersonLinkReader::class);
		$people->method('peopleOn')->willReturn([
			['partyUuid' => 'party-council', 'role' => 'geadresseerde'],
			['role' => 'geadresseerde'],
			['partyUuid' => 'party-board', 'role' => 'geadresseerde'],
			['partyUuid' => 'party-council', 'role' => 'geadresseerde'],
		]);

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (self::CONFIG[$key] ?? $default)
		);

		$writer = new CorrespondentWriter(
			rules: new DocumentCorrespondents(),
			people: $people,
			settingsService: $settings,
			store: new DocumentRecordStore(settingsService: $settings),
			labels: new DocumentListingLabels(settingsService: $settings),
		);

		$this->assertSame(
			expected: ['party-council', 'party-board'],
			actual: $writer->addressedParties(caseId: 'case-1', roles: ['geadresseerde']),
		);
	}//end testAPartyLinkedTwiceInOneRoleIsAddressedOnce()

	/**
	 * A writer whose parties reader must never be asked, over the given settings.
	 *
	 * @param SettingsService&MockObject $settings The settings.
	 *
	 * @return CorrespondentWriter
	 */
	private function writerWithoutPartyReads(SettingsService&MockObject $settings): CorrespondentWriter {
		$people = $this->createMock(originalClassName: PersonLinkReader::class);
		$people->expects($this->never())->method('peopleOn');

		return new CorrespondentWriter(
			rules: new DocumentCorrespondents(),
			people: $people,
			settingsService: $settings,
			store: new DocumentRecordStore(settingsService: $settings),
			labels: new DocumentListingLabels(settingsService: $settings),
		);
	}//end writerWithoutPartyReads()

	/**
	 * Settings over the stub object service, or over none.
	 *
	 * @param bool $withObjects Whether OpenRegister is there.
	 *
	 * @return SettingsService&MockObject
	 */
	private function settings(bool $withObjects): SettingsService&MockObject {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($withObjects === true ? $this->objects : null);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (self::CONFIG[$key] ?? $default)
		);

		return $settings;
	}//end settings()

	/**
	 * A document filed on no case resolves against no parties: a party id the case would hold is dropped
	 * and nothing is recorded.
	 *
	 * @return void
	 */
	public function testAnEditOfADocumentOnNoCaseResolvesAgainstNoParties(): void {
		$this->objects->answers[] = ['informatieobject' => 'doc-loose', 'case' => '  '];
		$writer = $this->writerWithoutPartyReads(settings: $this->settings(withObjects: true));

		$patch = $writer->applyEdit('doc-loose', [], ['sender' => 'party-jan', 'recipients' => ['party-council']], 'inkomend');

		$this->assertSame(['sender' => '', 'recipients' => []], $patch);
		$this->assertSame([], $this->objects->saves);
	}//end testAnEditOfADocumentOnNoCaseResolvesAgainstNoParties()

	/**
	 * When the document's joins cannot be read the edit still answers, against no case.
	 *
	 * @return void
	 */
	public function testAnEditWhoseJoinsCannotBeReadResolvesAgainstNoCase(): void {
		$writer = $this->writerWithoutPartyReads(settings: $this->settings(withObjects: false));

		$this->assertSame(
			['sender' => '', 'recipients' => []],
			$writer->applyEdit('doc-1', [], ['recipients' => ['party-council']], 'uitgaand')
		);
	}//end testAnEditWhoseJoinsCannotBeReadResolvesAgainstNoCase()

	/**
	 * A listing skips entries that are not document rows.
	 *
	 * @return void
	 */
	public function testAListingSkipsEntriesThatAreNotRows(): void {
		$listed = $this->writer->describeAll(
			caseId: 'case-1',
			documents: ['not a row', ['id' => 'doc-b', 'sender' => 'party-jan'], 42],
		);

		$this->assertSame(['doc-b'], array_column($listed, 'id'));
		$this->assertSame('Jan Jansen', $listed[0]['senderName']);
	}//end testAListingSkipsEntriesThatAreNotRows()
}//end class
