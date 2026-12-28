<?php

/**
 * TermRoleNotice failure and empty-role tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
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
 * @spec openspec/specs/complaint-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\CaseFieldWriter;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\TermRoleNotice;
use OCP\IUserManager;
use OCP\Notification\IManager as INotificationManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * An escalation that fails or finds nobody tells nobody and says why in the log.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Term\TermRoleNotice::class)]
class TermRoleNoticeCoverageTest extends TestCase {

	/**
	 * An object service that knows one case and its type.
	 *
	 * @return object The object service.
	 */
	private static function objects(): object {
		return new class {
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
					'case-1' => ['id' => 'case-1', 'caseType' => 'type-1'],
					'type-1' => ['id' => 'type-1', 'overdueEscalation' => ['genericRole' => 'coordinator']],
				][$id] ?? null;
			}
		};
	}//end objects()

	/**
	 * Without a configured role schema there is nobody to escalate to: logged at info, nobody told.
	 *
	 * @return void
	 */
	public function testNoRoleSchemaMeansNobodyIsTold(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(self::objects());
		$config = ['register' => '1', 'case_schema' => '2', 'case_type_schema' => '3'];
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

		$writer = $this->createMock(originalClassName: CaseFieldWriter::class);
		$writer->expects($this->never())->method('write');
		$notifications = $this->createMock(originalClassName: INotificationManager::class);
		$notifications->expects($this->never())->method('notify');

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'Dossiq termijn: an overdue case has nobody in the role to escalate to',
			['case' => 'case-1', 'role' => 'coordinator']
		);
		$logger->expects($this->never())->method('error');

		$notice = new TermRoleNotice(
			settingsService: $settings,
			writer: $writer,
			notifications: $notifications,
			users: $this->createMock(originalClassName: IUserManager::class),
			logger: $logger,
		);

		self::assertFalse(condition: $notice->tell(instance: ['case' => 'case-1'], threshold: 0));
	}//end testNoRoleSchemaMeansNobodyIsTold()

	/**
	 * A failing escalation is logged as an error and reported as nobody told, not thrown.
	 *
	 * @return void
	 */
	public function testAFailingEscalationIsLoggedAndSwallowed(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willThrowException(new RuntimeException('register down'));

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Dossiq termijn: the overdue escalation failed: register down',
			['case' => 'case-9']
		);

		$notice = new TermRoleNotice(
			settingsService: $settings,
			writer: $this->createMock(originalClassName: CaseFieldWriter::class),
			notifications: $this->createMock(originalClassName: INotificationManager::class),
			users: $this->createMock(originalClassName: IUserManager::class),
			logger: $logger,
		);

		self::assertFalse(condition: $notice->tell(instance: ['case' => 'case-9'], threshold: 0));
	}//end testAFailingEscalationIsLoggedAndSwallowed()
}//end class
