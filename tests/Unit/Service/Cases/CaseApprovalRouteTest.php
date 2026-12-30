<?php

/**
 * DqNota Parafen: the sign-off route of a case, read from decidiq, one row per step.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Cases;

use InvalidArgumentException;
use OCA\Dossiq\Service\Cases\CaseApprovalRoute;
use OCA\Dossiq\Service\SettingsService;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Cases\CaseApprovalRoute::class)]
#[UsesClass(\OCA\Dossiq\Service\Cases\CaseSignOffStep::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
class CaseApprovalRouteTest extends TestCase {

	/**
	 * The service over a decidiq engine (null: no decidiq) and these approval actions, read by $reader.
	 *
	 * @param object|null                      $engine  The decidiq route engine, or null.
	 * @param array<int, array<string, mixed>> $actions The approval-action rows.
	 * @param string                           $reader  The signed-in user.
	 *
	 * @return CaseApprovalRoute The service.
	 */
	private function service(?object $engine, array $actions = [], string $reader = 'annemiek'): CaseApprovalRoute {
		$container = $this->createMock(ContainerInterface::class);
		if ($engine === null) {
			$container->method('get')->willThrowException(new RuntimeException('no decidiq'));
		} else {
			$container->method('get')->willReturn($engine);
		}

		$objects = new class ($actions) {
			/**
			 * @param array<int, array<string, mixed>> $actions The rows.
			 */
			public function __construct(private array $actions) {
			}

			/**
			 * @param string               $register The register.
			 * @param string               $schema   The schema.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				if ($register === 'decidiq' && $schema === 'approval-route') {
					return [['id' => 'r1', 'steps' => [['order' => 1, 'actorType' => 'person', 'actor' => 'daan'], ['order' => 2, 'actorType' => 'person', 'actor' => 'annemiek'], ['order' => 3, 'actorType' => 'role', 'actor' => 'minister']]]];
				}

				if ($register !== 'decidiq' || $schema !== 'approval-action') {
					return [];
				}

				return array_values(array_filter($this->actions, static fn (array $row): bool => $row['subject'] === $filters['subject']));
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$users = $this->createMock(IUserManager::class);
		$users->method('getDisplayName')->willReturnCallback(static fn (string $uid): ?string => ['wouter' => 'Wouter Dijkstra', 'daan' => 'Daan Mulder', 'annemiek' => 'Annemiek Vos'][$uid] ?? null);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($reader);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new CaseApprovalRoute($container, $settings, $users, $session);
	}//end service()

	/**
	 * A decidiq engine holding these stages.
	 *
	 * @param array<int, array<string, mixed>>|null $stages The stages, null to throw.
	 *
	 * @return object The engine.
	 */
	private function engine(?array $stages): object {
		return new class ($stages) {
			/**
			 * @param array<int, array<string, mixed>>|null $stages The stages.
			 */
			public function __construct(private ?array $stages) {
			}

			/**
			 * @param string $subject The subject.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function stagesFor(string $subject): array {
				if ($this->stages === null) {
					throw new RuntimeException('decidiq broke');
				}

				return $subject === 'note' ? $this->stages : [];
			}

			/**
			 * The actions recorded, and the subjects announced.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $recorded = [];

			/**
			 * @var array<int, string>
			 */
			public array $announced = [];

			/**
			 * @param array<string, mixed> $action The action.
			 *
			 * @return array<string, mixed>
			 */
			public function record(array $action): array {
				$this->recorded[] = $action;

				return $action + ['id' => 'a1'];
			}

			/**
			 * @param string $subject The subject.
			 *
			 * @return void
			 */
			public function announceIfConcluded(string $subject): void {
				$this->announced[] = $subject;
			}
		};
	}//end engine()

	/**
	 * The board's route: submitted, co-signed with a remark, the reader on turn, then two roles.
	 *
	 * @return void
	 */
	public function testTheRouteAsTheBoardReadsIt(): void {
		$stages = [
			['sequence' => 3, 'label' => 'directeur Beleid', 'stageType' => 'endorsement', 'status' => 'active', 'assignedPerson' => 'annemiek'],
			['sequence' => 1, 'label' => 'opsteller', 'stageType' => 'preparatory', 'status' => 'decided', 'assignedPerson' => 'wouter'],
			['sequence' => 2, 'label' => 'medeparaaf', 'stageType' => 'endorsement', 'status' => 'decided', 'assignedPerson' => 'daan'],
			['sequence' => 4, 'label' => 'De directeur-generaal', 'stageType' => 'endorsement', 'status' => 'pending'],
			['sequence' => 5, 'label' => 'De minister', 'stageType' => 'decisive', 'status' => 'pending'],
		];
		$actions = [
			['subject' => 'note', 'step' => 2, 'actor' => 'daan', 'action' => 'endorsed', 'comment' => 'Artikel 4: kan wordt moet.', 'recordedAt' => '2026-12-02T09:12:00+01:00'],
			['subject' => 'note', 'step' => 1, 'actor' => 'wouter', 'action' => 'approved', 'recordedAt' => '2026-11-30T16:40:00+01:00'],
			['subject' => 'other', 'step' => 3, 'actor' => 'annemiek', 'action' => 'approved', 'recordedAt' => '2026-12-01T10:00:00+01:00'],
		];

		$route = $this->service(engine: $this->engine($stages), actions: $actions)->forCase(caseId: 'note');

		$this->assertTrue($route['routed']);
		$this->assertSame(
			[
				[1, 'Wouter Dijkstra', 'opsteller', 'submitted', 'yes', '2026-11-30T16:40:00+01:00', '', ''],
				[2, 'Daan Mulder', 'medeparaaf', 'approvedWithRemark', 'yes', '2026-12-02T09:12:00+01:00', '', 'Artikel 4: kan wordt moet.'],
				[3, 'Annemiek Vos', 'directeur Beleid', 'yours', 'no', '', '2026-12-02T09:12:00+01:00', ''],
				[4, 'De directeur-generaal', '', 'pending', 'no', '', '', ''],
				[5, 'De minister', '', 'pending', 'no', '', '', ''],
			],
			array_map(static fn (array $step): array => [$step['sequence'], $step['name'], $step['role'], $step['state'], $step['signed'], $step['at'], $step['waitingSince'], $step['comment']], $route['steps'])
		);
	}//end testTheRouteAsTheBoardReadsIt()

	/**
	 * Another reader sees the open step as waiting, not as theirs; a returned step is not signed.
	 *
	 * @return void
	 */
	public function testAnotherReaderAndAReturnedStep(): void {
		$stages = [
			['sequence' => 1, 'label' => 'medeparaaf', 'stageType' => 'endorsement', 'status' => 'decided', 'outcome' => 'returned', 'assignedPerson' => 'daan'],
			['sequence' => 2, 'label' => 'directeur', 'stageType' => 'endorsement', 'status' => 'active', 'assignedPerson' => 'annemiek'],
		];
		$actions = [['subject' => 'note', 'step' => 1, 'actor' => 'daan', 'action' => 'returned', 'comment' => 'Eerst de toets.', 'recordedAt' => '2026-12-02T09:12:00+01:00']];

		$steps = $this->service(engine: $this->engine($stages), actions: $actions, reader: 'wouter')->forCase(caseId: 'note')['steps'];

		$this->assertSame(['returned', 'no'], [$steps[0]['state'], $steps[0]['signed']]);
		$this->assertSame('active', $steps[1]['state']);
	}//end testAnotherReaderAndAReturnedStep()

	/**
	 * A stage without a person takes the person its route's step names; a role step stays nobody's.
	 *
	 * @return void
	 */
	public function testAStageWithoutAPersonTakesTheRouteStepsPerson(): void {
		$stages = [
			['sequence' => 2, 'route' => 'r1', 'label' => 'directeur Beleid', 'stageType' => 'endorsement', 'status' => 'active'],
			['sequence' => 3, 'route' => 'r1', 'label' => 'De minister', 'stageType' => 'decisive', 'status' => 'pending'],
		];

		$steps = $this->service(engine: $this->engine($stages))->forCase(caseId: 'note')['steps'];

		$this->assertSame(['Annemiek Vos', 'directeur Beleid', 'yours'], [$steps[0]['name'], $steps[0]['role'], $steps[0]['state']]);
		$this->assertSame(['De minister', '', 'pending'], [$steps[1]['name'], $steps[1]['role'], $steps[1]['state']]);
	}//end testAStageWithoutAPersonTakesTheRouteStepsPerson()

	/**
	 * No decidiq or no route for the case: not routed.
	 *
	 * @return void
	 */
	public function testNotRouted(): void {
		$this->assertSame(CaseApprovalRoute::NOT_ROUTED, $this->service(engine: null)->forCase(caseId: 'note'));
		$this->assertSame(CaseApprovalRoute::NOT_ROUTED, $this->service(engine: $this->engine([['sequence' => 1]]))->forCase(caseId: 'other'));
		$this->assertSame(CaseApprovalRoute::NOT_ROUTED, $this->service(engine: $this->engine([['sequence' => 1]]))->forCase(caseId: ' '));
	}//end testNotRouted()

	/**
	 * A decidiq that fails to answer is not "no route": the failure reaches the endpoint.
	 *
	 * @return void
	 */
	public function testAFailingDecidiqThrows(): void {
		$this->expectException(RuntimeException::class);
		$this->service(engine: $this->engine(null))->forCase(caseId: 'note');
	}//end testAFailingDecidiqThrows()
	/**
	 * The board's route with the director on turn at an endorsement step whose stage names nobody.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function onTurn(): array {
		return [
			['sequence' => 1, 'route' => 'r1', 'label' => 'medeparaaf', 'stageType' => 'endorsement', 'status' => 'decided', 'assignedPerson' => 'daan'],
			['sequence' => 2, 'route' => 'r1', 'label' => 'directeur Beleid', 'stageType' => 'endorsement', 'status' => 'active'],
			['sequence' => 3, 'route' => 'r1', 'label' => 'De minister', 'stageType' => 'decisive', 'status' => 'pending'],
		];
	}//end onTurn()

	/**
	 * yourTurn says whether the reader is the person on an open step.
	 *
	 * @return void
	 */
	public function testYourTurn(): void {
		$this->assertTrue($this->service(engine: $this->engine($this->onTurn()))->forCase(caseId: 'note')['yourTurn']);
		$this->assertFalse($this->service(engine: $this->engine($this->onTurn()), reader: 'wouter')->forCase(caseId: 'note')['yourTurn']);
		$this->assertFalse(CaseApprovalRoute::NOT_ROUTED['yourTurn']);
	}//end testYourTurn()

	/**
	 * Initialling an endorsement step records endorsed by the reader at that step, and asks decidiq to announce.
	 *
	 * @return void
	 */
	public function testSignRecordsTheStagesVerb(): void {
		$engine = $this->engine($this->onTurn());

		$this->service(engine: $engine)->record(caseId: ' note ', act: 'sign', comment: ' Akkoord. ');

		$this->assertSame(
			[['subject' => 'note', 'subjectSchema' => 'case', 'step' => 2, 'actor' => 'annemiek', 'actorType' => 'user', 'action' => 'endorsed', 'comment' => 'Akkoord.', 'advice' => '']],
			$engine->recorded
		);
		$this->assertSame(['note'], $engine->announced);
	}//end testSignRecordsTheStagesVerb()

	/**
	 * A decisive step approves, an advisory one advises with the remark as advice, a return returns.
	 *
	 * @return void
	 */
	public function testTheVerbPerStageTypeAndReturn(): void {
		$cases = [['decisive', 'sign', 'approved', ''], ['advisory', 'sign', 'advised', 'Positief.'], ['endorsement', 'return', 'returned', '']];
		foreach ($cases as [$type, $act, $verb, $advice]) {
			$engine = $this->engine([['sequence' => 4, 'stageType' => $type, 'status' => 'active', 'assignedPerson' => 'annemiek']]);
			$this->service(engine: $engine)->record(caseId: 'note', act: $act, comment: 'Positief.');
			$this->assertSame([$verb, 4, $advice], [$engine->recorded[0]['action'], $engine->recorded[0]['step'], $engine->recorded[0]['advice']], $type . ' ' . $act);
		}
	}//end testTheVerbPerStageTypeAndReturn()

	/**
	 * Somebody who is not on turn, an unknown act and a return without a reason are refused; nothing is recorded.
	 *
	 * @return void
	 */
	public function testRefusals(): void {
		$refusals = [['wouter', 'sign', ''], ['annemiek', 'skip', ''], ['annemiek', 'return', '  ']];
		foreach ($refusals as [$reader, $act, $comment]) {
			$engine = $this->engine($this->onTurn());
			try {
				$this->service(engine: $engine, reader: $reader)->record(caseId: 'note', act: $act, comment: $comment);
				$this->fail('Recorded ' . $act . ' by ' . $reader);
			} catch (InvalidArgumentException) {
				$this->assertSame([], $engine->recorded);
			}
		}
	}//end testRefusals()

	/**
	 * Without decidiq there is nothing to act on.
	 *
	 * @return void
	 */
	public function testNoDecidiqRefuses(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->service(engine: null)->record(caseId: 'note', act: 'sign', comment: '');
	}//end testNoDecidiqRefuses()

	/**
	 * A reader with no uid is never on turn, so nothing is recorded.
	 *
	 * @return void
	 */
	public function testAReaderWithoutAUidIsNotOnTurn(): void {
		$engine = $this->engine([['sequence' => 4, 'stageType' => 'decisive', 'status' => 'active', 'assignedPerson' => '']]);

		try {
			$this->service(engine: $engine, reader: '')->record(caseId: 'note', act: 'sign', comment: '');
			$this->fail('Recorded a sign by nobody');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('It is not your turn on this route.', $e->getMessage());
			$this->assertSame([], $engine->recorded);
		}
	}//end testAReaderWithoutAUidIsNotOnTurn()

	/**
	 * Without OpenRegister the route steps name no person and there are no recorded acts.
	 *
	 * @return void
	 */
	public function testWithoutTheRegisterTheRouteStepsNameNobody(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->engine($this->onTurn()));
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('annemiek');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$route = (new CaseApprovalRoute($container, $settings, $this->createMock(IUserManager::class), $session))->forCase(caseId: 'note');

		$this->assertTrue($route['routed']);
		$this->assertFalse($route['yourTurn']);
		$this->assertCount(3, $route['steps']);
	}//end testWithoutTheRegisterTheRouteStepsNameNobody()
}//end class
