<?php

/**
 * RequestCaseIntake unavailable-dependency tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Woo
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Woo;

use OCA\Dossiq\Disclosure\DisclosureReceivedAnswers;
use OCA\Dossiq\Disclosure\DisclosureRequestRefused;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Intake\RequestCaseIntake;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A Woo request arriving when OpenRegister or the date reader is missing.
 */
#[CoversClass(\OCA\Dossiq\Service\Intake\RequestCaseIntake::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureRequestForm::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureRequestRefused::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\SystemCaseStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\CollectionCaseLinks::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\CaseOpeningDefaults::class)]
class WooRequestIntakeCoverageTest extends TestCase {

	/**
	 * A request the form accepts.
	 */
	private const REQUEST = ['origin' => 'portal-form', 'subjectRef' => '', 'onderwerp' => 'Vergunningen 2026', 'verzoekerNaam' => 'Jan'];

	/**
	 * The intake without an object service.
	 *
	 * @param DisclosureReceivedAnswers|null $answers The date reader.
	 *
	 * @return RequestCaseIntake
	 */
	private function intake(?DisclosureReceivedAnswers $answers): RequestCaseIntake {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn(null);
		$settings->method('getConfigValue')->willReturn('dossiq');

		return new RequestCaseIntake(
			settingsService: $settings,
			urlGenerator: $this->createMock(originalClassName: IURLGenerator::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			receivedAnswers: $answers,
		);
	}//end intake()

	/**
	 * Starting a request without OpenRegister is refused as unavailable.
	 *
	 * @return void
	 */
	public function testStartWithoutOpenRegisterIsUnavailable(): void {
		try {
			$this->intake(answers: null)->start(request: self::REQUEST);
			$this->fail(message: 'Expected a refusal');
		} catch (DisclosureRequestRefused $e) {
			$this->assertSame(expected: DisclosureRequestRefused::UNAVAILABLE, actual: $e->getReason());
			$this->assertSame(expected: 'OpenRegister or the dossiq register is missing.', actual: $e->getDetail());
		}
	}//end testStartWithoutOpenRegisterIsUnavailable()

	/**
	 * A received request without the date reader answers unavailable.
	 *
	 * @return void
	 */
	public function testReceiveWithoutTheDateReaderIsUnavailable(): void {
		$answer = $this->intake(answers: null)->receive(answers: ['onderwerp' => 'x']);

		$this->assertSame(expected: 'unavailable', actual: $answer['outcome']);
		$this->assertSame(expected: 'The date reader is not available.', actual: $answer['message']);
	}//end testReceiveWithoutTheDateReaderIsUnavailable()

	/**
	 * A received request without OpenRegister answers unavailable.
	 *
	 * @return void
	 */
	public function testReceiveWithoutOpenRegisterIsUnavailable(): void {
		$answers = $this->createMock(originalClassName: DisclosureReceivedAnswers::class);
		$answers->method('toRequest')->willReturn(self::REQUEST);
		$answers->method('intake')->willReturn([]);

		$answer = $this->intake(answers: $answers)->receive(answers: ['onderwerp' => 'x']);

		$this->assertSame(expected: 'unavailable', actual: $answer['outcome']);
		$this->assertSame(expected: 'OpenRegister or the dossiq register is missing.', actual: $answer['message']);
		$this->assertSame(expected: '', actual: $answer['requestId']);
	}//end testReceiveWithoutOpenRegisterIsUnavailable()
}//end class
