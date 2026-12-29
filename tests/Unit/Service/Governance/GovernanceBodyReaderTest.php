<?php

/**
 * Unit tests for GovernanceBodyReader: decidiq's answer overrides the local
 * row only when it found the body; an absent or failing decidiq and a body
 * not yet migrated both fall back to the local row; and an archived body in
 * decidiq refuses a new referral in AdvisoryCommitteeService.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Governance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/migrate-committees-to-decidiq/spec.md#requirement-req-mcd-003-reads-resolve-from-decidiq-falling-back-locally
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Governance;

use OCA\Decidiq\Event\GovernanceBodyStateRequestedEvent;
use OCA\Dossiq\Service\Governance\GovernanceBodyReader;
use OCA\Dossiq\Tests\Support\MakesBezwaarAuditTrail;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Governance\GovernanceBodyReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Objection\AdvisoryCommitteeService::class)]
#[UsesClass(\OCA\Dossiq\Service\Audit\RecordEntryTrail::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectAuditEvents::class)]
#[UsesClass(\OCA\Dossiq\Service\Advice\AdviceTransitionGuards::class)]
#[UsesClass(\OCA\Dossiq\Service\Advice\AdviceTransitionWriter::class)]
#[UsesClass(\OCA\Dossiq\Service\Audit\RecordEntryCommand::class)]
class GovernanceBodyReaderTest extends TestCase {
	use MakesBezwaarAuditTrail;

	/**
	 * Every read the dispatcher carried.
	 *
	 * @var list<GovernanceBodyStateRequestedEvent>
	 */
	private array $asked = [];

	/**
	 * A reader over a dispatcher that answers like decidiq would.
	 *
	 * @param string                    $mode   `found`, `missing`, `absent` or `throws`.
	 * @param array<string, mixed>|null $body   The body decidiq holds, for `found`.
	 *
	 * @return GovernanceBodyReader The reader.
	 */
	private function reader(string $mode, ?array $body = null): GovernanceBodyReader {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (object $event) use ($mode, $body): void {
				if ($event instanceof GovernanceBodyStateRequestedEvent === false) {
					return;
				}

				$this->asked[] = $event;
				if ($mode === 'throws') {
					throw new RuntimeException('listener exploded');
				}

				if ($mode === 'absent') {
					return;
				}

				$event->setHandled(true);
				if ($mode === 'found' && $body !== null) {
					$event->setGovernanceBody($body);
				}
			}
		);

		return new GovernanceBodyReader(eventDispatcher: $dispatcher, logger: new NullLogger());
	}//end reader()

	/**
	 * A found body overrides active, the name and the roster, and asks by the
	 * key the write raised it under.
	 *
	 * @return void
	 */
	public function testAFoundBodyOverridesTheLocalRow(): void {
		$row = ['id' => 'committee-1', 'name' => 'BAC oud', 'active' => true, 'chair' => 'old-chair', 'governanceBodyId' => 'gb-9'];
		$body = [
			'id' => 'gb-9',
			'name' => 'Bezwaarschriftencommissie',
			'active' => false,
			'members' => [
				['uid' => 'jan', 'name' => 'Jan', 'role' => 'chair', 'external' => true],
				['uid' => 'piet', 'name' => 'Piet', 'role' => 'secretary', 'external' => false],
				['uid' => 'kees', 'name' => 'Kees', 'role' => 'member', 'external' => true],
				['uid' => 'anna', 'name' => 'Anna', 'role' => 'deputy', 'external' => false],
			],
		];

		$resolved = $this->reader(mode: 'found', body: $body)->resolve(row: $row);

		self::assertFalse(condition: $resolved['active']);
		self::assertSame(expected: 'Bezwaarschriftencommissie', actual: $resolved['name']);
		self::assertSame(expected: 'jan', actual: $resolved['chair']);
		self::assertSame(expected: 'piet', actual: $resolved['secretary']);
		self::assertSame(
			expected: [
				['uid' => 'kees', 'displayName' => 'Kees', 'role' => 'member', 'external' => true],
				['uid' => 'anna', 'displayName' => 'Anna', 'role' => 'deputy', 'external' => false],
			],
			actual: $resolved['members']
		);
		self::assertSame(expected: 'decidiq', actual: $resolved[GovernanceBodyReader::SOURCE_KEY]);
		self::assertSame(expected: 'dossiq', actual: $this->asked[0]->getSourceApp());
		self::assertSame(expected: 'committee-1', actual: $this->asked[0]->getExternalReference());
		self::assertSame(expected: 'gb-9', actual: $this->asked[0]->getGovernanceBodyId());
	}//end testAFoundBodyOverridesTheLocalRow()

	/**
	 * Only the first chair and the first secretary take their field; a second
	 * one, and a member without a role, join the plain members as members, and
	 * a member that is not a row or has no uid is left out.
	 *
	 * @return void
	 */
	public function testTheRosterSeatsOnlyTheFirstChairAndSecretary(): void {
		$body = [
			'id' => 'gb-9',
			'members' => [
				'not a member',
				['uid' => '  ', 'role' => 'chair'],
				['uid' => ' jan ', 'name' => 'Jan', 'role' => 'chair'],
				['uid' => 'els', 'name' => 'Els', 'role' => 'chair', 'external' => 'yes'],
				['uid' => 'piet', 'role' => 'secretary'],
				['uid' => 'mo', 'name' => 'Mo', 'role' => 'secretary', 'external' => true],
				['uid' => 'kees'],
			],
		];

		$resolved = $this->reader(mode: 'found', body: $body)->resolve(row: ['id' => 'committee-1', 'governanceBodyId' => 'gb-9']);

		self::assertSame(expected: 'jan', actual: $resolved['chair']);
		self::assertSame(expected: 'piet', actual: $resolved['secretary']);
		self::assertSame(
			expected: [
				['uid' => 'els', 'displayName' => 'Els', 'role' => 'member', 'external' => false],
				['uid' => 'mo', 'displayName' => 'Mo', 'role' => 'member', 'external' => true],
				['uid' => 'kees', 'displayName' => '', 'role' => 'member', 'external' => false],
			],
			actual: $resolved['members']
		);
	}//end testTheRosterSeatsOnlyTheFirstChairAndSecretary()

	/**
	 * An absent decidiq, a failing read and a body not yet migrated all keep the
	 * local row as it is, with no error.
	 *
	 * @return void
	 */
	public function testEveryOtherAnswerFallsBackToTheLocalRow(): void {
		$row = ['id' => 'committee-1', 'name' => 'BAC', 'active' => true, 'chair' => 'jan'];

		foreach (['absent', 'throws', 'missing'] as $mode) {
			$resolved = $this->reader(mode: $mode)->resolve(row: $row);

			self::assertTrue(condition: $resolved['active'], message: $mode);
			self::assertSame(expected: 'jan', actual: $resolved['chair'], message: $mode);
			self::assertSame(expected: 'local', actual: $resolved[GovernanceBodyReader::SOURCE_KEY], message: $mode);
		}
	}//end testEveryOtherAnswerFallsBackToTheLocalRow()

	/**
	 * A committee archived in decidiq refuses a new referral, though its local
	 * copy still says active.
	 *
	 * @return void
	 */
	public function testACommitteeArchivedInDecidiqRefusesANewReferral(): void {
		$this->startBezwaarStore();
		$this->store->seed('objectionAdvisoryCommittee', 'committee-1', ['name' => 'BAC', 'active' => true, 'governanceBodyId' => 'gb-9']);

		$service = $this->realAdvisoryService(
			trail: $this->bezwaarAuditTrail(),
			governanceBodies: $this->reader(mode: 'found', body: ['id' => 'gb-9', 'name' => 'BAC', 'active' => false, 'members' => []])
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Committee is archived and cannot accept new bezwaaren');
		$service->assignToCommittee(objectionId: 'bezwaar-1', commissieId: 'committee-1');
	}//end testACommitteeArchivedInDecidiqRefusesANewReferral()

	/**
	 * Without decidiq the local row decides, and the referral goes through.
	 *
	 * @return void
	 */
	public function testWithoutDecidiqTheLocalRowDecides(): void {
		$this->startBezwaarStore();
		$this->store->seed('objectionAdvisoryCommittee', 'committee-1', ['name' => 'BAC', 'active' => true]);

		$service = $this->realAdvisoryService(trail: $this->bezwaarAuditTrail(), governanceBodies: $this->reader(mode: 'absent'));

		$saved = $service->assignToCommittee(objectionId: 'bezwaar-1', commissieId: 'committee-1');

		self::assertSame(expected: 'assigned', actual: $saved['status']);
	}//end testWithoutDecidiqTheLocalRowDecides()
	/**
	 * knownToDecidiq: true found, false only for decidiq's explicit "not found",
	 * null for an absent or failing decidiq and for no id; asked by decidiq's id.
	 *
	 * @return void
	 */
	public function testKnownToDecidiqKeepsAnOutageApartFromANo(): void {
		self::assertTrue(condition: $this->reader(mode: 'found', body: ['id' => 'gb-9'])->knownToDecidiq(bodyId: 'gb-9'));
		self::assertSame(expected: 'gb-9', actual: $this->asked[0]->getGovernanceBodyId());
		self::assertFalse(condition: $this->reader(mode: 'missing')->knownToDecidiq(bodyId: 'gb-0'));
		self::assertNull(actual: $this->reader(mode: 'absent')->knownToDecidiq(bodyId: 'gb-9'));
		self::assertNull(actual: $this->reader(mode: 'throws')->knownToDecidiq(bodyId: 'gb-9'));
		self::assertNull(actual: $this->reader(mode: 'found', body: ['id' => 'gb-9'])->knownToDecidiq(bodyId: ' '));
	}//end testKnownToDecidiqKeepsAnOutageApartFromANo()

	/**
	 * Drop the function overrides a test put in place.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * Without decidiq's state event the local row decides and nothing is asked.
	 *
	 * @return void
	 */
	public function testWithoutTheStateEventClassTheLocalRowDecides(): void {
		FunctionShadow::override('class_exists', static fn (string $class, bool $autoload = true): bool => ($class === '\\' . GovernanceBodyStateRequestedEvent::class ? false : \class_exists($class, $autoload)));

		$resolved = $this->reader(mode: 'found', body: ['id' => 'gb-9', 'name' => 'Decidiq'])->resolve(row: ['id' => 'committee-1', 'name' => 'BAC', 'governanceBodyId' => 'gb-9']);

		self::assertSame(expected: 'BAC', actual: $resolved['name']);
		self::assertSame(expected: 'local', actual: $resolved[GovernanceBodyReader::SOURCE_KEY]);
		self::assertSame(expected: [], actual: $this->asked);
	}//end testWithoutTheStateEventClassTheLocalRowDecides()

	/**
	 * A row naming neither itself nor a governance body is not asked about.
	 *
	 * @return void
	 */
	public function testARowNamingNoBodyIsNotAskedAbout(): void {
		$resolved = $this->reader(mode: 'found', body: ['id' => 'gb-9', 'name' => 'Decidiq'])->resolve(row: ['name' => 'BAC', 'governanceBodyId' => '  ']);

		self::assertSame(expected: 'BAC', actual: $resolved['name']);
		self::assertSame(expected: 'local', actual: $resolved[GovernanceBodyReader::SOURCE_KEY]);
		self::assertSame(expected: [], actual: $this->asked);
	}//end testARowNamingNoBodyIsNotAskedAbout()
}//end class
