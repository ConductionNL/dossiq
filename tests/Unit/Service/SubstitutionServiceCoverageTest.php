<?php

/**
 * SubstitutionService guard, revoke and lazy-expiry tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use JsonSerializable;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Substitution\HumaniqLeaveReader;
use OCA\Dossiq\Service\Substitution\SubstitutedWorkResolver;
use OCA\Dossiq\Service\Substitution\SubstitutionValidator;
use OCA\Dossiq\Service\SubstitutionService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Covers the branches SubstitutionServiceTest leaves out.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\SubstitutionService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class SubstitutionServiceCoverageTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * Build the service over an object store (or none).
	 *
	 * @param object|null $objectService The object service, or null when OpenRegister is absent.
	 *
	 * @return SubstitutionService
	 */
	private function makeService(?object $objectService): SubstitutionService {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['register' => 'dossiq', 'substitution_schema' => 'substitution'][$key] ?? ''
		);
		$leave = $this->createMock(originalClassName: HumaniqLeaveReader::class);
		$leave->method('approvedLeaveCovering')->willReturn(null);

		return new SubstitutionService(
			settingsService: $settings,
			logger: $this->logger,
			validator: $this->createMock(originalClassName: SubstitutionValidator::class),
			workResolver: $this->createMock(originalClassName: SubstitutedWorkResolver::class),
			leaveReader: $leave
		);
	}//end makeService()

	/**
	 * Revoking an unknown substitution returns null and writes nothing.
	 *
	 * @return void
	 */
	public function testRevokeUnknownReturnsNull(): void {
		$os = $this->createMock(originalClassName: SubstitutionObjectServiceStub::class);
		$os->method('find')->willReturn(null);
		$os->expects($this->never())->method('updateObject');

		$this->assertNull(actual: $this->makeService(objectService: $os)->revoke('missing'));
	}//end testRevokeUnknownReturnsNull()

	/**
	 * A revoke whose store answers an entity returns the entity's serialisation.
	 *
	 * @return void
	 */
	public function testRevokeReturnsSerialisedEntity(): void {
		$entity = new class implements JsonSerializable {

			/**
			 * Serialise.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'sub-1', 'status' => 'revoked', 'fromEntity' => true];
			}//end jsonSerialize()
		};
		$os = $this->createMock(originalClassName: SubstitutionObjectServiceStub::class);
		$os->method('find')->willReturn(['id' => 'sub-1', 'status' => 'active']);
		$os->expects($this->once())->method('updateObject')
			->with('sub-1', ['id' => 'sub-1', 'status' => 'revoked'])
			->willReturn($entity);

		$this->assertSame(
			expected: ['id' => 'sub-1', 'status' => 'revoked', 'fromEntity' => true],
			actual: $this->makeService(objectService: $os)->revoke('sub-1')
		);
	}//end testRevokeReturnsSerialisedEntity()

	/**
	 * Revoke without OpenRegister refuses.
	 *
	 * @return void
	 */
	public function testRevokeWithoutStoreThrows(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'substitution schema is not configured');

		$this->makeService(objectService: null)->revoke('sub-1');
	}//end testRevokeWithoutStoreThrows()

	/**
	 * A blank user id has no active substitutions and never queries.
	 *
	 * @return void
	 */
	public function testBlankUserHasNoActiveSubstitutions(): void {
		$os = $this->createMock(originalClassName: SubstitutionObjectServiceStub::class);
		$os->expects($this->never())->method('searchObjectsBySlug');

		$this->assertSame(expected: [], actual: $this->makeService(objectService: $os)->getActiveSubstitutionsFor('   '));
	}//end testBlankUserHasNoActiveSubstitutions()

	/**
	 * Without OpenRegister nobody has active substitutions.
	 *
	 * @return void
	 */
	public function testNoStoreMeansNoActiveSubstitutions(): void {
		$this->assertSame(
			expected: [],
			actual: $this->makeService(objectService: null)->getActiveSubstitutionsFor('marieke', new DateTimeImmutable('2026-07-10'))
		);
	}//end testNoStoreMeansNoActiveSubstitutions()

	/**
	 * An expired row without an id is excluded but cannot be persisted as ended.
	 *
	 * @return void
	 */
	public function testExpiredRowWithoutIdIsNotPersisted(): void {
		$os = $this->createMock(originalClassName: SubstitutionObjectServiceStub::class);
		$os->method('searchObjectsBySlug')->willReturn(
			[['substitute' => 'marieke', 'absentee' => 'jan', 'status' => 'active', 'startDate' => '2026-07-01', 'endDate' => '2026-07-05']]
		);
		$os->expects($this->never())->method('updateObject');

		$this->assertSame(
			expected: [],
			actual: $this->makeService(objectService: $os)->getActiveSubstitutionsFor('marieke', new DateTimeImmutable('2026-07-10'))
		);
	}//end testExpiredRowWithoutIdIsNotPersisted()

	/**
	 * A failing lazy-ended write is logged and the row is still excluded.
	 *
	 * @return void
	 */
	public function testFailedLazyEndIsLogged(): void {
		$os = $this->createMock(originalClassName: SubstitutionObjectServiceStub::class);
		$os->method('searchObjectsBySlug')->willReturn(
			[['uuid' => 'sub-9', 'substitute' => 'marieke', 'absentee' => 'jan', 'status' => 'active', 'startDate' => '2026-07-01', 'endDate' => '2026-07-05']]
		);
		$os->expects($this->once())->method('updateObject')
			->with('sub-9', $this->callback(callback: static fn (array $row): bool => $row['status'] === 'ended'))
			->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Substitution lazy-ended persistence failed',
			['id' => 'sub-9', 'error' => 'db down']
		);

		$this->assertSame(
			expected: [],
			actual: $this->makeService(objectService: $os)->getActiveSubstitutionsFor('marieke', new DateTimeImmutable('2026-07-10'))
		);
	}//end testFailedLazyEndIsLogged()
}//end class
