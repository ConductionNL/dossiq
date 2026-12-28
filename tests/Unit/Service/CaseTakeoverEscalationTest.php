<?php

/**
 * A request nobody answered goes to the unit, rather than expiring.
 *
 * The spec excludes this from e2e as time-dependent, so it is watched here
 * instead. The property is D-4: `escalated` is still OPEN. A request that
 * quietly expired would be indexed the same as one somebody refused, and the
 * two are not the same fact: one is an answer, the other is the absence of one.
 *
 * MUTATION-CHECKED 2026-09-18: setting the escalated status to `refused`
 * instead reddens testAnEscalatedRequestCanStillBeAnswered on the accept, and
 * dropping the case type's `takeoverAnswerPeriodDays` lookup reddens
 * testTheCaseTypeSaysHowLongTheHolderHas on the count. Restored after.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Custody\CaseCustodyChain;
use OCA\Dossiq\Service\Custody\CaseTakeoverRequest;
use OCA\Dossiq\Service\Custody\TakeoverStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * Escalating an unanswered request to the holding unit.
 *
 * @spec openspec/specs/case-management/spec.md
 */
#[UsesClass(\OCA\Dossiq\Service\Custody\CaseCustodyChain::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\SettingsService::class)]
#[UsesClass(\OCA\Dossiq\Service\Task\EngineTaskGateway::class)]
#[UsesClass(\OCA\Dossiq\Service\Task\EngineTaskPayload::class)]
#[UsesClass(\OCA\Dossiq\Service\Task\EngineTaskRow::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\TakeoverStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\CustodyRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\DossierRegister::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\StoredInstant::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\TakeoverAsk::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[CoversClass(\OCA\Dossiq\Service\Custody\CaseTakeoverRequest::class)]
class CaseTakeoverEscalationTest extends TestCase {
	use MakesCaseDateNormaliser;


	/**
	 * The store every service under test reads and writes.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * One case on a case type that gives the holder two days.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$this->store->seed(
			schema: 'caseType',
			uuid: 'ct-vergunning',
			row: ['title' => 'Vergunning', 'takeoverAnswerPeriodDays' => 2],
		);
		$this->store->seed(
			schema: 'case',
			uuid: 'case-1',
			row: [
				'title' => 'Dakkapel Prinsengracht 12',
				'caseType' => 'ct-vergunning',
				'assignedGroup' => 'vergunningen',
				'assignee' => 'jan',
			],
		);
	}//end setUp()

	/**
	 * Past the period, the request goes to the unit and says when.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-colleague-may-ask-the-holder-for-a-case-req-cus-02
	 */
	public function testAnUnansweredRequestGoesToTheUnit(): void {
		$engine = $this->createMock(originalClassName: EngineTaskGateway::class);
		$engine->method('mirrorImport')->willReturn('engine-task-1');
		$engine->expects(self::once())
			->method('reassign')
			->with('engine-task-1', 'vergunningen', null)
			->willReturn(true);

		$takeovers = $this->takeovers(engine: $engine);
		$takeovers->request(caseId: 'case-1', requestedBy: 'sofie', reason: 'Mijn wijk');

		$escalated = $takeovers->escalateOverdue(now: $this->inDays(days: 3));

		self::assertCount(1, $escalated, 'Three days is past a two-day period.');
		self::assertSame('escalated', $escalated[0]['status']);
		self::assertNotSame('', ($escalated[0]['escalatedAt'] ?? ''), 'The escalation says when it happened.');
	}//end testAnUnansweredRequestGoesToTheUnit()

	/**
	 * Inside the period, nothing escalates.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-colleague-may-ask-the-holder-for-a-case-req-cus-02
	 */
	public function testTheCaseTypeSaysHowLongTheHolderHas(): void {
		$takeovers = $this->takeovers();
		$takeovers->request(caseId: 'case-1', requestedBy: 'sofie', reason: 'Mijn wijk');

		self::assertSame(
			[],
			$takeovers->escalateOverdue(now: $this->inDays(days: 1)),
			'One day into a two-day period, the holder still has time to answer.',
		);
		self::assertCount(
			1,
			$takeovers->escalateOverdue(now: $this->inDays(days: 2)),
			'On the day the period runs out, the question moves.',
		);
	}//end testTheCaseTypeSaysHowLongTheHolderHas()

	/**
	 * An escalated request is still open, so the unit can still answer it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-colleague-may-ask-the-holder-for-a-case-req-cus-02
	 */
	public function testAnEscalatedRequestCanStillBeAnswered(): void {
		$takeovers = $this->takeovers();
		$takeovers->request(caseId: 'case-1', requestedBy: 'sofie', reason: 'Mijn wijk');
		$escalated = $takeovers->escalateOverdue(now: $this->inDays(days: 5));

		$answered = $takeovers->refuse(
			takeoverId: $escalated[0]['id'],
			reason: 'De teamleider houdt hem bij Jan',
			refusedBy: 'teamleider',
			caseId: 'case-1',
		);

		self::assertSame('refused', $answered['status'], 'Escalated is the absence of an answer, not an answer.');
		self::assertSame('De teamleider houdt hem bij Jan', $answered['refusalReason']);
	}//end testAnEscalatedRequestCanStillBeAnswered()

