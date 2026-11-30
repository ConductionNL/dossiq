<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\People;

use OCA\Dossiq\Service\People\RoleRowPartyLink;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A role row saved on a case links the party it names on that case.
 *
 * @spec openspec/specs/roles-decisions/spec.md#requirement-you-add-a-party-from-the-case-page-with-the-case-filled-in-req-role-008
 */
class RoleRowPartyLinkTest extends TestCase {

	private const CASE_ID = '11111111-1111-4111-8111-111111111111';

	private const PARTY = '22222222-2222-4222-8222-222222222222';

	private const ROLE_TYPE = '33333333-3333-4333-8333-333333333333';

	/**
	 * The configured register and schemas.
	 */
	private const CONFIG = [
		'register' => 'dossiq',
		'case_schema' => 'case',
		'role_schema' => 'role',
	];

	/**
	 * The doubled object service.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * The doubled party role service.
	 *
	 * @var object
	 */
	private object $parties;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Whether the settings answer a party role service.
	 *
	 * @var boolean
	 */
	private bool $partyServiceAvailable = true;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new class {
			/**
			 * Rows by uuid.
			 *
			 * @var array<string, array<string, mixed>>
			 */
			public array $rows = [];

			/**
			 * One row by uuid.
			 *
			 * @param string                 $id            The uuid.
			 * @param ObjectFindOptions|null $options       Register and schema.
			 * @param boolean                $_rbac         Unused.
			 * @param boolean                $_multitenancy Unused.
			 *
			 * @return array<string, mixed> The row.
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				if (isset($this->rows[$id]) === false) {
					throw new RuntimeException('not found: ' . $id);
				}

				return $this->rows[$id];
			}
		};
		$this->objects->rows[self::CASE_ID] = [
			'id' => self::CASE_ID,
			'@self' => ['id' => self::CASE_ID, 'register' => '7', 'schema' => '41'],
		];

		$this->parties = new class {
			/**
			 * The links the listing answers.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $links = [];

			/**
			 * Every addParty call.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $added = [];

			/**
			 * What addParty throws, if anything.
			 *
			 * @var \Exception|null
			 */
			public ?\Exception $refusal = null;

			/**
			 * The links of an object.
			 *
			 * @param string          $objectUuid The object.
			 * @param int|string|null $schemaId   The schema.
			 *
			 * @return array<string, mixed> The listing.
			 */
			public function listForObject(string $objectUuid, int|string|null $schemaId): array {
				return ['results' => $this->links, 'total' => count($this->links)];
			}

			/**
			 * Record a link.
			 *
			 * @param string               $objectUuid The object.
			 * @param integer              $registerId The register.
			 * @param int|string|null      $schemaId   The schema.
			 * @param array<string, mixed> $payload    The link.
			 *
			 * @return object The link.
			 */
			public function addParty(string $objectUuid, int $registerId, int|string|null $schemaId, array $payload): object {
				if ($this->refusal !== null) {
					throw $this->refusal;
				}

				$this->added[] = ['object' => $objectUuid, 'register' => $registerId, 'schema' => $schemaId, 'payload' => $payload];

				return (object)$payload;
			}
		};

		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The linker on the doubles.
	 *
	 * @return RoleRowPartyLink The linker.
	 */
	private function linker(): RoleRowPartyLink {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getPartyRoleService')->willReturn($this->partyServiceAvailable === true ? $this->parties : null);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (self::CONFIG[$key] ?? $default)
		);

