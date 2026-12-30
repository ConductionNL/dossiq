<?php

/**
 * CaseDeadlineMirror::followIncoming() edge tests.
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
 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\CaseDeadlineMirror;
use OCA\Dossiq\Service\Term\TermInstanceStore;
use OCA\Dossiq\Tests\Unit\Service\SubstitutionObjectServiceStub;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Covers the followIncoming() branches the other mirror tests leave out.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Term\CaseDeadlineMirror::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\MirroredCaseDeadline::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\StatutoryTermReading::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\SettledTermMarks::class)]
class CaseDeadlineMirrorCoverageTest extends TestCase {

	/**
	 * The term instance store.
	 *
	 * @var TermInstanceStore&MockObject
	 */
	private TermInstanceStore&MockObject $store;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The case store.
	 *
	 * @var SubstitutionObjectServiceStub&MockObject
	 */
	private SubstitutionObjectServiceStub&MockObject $objects;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = $this->createMock(TermInstanceStore::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->objects = $this->createMock(SubstitutionObjectServiceStub::class);
	}//end setUp()

	/**
	 * The mirror under test.
	 *
	 * @return CaseDeadlineMirror
	 */
	private function mirror(): CaseDeadlineMirror {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? ''
		);

		return new CaseDeadlineMirror(settingsService: $settings, store: $this->store, logger: $this->logger);
	}//end mirror()

	/**
	 * Terms that cannot be read are logged and nothing is followed.
	 *
	 * @return void
	 */
	public function testUnreadableTermsAreLoggedAndNotFollowed(): void {
		$this->store->method('allForCase')->with('case-1')->willThrowException(new RuntimeException('store down'));
		$this->objects->expects($this->never())->method('saveObject');
		$this->logger->expects($this->once())->method('warning')->with(
			'Dossiq termijn: the case or its terms could not be read to follow its statutory term',
			['case' => 'case-1', 'error' => 'store down']
		);

		$followed = $this->mirror()->followIncoming(
			instance: ['case' => 'case-1', 'status' => 'lopend', 'endDateCurrent' => '2026-11-01'],
			uuid: 'ti-new'
		);

		$this->assertFalse(condition: $followed);
	}//end testUnreadableTermsAreLoggedAndNotFollowed()

	/**
	 * A running stored term still decides over a completed incoming one, so an agreeing case is left alone.
	 *
	 * @return void
	 */
	public function testAStoredRunningTermStillDecides(): void {
		$this->store->method('allForCase')->willReturn(
			[
				['id' => 'ti-new', 'status' => 'lopend', 'endDateCurrent' => '2026-09-01'],
				['id' => 'ti-old', 'status' => 'lopend', 'startDate' => '2026-08-01', 'endDateCurrent' => '2026-12-01'],
			]
		);
		$this->objects->method('find')->willReturn(
			['id' => 'case-1', 'deadline' => '2026-12-01', CaseDeadlineMirror::FIELD => '2026-12-01']
		);
		$this->objects->expects($this->never())->method('saveObject');
		$this->objects->expects($this->never())->method('updateObject');

		$followed = $this->mirror()->followIncoming(
			instance: ['case' => 'case-1', 'status' => 'completed', 'startDate' => '2026-09-01', 'endDateCurrent' => '2026-10-15'],
			uuid: 'ti-new'
		);

		$this->assertFalse(condition: $followed);
	}//end testAStoredRunningTermStillDecides()

	/**
	 * Following a case whose terms cannot be read says so and writes nothing.
	 *
	 * @return void
	 */
	public function testFollowLogsTermsItCannotRead(): void {
		$this->store->method('allForCase')->with('case-1')->willThrowException(new RuntimeException('store down'));
		$this->objects->expects($this->never())->method('saveObject');
		$this->objects->expects($this->never())->method('updateObject');
		$this->logger->expects($this->once())->method('warning')->with(
			'Dossiq termijn: the case or its terms could not be read to follow its statutory term',
			['case' => 'case-1', 'error' => 'store down']
		);

		$this->assertFalse(condition: $this->mirror()->follow(caseId: 'case-1'));
	}//end testFollowLogsTermsItCannotRead()
}//end class
