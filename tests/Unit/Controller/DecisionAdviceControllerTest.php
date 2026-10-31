<?php

/**
 * Advice from the case type's decision table, through the case routes.
 *
 * The real controller and service run over an in-memory register holding the
 * case and its case type; only OpenRegister's decision-table store is a
 * double, answering from a small table the way its evaluator does.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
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
 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use DateTime;
use OCA\Dossiq\Controller\DecisionAdviceController;
use OCA\Dossiq\Service\CaseAccessGuard;
use OCA\Dossiq\Service\DecisionAdvice\DecisionTableAdviceService;
use OCA\Dossiq\Service\Dmn\StoredDecisionTables;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TermDeclarationReader;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Controller\DecisionAdviceController
 * @covers \OCA\Dossiq\Service\DecisionAdvice\DecisionTableAdviceService
 * @uses \OCA\Dossiq\Service\TermDeclarationReader
 * @uses \OCA\Dossiq\Service\Support\LanguageMapText
 * @uses \OCA\Dossiq\Tests\Support\InMemoryRegister
 */
class DecisionAdviceControllerTest extends TestCase {

	/**
	 * The table the case type names, as OpenRegister stores it.
	 */
	private const TABLE = [
		'key' => 'dossiq.lhs-intervention',
		'name' => 'Intervention',
		'inputs' => [['name' => 'behaviour'], ['name' => 'consequence']],
		'outputs' => [['name' => 'interventionStep'], ['name' => 'description']],
		'rules' => [
			['inputEntries' => ['A', '1'], 'outputEntries' => ['Waarschuwen', 'Schriftelijk']],
			['inputEntries' => ['A', '2'], 'outputEntries' => ['Last onder dwangsom', 'Opleggen']],
			['inputEntries' => ['B', '1'], 'outputEntries' => ['Waarschuwen', 'Kort']],
		],
	];

	/**
	 * The register holding the case, the case types and the stored advice.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * Whether the session user may read the case.
	 *
	 * @var bool
	 */
	private bool $mayRead = true;

	/**
	 * Whether the session user may change the case.
	 *
	 * @var bool
	 */
	private bool $mayChange = true;

	/**
	 * Every evaluation asked of the table store.
	 *
	 * @var int
	 */
	private int $evaluations = 0;

