<?php

/**
 * Tests that a case type's declarations are read once per reader in a request.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TermDeclarationReader;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * A case create asks for the same declarations several times; the store is asked once.
 */
class TermDeclarationReaderOncePerRequestTest extends TestCase {

	/**
	 * The register, counting the case type reads it answers.
	 *
	 * @var InMemoryRegister&object{reads: int}
	 */
	private InMemoryRegister $register;

	/**
	 * The settings bridge.
	 *
	 * @var SettingsService
	 */
	private SettingsService $settings;

	/**
	 * The user the session answers, null for nobody.
	 *
	 * @var string|null
	 */
	private ?string $uid = 'alice';

	/**
	 * Seed one case type and a counting register.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->register = new class extends InMemoryRegister {
			/**
			 * How many case type reads reached the store.
			 *
			 * @var int
			 */
			public int $reads = 0;

			/**
			 * Whether each read asked for a render.
			 *
			 * @var array<int, bool>
			 */
			public array $rendered = [];

			/**
			 * Count the read and answer it.
			 *
			 * @param int|string                                         $id            The id.
			 * @param \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions|null $options       The options.
			 * @param bool                                               $_rbac         Scoped.
			 * @param bool                                               $_multitenancy Scoped.
			 *
			 * @return array<string, mixed>|null The row.
			 */
			public function find(int|string $id, ?\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$this->reads++;
				$this->rendered[] = ($options?->render ?? true);
				return parent::find($id, $options, $_rbac, $_multitenancy);
			}
		};
		$this->register->seed(schema: 'caseType', uuid: 'ct-1', row: ['processingDeadline' => 'P8W', 'statutoryTermDefinition' => 'def-1']);

		$this->settings = $this->createMock(originalClassName: SettingsService::class);
		$this->settings->method('getObjectService')->willReturn($this->register);
		$this->settings->method('getConfigValue')->willReturnMap(
			[
				['register', '', 'dossiq'],
				['case_type_schema', '', 'caseType'],
			]
		);
	}//end setUp()

	/**
	 * The reader, over a session that answers the current uid.
	 *
	 * @param bool $keepsReads Keep rows for the request, as a web request does.
	 *
	 * @return TermDeclarationReader The subject.
	 */
	private function reader(bool $keepsReads=true): TermDeclarationReader {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturnCallback(
			function (): ?IUser {
				if ($this->uid === null) {
					return null;
				}

				$user = $this->createMock(originalClassName: IUser::class);
				$user->method('getUID')->willReturn($this->uid);
				return $user;
			}
		);

		return new TermDeclarationReader(settingsService: $this->settings, userSession: $session, keepsReads: $keepsReads);
	}//end reader()

	/**
	 * Asked three times, the store is read once and the answer is the same.
	 *
	 * @return void
	 */
	public function testTheSameReaderReadsTheCaseTypeOnce(): void {
		$reader = $this->reader();

		$first = $reader->forCaseType(caseTypeId: 'ct-1');
		$reader->forCaseType(caseTypeId: 'ct-1');
		$third = $reader->forCaseType(caseTypeId: 'ct-1');

		$this->assertSame(expected: 1, actual: $this->register->reads);
		$this->assertSame(expected: [false], actual: $this->register->rendered, message: 'The declarations are stored values: no render needed.');
		$this->assertSame(expected: $first, actual: $third);
		$this->assertSame(expected: 56, actual: $first['leadTimeDays']);
		$this->assertSame(expected: 'def-1', actual: $first['statutoryTermDefinition']);
	}//end testTheSameReaderReadsTheCaseTypeOnce()

	/**
	 * Another user is another reader: the row kept for one is not handed to the other.
	 *
	 * @return void
	 */
	public function testAnotherUserReadsForThemselves(): void {
		$reader = $this->reader();

		$reader->forCaseType(caseTypeId: 'ct-1');
		$this->uid = 'bob';
		$reader->forCaseType(caseTypeId: 'ct-1');
		$this->uid = null;
		$reader->forCaseType(caseTypeId: 'ct-1');

		$this->assertSame(expected: 3, actual: $this->register->reads);
	}//end testAnotherUserReadsForThemselves()

	/**
	 * A write to the case type schema forgets the kept rows; a write elsewhere does not.
	 *
	 * @return void
	 */
	public function testAWriteToTheCaseTypeSchemaForgetsTheRow(): void {
		$reader = $this->reader();

		$reader->forCaseType(caseTypeId: 'ct-1');
		$reader->forgetSchema(schemaId: 'case');
		$reader->forCaseType(caseTypeId: 'ct-1');
		$this->assertSame(expected: 1, actual: $this->register->reads);

		$this->register->seed(schema: 'caseType', uuid: 'ct-1', row: ['processingDeadline' => 'P2W']);
		$reader->forgetSchema(schemaId: 'caseType');

		$this->assertSame(expected: 14, actual: $reader->forCaseType(caseTypeId: 'ct-1')['leadTimeDays']);
		$this->assertSame(expected: 2, actual: $this->register->reads);
	}//end testAWriteToTheCaseTypeSchemaForgetsTheRow()

	/**
	 * A write whose schema is unknown forgets everything.
	 *
	 * @return void
	 */
	public function testAnUnknownWriteForgetsEverything(): void {
		$reader = $this->reader();

		$reader->forCaseType(caseTypeId: 'ct-1');
		$reader->forgetSchema(schemaId: '');
		$reader->forCaseType(caseTypeId: 'ct-1');

		$this->assertSame(expected: 2, actual: $this->register->reads);
	}//end testAnUnknownWriteForgetsEverything()
	/**
	 * A case type that is not there is asked again, and a CLI process keeps nothing.
	 *
	 * @return void
	 */
	public function testAMissAndACliProcessAreNotKept(): void {
		$web = $this->reader();
		$this->assertSame(expected: 0, actual: $web->forCaseType(caseTypeId: 'ct-missing')['leadTimeDays']);
		$web->forCaseType(caseTypeId: 'ct-missing');
		$this->assertSame(expected: 2, actual: $this->register->reads);

		$cli = $this->reader(keepsReads: false);
		$cli->forCaseType(caseTypeId: 'ct-1');
		$cli->forCaseType(caseTypeId: 'ct-1');
		$this->assertSame(expected: 4, actual: $this->register->reads);
	}//end testAMissAndACliProcessAreNotKept()

	/**
	 * A system operation is another reader: a row kept outside one is not handed
	 * to a read inside it, nor the other way round, and each keeps its own.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testASystemOperationReadsForItself(): void {
		$this->assertFalse(condition: class_exists('OCA\\OpenRegister\\Service\\SystemOperationContext'), message: 'this process must start without it');
		eval(
			'namespace OCA\\OpenRegister\\Service;'
			. 'final class SystemOperationContext {'
			. 'public static bool $active = false;'
			. 'public static function isActive(): bool { return self::$active; }'
			. 'public static function run(callable $write): mixed {'
			. 'self::$active = true;'
			. 'try { return $write(); } finally { self::$active = false; } } }'
		);
		$context = 'OCA\\OpenRegister\\Service\\SystemOperationContext';
		$reader  = $this->reader();

		$reader->forCaseType(caseTypeId: 'ct-1');
		$context::run(static fn (): array => $reader->forCaseType(caseTypeId: 'ct-1'));
		$this->assertSame(expected: 2, actual: $this->register->reads, message: 'The system read does not take the user\'s kept row.');

		$context::run(static fn (): array => $reader->forCaseType(caseTypeId: 'ct-1'));
		$reader->forCaseType(caseTypeId: 'ct-1');
		$this->assertSame(expected: 2, actual: $this->register->reads, message: 'Each reader keeps its own row.');
	}//end testASystemOperationReadsForItself()
}//end class
