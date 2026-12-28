<?php

/**
 * RoleRowPartyLink coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\People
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
 * @spec openspec/specs/roles-decisions/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\People;

use OCA\Dossiq\Service\People\RoleRowPartyLink;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * An empty case row, a note that is not text, and the shapes a case's schema id comes in.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\People\RoleRowPartyLink::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\DossierRegister::class)]
class RoleRowPartyLinkCoverageTest extends TestCase {

	private const CASE_ID = '11111111-1111-4111-8111-111111111111';

	private const PARTY = '22222222-2222-4222-8222-222222222222';

	/**
	 * The party service double.
	 *
	 * @var object
	 */
	private object $parties;

	/**
	 * The linker over a case row.
	 *
	 * @param array<string, mixed> $caseRow The case row the store answers.
	 *
	 * @return RoleRowPartyLink
	 */
	private function linker(array $caseRow): RoleRowPartyLink {
		$objects = new class($caseRow) {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $row The row.
			 */
			public function __construct(private array $row) {
			}//end __construct()

			/**
			 * Find.
			 *
			 * @param string                 $id            The id.
			 * @param ObjectFindOptions|null $options       The options.
			 * @param boolean                $_rbac         RBAC.
			 * @param boolean                $_multitenancy Multitenancy.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				return $this->row;
			}//end find()
		};

		$this->parties = new class {
			/**
			 * The parties added.
			 *
			 * @var array<int, array<int, mixed>>
			 */
			public array $added = [];

			/**
			 * The schema ids listed with.
			 *
			 * @var array<int, int|string|null>
			 */
			public array $listedWith = [];

			/**
			 * List.
			 *
			 * @param string          $objectUuid The object.
			 * @param int|string|null $schemaId   The schema.
			 *
			 * @return array<string, mixed>
			 */
			public function listForObject(string $objectUuid, int|string|null $schemaId): array {
				$this->listedWith[] = $schemaId;
				return ['results' => []];
			}//end listForObject()

			/**
			 * Add.
			 *
			 * @param string               $objectUuid The object.
			 * @param integer              $registerId The register.
			 * @param int|string|null      $schemaId   The schema.
			 * @param array<string, mixed> $payload    The payload.
			 *
			 * @return object
			 */
			public function addParty(string $objectUuid, int $registerId, int|string|null $schemaId, array $payload): object {
				$this->added[] = [$objectUuid, $registerId, $schemaId, $payload];
				return (object)$payload;
			}//end addParty()
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getPartyRoleService')->willReturn($this->parties);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? $default)
		);

		return new RoleRowPartyLink(settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end linker()

	/**
	 * A role row.
	 *
	 * @param mixed $description The description.
	 *
	 * @return array<string, mixed>
	 */
	private static function row(mixed $description): array {
		return ['case' => self::CASE_ID, 'participant' => self::PARTY, 'roleType' => 'initiator', 'description' => $description];
	}//end row()

	/**
	 * An empty case row links nothing.
	 *
	 * @return void
	 */
	public function testEmptyCaseRowLinksNothing(): void {
		$linker = $this->linker(caseRow: []);

		$this->assertFalse(condition: $linker->link(role: self::row(description: 'x')));
		$this->assertSame(expected: [], actual: $this->parties->added);
	}//end testEmptyCaseRowLinksNothing()

	/**
	 * A non-text note is dropped and an integer schema id is passed as is.
	 *
	 * @return void
	 */
	public function testNonTextNoteIsDroppedAndIntegerSchemaKept(): void {
		$linker = $this->linker(caseRow: ['id' => self::CASE_ID, '@self' => ['register' => '7', 'schema' => 41]]);

		$this->assertTrue(condition: $linker->link(role: self::row(description: ['nl' => 'Gemachtigde'])));
		$this->assertSame(
			expected: [[self::CASE_ID, 7, 41, ['partyUuid' => self::PARTY, 'role' => 'initiator']]],
			actual: $this->parties->added
		);
	}//end testNonTextNoteIsDroppedAndIntegerSchemaKept()

	/**
	 * A slug schema id stays a string; a missing one is null.
	 *
	 * @return void
	 */
	public function testSlugAndMissingSchemaIds(): void {
		$this->linker(caseRow: ['id' => self::CASE_ID, '@self' => ['register' => '7', 'schema' => 'case']])->link(role: self::row(description: ''));
		$this->assertSame(expected: ['case'], actual: $this->parties->listedWith);

		$this->linker(caseRow: ['id' => self::CASE_ID, '@self' => ['register' => '7']])->link(role: self::row(description: ''));
		$this->assertSame(expected: [null], actual: $this->parties->listedWith);
	}//end testSlugAndMissingSchemaIds()
}//end class
