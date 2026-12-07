<?php

/**
 * The reusable steps of a case type, as the Phases and tasks tab lists them.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseType
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/case-type-phases-tab-cards/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseType;

use OCA\Dossiq\Kernel\Contracts\ReusableProcessStepServiceInterface;
use OCA\Dossiq\Service\CaseType\CaseTypeReusableSteps;
use OCA\Dossiq\Service\Starter\ReusableProcessStepService;
use OCA\Dossiq\Tests\Support\StarterStoreHarness;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Unit tests for CaseTypeReusableSteps and the one-pass user read under it.
 *
 * @covers \OCA\Dossiq\Service\CaseType\CaseTypeReusableSteps
 * @covers \OCA\Dossiq\Service\Starter\ReusableProcessStepService
 *
 * @uses \OCA\Dossiq\Service\Starter\StarterStore
 * @uses \OCA\Dossiq\Service\Support\LanguageMapText
 */
class CaseTypeReusableStepsTest extends TestCase {

	/**
	 * The store and its rows.
	 *
	 * @var StarterStoreHarness
	 */
	private StarterStoreHarness $harness;

	/**
	 * Two steps: one used by two case types, one by three.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->harness = new StarterStoreHarness(test: $this);

		$this->harness->seed(schema: 'reusableStep', uuid: 'step-welstand', row: ['id' => 'step-welstand', 'name' => 'Welstandsadvies vragen', 'leadTimeDays' => 10]);
		$this->harness->seed(schema: 'reusableStep', uuid: 'step-ontvangst', row: ['id' => 'step-ontvangst', 'name' => 'Ontvangst bevestigen']);
		$this->harness->seed(schema: 'caseType', uuid: 'ct-regulier', row: ['id' => 'ct-regulier', 'title' => 'Omgevingsvergunning regulier', 'reusableSteps' => ['step-welstand', 'step-ontvangst']]);
		$this->harness->seed(schema: 'caseType', uuid: 'ct-uitgebreid', row: ['id' => 'ct-uitgebreid', 'title' => 'Omgevingsvergunning uitgebreid', 'reusableSteps' => ['step-welstand', 'step-ontvangst', 'step-ontvangst']]);
		$this->harness->seed(schema: 'caseType', uuid: 'ct-klacht', row: ['id' => 'ct-klacht', 'title' => 'Klacht', 'reusableSteps' => ['step-ontvangst']]);
		$this->harness->seed(schema: 'caseType', uuid: 'ct-leeg', row: ['id' => 'ct-leeg', 'title' => 'Melding']);
	}//end setUp()

	/**
	 * The reader's language: t() fills %1$s, n() picks the form and fills %n.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);
		$l10n->method('n')->willReturnCallback(
			static fn (string $singular, string $plural, int $count): string => str_replace('%n', (string) $count, ($count === 1 ? $singular : $plural))
		);

		return $l10n;
	}//end l10n()

	/**
	 * The service under test, over the real step service and the in-memory register.
	 *
	 * @return CaseTypeReusableSteps
	 */
	private function steps(): CaseTypeReusableSteps {
		return new CaseTypeReusableSteps(
			steps: new ReusableProcessStepService($this->harness->store, new NullLogger()),
			l10n: $this->l10n(),
		);
	}//end steps()

	/**
	 * Two users are named, the lead time is in words and the pill counts them;
	 * three users are counted, and a step named twice by one type counts that type once.
	 *
	 * @return void
	 */
	public function testEachStepSaysWhoUsesIt(): void {
		$answer = $this->steps()->stepsFor(caseTypeId: 'ct-regulier');

		self::assertNotNull(actual: $answer);
		self::assertSame(expected: 2, actual: $answer['total']);
		self::assertSame(
			expected: [
				'id'          => 'step-welstand',
				'name'        => 'Welstandsadvies vragen',
				'summary'     => 'Reusable · lead time 10 working days · used by Omgevingsvergunning regulier and Omgevingsvergunning uitgebreid',
				'usage'       => '2 case types',
				'usedByCount' => 2,
			],
			actual: $answer['items'][0]
		);
		self::assertSame(expected: 'Reusable · used by 3 case types', actual: $answer['items'][1]['summary']);
		self::assertSame(expected: '3 case types', actual: $answer['items'][1]['usage']);
	}//end testEachStepSaysWhoUsesIt()

	/**
	 * A case type that names no reusable step answers an empty list, not an error.
	 *
	 * @return void
	 */
	public function testACaseTypeWithoutStepsIsEmpty(): void {
		self::assertSame(expected: ['items' => [], 'total' => 0], actual: $this->steps()->stepsFor(caseTypeId: 'ct-leeg'));
	}//end testACaseTypeWithoutStepsIsEmpty()

	/**
	 * One user is named alone.
	 *
	 * @return void
	 */
	public function testOneUserIsNamed(): void {
		$this->harness->seed(schema: 'reusableStep', uuid: 'step-eigen', row: ['id' => 'step-eigen', 'name' => 'Hoorzitting']);
		$this->harness->seed(schema: 'caseType', uuid: 'ct-bezwaar', row: ['id' => 'ct-bezwaar', 'title' => 'Bezwaar', 'reusableSteps' => ['step-eigen']]);

		$answer = $this->steps()->stepsFor(caseTypeId: 'ct-bezwaar');

		self::assertSame(expected: 'Reusable · used by Bezwaar', actual: ($answer['items'][0]['summary'] ?? null));
		self::assertSame(expected: '1 case type', actual: ($answer['items'][0]['usage'] ?? null));
	}//end testOneUserIsNamed()

	/**
	 * An unreachable register answers null, so the endpoint can say so instead of an empty list.
	 *
	 * @return void
	 */
	public function testAnUnreachableRegisterIsNull(): void {
		$unreachable = $this->createMock(ReusableProcessStepServiceInterface::class);
		$unreachable->method('stepsOf')->willReturn([['id' => 'step-1', 'name' => 'Toets']]);
		$unreachable->method('usersOfSteps')->willReturn(null);

		self::assertNull(actual: (new CaseTypeReusableSteps(steps: $unreachable, l10n: $this->l10n()))->stepsFor(caseTypeId: 'ct-1'));

		$missing = $this->createMock(ReusableProcessStepServiceInterface::class);
		$missing->method('stepsOf')->willReturn(null);

		self::assertNull(actual: (new CaseTypeReusableSteps(steps: $missing, l10n: $this->l10n()))->stepsFor(caseTypeId: 'ct-1'));
	}//end testAnUnreachableRegisterIsNull()

	/**
	 * The users of several steps are read in one pass, and no steps read nothing.
	 *
	 * @return void
	 */
	public function testUsersOfSeveralStepsAreReadTogether(): void {
		$service = new ReusableProcessStepService($this->harness->store, new NullLogger());

		self::assertSame(
			expected: [
				'step-welstand' => ['Omgevingsvergunning regulier', 'Omgevingsvergunning uitgebreid'],
				'step-nobody'   => [],
			],
			actual: $service->usersOfSteps(stepIds: ['step-welstand', 'step-nobody'])
		);
		self::assertSame(expected: [], actual: $service->usersOfSteps(stepIds: []));
	}//end testUsersOfSeveralStepsAreReadTogether()
}//end class