	/**
	 * Seed a case of a case type that names the table, and one of a type that does not.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->store = new InMemoryRegister();
		$this->store->seed('caseType', 'type-enforce', ['id' => 'type-enforce', 'adviceDecisionTable' => 'lhs-intervention']);
		$this->store->seed('caseType', 'type-plain', ['id' => 'type-plain']);
		$this->store->seed('case', 'case-1', ['id' => 'case-1', 'caseType' => 'type-enforce']);
		$this->store->seed('case', 'case-plain', ['id' => 'case-plain', 'caseType' => ['id' => 'type-plain']]);
	}//end setUp()

	/**
	 * The description names the table's inputs with their options, and its outcomes.
	 *
	 * @return void
	 */
	public function testDescribeNamesTheInputsAndOutcomes(): void {
		$response = $this->controller()->describe(caseId: 'case-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		$this->assertSame('dossiq.lhs-intervention', $data['decisionTable']);
		$this->assertSame(
			[['name' => 'behaviour', 'options' => ['A', 'B']], ['name' => 'consequence', 'options' => ['1', '2']]],
			$data['inputs']
		);
		$this->assertSame(['Waarschuwen', 'Last onder dwangsom'], $data['outcomes']);
	}//end testDescribeNamesTheInputsAndOutcomes()

	/**
	 * Recommend answers the table's first output and stores nothing.
	 *
	 * @return void
	 */
	public function testRecommendAnswersTheTablesAdvice(): void {
		$response = $this->controller(params: ['inputs' => ['behaviour' => 'A', 'consequence' => '2']])->recommend(caseId: 'case-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('Last onder dwangsom', $response->getData()['recommendation']);
		$this->assertArrayNotHasKey(DecisionTableAdviceService::SCHEMA, $this->store->rows);
	}//end testRecommendAnswersTheTablesAdvice()

	/**
	 * Accepting stores the recommendation as the outcome, linked to the case.
	 *
	 * The recommendation is asked again on the server: a body claiming another
	 * one does not end up in the record.
	 *
	 * @return void
	 */
	public function testAcceptingStoresTheRecommendationAsTheOutcome(): void {
		$response = $this->controller(
			params: ['inputs' => ['behaviour' => 'A', 'consequence' => '2'], 'recommendation' => 'Waarschuwen']
		)->decide(caseId: 'case-1');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$rows = array_values($this->store->rows[DecisionTableAdviceService::SCHEMA] ?? []);
		$this->assertCount(1, $rows);
		$this->assertSame('case-1', $rows[0]['case']);
		$this->assertSame('Last onder dwangsom', $rows[0]['recommendation']);
		$this->assertSame('Last onder dwangsom', $rows[0]['outcome']);
		$this->assertFalse($rows[0]['overridden']);
		$this->assertSame('alice', $rows[0]['decidedBy']);
		$this->assertSame('2026-10-30T10:00:00+00:00', $rows[0]['decidedAt']);
		$this->assertSame(['behaviour' => 'A', 'consequence' => '2'], $rows[0]['inputs']);
	}//end testAcceptingStoresTheRecommendationAsTheOutcome()

	/**
	 * Another outcome without a reason is refused, and nothing is stored.
	 *
	 * @return void
	 */
	public function testAnOverrideWithoutAReasonIsRefused(): void {
		$response = $this->controller(
			params: ['inputs' => ['behaviour' => 'A', 'consequence' => '2'], 'outcome' => 'Waarschuwen', 'reason' => '  ']
		)->decide(caseId: 'case-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(DecisionTableAdviceService::REASON_REQUIRED, $response->getData()['message']);
		$this->assertArrayNotHasKey(DecisionTableAdviceService::SCHEMA, $this->store->rows);
	}//end testAnOverrideWithoutAReasonIsRefused()

	/**
	 * Another outcome with a reason is stored as differing from the advice.
	 *
	 * @return void
	 */
	public function testAnOverrideWithAReasonIsStored(): void {
		$response = $this->controller(
			params: ['inputs' => ['behaviour' => 'A', 'consequence' => '2'], 'outcome' => 'Waarschuwen', 'reason' => 'Eerste overtreding']
		)->decide(caseId: 'case-1');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$row = array_values($this->store->rows[DecisionTableAdviceService::SCHEMA])[0];
		$this->assertSame('Waarschuwen', $row['outcome']);
		$this->assertSame('Last onder dwangsom', $row['recommendation']);
		$this->assertTrue($row['overridden']);
		$this->assertSame('Eerste overtreding', $row['reason']);
	}//end testAnOverrideWithAReasonIsStored()

	/**
	 * An outcome the table cannot give is refused.
	 *
	 * @return void
	 */
	public function testAnOutcomeTheTableCannotGiveIsRefused(): void {
		$response = $this->controller(
			params: ['inputs' => ['behaviour' => 'A', 'consequence' => '1'], 'outcome' => 'Sluiten', 'reason' => 'Waarom niet']
		)->decide(caseId: 'case-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertArrayNotHasKey(DecisionTableAdviceService::SCHEMA, $this->store->rows);
	}//end testAnOutcomeTheTableCannotGiveIsRefused()

	/**
	 * A missing or unknown input is refused before the table is asked.
	 *
	 * @return void
	 */
	public function testAMissingOrUnknownInputIsRefused(): void {
		$missing = $this->controller(params: ['inputs' => ['behaviour' => 'A']])->recommend(caseId: 'case-1');
		$unknown = $this->controller(params: ['inputs' => ['behaviour' => 'Z', 'consequence' => '1']])->recommend(caseId: 'case-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $missing->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $unknown->getStatus());
		$this->assertSame(0, $this->evaluations);
	}//end testAMissingOrUnknownInputIsRefused()

	/**
	 * A case whose type names no table answers 409 on every route.
	 *
	 * @return void
	 */
	public function testACaseTypeWithoutATableIsAConflict(): void {
		$controller = $this->controller(params: ['inputs' => ['behaviour' => 'A', 'consequence' => '1']]);

		$this->assertSame(Http::STATUS_CONFLICT, $controller->describe(caseId: 'case-plain')->getStatus());
		$this->assertSame(Http::STATUS_CONFLICT, $controller->recommend(caseId: 'case-plain')->getStatus());
		$this->assertSame(Http::STATUS_CONFLICT, $controller->decide(caseId: 'case-plain')->getStatus());
	}//end testACaseTypeWithoutATableIsAConflict()

	/**
	 * Without read access nothing is asked; without change access nothing is stored.
	 *
	 * @return void
	 */
	public function testAccessIsCheckedFirst(): void {
		$this->mayRead = false;
		$this->mayChange = false;
		$controller = $this->controller(params: ['inputs' => ['behaviour' => 'A', 'consequence' => '1']]);

		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->describe(caseId: 'case-1')->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->recommend(caseId: 'case-1')->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->decide(caseId: 'case-1')->getStatus());
		$this->assertSame(0, $this->evaluations);
		$this->assertArrayNotHasKey(DecisionTableAdviceService::SCHEMA, $this->store->rows);
	}//end testAccessIsCheckedFirst()

	/**
	 * The real controller and service over the in-memory register.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return DecisionAdviceController
	 */
	private function controller(array $params = []): DecisionAdviceController {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => [
				'register' => 'dossiq',
				'case_schema' => 'case',
				'case_type_schema' => 'caseType',
			][$key] ?? ''
		);

		$tables = $this->createMock(originalClassName: StoredDecisionTables::class);
		$tables->method('keyFor')->willReturnCallback(
			static fn (string $key): string => ($key === '' || str_starts_with($key, 'dossiq.') === true) ? $key : 'dossiq.' . $key
		);
		$tables->method('find')->willReturnCallback(
			static function (string $reference): array {
				if ($reference !== self::TABLE['key']) {
					throw new RuntimeException('no table ' . $reference);
				}

				return self::TABLE;
			}
		);
		$tables->method('evaluate')->willReturnCallback(
			function (string $reference, array $inputs): array {
				$this->evaluations++;
				foreach (self::TABLE['rules'] as $rule) {
					if ($rule['inputEntries'] === [$inputs['behaviour'], $inputs['consequence']]) {
						return ['outputs' => ['interventionStep' => $rule['outputEntries'][0], 'description' => $rule['outputEntries'][1]]];
					}
				}

				throw new RuntimeException('no rule matches');
			}
		);

		$clock = $this->createMock(originalClassName: ITimeFactory::class);
		$clock->method('getDateTime')->willReturn(new DateTime('2026-10-30T10:00:00+00:00'));

		$service = new DecisionTableAdviceService(
			settingsService: $settings,
			cases: new TermDeclarationReader(settingsService: $settings),
			tables: $tables,
			clock: $clock,
		);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$guard = $this->createMock(originalClassName: CaseAccessGuard::class);
		$guard->method('hasCaseReadAccess')->willReturnCallback(fn (): bool => $this->mayRead);
		$guard->method('hasCaseMutationAccess')->willReturnCallback(fn (): bool => $this->mayChange);

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
		);

		return new DecisionAdviceController(
			appName: 'dossiq',
			request: $request,
			advice: $service,
			userSession: $session,
			caseAccess: $guard,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end controller()
}//end class
