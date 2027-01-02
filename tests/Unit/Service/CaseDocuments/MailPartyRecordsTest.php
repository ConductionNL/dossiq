<?php

/**
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\CaseDocuments\MailPartyRecords;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The parties of a collected mail land in the register once, and carry nothing but addresses and the date.
 *
 * @spec openspec/changes/mail-parties-in-register/specs/woo-review-reports/spec.md#requirement-the-parties-of-collected-mail-are-register-objects-req-wrr-005
 */
#[CoversClass(MailPartyRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class MailPartyRecordsTest extends TestCase {

	/**
	 * A fake object service: an in-memory list of mailParty objects.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * Set up the fake store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new class {
			/** @var list<array<string, mixed>> */
			public array $rows = [];

			public bool $failSave = false;

			public int $failAt = -1;

			/**
			 * @param string               $register The register slug.
			 * @param string               $schema   The schema slug.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				$matching = array_values(array_filter(
					$this->rows,
					static fn (array $row): bool => $row['case'] === ($filters['case'] ?? null) && $row['document'] === ($filters['document'] ?? null)
				));

				return array_slice($matching, (int)($filters['_offset'] ?? 0), (int)($filters['_limit'] ?? PHP_INT_MAX));
			}

			/**
			 * @param array<string, mixed> $object  The object.
			 * @param ObjectSaveOptions    $options Where it goes.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options): array {
				if ($this->failSave === true || count($this->rows) === $this->failAt) {
					throw new RuntimeException('register down');
				}

				$this->rows[] = $object;
				return $object;
			}
		};
	}//end setUp()

	/**
	 * The service under test, with the register and schema configured unless told otherwise.
	 *
	 * @param string $schema The configured mailParty schema.
	 *
	 * @return MailPartyRecords
	 */
	private function records(string $schema = 'mailParty'): MailPartyRecords {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'mail_party_schema' => $schema][$key] ?? $default)
		);

		return new MailPartyRecords(settingsService: $settings, logger: $this->createMock(LoggerInterface::class));
	}//end records()

	/**
	 * Each party is one object with its role, address and domain; a second write of the same mail changes nothing.
	 *
	 * @return void
	 */
	public function testAMailsPartiesAreStoredOnceEach(): void {
		$mail = [
			'from' => ' Anna@Gemeente.NL ',
			'to' => ['bob@example.org', 'bob@example.org'],
			'cc' => ['carla@gemeente.nl', 'BOB@example.org'],
			'date' => 'Wed, 13 Mar 2024 09:00:00 +0100',
			'subject' => 'Vraag',
			'password' => 'geheim',
		];

		self::assertSame(3, $this->records()->record(document: ['case-1', 'doc-1'], mail: $mail));
		self::assertSame(0, $this->records()->record(document: ['case-1', 'doc-1'], mail: $mail));

		$date = 'Wed, 13 Mar 2024 09:00:00 +0100';
		self::assertSame(
			[
				['case' => 'case-1', 'document' => 'doc-1', 'sentAt' => $date, 'role' => 'sender', 'address' => 'anna@gemeente.nl', 'domain' => 'gemeente.nl'],
				['case' => 'case-1', 'document' => 'doc-1', 'sentAt' => $date, 'role' => 'recipient', 'address' => 'bob@example.org', 'domain' => 'example.org'],
				['case' => 'case-1', 'document' => 'doc-1', 'sentAt' => $date, 'role' => 'copied', 'address' => 'carla@gemeente.nl', 'domain' => 'gemeente.nl'],
			],
			$this->objects->rows
		);
	}//end testAMailsPartiesAreStoredOnceEach()

	/**
	 * A mail with more stored parties than one page holds is still read whole, so none is written twice.
	 *
	 * @return void
	 */
	public function testAMailWithMoreThanOnePageOfStoredPartiesIsNotWrittenTwice(): void {
		for ($i = 0; $i < 205; $i++) {
			$this->objects->rows[] = ['case' => 'case-1', 'document' => 'doc-1', 'sentAt' => 'd', 'role' => 'recipient', 'address' => 'a' . $i . '@example.org', 'domain' => 'example.org'];
		}

		$mail = ['from' => '', 'to' => ['a204@example.org', 'new@example.org'], 'cc' => [], 'date' => 'd'];

		self::assertSame(1, $this->records()->record(document: ['case-1', 'doc-1'], mail: $mail));
		self::assertCount(206, $this->objects->rows);
		self::assertSame('new@example.org', $this->objects->rows[205]['address']);
	}//end testAMailWithMoreThanOnePageOfStoredPartiesIsNotWrittenTwice()

	/**
	 * An unreadable mail is one object marked unreadable, so a report can still count it.
	 *
	 * @return void
	 */
	public function testAnUnreadableMailIsOneMark(): void {
		self::assertSame(1, $this->records()->record(document: ['case-1', 'doc-2'], mail: ['unreadable' => true, 'from' => 'x@y']));

		self::assertSame(
			[['case' => 'case-1', 'document' => 'doc-2', 'sentAt' => '', 'role' => 'unreadable', 'address' => '', 'domain' => '']],
			$this->objects->rows
		);
	}//end testAnUnreadableMailIsOneMark()

	/**
	 * Without a configured schema, a case or a party nothing is written; a failing register is reported, not thrown.
	 *
	 * @return void
	 */
	public function testNothingIsWrittenWhenItCannotBe(): void {
		self::assertSame(0, $this->records(schema: '')->record(document: ['case-1', 'doc-1'], mail: ['from' => 'a@b']));
		self::assertSame(0, $this->records()->record(document: ['', 'doc-1'], mail: ['from' => 'a@b']));
		self::assertSame(0, $this->records()->record(document: ['case-1', 'doc-1'], mail: ['from' => '', 'to' => [' ']]));

		$this->objects->failSave = true;
		self::assertSame(0, $this->records()->record(document: ['case-1', 'doc-1'], mail: ['from' => 'a@b']));
		self::assertSame([], $this->objects->rows);
	}//end testNothingIsWrittenWhenItCannotBe()

	/**
	 * A write that failed part-way is completed by the next call, without storing a party twice.
	 *
	 * @return void
	 */
	public function testAPartlyWrittenMailIsCompletedLater(): void {
		$mail = ['from' => 'anna@gemeente.nl', 'to' => ['bob@example.org', 'carla@example.org']];
		$this->objects->failAt = 1;
		self::assertSame(0, $this->records()->record(document: ['case-1', 'doc-1'], mail: $mail));
		self::assertCount(1, $this->objects->rows);

		$this->objects->failAt = -1;
		self::assertSame(2, $this->records()->record(document: ['case-1', 'doc-1'], mail: $mail));
		self::assertSame(
			['anna@gemeente.nl', 'bob@example.org', 'carla@example.org'],
			array_column($this->objects->rows, 'address')
		);
	}//end testAPartlyWrittenMailIsCompletedLater()
}//end class
