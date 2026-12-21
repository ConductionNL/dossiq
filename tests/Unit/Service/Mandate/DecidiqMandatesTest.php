<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

require_once __DIR__ . '/../../../Stubs/Decidiq/Service/AuthorityUse.php';

use OCA\Decidiq\Service\AuthorityUse;
use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The mandate questions dossiq asks decidiq, over a fake decidiq in the container.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
class DecidiqMandatesTest extends TestCase {

	/**
	 * What the fake decidiq was asked.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $asked = [];

	/**
	 * The adapter over a container holding the given decidiq services.
	 *
	 * @param array<string, object> $services Relative class name to service.
	 *
	 * @return DecidiqMandates
	 */
	private function mandates(array $services): DecidiqMandates {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				foreach ($services as $relative => $service) {
					if ($id === 'OCA\\Decidiq\\Service\\' . $relative) {
						return $service;
					}
				}

				throw new RuntimeException('not registered: ' . $id);
			}
		);

		return new DecidiqMandates($container, $this->createMock(LoggerInterface::class));
	}//end mandates()

	/**
	 * A fake AuthorityHolders answering with the given answers, or throwing.
	 *
	 * @param array<string, mixed>|null $heldBy    The heldBy answer.
	 * @param array<string, mixed>|null $holdersOf The holdersOf answer.
	 *
	 * @return object
	 */
	private function holders(?array $heldBy, ?array $holdersOf): object {
		$asked = &$this->asked;

		return new class($heldBy, $holdersOf, $asked) {
			/**
			 * @param array<string, mixed>|null        $heldBy
			 * @param array<string, mixed>|null        $holdersOf
			 * @param array<int, array<string, mixed>> $asked
			 */
			public function __construct(private ?array $heldBy, private ?array $holdersOf, private array &$asked) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function heldBy(string $actor, ?\DateTimeImmutable $moment=null): array {
				$this->asked[] = ['heldBy' => $actor];
				if ($this->heldBy === null) {
					throw new RuntimeException('decidiq broke');
				}

				return $this->heldBy;
			}

			/**
			 * @return array<string, mixed>
			 */
			public function holdersOf(string $act, ?float $amount=null, ?\DateTimeImmutable $moment=null): array {
				$this->asked[] = ['holdersOf' => $act, 'amount' => $amount];
				if ($this->holdersOf === null) {
					throw new RuntimeException('decidiq broke');
				}

				return $this->holdersOf;
			}
		};
	}//end holders()

	/**
	 * Held authorities come back with their ceilings in cents.
	 *
	 * @return void
	 */
	public function testHeldAuthoritiesComeBackInCents(): void {
		$mandates = $this->mandates(
			[
				'AuthorityHolders' => $this->holders(
					heldBy: [
						'readable'    => true,
						'authorities' => [
							['allocation' => 'a-1', 'acts' => ['woo-decision'], 'financialCeiling' => 25000.5, 'validTo' => '2026-12-31', 'delegateGroup' => null],
							['allocation' => 'a-2', 'acts' => ['subsidy-decision', 7], 'validTo' => null, 'delegateGroup' => 'vergunningverleners'],
							'not-an-authority',
						],
					],
					holdersOf: null
				),
			]
		);

		self::assertSame(
			[
				['allocation' => 'a-1', 'acts' => ['woo-decision'], 'ceilingCents' => 2500050, 'validTo' => '2026-12-31', 'delegateGroup' => null],
				['allocation' => 'a-2', 'acts' => ['subsidy-decision'], 'ceilingCents' => null, 'validTo' => null, 'delegateGroup' => 'vergunningverleners'],
			],
			$mandates->heldBy(actor: 'pieter')
		);
		self::assertSame([['heldBy' => 'pieter']], $this->asked);
	}//end testHeldAuthoritiesComeBackInCents()

	/**
	 * The holders are asked in euro and come back as users and groups.
	 *
	 * @return void
	 */
	public function testHoldersAreAskedInEuro(): void {
		$mandates = $this->mandates(
			[
				'AuthorityHolders' => $this->holders(
					heldBy: null,
					holdersOf: ['readable' => true, 'users' => ['pieter'], 'groups' => ['afdelingshoofden'], 'allocations' => ['a-1']]
				),
			]
		);

		self::assertSame(['users' => ['pieter'], 'groups' => ['afdelingshoofden']], $mandates->holdersOf(act: 'woo-decision', amountCents: 123456));
		self::assertSame([['holdersOf' => 'woo-decision', 'amount' => 1234.56]], $this->asked);
	}//end testHoldersAreAskedInEuro()

	/**
	 * No decidiq, a throwing decidiq and an unreadable register all fail closed.
	 *
	 * @return void
	 */
	public function testEveryUncertainAnswerFailsClosed(): void {
		$absent = $this->mandates([]);
		self::assertNull($absent->heldBy(actor: 'pieter'));
		self::assertNull($absent->holdersOf(act: 'woo-decision'));
		self::assertNull($absent->usesOf(caseId: 'case-1'));
		self::assertFalse($absent->recordUse(actor: 'pieter', act: 'woo-decision', caseId: 'case-1'));

		$broken = $this->mandates(['AuthorityHolders' => $this->holders(heldBy: null, holdersOf: null)]);
		self::assertNull($broken->heldBy(actor: 'pieter'));
		self::assertNull($broken->holdersOf(act: 'woo-decision'));

		$unreadable = $this->mandates(
			[
				'AuthorityHolders' => $this->holders(
					heldBy: ['readable' => false, 'authorities' => []],
					holdersOf: ['readable' => false, 'users' => [], 'groups' => [], 'allocations' => []]
				),
			]
		);
		self::assertNull($unreadable->heldBy(actor: 'pieter'));
		self::assertNull($unreadable->holdersOf(act: 'woo-decision'));
	}//end testEveryUncertainAnswerFailsClosed()

	/**
	 * A use is handed to decidiq's log in euro, and only a written use counts.
	 *
	 * @return void
	 */
	public function testAUseIsRecordedThroughDecidiq(): void {
		$recorded = [];
		$log      = new class($recorded) {
			/**
			 * @param array<int, AuthorityUse> $recorded
			 */
			public function __construct(private array &$recorded) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function record(AuthorityUse $use): array {
				$this->recorded[] = $use;

				return ['recorded' => $use->actor === 'pieter', 'reason' => 'authorised', 'allocation' => 'a-1', 'use' => 'u-1'];
			}

			/**
			 * @return array<int, array<string, mixed>>
			 */
			public function usesOf(string $subject): array {
				return [['subject' => $subject, 'actor' => 'pieter']];
			}
		};
		$mandates = $this->mandates(['AuthorityUseLog' => $log]);

		self::assertTrue($mandates->recordUse(actor: 'pieter', act: 'woo-decision', caseId: 'case-1', amountCents: 5000));
		self::assertFalse($mandates->recordUse(actor: 'thomas', act: 'woo-decision', caseId: 'case-1'));
		self::assertSame('case-1', $recorded[0]->subject);
		self::assertSame(50.0, $recorded[0]->amount);
		self::assertSame('dossiq', $recorded[0]->subjectApp);
		self::assertNull($recorded[1]->amount);
		self::assertSame([['subject' => 'case-1', 'actor' => 'pieter']], $mandates->usesOf(caseId: 'case-1'));
	}//end testAUseIsRecordedThroughDecidiq()

	/**
	 * A fake DelegatedAuthorityCheck answering with the given answer, or throwing on null.
	 *
	 * @param mixed                   $answer The answer.
	 * @param array<int, mixed>       $asked  Filled with each question's arguments.
	 *
	 * @return object
	 */
	private function checker(mixed $answer, array &$asked): object {
		return new class ($answer, $asked) {
			public function __construct(private mixed $answer, private array &$asked) {
			}

			public function check(string $actor, string $act, ?float $amount=null): mixed {
				$this->asked[] = [$actor, $act, $amount];
				if ($this->answer === null) {
					throw new RuntimeException('decidiq down');
				}

				return $this->answer;
			}
		};
	}//end checker()

	/**
	 * The check is asked in euro; only an explicit authorised true authorises.
	 *
	 * @return void
	 */
	public function testTheCheckIsAskedInEuroAndOnlyTrueAuthorises(): void {
		$asked = [];
		$yes = $this->mandates(['DelegatedAuthorityCheck' => $this->checker(['authorised' => true, 'allocation' => 'd-1'], $asked)]);
		self::assertSame(['authorised' => true, 'allocation' => 'd-1', 'reason' => ''], $yes->check(actor: 'pieter', act: 'wmo-toekennen', amountCents: 1234));
		self::assertSame([['pieter', 'wmo-toekennen', 12.34]], $asked);

		$no = $this->mandates(['DelegatedAuthorityCheck' => $this->checker(['authorised' => 'yes', 'reason' => 'over-ceiling'], $asked)]);
		self::assertSame(['authorised' => false, 'allocation' => '', 'reason' => 'over-ceiling'], $no->check(actor: 'pieter', act: 'wmo-toekennen'));
		self::assertNull($asked[1][2]);
	}//end testTheCheckIsAskedInEuroAndOnlyTrueAuthorises()

	/**
	 * No decidiq, a throwing check, a non-array answer and an unreadable register give null.
	 *
	 * @return void
	 */
	public function testAnUncertainCheckFailsClosed(): void {
		$asked = [];
		self::assertNull($this->mandates([])->check(actor: 'pieter', act: 'a'));
		self::assertNull($this->mandates(['DelegatedAuthorityCheck' => $this->checker(null, $asked)])->check(actor: 'pieter', act: 'a'));
		self::assertNull($this->mandates(['DelegatedAuthorityCheck' => $this->checker('ok', $asked)])->check(actor: 'pieter', act: 'a'));
		self::assertNull(
			$this->mandates(['DelegatedAuthorityCheck' => $this->checker(['authorised' => false, 'reason' => 'register-unreadable'], $asked)])
				->check(actor: 'pieter', act: 'a')
		);
	}//end testAnUncertainCheckFailsClosed()

}//end class
