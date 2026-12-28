<?php

/**
 * PortalContactDetailsChangedListener edge tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\PortalContactDetailsChangedListener;
use OCA\Dossiq\Service\OrganisationLookup;
use OCP\App\IAppManager;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Rows that are not the subject's or carry no id are skipped; without a case schema nothing is searched.
 */
#[CoversClass(\OCA\Dossiq\Listener\PortalContactDetailsChangedListener::class)]
#[UsesClass(\OCA\Dossiq\Service\OrganisationLookup::class)]
#[UsesClass(\OCA\Dossiq\Listener\ContactChannelChange::class)]
#[UsesClass(\OCA\Dossiq\Listener\RunningCaseStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class PortalContactDetailsChangedListenerCoverageTest extends TestCase {

	/**
	 * A phone-channel change for subject subj-anna in org-1.
	 *
	 * @return Event The event.
	 */
	private static function event(): Event {
		return new class extends Event {
			/**
			 * The subject.
			 *
			 * @return string The subject.
			 */
			public function getSubjectRef(): string {
				return 'subj-anna';
			}

			/**
			 * The organisation.
			 *
			 * @return string The organisation.
			 */
			public function getOrganisation(): string {
				return 'org-1';
			}

			/**
			 * The channel.
			 *
			 * @return string The channel.
			 */
			public function getChannel(): string {
				return 'phone';
			}
		};
	}//end event()

	/**
	 * Settings over an object service, with the given case schema.
	 *
	 * @param object $objects The object service.
	 * @param string $schema  The case schema.
	 *
	 * @return SettingsServiceInterface The settings.
	 */
	private function settings(object $objects, string $schema): SettingsServiceInterface {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'case_schema' => $schema][$key] ?? $default)
		);

		return $settings;
	}//end settings()

	/**
	 * An object service answering the given rows on every search.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return object The object service.
	 */
	private static function objects(array $rows): object {
		return new class ($rows) {
			/**
			 * The searches made.
			 *
			 * @var integer
			 */
			public int $searches = 0;

			/**
			 * Constructor.
			 *
			 * @param array<int, array<string, mixed>> $rows The rows.
			 */
			public function __construct(private array $rows) {
			}

			/**
			 * The rows.
			 *
			 * @param string               $register      The register.
			 * @param string               $schema        The schema.
			 * @param array<string, mixed> $filters       The filters.
			 * @param boolean              $_rbac         Ignored.
			 * @param boolean              $_multitenancy Ignored.
			 *
			 * @return array<int, array<string, mixed>> The rows.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->searches++;

				return $this->rows;
			}
		};
	}//end objects()

	/**
	 * Only the subject's running case with an id is told; the organisation lookup without OpenRegister keeps the slug.
	 *
	 * @return void
	 */
	public function testOnlyTheSubjectsIdentifiedRunningCaseIsTold(): void {
		$objects = self::objects(
			rows: [
				['id' => 'case-other', 'portalSubject' => 'subj-bob', '@self' => ['organisation' => 'org-1']],
				['portalSubject' => 'subj-anna', '@self' => ['organisation' => 'org-1']],
				['id' => 'case-run', 'portalSubject' => 'subj-anna', '@self' => ['organisation' => 'org-1']],
			]
		);
		$told     = [];
		$timeline = $this->createMock(originalClassName: CaseTimelineInterface::class);
		$timeline->method('record')->willReturnCallback(
			static function (string $caseId, string $kind, string $message) use (&$told): string {
				$told[] = [$caseId, $message];

				return 'entry';
			}
		);
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn([]);

		$listener = new PortalContactDetailsChangedListener(
			settingsService: $this->settings(objects: $objects, schema: 'case'),
			timeline: $timeline,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			organisations: new OrganisationLookup(appManager: $appManager, container: $this->createMock(originalClassName: ContainerInterface::class)),
		);
		$listener->handle(event: self::event());

		self::assertSame(expected: [['case-run', 'The applicant prefers to be phoned.']], actual: $told);
	}//end testOnlyTheSubjectsIdentifiedRunningCaseIsTold()

	/**
	 * Without a configured case schema no case is searched.
	 *
	 * @return void
	 */
	public function testWithoutACaseSchemaNothingIsSearched(): void {
		$objects  = self::objects(rows: [['id' => 'case-run', 'portalSubject' => 'subj-anna']]);
		$timeline = $this->createMock(originalClassName: CaseTimelineInterface::class);
		$timeline->expects($this->never())->method('record');

		(new PortalContactDetailsChangedListener(
			settingsService: $this->settings(objects: $objects, schema: ''),
			timeline: $timeline,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		))->handle(event: self::event());

		self::assertSame(expected: 0, actual: $objects->searches);
	}//end testWithoutACaseSchemaNothingIsSearched()
}//end class
