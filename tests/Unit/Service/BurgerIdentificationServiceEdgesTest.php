<?php

/**
 * BurgerIdentificationService edge-case unit tests
 *
 * The contacts lookup (empty identifier, unavailable manager, field choice,
 * failing search, first UID-carrying match) and the BSN masking and
 * pseudonymisation of the DigiD path.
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
 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T05
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\BurgerIdentificationService;
use OCA\Dossiq\Service\SettingsService;
use OCP\Contacts\IManager as IContactsManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Edge cases of BurgerIdentificationService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\BurgerIdentificationService::class)]
class BurgerIdentificationServiceEdgesTest extends TestCase {

	/**
	 * The settings mock.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settingsService;

	/**
	 * The container mock.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface $container;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The service under test.
	 *
	 * @var BurgerIdentificationService
	 */
	private BurgerIdentificationService $service;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settingsService = $this->createMock(originalClassName: SettingsService::class);
		$this->container = $this->createMock(originalClassName: ContainerInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$this->service = new BurgerIdentificationService(
			settingsService: $this->settingsService,
			container: $this->container,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * A container that answers this contacts manager.
	 *
	 * @param mixed $manager What the container answers.
	 *
	 * @return void
	 */
	private function containerAnswers(mixed $manager): void {
		$this->container->expects($this->once())
			->method('get')
			->with(IContactsManager::class)
			->willReturn($manager);
	}//end containerAnswers()

	/**
	 * A blank identifier answers '' without touching the container.
	 *
	 * @return void
	 */
	public function testBlankIdentifierAnswersEmptyWithoutLookup(): void {
		$this->container->expects($this->never())->method('get');

		$this->assertSame(expected: '', actual: $this->service->lookupByIdentifier(identifier: "  \t "));
	}//end testBlankIdentifierAnswersEmptyWithoutLookup()

	/**
	 * A container that cannot build the contacts manager answers ''.
	 *
	 * @return void
	 */
	public function testUnresolvableContactsManagerAnswersEmpty(): void {
		$this->container->expects($this->once())
			->method('get')
			->with(IContactsManager::class)
			->willThrowException(new RuntimeException('no contacts app'));
		$this->logger->expects($this->never())->method('warning');

		$this->assertSame(expected: '', actual: $this->service->lookupByIdentifier(identifier: 'a@b.nl'));
	}//end testUnresolvableContactsManagerAnswersEmpty()

	/**
	 * A container answering something that is not a contacts manager answers ''.
	 *
	 * @return void
	 */
	public function testNonManagerFromContainerAnswersEmpty(): void {
		$this->containerAnswers(manager: new stdClass());

		$this->assertSame(expected: '', actual: $this->service->lookupByIdentifier(identifier: '0612345678'));
	}//end testNonManagerFromContainerAnswersEmpty()

	/**
	 * An e-mail address is searched, trimmed, in the EMAIL field; the first UID wins.
	 *
	 * @return void
	 */
	public function testEmailIsSearchedInEmailFieldAndFirstUidWins(): void {
		$manager = $this->createMock(originalClassName: IContactsManager::class);
		$manager->expects($this->once())
			->method('search')
			->with('jan@example.nl', ['EMAIL'])
			->willReturn(
				[
					['FN' => 'No uid'],
					['FN' => 'Empty uid', 'UID' => ''],
					['FN' => 'Jan', 'UID' => 'uid-1'],
					['FN' => 'Later', 'UID' => 'uid-2'],
				]
			);
		$this->containerAnswers(manager: $manager);

		$this->assertSame(expected: 'contact:uid-1', actual: $this->service->lookupByIdentifier(identifier: '  jan@example.nl '));
	}//end testEmailIsSearchedInEmailFieldAndFirstUidWins()

	/**
	 * A phone number is searched in the TEL field.
	 *
	 * @return void
	 */
	public function testPhoneIsSearchedInTelField(): void {
		$manager = $this->createMock(originalClassName: IContactsManager::class);
		$manager->expects($this->once())
			->method('search')
			->with('+31612345678', ['TEL'])
			->willReturn([['UID' => 'tel-uid']]);
		$this->containerAnswers(manager: $manager);

		$this->assertSame(expected: 'contact:tel-uid', actual: $this->service->lookupByIdentifier(identifier: '+31612345678'));
	}//end testPhoneIsSearchedInTelField()

	/**
	 * Matches that carry no UID, or no matches at all, answer ''.
	 *
	 * @return void
	 */
	public function testMatchesWithoutUidAnswerEmpty(): void {
		$manager = $this->createMock(originalClassName: IContactsManager::class);
		$manager->method('search')->willReturnOnConsecutiveCalls([['FN' => 'Nobody'], ['UID' => '']], []);
		$this->container->method('get')->willReturn($manager);

		$this->assertSame(expected: '', actual: $this->service->lookupByIdentifier(identifier: 'x@y.nl'));
		$this->assertSame(expected: '', actual: $this->service->lookupByIdentifier(identifier: 'x@y.nl'));
	}//end testMatchesWithoutUidAnswerEmpty()

	/**
	 * A failing search is logged as a warning and answers ''.
	 *
	 * @return void
	 */
	public function testFailingSearchLogsWarningAndAnswersEmpty(): void {
		$manager = $this->createMock(originalClassName: IContactsManager::class);
		$manager->method('search')->willThrowException(new RuntimeException('carddav down'));
		$this->containerAnswers(manager: $manager);
		$this->logger->expects($this->once())
			->method('warning')
			->with('Dossiq: contacts lookup failed: carddav down', ['app' => 'dossiq']);

		$this->assertSame(expected: '', actual: $this->service->lookupByIdentifier(identifier: 'a@b.nl'));
	}//end testFailingSearchLogsWarningAndAnswersEmpty()

	/**
	 * The DigiD path logs a masked BSN (last two digits) and a stable pseudonym.
	 *
	 * @return void
	 */
	public function testDigiDLogsMaskedBsnAndAnswersStablePseudonym(): void {
		$this->logger->expects($this->once())
			->method('info')
			->with(
				'Dossiq: DigiD identification processed (BSN masked)',
				['app' => 'dossiq', 'bsn' => '*******82'],
			);

		$result = $this->service->resolveFromDigiD(bsn: ' 123456782 ');

		$expected = 'burger:' . substr(hash('sha256', 'dossiq-kcc:123456782'), 0, 24);
		$this->assertSame(expected: ['burgerId' => $expected, 'method' => 'digid'], actual: $result);
	}//end testDigiDLogsMaskedBsnAndAnswersStablePseudonym()

	/**
	 * A BSN of two characters or fewer is masked entirely.
	 *
	 * @return void
	 */
	public function testShortBsnIsMaskedEntirely(): void {
		$logged = [];
		$this->logger->method('info')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged[] = $context['bsn'];
			}
		);

		$this->service->resolveFromDigiD(bsn: '12');
		$this->service->resolveFromDigiD(bsn: '7');

		$this->assertSame(expected: ['**', '*'], actual: $logged);
	}//end testShortBsnIsMaskedEntirely()

	/**
	 * A score above the threshold with an empty candidate does not link.
	 *
	 * @return void
	 */
	public function testEmptyBurgerRefIsNeverIdentified(): void {
		$this->settingsService->expects($this->once())
			->method('getKccConfigValue')
			->with('identification_score_threshold')
			->willReturn('0.5');

		$result = $this->service->startIdentificatievragen(matched: ['name' => true, 'geboortedatum' => true, 'bsn' => 'yes'], burgerRef: '');

		$this->assertSame(
			expected: ['score' => 0.6, 'identified' => false, 'burgerId' => null, 'method' => 'identificatievragen'],
			actual: $result
		);
	}//end testEmptyBurgerRefIsNeverIdentified()
}//end class
