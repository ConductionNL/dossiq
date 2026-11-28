<?php

/**
 * CaseTypeStore reads a case type as the system when nobody is signed in.
 *
 * 🔴 LIVE DEFECT (28 Nov): a case portaliq files is saved with nobody signed
 * in, so every listener's case type read was refused and the case opened with
 * no handling group and no statutory term.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/a-portal-filed-case-opens-like-a-staff-created-one/specs/woo-request-intake/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The store's single-row read with and without a signed-in caller.
 */
class CaseTypeStoreAnonymousReadTest extends TestCase {

	/**
	 * An object service that refuses every read outside a system operation, as OpenRegister does for "Anonymous".
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * Build the object service double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new class {
			/**
			 * Whether a system operation is running.
			 *
			 * @var bool
			 */
			public bool $asSystem = false;

			/**
			 * How many system operations ran.
			 *
			 * @var int
			 */
			public int $systemRuns = 0;

			/**
			 * The row, or a refusal outside a system operation.
			 *
			 * @param string $id      The id.
			 * @param mixed  $options The find options.
			 *
			 * @return array<string, string>
			 */
			public function find(string $id, mixed $options = null): array {
				if ($this->asSystem === false) {
					throw new RuntimeException('Anonymous may not read this object');
				}

				return ['id' => $id, 'title' => 'Woo-verzoek'];
			}

			/**
			 * Run the work as the system.
			 *
			 * @param callable $work The work.
			 *
			 * @return mixed What the work answers.
			 */
			public function runAsSystem(callable $work): mixed {
				$this->asSystem = true;
				$this->systemRuns++;
				try {
					return $work();
				} finally {
					$this->asSystem = false;
				}
			}
		};
	}//end setUp()

	/**
	 * The store over the double, with this session.
	 *
	 * @param IUserSession|null $session The session.
	 *
	 * @return CaseTypeStore The store.
	 */
	private function store(?IUserSession $session): CaseTypeStore {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => (['register' => '42'][$key] ?? '65'));

		return new CaseTypeStore(settingsService: $settings, userSession: $session);
	}//end store()

	/**
	 * A session holding this user, or nobody.
	 *
	 * @param IUser|null $user The user.
	 *
	 * @return IUserSession The session.
	 */
	private function session(?IUser $user): IUserSession {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end session()

	/**
	 * Nobody signed in, as on a portal save: the case type is read as the system.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/a-portal-filed-case-opens-like-a-staff-created-one/specs/woo-request-intake/spec.md
	 */
	public function testWithNobodySignedInTheCaseTypeIsReadAsTheSystem(): void {
		$row = $this->store(session: $this->session(user: null))->readCaseType(caseTypeId: 'ct-woo');

		$this->assertSame(expected: 'Woo-verzoek', actual: ($row['title'] ?? null));
		$this->assertSame(expected: 1, actual: $this->objects->systemRuns);
	}//end testWithNobodySignedInTheCaseTypeIsReadAsTheSystem()

	/**
	 * A signed-in caller keeps their own rights: what OpenRegister refuses them stays refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-read-or-write-with-nobody-signed-in-runs-as-the-system-req-cm-83
	 */
	public function testASignedInCallerIsNeverElevated(): void {
		$user = $this->createMock(originalClassName: IUser::class);

		$row = $this->store(session: $this->session(user: $user))->readCaseType(caseTypeId: 'ct-woo');

		$this->assertSame(expected: [], actual: $row);
		$this->assertSame(expected: 0, actual: $this->objects->systemRuns);
	}//end testASignedInCallerIsNeverElevated()

	/**
	 * Without a session the store reads as the caller, as it always did.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/a-portal-filed-case-opens-like-a-staff-created-one/specs/woo-request-intake/spec.md
	 */
	public function testWithoutASessionTheStoreReadsAsTheCaller(): void {
		$this->assertSame(expected: [], actual: $this->store(session: null)->readCaseType(caseTypeId: 'ct-woo'));
		$this->assertSame(expected: 0, actual: $this->objects->systemRuns);
	}//end testWithoutASessionTheStoreReadsAsTheCaller()
}//end class
