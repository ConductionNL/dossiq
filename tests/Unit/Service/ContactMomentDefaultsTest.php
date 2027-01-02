<?php

/**
 * The defaults a contactmoment takes when its fields are blank.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\ContactMomentService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Reads the defaults ContactMomentService::defaultsFor fills in.
 *
 * @covers \OCA\Dossiq\Service\ContactMomentService
 */
class ContactMomentDefaultsTest extends TestCase {

	use MakesCaseDateNormaliser;

	/**
	 * A service whose signed-in user has the given uid, or nobody when null.
	 *
	 * @param string|null $uid The signed-in user's uid.
	 *
	 * @return ContactMomentService
	 */
	private function service(?string $uid): ContactMomentService {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return new ContactMomentService(
			settingsService: $this->createMock(originalClassName: SettingsService::class),
			userSession: $session,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			dates: $this->caseDates(),
		);
	}//end service()

	/**
	 * A blank record takes the signed-in user, the unidentified method and the information request nature.
	 *
	 * @return void
	 */
	public function testABlankRecordTakesEveryDefault(): void {
		$this->assertSame(
			expected: ['kccEmployeeId' => 'alice', 'identificationMethod' => 'non_geidentificeerd', 'nature' => 'informatieverzoek'],
			actual: $this->service(uid: 'alice')->defaultsFor(record: [])
		);
	}//end testABlankRecordTakesEveryDefault()

	/**
	 * A supplied field is kept, and a padded blank counts as blank.
	 *
	 * @return void
	 */
	public function testASuppliedFieldIsKeptAndWhitespaceIsBlank(): void {
		$record = ['kccEmployeeId' => 'bob', 'identificationMethod' => 'digid', 'nature' => '   '];

		$this->assertSame(
			expected: ['nature' => 'informatieverzoek'],
			actual: $this->service(uid: 'alice')->defaultsFor(record: $record)
		);
	}//end testASuppliedFieldIsKeptAndWhitespaceIsBlank()

	/**
	 * Nobody signed in leaves the employee out, and the linked case becomes the related cases only when none are given.
	 *
	 * @return void
	 */
	public function testNoUserLeavesTheEmployeeOutAndTheCaseFillsRelatedCases(): void {
		$service = $this->service(uid: null);
		$filled = ['identificationMethod' => 'digid', 'nature' => 'complaint'];

		$this->assertSame(
			expected: ['relatedCases' => ['case-1']],
			actual: $service->defaultsFor(record: ($filled + ['case' => ' case-1 ']))
		);
		$this->assertSame(
			expected: [],
			actual: $service->defaultsFor(record: ($filled + ['case' => 'case-1', 'relatedCases' => ['case-2']]))
		);
		$this->assertSame(
			expected: [],
			actual: $service->defaultsFor(record: ($filled + ['case' => '']))
		);
	}//end testNoUserLeavesTheEmployeeOutAndTheCaseFillsRelatedCases()
}//end class
