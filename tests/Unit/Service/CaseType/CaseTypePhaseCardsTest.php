<?php

/**
 * The handling block and the reusable steps of a case type, for its Phases and tasks cards.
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
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseType;

use OCA\Dossiq\Kernel\Contracts\BoundFormsCheckInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\ReusableProcessStepServiceInterface;
use OCA\Dossiq\Service\CaseType\CaseTypePhaseCards;
use OCA\Dossiq\Service\Starter\ReusableProcessStepService;
use OCA\Dossiq\Tests\Support\StarterStoreHarness;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for CaseTypePhaseCards and the one-pass user read under it.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseType\CaseTypePhaseCards::class)]
#[CoversClass(\OCA\Dossiq\Service\Starter\ReusableProcessStepService::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeHandling::class)]
#[UsesClass(\OCA\Dossiq\Service\Starter\StarterStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class CaseTypePhaseCardsTest extends TestCase {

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

		$this->seed(schema: 'reusableStep', row: ['id' => 'step-welstand', 'name' => 'Welstandsadvies vragen', 'leadTimeDays' => 10]);
		$this->seed(schema: 'reusableStep', row: ['id' => 'step-ontvangst', 'name' => 'Ontvangst bevestigen']);
		$this->seed(
			schema: 'caseType',
			row: ['id' => 'ct-regulier', 'title' => 'Omgevingsvergunning regulier', 'reusableSteps' => ['step-welstand', 'step-ontvangst']]
		);
		$this->seed(
			schema: 'caseType',
			row: [
				'id'            => 'ct-uitgebreid',
				'title'         => 'Omgevingsvergunning uitgebreid',
				'reusableSteps' => ['step-welstand', 'step-ontvangst', 'step-ontvangst'],
			]
		);
		$this->seed(schema: 'caseType', row: ['id' => 'ct-klacht', 'title' => 'Klacht', 'reusableSteps' => ['step-ontvangst']]);
		$this->seed(schema: 'caseType', row: ['id' => 'ct-leeg', 'title' => 'Melding']);
	}//end setUp()

	/**
	 * Seed one row under its own id.
	 *
	 * @param string               $schema The schema slug.
	 * @param array<string, mixed> $row    The row, with its `id`.
	 *
	 * @return void
	 */
	private function seed(string $schema, array $row): void {
		$this->harness->seed(schema: $schema, uuid: $row['id'], row: $row);
	}//end seed()

	/**
	 * The reader's language: t() fills %1$s, n() picks the form and fills %n.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $singular, string $plural, int $count): string {
				$form = $plural;
				if ($count === 1) {
					$form = $singular;
				}

				return str_replace('%n', (string) $count, $form);
			}
		);

		return $l10n;
	}//end l10n()

	/**
	 * The service under test, over the real step service and the in-memory register.
	 *
	 * @param array<string, mixed>             $caseType The effective case type the resolver answers.
	 * @param array<int, array<string, mixed>> $forms    The bound forms the check answers.
	 *
	 * @return CaseTypePhaseCards
	 */
	private function cards(array $caseType = [], array $forms = []): CaseTypePhaseCards {
		$resolver = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		$resolver->method('effectiveCaseType')->willReturn($caseType);

		$check = $this->createMock(originalClassName: BoundFormsCheckInterface::class);
		$check->method('boundForms')->willReturn($forms);

		return new CaseTypePhaseCards(
			resolver: $resolver,
			forms: $check,
			steps: $this->stepService(),
			l10n: $this->l10n(),
		);
	}//end cards()

	/**
	 * The real step service over the in-memory register.
	 *
	 * @return ReusableProcessStepService
	 */
	private function stepService(): ReusableProcessStepService {
		return new ReusableProcessStepService(store: $this->harness->store, logger: new NullLogger());
	}//end stepService()

	/**
	 * Two users are named, the lead time is in words and the pill counts them;
	 * three users are counted, and a step named twice by one type counts that type once.
	 *
	 * @return void
	 */
	public function testEachStepSaysWhoUsesIt(): void {
		$answer = $this->cards()->reusableStepsFor(caseTypeId: 'ct-regulier');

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
		self::assertSame(expected: ['items' => [], 'total' => 0], actual: $this->cards()->reusableStepsFor(caseTypeId: 'ct-leeg'));
	}//end testACaseTypeWithoutStepsIsEmpty()

	/**
	 * One user is named alone.
	 *
	 * @return void
	 */
	public function testOneUserIsNamed(): void {
		$this->seed(schema: 'reusableStep', row: ['id' => 'step-eigen', 'name' => 'Hoorzitting']);
		$this->seed(schema: 'caseType', row: ['id' => 'ct-bezwaar', 'title' => 'Bezwaar', 'reusableSteps' => ['step-eigen']]);

		$answer = $this->cards()->reusableStepsFor(caseTypeId: 'ct-bezwaar');

		self::assertSame(expected: 'Reusable · used by Bezwaar', actual: ($answer['items'][0]['summary'] ?? null));
		self::assertSame(expected: '1 case type', actual: ($answer['items'][0]['usage'] ?? null));
	}//end testOneUserIsNamed()

	/**
	 * An unreachable register answers null, so the endpoint can say so instead of an empty list.
	 *
	 * @return void
	 */
	public function testAnUnreachableRegisterIsNull(): void {
		$unreachable = $this->createMock(originalClassName: ReusableProcessStepServiceInterface::class);
		$unreachable->method('stepsOf')->willReturn([['id' => 'step-1', 'name' => 'Toets']]);
		$unreachable->method('usersOfSteps')->willReturn(null);
		self::assertNull(actual: $this->cardsOver(steps: $unreachable)->reusableStepsFor(caseTypeId: 'ct-1'));

		$missing = $this->createMock(originalClassName: ReusableProcessStepServiceInterface::class);
		$missing->method('stepsOf')->willReturn(null);
		self::assertNull(actual: $this->cardsOver(steps: $missing)->reusableStepsFor(caseTypeId: 'ct-1'));
	}//end testAnUnreachableRegisterIsNull()

	/**
	 * A step nobody uses says only that it is reusable; its id is read past a malformed `@self`.
	 *
	 * @return void
	 */
	public function testAStepNobodyUsesIsOnlyReusable(): void {
		$steps = $this->createMock(originalClassName: ReusableProcessStepServiceInterface::class);
		$steps->method('stepsOf')->willReturn([['id' => 'step-1', '@self' => 'garbled', 'name' => 'Toets']]);
		$steps->expects($this->once())->method('usersOfSteps')->with(['step-1'])->willReturn([]);

		$answer = $this->cardsOver(steps: $steps)->reusableStepsFor(caseTypeId: 'ct-1');

		self::assertSame(expected: 'step-1', actual: ($answer['items'][0]['id'] ?? null));
		self::assertSame(expected: 'Reusable', actual: ($answer['items'][0]['summary'] ?? null));
		self::assertSame(expected: 0, actual: ($answer['items'][0]['usedByCount'] ?? null));
	}//end testAStepNobodyUsesIsOnlyReusable()

	/**
	 * The users of several steps are read in one pass, and no steps read nothing.
	 *
	 * @return void
	 */
	public function testUsersOfSeveralStepsAreReadTogether(): void {
		$service = $this->stepService();

		self::assertSame(
			expected: [
				'step-welstand' => ['Omgevingsvergunning regulier', 'Omgevingsvergunning uitgebreid'],
				'step-nobody'   => [],
			],
			actual: $service->usersOfSteps(stepIds: ['step-welstand', 'step-nobody'])
		);
		self::assertSame(expected: [], actual: $service->usersOfSteps(stepIds: []));
	}//end testUsersOfSeveralStepsAreReadTogether()
	/**
	 * The card service over another step service.
	 *
	 * @param ReusableProcessStepServiceInterface $steps The step service.
	 *
	 * @return CaseTypePhaseCards
	 */
	private function cardsOver(ReusableProcessStepServiceInterface $steps): CaseTypePhaseCards {
		return new CaseTypePhaseCards(
			resolver: $this->createMock(originalClassName: CaseTypeResolverInterface::class),
			forms: $this->createMock(originalClassName: BoundFormsCheckInterface::class),
			steps: $steps,
			l10n: $this->l10n(),
		);
	}//end cardsOver()

	/**
	 * The handling block is the one reader's, so a type that still keeps the
	 * legacy handler answers that handler rather than an empty row.
	 *
	 * @return void
	 */
	public function testTheHandlingBlockKeepsTheLegacyHandler(): void {
		$block = $this->cards(
			caseType: [
				'id'              => 'ct-1',
				'defaultAssignee' => 'pieter',
				'handling'        => ['defaultGroup' => 'toezicht', 'automaticMessages' => ['ontvangstbevestiging', 'extension']],
			]
		)->handlingFor(caseTypeId: 'ct-1');

		self::assertNotNull(actual: $block);
		self::assertSame(expected: 'toezicht', actual: $block['defaultGroup']);
		self::assertSame(expected: 'pieter', actual: $block['defaultHandler']);
		self::assertSame(expected: ['ontvangstbevestiging', 'extension'], actual: $block['automaticMessages']);
		self::assertSame(expected: '', actual: $block['intakeScreen']);
		self::assertSame(expected: [], actual: $block['unreadSwitches']);
	}//end testTheHandlingBlockKeepsTheLegacyHandler()

	/**
	 * A switch nothing reads is named, so the card can say why publishing is refused.
	 *
	 * @return void
	 */
	public function testTheHandlingBlockNamesTheSwitchesNothingReads(): void {
		$block = $this->cards(
			caseType: [
				'id'       => 'ct-1',
				'handling' => ['defaultGroup' => 'toezicht', 'reminderAfter14Days' => true],
			]
		)->handlingFor(caseTypeId: 'ct-1');

		self::assertNotNull(actual: $block);
		self::assertSame(expected: ['reminderAfter14Days'], actual: $block['unreadSwitches']);
	}//end testTheHandlingBlockNamesTheSwitchesNothingReads()

	/**
	 * A case type the resolver cannot find has no handling.
	 *
	 * @return void
	 */
	public function testAMissingCaseTypeHasNoHandling(): void {
		self::assertNull(actual: $this->cards()->handlingFor(caseTypeId: 'nope'));
	}//end testAMissingCaseTypeHasNoHandling()
	/**
	 * A fitting form says how many fields it maps; a broken one says its first finding and carries its code.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function testEachBoundFormSaysWhetherItsMappingFits(): void {
		$answer = $this->cards(
			caseType: ['id' => 'ct-1'],
			forms: [
				['id' => 'f-1', 'app' => 'portaliq', 'title' => 'Aanvraag omgevingsvergunning', 'mappedFields' => 12, 'findings' => []],
				[
					'id'           => 'f-2',
					'app'          => 'portaliq',
					'title'        => 'Melding sloop',
					'mappedFields' => 4,
					'findings'     => [['property' => 'soortBouwwerk', 'code' => 'required-unmapped', 'message' => '']],
				],
			]
		)->boundFormsFor(caseTypeId: 'ct-1');

		self::assertSame(
			expected: [
				'items' => [
					['id' => 'f-1', 'title' => 'Aanvraag omgevingsvergunning', 'summary' => 'portaliq · 12 fields mapped', 'fits' => true, 'problem' => ''],
					[
						'id'      => 'f-2',
						'title'   => 'Melding sloop',
						'summary' => 'portaliq · soortBouwwerk required-unmapped',
						'fits'    => false,
						'problem' => 'required-unmapped',
					],
				],
				'total' => 2,
			],
			actual: $answer
		);
		self::assertNull(actual: $this->cards()->boundFormsFor(caseTypeId: 'nope'));
	}//end testEachBoundFormSaysWhetherItsMappingFits()
}//end class