		return new RoleRowPartyLink(settingsService: $settings, logger: $this->logger);
	}//end linker()

	/**
	 * A role row as the Add party form saves it.
	 *
	 * @param array<string, mixed> $override Fields to change.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function row(array $override = []): array {
		return array_replace(
			[
				'case' => self::CASE_ID,
				'participant' => self::PARTY,
				'roleType' => self::ROLE_TYPE,
				'description' => '  Acts for the applicant  ',
			],
			$override
		);
	}//end row()

	/**
	 * A row naming a party record links that party on the case in the row's role type.
	 *
	 * @return void
	 */
	public function testLinksThePartyOnTheCaseInTheRowsRoleType(): void {
		self::assertTrue($this->linker()->link(role: $this->row()));

		self::assertSame(
			[[
				'object' => self::CASE_ID,
				'register' => 7,
				'schema' => 41,
				'payload' => ['partyUuid' => self::PARTY, 'role' => self::ROLE_TYPE, 'note' => 'Acts for the applicant'],
			]],
			$this->parties->added
		);
	}//end testLinksThePartyOnTheCaseInTheRowsRoleType()

	/**
	 * A row without a description links without a note.
	 *
	 * @return void
	 */
	public function testLinksWithoutANoteWhenTheRowHasNoDescription(): void {
		self::assertTrue($this->linker()->link(role: $this->row(['description' => null])));

		self::assertSame(['partyUuid' => self::PARTY, 'role' => self::ROLE_TYPE], $this->parties->added[0]['payload']);
	}//end testLinksWithoutANoteWhenTheRowHasNoDescription()

	/**
	 * A party already linked in this role is not linked again, which is what ends the round trip
	 * through the projection.
	 *
	 * @return void
	 */
	public function testLeavesAPartyAlreadyLinkedInThisRole(): void {
		$this->parties->links = [['partyUuid' => self::PARTY, 'role' => self::ROLE_TYPE]];

		self::assertFalse($this->linker()->link(role: $this->row()));
		self::assertSame([], $this->parties->added);
	}//end testLeavesAPartyAlreadyLinkedInThisRole()

	/**
	 * A party the case already links in another role is not drawn a second time.
	 *
	 * @return void
	 */
	public function testLeavesAPartyAlreadyLinkedInAnotherRole(): void {
		$this->parties->links = [['partyUuid' => self::PARTY, 'role' => 'gemachtigde']];

		self::assertFalse($this->linker()->link(role: $this->row()));
		self::assertSame([], $this->parties->added);
	}//end testLeavesAPartyAlreadyLinkedInAnotherRole()

	/**
	 * Another party's link does not stop this one.
	 *
	 * @return void
	 */
	public function testLinksWhenOnlyAnotherPartyIsLinked(): void {
		$this->parties->links = [['partyUuid' => '66666666-6666-4666-8666-666666666666', 'role' => self::ROLE_TYPE]];

		self::assertTrue($this->linker()->link(role: $this->row()));
		self::assertCount(1, $this->parties->added);
	}//end testLinksWhenOnlyAnotherPartyIsLinked()

	/**
	 * A participant that is no party record (a user id, free text) and a row missing its case
	 * or role type ask for no link.
	 *
	 * @return void
	 */
	public function testAsksNoLinkForARowThatNamesNoPartyRecord(): void {
		$linker = $this->linker();

		self::assertFalse($linker->link(role: $this->row(['participant' => 'admin'])));
		self::assertFalse($linker->link(role: $this->row(['participant' => 'Jan de Vries'])));
		self::assertFalse($linker->link(role: $this->row(['case' => ''])));
		self::assertFalse($linker->link(role: $this->row(['roleType' => null])));
		self::assertSame([], $this->parties->added);
	}//end testAsksNoLinkForARowThatNamesNoPartyRecord()

	/**
	 * A soft-deleted row (an update carrying `@self.deleted`) does not link its party back.
	 *
	 * @return void
	 */
	public function testAsksNoLinkForARowBeingDeleted(): void {
		$row = $this->row(['@self' => ['deleted' => ['deletedBy' => 'admin', 'deletedAt' => '2026-11-30T08:30:00+00:00']]]);

		self::assertFalse($this->linker()->link(role: $row));
		self::assertSame([], $this->parties->added);
	}//end testAsksNoLinkForARowBeingDeleted()

	/**
	 * A row whose case this register does not hold is left alone.
	 *
	 * @return void
	 */
	public function testLeavesARowWhoseCaseCannotBeRead(): void {
		self::assertFalse($this->linker()->link(role: $this->row(['case' => '44444444-4444-4444-8444-444444444444'])));
		self::assertSame([], $this->parties->added);
	}//end testLeavesARowWhoseCaseCannotBeRead()

	/**
	 * Without OpenRegister's party service nothing is linked and nothing breaks.
	 *
	 * @return void
	 */
	public function testDoesNothingWithoutThePartyService(): void {
		$this->partyServiceAvailable = false;

		self::assertFalse($this->linker()->link(role: $this->row()));
	}//end testDoesNothingWithoutThePartyService()

	/**
	 * A link OpenRegister refuses is logged and answered false, never thrown: the row stays saved.
	 *
	 * @return void
	 */
	public function testLogsALinkOpenRegisterRefuses(): void {
		$this->parties->refusal = new \Exception('Role is not declared on this schema', 400);
		$this->logger->expects(self::once())->method('warning')->with(
			self::stringContains('Role is not declared on this schema'),
			self::callback(static fn (array $context): bool => $context['party'] === self::PARTY && $context['case'] === self::CASE_ID)
		);

		self::assertFalse($this->linker()->link(role: $this->row()));
	}//end testLogsALinkOpenRegisterRefuses()
}//end class
