<?php

/**
 * DecidiqDecisionStore routing-decision test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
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
 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\ContractDecisionDelegationService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Zgw\DecidiqDecisionStore;
use OCP\IUserSession;
use JsonSerializable;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Zgw\DecidiqDecisionStore::class)]
#[UsesClass(\OCA\Dossiq\Service\DelegatedDecisionRequest::class)]
class DecidiqDecisionStoreCoverageTest extends TestCase {

	/**
	 * New decisions go to decidiq exactly when its decision schema is known.
	 *
	 * @return void
	 */
	public function testReceivesNewDecisionsFollowsTheSchema(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->expects($this->exactly(count: 2))->method('decidiqDecisionSchemaId')->willReturnOnConsecutiveCalls('42', '');
		$store = new DecidiqDecisionStore(
			settings: $settings,
			delegation: $this->createMock(originalClassName: ContractDecisionDelegationService::class),
			dates: $this->createMock(originalClassName: CaseDateNormaliser::class),
			userSession: $this->createMock(originalClassName: IUserSession::class),
		);

		$this->assertTrue(condition: $store->receivesNewDecisions());
		$this->assertFalse(condition: $store->receivesNewDecisions());
	}//end testReceivesNewDecisionsFollowsTheSchema()

	/**
	 * The store over a settings double answering this object service.
	 *
	 * @param object|null        $objectService The object service.
	 * @param CaseDateNormaliser $dates         The date normaliser.
	 *
	 * @return DecidiqDecisionStore
	 */
	private function store(?object $objectService, ?CaseDateNormaliser $dates = null): DecidiqDecisionStore {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('decidiqDecisionSchemaId')->willReturn('42');

		return new DecidiqDecisionStore(
			settings: $settings,
			delegation: $this->createMock(originalClassName: ContractDecisionDelegationService::class),
			dates: ($dates ?? $this->createMock(originalClassName: CaseDateNormaliser::class)),
			userSession: $this->createMock(originalClassName: IUserSession::class),
		);
	}//end store()

	/**
	 * An object service answering find() with this value.
	 *
	 * @param mixed $found What find() answers.
	 *
	 * @return object
	 */
	private static function finding(mixed $found): object {
		return new class($found) {
			/**
			 * @param mixed $found What find() answers.
			 */
			public function __construct(private mixed $found) {
			}

			/**
			 * @param string $id      The id.
			 * @param mixed  $options The find options.
			 *
			 * @return mixed
			 */
			public function find(string $id, mixed $options = null): mixed {
				return $this->found;
			}
		};
	}//end finding()

	/**
	 * A decision decidiq cannot find is refused rather than read back as empty.
	 *
	 * @return void
	 */
	public function testADecisionThatCannotBeFoundIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('decidiq answered with a decision that cannot be read back.');

		$this->store(objectService: self::finding(found: null))->readBack(decisionId: 'dec-1');
	}//end testADecisionThatCannotBeFoundIsRefused()

	/**
	 * An entity found is serialised and answered as a besluit.
	 *
	 * @return void
	 */
	public function testAFoundEntityIsReadBackAsABesluit(): void {
		$entity = new class implements JsonSerializable {
			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'dec-1', 'title' => 'Vergunning', 'text' => '', 'subjectId' => 'case-7', 'besluittype' => 'bt-1'];
			}
		};

		$this->assertSame(
			expected: ['id' => 'dec-1', 'title' => 'Vergunning', 'case' => 'case-7', 'decisionType' => 'bt-1'],
			actual: $this->store(objectService: self::finding(found: $entity))->readBack(decisionId: 'dec-1')
		);
	}//end testAFoundEntityIsReadBackAsABesluit()

	/**
	 * A moment that is already a full timestamp is kept as is; a non-scalar title counts as none.
	 *
	 * @return void
	 */
	public function testAFullMomentIsKeptAndANonScalarTitleIsDropped(): void {
		$dates = $this->createMock(originalClassName: CaseDateNormaliser::class);
		$dates->expects($this->never())->method('toMoment');

		$request = $this->store(objectService: null, dates: $dates)->requestFor(
			besluit: ['title' => ['not', 'text'], 'decisionDate' => '2026-11-20T10:00:00+01:00']
		);

		$this->assertSame(expected: '2026-11-20T10:00:00+01:00', actual: $request->payload['decisionDate']);
		$this->assertArrayNotHasKey(key: 'title', array: $request->payload);
		$this->assertSame(expected: '', actual: $request->subject['subjectLabel']);
	}//end testAFullMomentIsKeptAndANonScalarTitleIsDropped()
}//end class
