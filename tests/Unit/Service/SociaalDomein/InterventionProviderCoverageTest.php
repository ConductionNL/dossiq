<?php

/**
 * InterventionProvider resolve coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\SociaalDomein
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
 * @spec openspec/specs/dossiq-sociaal-domein-jeugdwet/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\SociaalDomein;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\SociaalDomein\InterventionProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The arms of resolve() where no party comes back.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\SociaalDomein\InterventionProvider::class)]
class InterventionProviderCoverageTest extends TestCase {

	/**
	 * The settings seam.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settings;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings = $this->createMock(originalClassName: SettingsService::class);
		$this->logger   = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The provider under test.
	 *
	 * @return InterventionProvider
	 */
	private function provider(): InterventionProvider {
		return new InterventionProvider(settingsService: $this->settings, logger: $this->logger);
	}//end provider()

	/**
	 * A typed name or a missing object never reaches the contact service.
	 *
	 * @return void
	 */
	public function testNonReferenceOrMissingObjectResolvesToNull(): void {
		$this->settings->expects($this->never())->method('getOpenRegisterClass');

		$this->assertNull(actual: $this->provider()->resolve(reference: 'Buurtteam', objectId: 'plan-1'));
		$this->assertNull(actual: $this->provider()->resolve(reference: 'user:anna', objectId: '  '));
	}//end testNonReferenceOrMissingObjectResolvesToNull()

	/**
	 * A contact service that fails is logged with the object and answers null.
	 *
	 * @return void
	 */
	public function testFailingContactServiceIsLoggedAndAnswersNull(): void {
		$contacts = new class {
			/**
			 * Fail.
			 *
			 * @param string $objectId The object.
			 *
			 * @return array<string, mixed>
			 */
			public function getContactsForObject(string $objectId): array {
				throw new RuntimeException('carddav down');
			}//end getContactsForObject()
		};
		$this->settings->method('getOpenRegisterClass')
			->with(InterventionProvider::CONTACT_SERVICE)
			->willReturn($contacts);
		$this->logger->expects($this->once())->method('warning')->with(
			'InterventionProvider: the contacts of a plan could not be read',
			['object' => 'plan-1', 'error' => 'carddav down']
		);

		$this->assertNull(actual: $this->provider()->resolve(reference: 'user:anna', objectId: 'plan-1'));
	}//end testFailingContactServiceIsLoggedAndAnswersNull()

	/**
	 * A listing without the reference, or of the wrong shape, answers null.
	 *
	 * @return void
	 */
	public function testListingWithoutTheReferenceAnswersNull(): void {
		$contacts = new class {
			/**
			 * The listings handed out, in order.
			 *
			 * @var array<int, mixed>
			 */
			public array $listings = [
				['results' => [['contactUid' => 'user:bob', 'displayName' => 'Bob'], 'not-a-row']],
				'not-a-listing',
			];

			/**
			 * The next listing.
			 *
			 * @param string $objectId The object.
			 *
			 * @return mixed
			 */
			public function getContactsForObject(string $objectId): mixed {
				return array_shift($this->listings);
			}//end getContactsForObject()
		};
		$this->settings->method('getOpenRegisterClass')->willReturn($contacts);
		$this->logger->expects($this->never())->method('warning');

		$this->assertNull(actual: $this->provider()->resolve(reference: 'user:anna', objectId: 'plan-1'));
		$this->assertNull(actual: $this->provider()->resolve(reference: 'user:anna', objectId: 'plan-1'));
	}//end testListingWithoutTheReferenceAnswersNull()
}//end class