	/**
	 * A request that was answered never escalates.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-colleague-may-ask-the-holder-for-a-case-req-cus-02
	 */
	public function testAnAnsweredRequestDoesNotEscalate(): void {
		$takeovers = $this->takeovers();
		$record = $takeovers->request(caseId: 'case-1', requestedBy: 'sofie', reason: 'Mijn wijk');
		$takeovers->refuse(takeoverId: $record['id'], reason: 'Nee', refusedBy: 'jan', caseId: 'case-1');

		self::assertSame([], $takeovers->escalateOverdue(now: $this->inDays(days: 30)));
	}//end testAnAnsweredRequestDoesNotEscalate()

	/**
	 * A moment this many days from now, in ISO 8601.
	 *
	 * @param int $days How many days ahead.
	 *
	 * @return string The moment.
	 */
	private function inDays(int $days): string {
		return (new \DateTimeImmutable())->add(new \DateInterval('P' . $days . 'D'))->format('c');
	}//end inDays()

	/**
	 * A request without an engine task escalates without a reassignment, and one with an unreadable date never does.
	 *
	 * @return void
	 */
	public function testAnEscalationWithoutATaskOrADate(): void {
		$engine = $this->createMock(originalClassName: EngineTaskGateway::class);
		$engine->method('mirrorImport')->willReturn('');
		$engine->expects(self::never())->method('reassign');

		$takeovers = $this->takeovers(engine: $engine);
		$takeovers->request(caseId: 'case-1', requestedBy: 'sofie', reason: 'Mijn wijk');
		$this->store->seed(
			schema: 'caseTakeover',
			uuid: 'takeover-undated',
			row: ['caseId' => 'case-1', 'status' => 'pending', 'requestedAt' => 'gisteren', 'taskId' => 't', 'holdingUnit' => 'u'],
		);

		$escalated = $takeovers->escalateOverdue(now: $this->inDays(days: 3));

		self::assertCount(1, $escalated);
		self::assertSame('sofie', $escalated[0]['requestedBy']);
		self::assertSame('pending', $this->store->row(schema: 'caseTakeover', uuid: 'takeover-undated')['status']);
	}//end testAnEscalationWithoutATaskOrADate()

	/**
	 * The takeover service under test.
	 *
	 * @param EngineTaskGateway|null $engine The engine, or a default one.
	 *
	 * @return CaseTakeoverRequest The service.
	 */
	private function takeovers(?EngineTaskGateway $engine = null): CaseTakeoverRequest {
		if ($engine === null) {
			$engine = $this->createMock(originalClassName: EngineTaskGateway::class);
			$engine->method('mirrorImport')->willReturn('engine-task-1');
			$engine->method('reassign')->willReturn(true);
		}

		return new CaseTakeoverRequest(
			custody: new CaseCustodyChain(
				settingsService: $this->settings(),
				logger: $this->createMock(originalClassName: LoggerInterface::class),
				dates: $this->caseDates(),
			),
			tasks: $engine,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			// A REAL store over the SAME settings double the assertions read
			// through. Only the wiring line moved when it was split out.
			store: new TakeoverStore(
				$this->settings(),
				$this->createMock(originalClassName: LoggerInterface::class),
			),
		);
	}//end takeovers()

	/**
	 * A settings service that answers the in-memory store and the slugs it holds.
	 *
	 * @return SettingsService The settings service.
	 */
	private function settings(): SettingsService {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(
			static function (string $key, string $default = ''): string {
				$map = [
					'register' => 'dossiq',
					'case_schema' => 'case',
					'case_type_schema' => 'caseType',
					'case_custody_schema' => 'caseCustody',
					'case_takeover_schema' => 'caseTakeover',
				];

				return ($map[$key] ?? $default);
			}
		);

		return $settings;
	}//end settings()
	/**
	 * Each way the case type gives no usable period falls back to the default of three days.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function noDeclaredPeriod(): array {
		return [
			'the case type declares zero days' => ['zero'],
			'the case has no case type'        => ['untyped'],
			'the case type cannot be read'     => ['unreadable'],
			'the case is gone'                 => ['gone'],
		];
	}//end noDeclaredPeriod()

	/**
	 * Without a usable declared period the holder has the default three days.
	 *
	 * @param string $situation What is wrong with the declaration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-colleague-may-ask-the-holder-for-a-case-req-cus-02
	 */
	#[DataProvider('noDeclaredPeriod')]
	public function testWithoutAUsablePeriodTheDefaultApplies(string $situation): void {
		$takeovers = $this->takeovers();
		$takeovers->request(caseId: 'case-1', requestedBy: 'sofie', reason: 'Mijn wijk');

		match ($situation) {
			'zero' => $this->store->rows['caseType']['ct-vergunning']['takeoverAnswerPeriodDays'] = 0,
			'untyped' => $this->store->rows['case']['case-1']['caseType'] = '',
			'unreadable' => $this->store->refusedToCaller = ['caseType'],
			'gone' => $this->store->deleteObject(new ObjectDeletion(uuid: 'case-1', target: new ObjectFindTarget(schema: 'case'))),
		};

		self::assertSame(CaseTakeoverRequest::DEFAULT_ANSWER_DAYS, 3);
		self::assertSame([], $takeovers->escalateOverdue(now: $this->inDays(days: 2)), 'Two days is inside the default.');
		self::assertCount(1, $takeovers->escalateOverdue(now: $this->inDays(days: 3)), 'Three days is the default period.');
	}//end testWithoutAUsablePeriodTheDefaultApplies()
}//end class
