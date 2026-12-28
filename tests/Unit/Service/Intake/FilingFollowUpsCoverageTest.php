<?php

/**
 * FilingFollowUps sender-as-party edge tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Intake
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
 * @spec openspec/specs/case-email-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\FilingFollowUps;
use OCA\Dossiq\Service\SettingsService;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\IManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A sender becomes a party only when the register, the case and a sender role type allow it.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Intake\FilingFollowUps::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class FilingFollowUpsCoverageTest extends TestCase {

	/**
	 * The rows saved.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The follow-ups over a store whose case type declares `$roleTypes`, with `$config` set.
	 *
	 * @param array<int, array<string, mixed>> $roleTypes The case type's role types.
	 * @param array<string, string>            $config    The app config.
	 * @param array<string, mixed>             $case      The stored case.
	 *
	 * @return FilingFollowUps
	 */
	private function followUps(
		array $roleTypes = [['id' => 'rt-contact', 'genericRole' => 'contact']],
		array $config = ['register' => '5', 'case_schema' => '7', 'role_schema' => '8', 'role_type_schema' => '9'],
		array $case = ['id' => 'case-1', 'caseType' => 'ct-1'],
	): FilingFollowUps {
		$saved = &$this->saved;
		$store = new class($roleTypes, $case, $saved) {
			/**
			 * Constructor.
			 *
			 * @param array $roleTypes The role types.
			 * @param array $case      The case.
			 * @param array $saved     The saved rows.
			 */
			public function __construct(private array $roleTypes, private array $case, private array &$saved) {
			}

			/**
			 * Search: role types by case type, else no roles.
			 *
			 * @param array $query The query.
			 *
			 * @return array
			 */
			public function searchObjects(array $query): array {
				if (isset($query['caseType']) === true) {
					return $this->roleTypes;
				}

				return [];
			}

			/**
			 * Find the case.
			 *
			 * @param string $id      The id.
			 * @param mixed  $options The options.
			 *
			 * @return array
			 */
			public function find(string $id, mixed $options = null): array {
				return $this->case;
			}

			/**
			 * Save a row.
			 *
			 * @param array $object  The row.
			 * @param mixed $options The options.
			 *
			 * @return array
			 */
			public function saveObject(array $object, mixed $options = null): array {
				$this->saved[] = $object;
				return $object;
			}
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

		return new FilingFollowUps(
			settingsService: $settings,
			notifications: $this->createMock(originalClassName: IManager::class),
			l10nFactory: $this->createMock(originalClassName: IFactory::class),
			users: $this->createMock(originalClassName: IUserManager::class),
		);
	}//end followUps()

	/**
	 * A sender without a name is named by their address, under the contact role type.
	 *
	 * @return void
	 */
	public function testANamelessSenderIsNamedByAddress(): void {
		$this->assertSame(
			expected: 'added',
			actual: $this->followUps()->addSenderAsParty(caseId: 'case-1', address: ' Henk@Example.org ', name: '  ')
		);
		$this->assertSame(
			expected: [['name' => 'Henk@Example.org', 'roleType' => 'rt-contact', 'case' => 'case-1', 'participant' => 'mailto:henk@example.org']],
			actual: $this->saved
		);
	}//end testANamelessSenderIsNamedByAddress()

	/**
	 * A blank address, or no case schema configured, has no role type to file under.
	 *
	 * @return void
	 */
	public function testABlankAddressOrUnconfiguredCaseAddsNobody(): void {
		$this->assertSame(expected: 'no_role_type', actual: $this->followUps()->addSenderAsParty(caseId: 'case-1', address: ' ', name: 'Henk'));
		$this->assertSame(
			expected: 'no_role_type',
			actual: $this->followUps(config: ['register' => '5', 'role_schema' => '8', 'role_type_schema' => '9'])
				->addSenderAsParty(caseId: 'case-1', address: 'henk@example.org', name: 'Henk')
		);
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testABlankAddressOrUnconfiguredCaseAddsNobody()

	/**
	 * Without a sender role type, a role-type schema or a case type, nobody is added.
	 *
	 * @return void
	 */
	public function testWithoutASenderRoleTypeNobodyIsAdded(): void {
		$onlyHandler = $this->followUps(roleTypes: [['id' => 'rt-h', 'genericRole' => 'handler']]);
		$noTypeSchema = $this->followUps(config: ['register' => '5', 'case_schema' => '7', 'role_schema' => '8']);
		$noCaseType = $this->followUps(case: ['id' => 'case-1']);

		foreach ([$onlyHandler, $noTypeSchema, $noCaseType] as $followUps) {
			$this->assertSame(expected: 'no_role_type', actual: $followUps->addSenderAsParty(caseId: 'case-1', address: 'henk@example.org', name: 'Henk'));
		}

		$this->assertSame(expected: [], actual: $this->saved);
	}//end testWithoutASenderRoleTypeNobodyIsAdded()
}//end class
