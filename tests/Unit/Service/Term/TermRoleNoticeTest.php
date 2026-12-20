<?php

/**
 * TermRoleNoticeTest
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Term
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\CaseFieldWriter;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\TermRoleNotice;
use OCP\IUserManager;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An overdue complaint is escalated to its coordinator (board DqComplaints, under Verlopen).
 *
 * @spec openspec/specs/complaint-management/spec.md
 */
class TermRoleNoticeTest extends TestCase {

	/**
	 * The users notified, in order.
	 *
	 * @var array<int, string>
	 */
	private array $told = [];

	/**
	 * The changes written to the case.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $written = [];

	/**
	 * A notice over one complaint, its type and its roles.
	 *
	 * @param array<string, mixed> $case     The case (id case-1).
	 * @param array<string, mixed> $caseType The case type (id type-1).
	 *
	 * @return TermRoleNotice The notice.
	 */
	private function notice(array $case, array $caseType): TermRoleNotice {
		$objects = new class ($case, $caseType) {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $case     The case.
			 * @param array<string, mixed> $caseType The case type.
			 */
			public function __construct(private array $case, private array $caseType) {
			}

			/**
			 * One object by id.
			 *
			 * @param string $id      The id.
			 * @param mixed  $options Ignored.
			 *
			 * @return array<string, mixed>|null The object.
			 */
			public function find(string $id, mixed $options = null): ?array {
				return [
					'case-1' => $this->case,
					'case-2' => ['id' => 'case-2'] + $this->case,
					'rt-deputy' => ['id' => 'rt-deputy', 'genericRole' => 'coordinator', 'name' => 'Plaatsvervanger'],
					'type-1' => $this->caseType,
					'rt-coordinator' => ['id' => 'rt-coordinator', 'genericRole' => 'coordinator', 'name' => 'Klachtencoördinator'],
					'rt-complainant' => ['id' => 'rt-complainant', 'genericRole' => 'initiator'],
				][$id] ?? null;
			}

			/**
			 * The roles on case-1.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<int, array<string, mixed>> The roles.
			 */
			public function searchObjects(array $query): array {
				if (($query['case'] ?? '') === 'case-2') {
					return [
						['roleType' => 'rt-deputy', 'participant' => 'second.user'],
						['roleType' => 'rt-coordinator', 'participant' => 'joris.vink'],
					];
				}

				if (($query['case'] ?? '') !== 'case-1') {
					return [];
				}

				return [
					['roleType' => 'rt-complainant', 'participant' => 'contact:r-de-boer'],
					['roleType' => 'rt-coordinator', 'participant' => 'joris.vink'],
					['roleType' => 'rt-coordinator', 'participant' => 'joris.vink'],
					['roleType' => 'rt-coordinator', 'participant' => 'gone.user'],
				];
			}
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$config = ['register' => '1', 'case_schema' => '2', 'case_type_schema' => '3', 'role_schema' => '4', 'role_type_schema' => '5'];
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

		$writer = $this->createMock(originalClassName: CaseFieldWriter::class);
		$writer->method('write')->willReturnCallback(
			function (object $objectService, string $register, string $schema, array $case, array $changes): void {
				$this->written[] = $changes;
			}
		);

		$notifications = $this->createMock(originalClassName: INotificationManager::class);
		$notifications->method('createNotification')->willReturnCallback(
			function (): INotification {
				$notification = $this->createMock(originalClassName: INotification::class);
				foreach (['setApp', 'setDateTime', 'setObject', 'setSubject'] as $setter) {
					$notification->method($setter)->willReturnSelf();
				}

				$notification->method('setUser')->willReturnCallback(
					function (string $user) use ($notification): INotification {
						$this->told[] = $user;

						return $notification;
					}
				);

				return $notification;
			}
		);

		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('userExists')->willReturnCallback(static fn (string $uid): bool => in_array(needle: $uid, haystack: ['joris.vink', 'second.user'], strict: true));

		return new TermRoleNotice(
			settingsService: $settings,
			writer: $writer,
			notifications: $notifications,
			users: $users,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end notice()

	/**
	 * The complaint type, escalating to its coordinator.
	 *
	 * @return array<string, mixed> The case type.
	 */
	private static function complaintType(): array {
		return ['id' => 'type-1', 'overdueEscalation' => ['genericRole' => 'coordinator']];
	}//end complaintType()

	/**
	 * Where the term runs out, the coordinator is told once and the case records it.
	 *
	 * @return void
	 */
	public function testTheCoordinatorIsToldWhenTheTermRunsOut(): void {
		$case = ['id' => 'case-1', 'caseType' => 'type-1', 'deadline' => '2026-10-28'];

		self::assertTrue(condition: $this->notice(case: $case, caseType: self::complaintType())->tell(instance: ['case' => 'case-1'], threshold: 0));

		self::assertSame(expected: ['joris.vink'], actual: $this->told, message: 'only the Nextcloud user in the coordinator role, once');
		self::assertCount(expectedCount: 1, haystack: $this->written);
		self::assertSame(expected: ['joris.vink'], actual: $this->written[0]['overdueEscalatedTo']);
		self::assertMatchesRegularExpression(pattern: '/^\d{4}-\d{2}-\d{2}T/', string: $this->written[0]['overdueEscalatedAt']);
		self::assertSame(expected: 'Klachtencoördinator', actual: $this->written[0]['overdueEscalatedRole'], message: 'names its role');
	}//end testTheCoordinatorIsToldWhenTheTermRunsOut()

	/**
	 * Every coordinator is told once, in role order, and the notice names the first one's role.
	 *
	 * @return void
	 */
	public function testTheFirstCoordinatorsRoleNamesTheNotice(): void {
		$case = ['id' => 'case-2', 'caseType' => 'type-1', 'deadline' => '2026-10-28'];

		self::assertTrue(condition: $this->notice(case: $case, caseType: self::complaintType())->tell(instance: ['case' => 'case-2'], threshold: 0));

		self::assertSame(expected: ['second.user', 'joris.vink'], actual: $this->told);
		self::assertSame(expected: 'Plaatsvervanger', actual: $this->written[0]['overdueEscalatedRole']);
	}//end testTheFirstCoordinatorsRoleNamesTheNotice()

	/**
	 * An earlier rung, a case already escalated, or a type without the declaration tells nobody.
	 *
	 * @return void
	 */
	public function testNothingHappensBeforeTheTermRunsOutOrTwice(): void {
		$case = ['id' => 'case-1', 'caseType' => 'type-1'];

		self::assertFalse(condition: $this->notice(case: $case, caseType: self::complaintType())->tell(instance: ['case' => 'case-1'], threshold: 2));
		$escalated = $case + ['overdueEscalatedAt' => '2026-10-28T09:00:00+01:00'];
		self::assertFalse(condition: $this->notice(case: $escalated, caseType: self::complaintType())->tell(instance: ['case' => 'case-1'], threshold: 0));
		self::assertFalse(condition: $this->notice(case: $case, caseType: ['id' => 'type-1'])->tell(instance: ['case' => 'case-1'], threshold: 0));

		self::assertSame(expected: [], actual: $this->told);
		self::assertSame(expected: [], actual: $this->written);
	}//end testNothingHappensBeforeTheTermRunsOutOrTwice()

	/**
	 * The complaint case type declares the escalation, so the board's notice has something to show.
	 *
	 * @return void
	 */
	public function testTheComplaintTypeEscalatesToItsCoordinator(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../../lib/Settings/dossiq_register.json'), true);
		$declared = '';
		foreach (($register['components']['objects'] ?? []) as $object) {
			if (($object['@self']['slug'] ?? '') === 'klacht-behandeling') {
				$declared = TermRoleNotice::declaredRole(caseType: $object);
			}
		}

		self::assertSame(expected: 'coordinator', actual: $declared);
	}//end testTheComplaintTypeEscalatesToItsCoordinator()
}//end class
