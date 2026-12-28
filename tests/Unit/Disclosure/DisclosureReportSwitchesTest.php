<?php

/**
 * Unit tests for the Woo review report switches.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Disclosure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Disclosure;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Settings\RenamedSettingKeys;
use OCA\Dossiq\Disclosure\DisclosureReportSwitches;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The switches are off unless an administrator said yes, and the throughput needs an existing reader group.
 *
 *
 * @spec openspec/specs/woo-review-reports/spec.md#requirement-both-reports-are-opt-in-per-organisation-off-by-default-req-wrr-001
 */
#[CoversClass(\OCA\Dossiq\Disclosure\DisclosureReportSwitches::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\RenamedSettingKeys::class)]
class DisclosureReportSwitchesTest extends TestCase {

	/**
	 * The switches over a stored configuration and a set of existing groups with their members.
	 *
	 * @param array<string, string> $stored The stored app config.
	 * @param array<string, list<string>> $groups Existing groups and their members.
	 *
	 * @return DisclosureReportSwitches The switches.
	 */
	private function switches(array $stored, array $groups = ['woo-leiding' => ['lead']], ?IUserSession $session = null): DisclosureReportSwitches {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($stored[$key] ?? $default)
		);
		$config->method('hasKey')->willReturnCallback(static fn (string $app, string $key): bool => array_key_exists($key, $stored));
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('groupExists')->willReturnCallback(static fn (string $gid): bool => isset($groups[$gid]));
		$groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $gid): bool => in_array($uid, ($groups[$gid] ?? []), true)
		);

		return new DisclosureReportSwitches(appConfig: $config, groupManager: $groupManager, userSession: $session);
	}//end switches()

	/**
	 * Unset, empty and anything but a yes read as off.
	 *
	 * @return void
	 */
	public function testAnythingButAYesIsOff(): void {
		foreach (['', 'false', '0', 'nee', 'maybe'] as $value) {
			$switches = $this->switches(stored: [DisclosureReportSwitches::PARTIES => $value]);
			$this->assertFalse(condition: $switches->isOn(switch: DisclosureReportSwitches::PARTIES), message: 'value '.$value);
		}

		$this->assertTrue(
			condition: $this->switches(stored: [DisclosureReportSwitches::PARTIES => 'true'])->isOn(switch: DisclosureReportSwitches::PARTIES)
		);
		$this->assertTrue(condition: $this->switches(stored: [DisclosureReportSwitches::PARTIES => '1'])->isOn(switch: DisclosureReportSwitches::PARTIES));
		$this->assertFalse($this->switches(stored: ['other' => 'true'])->isOn(switch: 'other'));
	}//end testAnythingButAYesIsOff()

	/**
	 * The throughput switch reads off when its reader group was deleted afterwards.
	 *
	 * @return void
	 */
	public function testThroughputIsOffWhenItsReaderGroupIsGone(): void {
		$on = [DisclosureReportSwitches::THROUGHPUT => 'true', DisclosureReportSwitches::READERS => 'woo-leiding'];
		$this->assertTrue(condition: $this->switches(stored: $on)->isOn(switch: DisclosureReportSwitches::THROUGHPUT));
		$this->assertFalse(condition: $this->switches(stored: $on, groups: [])->isOn(switch: DisclosureReportSwitches::THROUGHPUT));
		$this->assertFalse(
			$this->switches(stored: [DisclosureReportSwitches::THROUGHPUT => 'true'])->isOn(switch: DisclosureReportSwitches::THROUGHPUT)
		);
	}//end testThroughputIsOffWhenItsReaderGroupIsGone()

	/**
	 * Only a member of the existing reader group is a reader.
	 *
	 * @return void
	 */
	public function testOnlyAMemberOfTheReaderGroupReads(): void {
		$switches = $this->switches(stored: [DisclosureReportSwitches::READERS => ' woo-leiding ']);
		$this->assertSame('woo-leiding', $switches->readerGroup());
		$this->assertTrue($switches->maySeeThroughput(userId: 'lead'));
		$this->assertFalse($switches->maySeeThroughput(userId: 'admin'));
		$this->assertFalse($switches->maySeeThroughput(userId: ''));
		$this->assertFalse($this->switches(stored: [])->maySeeThroughput(userId: 'lead'));
	}//end testOnlyAMemberOfTheReaderGroupReads()

	/**
	 * A save that leaves the throughput on without an existing group is refused; other saves pass.
	 *
	 * @return void
	 */
	public function testASaveWithoutAnExistingReaderGroupIsRefused(): void {
		$switches = $this->switches(stored: []);
		$switches->assertSaveAllowed(data: ['register' => '5']);
		$switches->assertSaveAllowed(data: [DisclosureReportSwitches::THROUGHPUT => 'false']);
		$switches->assertSaveAllowed(data: [DisclosureReportSwitches::THROUGHPUT => true, DisclosureReportSwitches::READERS => 'woo-leiding']);

		$stillOn = $this->switches(stored: [DisclosureReportSwitches::THROUGHPUT => 'true', DisclosureReportSwitches::READERS => 'woo-leiding']);
		$refusals = [
			[$switches, [DisclosureReportSwitches::THROUGHPUT => 'true']],
			[$stillOn, [DisclosureReportSwitches::READERS => '']],
			[$switches, [DisclosureReportSwitches::LEGACY_KEYS[DisclosureReportSwitches::THROUGHPUT] => 'true']],
			[$stillOn, [DisclosureReportSwitches::LEGACY_KEYS[DisclosureReportSwitches::READERS] => '']],
		];
		foreach ($refusals as [$subject, $data]) {
			try {
				$subject->assertSaveAllowed(data: $data);
				$this->fail('Refusal expected for '.json_encode($data));
			} catch (RefusedException $e) {
				$this->assertSame(expected: DisclosureReportSwitches::RULE_NEEDS_READERS, actual: $e->getRule());
				$this->assertSame(422, $e->getStatus());
			}
		}
	}//end testASaveWithoutAnExistingReaderGroupIsRefused()

	/**
	 * A setting stored under its earlier key is read while the current key was never written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ui-facing-names/spec.md
	 */
	public function testTheEarlierKeyIsReadUntilTheCurrentOneIsWritten(): void {
		$legacy = ['wooReviewerThroughputReport' => 'true', 'wooReviewerThroughputReaders' => 'woo-leiding', 'wooCollectionPartiesReport' => 'true'];
		$switches = $this->switches(stored: $legacy);
		$this->assertTrue(condition: $switches->isOn(switch: DisclosureReportSwitches::THROUGHPUT));
		$this->assertTrue(condition: $switches->isOn(switch: DisclosureReportSwitches::PARTIES));
		$this->assertSame('woo-leiding', $switches->readerGroup());

		// Written under the current key, even empty, the current key wins.
		$switches = $this->switches(stored: $legacy + [DisclosureReportSwitches::PARTIES => 'false', DisclosureReportSwitches::READERS => '']);
		$this->assertFalse(condition: $switches->isOn(switch: DisclosureReportSwitches::PARTIES));
		$this->assertSame('', $switches->readerGroup());
	}//end testTheEarlierKeyIsReadUntilTheCurrentOneIsWritten()

	/**
	 * A save posted under the earlier keys is carried onto the current ones; the current key wins.
	 *
	 * @return void
	 */
	public function testASaveUnderTheEarlierKeysCarriesOntoTheCurrentOnes(): void {
		$this->assertSame(
			['wooCollectionPartiesReport' => 'true', DisclosureReportSwitches::PARTIES => 'true'],
			(new RenamedSettingKeys(earlierKeys: DisclosureReportSwitches::LEGACY_KEYS))->carry(data: ['wooCollectionPartiesReport' => 'true'])
		);
		$this->assertSame(
			[DisclosureReportSwitches::PARTIES => 'false', 'wooCollectionPartiesReport' => 'true'],
			(new RenamedSettingKeys(earlierKeys: DisclosureReportSwitches::LEGACY_KEYS))->carry(data: [
				DisclosureReportSwitches::PARTIES => 'false',
				'wooCollectionPartiesReport' => 'true'
			])
		);
	}//end testASaveUnderTheEarlierKeysCarriesOntoTheCurrentOnes()
	/**
	 * A session signed in as the given user, or signed out for null.
	 *
	 * @param string|null $uid The user id, null for no user.
	 *
	 * @return IUserSession The session.
	 */
	private function sessionOf(?string $uid): IUserSession {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return $session;
	}//end sessionOf()

	/**
	 * Nothing is offered without a signed-in user or without a session at all.
	 *
	 * @return void
	 */
	public function testNothingIsOfferedWithoutASignedInUser(): void {
		$on = [
			DisclosureReportSwitches::THROUGHPUT => 'true',
			DisclosureReportSwitches::READERS => 'woo-leiding',
			DisclosureReportSwitches::PARTIES => 'true'
		];
		$none = ['throughput' => false, 'parties' => false];

		$this->assertSame(expected: $none, actual: $this->switches(stored: $on, session: $this->sessionOf(uid: null))->offeredToCurrentUser());
		$this->assertSame(expected: $none, actual: $this->switches(stored: $on)->offeredToCurrentUser());
	}//end testNothingIsOfferedWithoutASignedInUser()

	/**
	 * The throughput report is offered only to a reader while it is on; the parties report to everyone while it is on.
	 *
	 * @return void
	 */
	public function testTheMenuOffersEachReportByItsOwnRule(): void {
		$on = [
			DisclosureReportSwitches::THROUGHPUT => 'true',
			DisclosureReportSwitches::READERS => 'woo-leiding',
			DisclosureReportSwitches::PARTIES => 'true'
		];

		$this->assertSame(
			expected: ['throughput' => true, 'parties' => true],
			actual: $this->switches(stored: $on, session: $this->sessionOf(uid: 'lead'))->offeredToCurrentUser()
		);
		$this->assertSame(
			expected: ['throughput' => false, 'parties' => true],
			actual: $this->switches(stored: $on, session: $this->sessionOf(uid: 'clerk'))->offeredToCurrentUser()
		);

		$off = [
			DisclosureReportSwitches::THROUGHPUT => 'false',
			DisclosureReportSwitches::READERS => 'woo-leiding',
			DisclosureReportSwitches::PARTIES => 'no'
		];
		$this->assertSame(
			expected: ['throughput' => false, 'parties' => false],
			actual: $this->switches(stored: $off, session: $this->sessionOf(uid: 'lead'))->offeredToCurrentUser()
		);
	}//end testTheMenuOffersEachReportByItsOwnRule()

	/**
	 * A boolean is its own answer; strings are read case- and space-insensitively.
	 *
	 * @return void
	 */
	public function testTruthyReadsBooleansAndYesWords(): void {
		$this->assertTrue(condition: DisclosureReportSwitches::truthy(value: true));
		$this->assertFalse(condition: DisclosureReportSwitches::truthy(value: false));
		$this->assertTrue(condition: DisclosureReportSwitches::truthy(value: ' ON '));
		$this->assertTrue(condition: DisclosureReportSwitches::truthy(value: 'Yes'));
		$this->assertTrue(condition: DisclosureReportSwitches::truthy(value: 1));
		$this->assertFalse(condition: DisclosureReportSwitches::truthy(value: 'ja'));
		$this->assertFalse(condition: DisclosureReportSwitches::truthy(value: null));
	}//end testTruthyReadsBooleansAndYesWords()
}//end class
