<?php

/**
 * Unit tests for DecidiqDecisionStore.
 *
 * @category  Tests
 * @package   OCA\Dossiq\Tests\Unit\Service\Zgw
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-new-besluiten-are-written-to-decidiq-req-brc-022
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\ContractDecisionDelegationService;
use OCA\Dossiq\Service\DelegatedDecisionRequest;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Zgw\DecidiqDecisionStore;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A new besluit is raised in decidiq as a taken `zgw-besluit` and read back as a besluit.
 *
 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-new-besluiten-are-written-to-decidiq-req-brc-022
 */
#[UsesClass(\OCA\Dossiq\Service\DelegatedDecisionRequest::class)]
#[CoversClass(\OCA\Dossiq\Service\Zgw\DecidiqDecisionStore::class)]
final class DecidiqDecisionStoreTest extends TestCase {

	/**
	 * A besluit as the BRC inbound mapping hands it over.
	 *
	 * @var array<string, mixed>
	 */
	private const BESLUIT = [
		'title' => 'Omgevingsvergunning Lindelaan 4',
		'description' => 'Vergunning verleend.',
		'explanation' => 'Getoetst aan het bestemmingsplan.',
		'case' => 'case-uuid-1',
		'decisionType' => 'https://ztc.example/besluittypen/7',
		'decisionDate' => '2026-11-20',
		'effectiveDate' => '2026-11-21',
		'responsibleOrganisation' => '002220647',
		'governingBody' => 'college',
		'expiryDate' => '',
	];

	/**
	 * The store with its collaborators.
	 *
	 * @param ContractDecisionDelegationService|null $delegation The seam, or a do-nothing double.
	 * @param object|null                            $objects    The object store, or none.
	 *
	 * @return DecidiqDecisionStore
	 */
	private function store(?ContractDecisionDelegationService $delegation = null, ?object $objects = null): DecidiqDecisionStore {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('decidiqDecisionSchemaId')->willReturn('77');
		$settings->method('getObjectService')->willReturn($objects);

		$dates = $this->createMock(originalClassName: CaseDateNormaliser::class);
		$dates->method('toMoment')->willReturnCallback(
			static fn (mixed $value): string => $value.'T00:00:00+01:00'
		);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('brc-client');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new DecidiqDecisionStore(
			settings: $settings,
			delegation: ($delegation ?? $this->createMock(originalClassName: ContractDecisionDelegationService::class)),
			dates: $dates,
			userSession: $session
		);
	}//end store()

	/**
	 * The request is a taken zgw-besluit on the case, the besluittype in the record.
	 *
	 * @return void
	 */
	public function testTheRequestIsATakenZgwBesluitOnTheCase(): void {
		$request = $this->store()->requestFor(besluit: self::BESLUIT);

		self::assertSame(expected: 'zgw-besluit', actual: $request->decisionType);
		self::assertStringStartsWith(prefix: 'brc:', string: $request->externalReference);
		self::assertSame(expected: 'case-uuid-1', actual: $request->subject['subjectId']);
		self::assertSame(expected: 'case', actual: $request->subject['subjectSchema']);
		self::assertSame(expected: 'brc-client', actual: $request->actorId);
		self::assertSame(expected: '2026-11-20T00:00:00+01:00', actual: $request->payload['decisionDate']);
		self::assertSame(expected: 'Vergunning verleend.', actual: $request->payload['text']);
		self::assertSame(
			expected: [
				'besluittype' => 'https://ztc.example/besluittypen/7',
				'effectiveDate' => '2026-11-21',
				'responsibleOrganisation' => '002220647',
				'governingBody' => 'college',
				'background' => 'Getoetst aan het bestemmingsplan.',
			],
			actual: $request->payload['record']
		);
	}//end testTheRequestIsATakenZgwBesluitOnTheCase()

	/**
	 * Two besluiten on one case are two decisions, not one idempotent hit.
	 *
	 * @return void
	 */
	public function testEachBesluitIsItsOwnDecision(): void {
		$store = $this->store();

		self::assertNotSame(
			expected: $store->requestFor(besluit: self::BESLUIT)->externalReference,
			actual: $store->requestFor(besluit: self::BESLUIT)->externalReference
		);
	}//end testEachBesluitIsItsOwnDecision()

	/**
	 * The raised decision is read back from decidiq's schema as a besluit.
	 *
	 * @return void
	 */
	public function testTheRaisedDecisionIsReadBackAsABesluit(): void {
		$delegation = $this->createMock(originalClassName: ContractDecisionDelegationService::class);
		$delegation->expects(self::once())->method('raiseRecordedDecision')
			->with(self::isInstanceOf(className: DelegatedDecisionRequest::class))
			->willReturn('dec-1');

		$objects = new class {
			/**
			 * @var array<int, mixed> The find calls.
			 */
			public array $finds = [];

			/**
			 * @param string $id      The id.
			 * @param mixed  $options The find options.
			 *
			 * @return array<string, mixed> The decision.
			 */
			public function find(string $id, mixed $options): array {
				$this->finds[] = [$id, $options->register, $options->schema];
				return [
					'id' => $id,
					'title' => 'Omgevingsvergunning Lindelaan 4',
					'text' => 'Vergunning verleend.',
					'background' => 'Getoetst.',
					'besluittype' => 'https://ztc.example/besluittypen/7',
					'decisionType' => 'zgw-besluit',
					'subjectId' => 'case-uuid-1',
					'lifecycle' => 'decided',
					'decisionDate' => '2026-11-20T00:00:00+01:00',
				];
			}
		};

		$besluit = $this->store(delegation: $delegation, objects: $objects)->write(besluit: self::BESLUIT);

		self::assertSame(expected: [['dec-1', 'decidiq', '77']], actual: $objects->finds);
		self::assertSame(expected: 'dec-1', actual: $besluit['id']);
		self::assertSame(expected: 'https://ztc.example/besluittypen/7', actual: $besluit['decisionType']);
		self::assertSame(expected: 'case-uuid-1', actual: $besluit['case']);
		self::assertSame(expected: 'Vergunning verleend.', actual: $besluit['description']);
		self::assertSame(expected: 'Getoetst.', actual: $besluit['explanation']);
		self::assertArrayNotHasKey(key: 'lifecycle', array: $besluit);
	}//end testTheRaisedDecisionIsReadBackAsABesluit()

	/**
	 * A refused delegation is not caught here: the caller must not write locally.
	 *
	 * @return void
	 */
	public function testARefusedDelegationFailsClosed(): void {
		$delegation = $this->createMock(originalClassName: ContractDecisionDelegationService::class);
		$delegation->method('raiseRecordedDecision')->willThrowException(new RuntimeException('decidesk did not handle the decision request'));

		$this->expectException(exception: RuntimeException::class);
		$this->store(delegation: $delegation)->write(besluit: self::BESLUIT);
	}//end testARefusedDelegationFailsClosed()

	/**
	 * Without OpenRegister the decision cannot be read back, and that is an error.
	 *
	 * @return void
	 */
	public function testNoObjectStoreIsAnError(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->store()->readBack(decisionId: 'dec-1');
	}//end testNoObjectStoreIsAnError()
}//end class
