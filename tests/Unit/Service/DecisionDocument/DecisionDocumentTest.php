<?php

/**
 * Decision document unit tests, on a neutral fixture case type.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\DecisionDocument
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/decision-document/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DecisionDocument\DecisionAuthority;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator;
use OCA\Dossiq\Service\DocumentSeries\DocumentSeriesNumberer;
use OCA\Dossiq\Service\FrozenRecord\FrozenRecordGuard;
use OCA\OpenRegister\Service\Rules\ConditionEvaluation;
use OCA\OpenRegister\Service\Rules\NamedConditionEvaluator;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A stand-in for OpenRegister's named-condition evaluator with a tiny dialect:
 * `{"filled": field}` holds when the field is filled; `{"$condition": name}`
 * resolves a named condition; anything else is unresolvable and throws, as
 * the real evaluator does. It takes OpenRegister's signature, so a call in
 * the old (node, document, library) shape fails here as it does there.
 */
class FixtureConditionEvaluator {

	/**
	 * Whether a condition holds.
	 *
	 * @param mixed               $node       The condition node.
	 * @param ConditionEvaluation $evaluation The document, the named conditions and the depth.
	 *
	 * @return bool True when it holds.
	 *
	 * @throws RuntimeException When the node cannot be resolved.
	 */
	public function holds(mixed $node, ConditionEvaluation $evaluation): bool {
		if (is_array($node) === true && isset($node['filled']) === true) {
			return empty($evaluation->document[$node['filled']]) === false;
		}

		if (is_array($node) === true && isset($node['$condition']) === true && isset($evaluation->library[$node['$condition']]) === true) {
			return $this->holds(node: $evaluation->library[$node['$condition']], evaluation: $evaluation->deeper());
		}

		throw new RuntimeException('unresolvable condition');
	}//end holds()
}//end class

/**
 * The decision document capability on the fixture kind `notice` of case type `fixture-case`.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition::class)]
#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator::class)]
#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle::class)]
#[UsesClass(\OCA\Dossiq\Service\FrozenRecord\FreezeDefinition::class)]
#[UsesClass(\OCA\Dossiq\Service\FrozenRecord\FrozenRecordGuard::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\FrozenRecord\CanonicalValue::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentMove::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentStatuses::class)]
class DecisionDocumentTest extends TestCase {

	/**
	 * The neutral fixture case type. It stands for no procedure.
	 *
	 * @var array<string, mixed>
	 */
	private const FIXTURE_CASE_TYPE = [
		'id' => 'fixture-case',
		'decisionTypes' => ['https://ztc.test/besluittypen/1'],
		'decisionDocuments' => [
			'notice' => [
				'template' => 'fixture-template',
				'requiredFields' => ['decision', 'addressee'],
				'rules' => [
					['id' => 'has-rationale', 'when' => ['$condition' => 'reasoned'], 'message' => 'Give the reasons.'],
				],
				'conditions' => ['reasoned' => ['filled' => 'rationale']],
				'remedyClause' => 'You can object within six weeks.',
				'authorityAct' => 'fixture-act',
				'decisionKind' => 'fixture-kind',
				'series' => ['name' => 'notice', 'defaultPrefix' => 'N'],
			],
		],
	];

	/**
	 * A valid approved document of the fixture kind.
	 *
	 * @var array<string, mixed>
	 */
	private const VALID = [
		'kind' => 'notice',
		'caseId' => 'case-1',
		'currentStatus' => 'draft',
		'decision' => 'granted',
		'addressee' => ['name' => 'A. Person'],
		'rationale' => 'Because.',
		'remedyClause' => 'You can object within six weeks.',
	];

	/**
	 * The fixture definition.
	 *
	 * @return DecisionDocumentDefinition The definition.
	 */
	private function definition(): DecisionDocumentDefinition {
		$definition = DecisionDocumentDefinition::fromCaseType(caseType: self::FIXTURE_CASE_TYPE, kind: 'notice');
		self::assertNotNull($definition);

		return $definition;
	}//end definition()

	/**
	 * A container serving the fixture evaluator and, optionally, an authority.
	 *
	 * @param DecisionAuthority|null $authority The bound authority, or none.
	 * @param bool $evaluator Whether OpenRegister's evaluator is there.
	 *
	 * @return ContainerInterface The container.
	 */
	private function container(?DecisionAuthority $authority = null, bool $evaluator = true): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturnCallback(static fn (string $id): bool => $id === DecisionAuthority::class && $authority !== null);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($authority, $evaluator): object {
				if ($id === DecisionAuthority::class && $authority !== null) {
					return $authority;
				}

				if ($id === NamedConditionEvaluator::class && $evaluator === true) {
					return new FixtureConditionEvaluator();
				}

				throw new RuntimeException('not in the container: ' . $id);
			}
		);

		return $container;
	}//end container()

	/**
	 * The lifecycle with the given container and numberer.
	 *
	 * @param ContainerInterface $container The container.
	 * @param DocumentSeriesNumberer|null $numberer The numberer.
	 *
	 * @return DecisionDocumentLifecycle The lifecycle.
	 */
	private function lifecycle(ContainerInterface $container, ?DocumentSeriesNumberer $numberer = null): DecisionDocumentLifecycle {
		return new DecisionDocumentLifecycle(
			validator: new DecisionDocumentValidator(container: $container),
			numberer: ($numberer ?? $this->createMock(DocumentSeriesNumberer::class)),
			container: $container,
		);
	}//end lifecycle()

	/**
	 * Assert a refusal's rule and status.
	 *
	 * @param callable $call The call.
	 * @param string $rule The rule.
	 * @param int $status The status.
	 *
	 * @return RefusedException The refusal.
	 */
	private function refused(callable $call, string $rule, int $status): RefusedException {
		try {
			$call();
		} catch (RefusedException $refusal) {
			self::assertSame($rule, $refusal->getRule());
			self::assertSame($status, $refusal->getStatus());
			return $refusal;
		}

		self::fail('Not refused: ' . $rule);
	}//end refused()

	/**
	 * The case type's block is read; a kind it does not configure is null.
	 *
	 * @return void
	 */
	public function testDefinitionFromCaseType(): void {
		$definition = $this->definition();

		self::assertSame('fixture-template', $definition->template);
		self::assertSame(['decision', 'addressee'], $definition->requiredFields);
		self::assertSame('notice', $definition->series);
		self::assertSame(expected: DecisionDocumentDefinition::DEFAULT_FROZEN_STATUSES, actual: $definition->statuses->frozen);
		self::assertNull(DecisionDocumentDefinition::fromCaseType(caseType: self::FIXTURE_CASE_TYPE, kind: 'other'));
	}//end testDefinitionFromCaseType()

	/**
	 * A kind that requires a remedy clause must configure one.
	 *
	 * @return void
	 */
	public function testRemedyClauseMustBeConfigured(): void {
		$this->expectException(InvalidArgumentException::class);
		new DecisionDocumentDefinition(kind: 'notice', block: ['remedyClause' => '']);
	}//end testRemedyClauseMustBeConfigured()

	/**
	 * A rule without a condition is refused.
	 *
	 * @return void
	 */
	public function testRuleWithoutConditionIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		new DecisionDocumentDefinition(kind: 'notice', block: ['remedyRequired' => false, 'rules' => [['id' => 'x']]]);
	}//end testRuleWithoutConditionIsRefused()

	/**
	 * A draft carries the kind's template, remedy clause and decision kind; the drafter's fields win.
	 *
	 * @return void
	 */
	public function testDraft(): void {
		$draft = $this->lifecycle(container: $this->container())->draft(
			definition: $this->definition(),
			caseId: 'case-1',
			fields: ['template' => 'other-template', 'currentStatus' => 'signed'],
		);

		self::assertSame('draft', $draft['currentStatus']);
		self::assertSame('other-template', $draft['template']);
		self::assertSame('You can object within six weeks.', $draft['remedyClause']);
		self::assertSame('fixture-kind', $draft['decisionKind']);
		self::assertSame('case-1', $draft['caseId']);
	}//end testDraft()

	/**
	 * The drafter's remedy clause wins; the kind, the case and the draft status do not move.
	 *
	 * @spec openspec/specs/decision-document/spec.md
	 *
	 * @return void
	 */
	public function testTheDraftersFieldWinsAndTheKindDoesNotMove(): void {
		$draft = $this->lifecycle(container: $this->container())->draft(
			definition: $this->definition(),
			caseId: 'case-1',
			fields: [
				'remedyClause' => 'Object within four weeks.',
				'kind' => 'another-kind',
				'caseId' => 'case-2',
				'currentStatus' => 'approved',
			],
		);

		self::assertSame('Object within four weeks.', $draft['remedyClause']);
		self::assertSame($this->definition()->template, $draft['template']);
		self::assertSame('notice', $draft['kind']);
		self::assertSame('case-1', $draft['caseId']);
		self::assertSame('draft', $draft['currentStatus']);
	}//end testTheDraftersFieldWinsAndTheKindDoesNotMove()

	/**
	 * Missing fields, a missing remedy clause and a failing rule are all listed.
	 *
	 * @return void
	 */
	public function testValidatorListsEveryProblem(): void {
		$problems = (new DecisionDocumentValidator(container: $this->container()))->problems(
			definition: $this->definition(),
			document: ['decision' => ' ', 'remedyClause' => ''],
		);

		self::assertSame(['required', 'required', 'remedy-clause-required', 'has-rationale'], array_column($problems, 'rule'));
		self::assertSame('Give the reasons.', $problems[3]['message']);
	}//end testValidatorListsEveryProblem()

	/**
	 * A rule that cannot be evaluated is a problem, never a pass.
	 *
	 * @return void
	 */
	public function testUnevaluableRuleFailsClosed(): void {
		$problems = (new DecisionDocumentValidator(container: $this->container(evaluator: false)))->problems(
			definition: $this->definition(),
			document: self::VALID,
		);

		self::assertSame(['has-rationale'], array_column($problems, 'rule'));
		self::assertStringContainsString('could not be checked', $problems[0]['message']);
	}//end testUnevaluableRuleFailsClosed()

	/**
	 * An invalid document is not approved.
	 *
	 * @return void
	 */
	public function testInvalidDocumentIsNotApproved(): void {
		$this->refused(
			fn () => $this->lifecycle(container: $this->container())->transition(
				definition: $this->definition(),
				document: array_merge(self::VALID, ['rationale' => '']),
				to: 'approved',
				actor: 'alice',
			),
			'decision-document-invalid',
			RefusedException::STATUS_UNPROCESSABLE
		);
	}//end testInvalidDocumentIsNotApproved()

	/**
	 * Without a bound authority check, a kind that names an act is not approved.
	 *
	 * @return void
	 */
	public function testApprovalWithoutAuthorityCheckFailsClosed(): void {
		$this->refused(
			fn () => $this->lifecycle(container: $this->container())->transition(
				definition: $this->definition(),
				document: self::VALID,
				to: 'approved',
				actor: 'alice',
			),
			'decision-authority-unavailable',
			RefusedException::STATUS_INDETERMINATE
		);
	}//end testApprovalWithoutAuthorityCheckFailsClosed()

	/**
	 * The authority is asked for the configured act, and its refusal stands.
	 *
	 * @return void
	 */
	public function testAuthorityDecides(): void {
		$authority = $this->createMock(DecisionAuthority::class);
		$authority->expects(self::exactly(2))->method('assertMayDecide')
			->with('case-1', 'fixture-act', self::anything(), self::anything())
			->willReturnCallback(
				static function (string $caseId, string $act, string $actor): string {
					if ($actor === 'mallory') {
						throw new RefusedException(rule: 'no-authority', sentence: 'No.', status: RefusedException::STATUS_FORBIDDEN);
					}

					return 'deleg-1';
				}
			);
		$lifecycle = $this->lifecycle(container: $this->container(authority: $authority));
		$moment = new DateTimeImmutable('2026-10-10T09:00:00+00:00');

		$changes = $lifecycle->transition(definition: $this->definition(), document: self::VALID, to: 'approved', actor: 'alice', moment: $moment);
		self::assertSame(
			expected: [
				'currentStatus' => 'approved',
				'approvedBy' => 'alice',
				'approvedAt' => '2026-10-10T09:00:00+00:00',
				'approvedAct' => 'fixture-act',
				'approvedUnder' => 'deleg-1',
			],
			actual: $changes
		);

		$this->refused(
			fn () => $lifecycle->transition(definition: $this->definition(), document: self::VALID, to: 'approved', actor: 'mallory'),
			'no-authority',
			RefusedException::STATUS_FORBIDDEN
		);
	}//end testAuthorityDecides()

	/**
	 * A decision type's own act wins over the kind's act, block first, then the case type's map.
	 *
	 * @return void
	 */
	public function testActPerDecisionType(): void {
		$caseType = self::FIXTURE_CASE_TYPE;
		$caseType['decisionActs'] = ['toekenning' => 'grant-act', 'afwijzing' => ' ', 'other' => 7];
		$fromCaseType = DecisionDocumentDefinition::fromCaseType(caseType: $caseType, kind: 'notice');
		self::assertNotNull(actual: $fromCaseType);
		self::assertSame(expected: ['toekenning' => 'grant-act'], actual: $fromCaseType->decisionActs);
		self::assertSame(expected: 'grant-act', actual: $fromCaseType->actFor(document: ['decisionType' => 'toekenning']));
		self::assertSame(expected: 'fixture-act', actual: $fromCaseType->actFor(document: ['decisionType' => 'afwijzing']));
		self::assertSame(expected: 'fixture-act', actual: $fromCaseType->actFor(document: []));

		$caseType['decisionDocuments']['notice']['decisionActs'] = ['toekenning' => 'block-act'];
		$fromBlock = DecisionDocumentDefinition::fromCaseType(caseType: $caseType, kind: 'notice');
		self::assertNotNull(actual: $fromBlock);
		self::assertSame(expected: 'block-act', actual: $fromBlock->actFor(document: ['decisionType' => 'toekenning']));

		self::assertSame(expected: [], actual: $this->definition()->decisionActs);
	}//end testActPerDecisionType()

	/**
	 * Approval asks the authority for the document's decision type act.
	 *
	 * @return void
	 */
	public function testApprovalAsksTheDecisionTypeAct(): void {
		$caseType = self::FIXTURE_CASE_TYPE;
		$caseType['decisionActs'] = ['afwijzing' => 'reject-act'];
		$definition = DecisionDocumentDefinition::fromCaseType(caseType: $caseType, kind: 'notice');
		self::assertNotNull(actual: $definition);

		$authority = $this->createMock(DecisionAuthority::class);
		$authority->expects(self::once())->method('assertMayDecide')
			->with('case-1', 'reject-act', 'alice', self::anything());
		$lifecycle = $this->lifecycle(container: $this->container(authority: $authority));

		$document = self::VALID;
		$document['decisionType'] = 'afwijzing';
		$changes = $lifecycle->transition(definition: $definition, document: $document, to: 'approved', actor: 'alice');
		self::assertSame(expected: 'approved', actual: $changes['currentStatus']);
	}//end testApprovalAsksTheDecisionTypeAct()

	/**
	 * A kind that stores a status under its own name is read and written under that name.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function testAKindStoresAStatusUnderItsOwnName(): void {
		$caseType = self::FIXTURE_CASE_TYPE;
		$caseType['decisionDocuments']['notice']['statusNames'] = ['approved' => 'approved-mandate', 'archived' => ' '];
		$definition = DecisionDocumentDefinition::fromCaseType(caseType: $caseType, kind: 'notice');
		self::assertNotNull(actual: $definition);
		self::assertSame(expected: ['approved' => 'approved-mandate'], actual: $definition->statuses->names);

		$authority = $this->createMock(DecisionAuthority::class);
		$authority->method('assertMayDecide')->willReturn('deleg-2');
		$lifecycle = $this->lifecycle(container: $this->container(authority: $authority));

		$approved = $lifecycle->transition(definition: $definition, document: self::VALID, to: 'approved', actor: 'alice');
		self::assertSame(expected: 'approved-mandate', actual: $approved['currentStatus']);

		$stored = array_merge(self::VALID, ['currentStatus' => 'approved-mandate', 'signature' => ['by' => 'alice']]);
		$back = $lifecycle->transition(definition: $definition, document: $stored, to: 'draft', actor: 'alice');
		self::assertSame(expected: 'draft', actual: $back['currentStatus'], message: 'The stored name is read as the generic status it stands for.');
		$signed = $lifecycle->transition(definition: $definition, document: $stored, to: 'signed', actor: 'alice');
		self::assertSame(expected: 'signed', actual: $signed['currentStatus']);

		$this->refused(
			call: fn () => $lifecycle->transition(definition: $definition, document: $stored, to: 'approved', actor: 'alice'),
			rule: 'decision-document-transition',
			status: RefusedException::STATUS_REFUSED
		);
	}//end testAKindStoresAStatusUnderItsOwnName()

	/**
	 * A renamed status must be one of the core's, and two statuses cannot share a name.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function testStatusNamesMustRenameCoreStatusesApart(): void {
		foreach ([['received' => 'received-confirmation'], ['approved' => 'done', 'signed' => 'done']] as $names) {
			try {
				new DecisionDocumentDefinition(kind: 'notice', block: ['remedyRequired' => false, 'statusNames' => $names]);
				self::fail(message: 'Status names ' . json_encode($names) . ' were accepted.');
			} catch (InvalidArgumentException $e) {
				self::assertStringContainsString(needle: 'renames a status', haystack: $e->getMessage());
			}
		}
	}//end testStatusNamesMustRenameCoreStatusesApart()

	/**
	 * A status alias reads as the generic status it acts as, and must be a status of its own.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function testAStatusAliasActsAsAGenericStatus(): void {
		$definition = new DecisionDocumentDefinition(
			kind: 'notice',
			block: ['remedyRequired' => false, 'statusNames' => ['approved' => 'approved-mandate'], 'statusAliases' => ['received-confirmation' => 'sent']]
		);
		self::assertSame(expected: 'sent', actual: $definition->genericStatus(stored: 'received-confirmation'));
		self::assertSame(expected: 'sent', actual: $definition->storedStatus(status: 'sent'), message: 'An alias is never written.');

		$invalid = [['sent' => 'archived'], ['received-confirmation' => 'received'], ['approved-mandate' => 'approved']];
		foreach ($invalid as $aliases) {
			try {
				new DecisionDocumentDefinition(
					kind: 'notice',
					block: ['remedyRequired' => false, 'statusNames' => ['approved' => 'approved-mandate'], 'statusAliases' => $aliases]
				);
				self::fail(message: 'Status aliases ' . json_encode($aliases) . ' were accepted.');
			} catch (InvalidArgumentException $e) {
				self::assertStringContainsString(needle: 'status alias', haystack: $e->getMessage());
			}
		}
	}//end testAStatusAliasActsAsAGenericStatus()

	/**
	 * A kind that requires an act refuses a document without one, and never asks the authority.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function testARequiredActThatIsMissingRefuses(): void {
		$authority = $this->createMock(DecisionAuthority::class);
		$authority->expects(self::never())->method('assertMayDecide');
		$lifecycle = $this->lifecycle(container: $this->container(authority: $authority));

		$optional = new DecisionDocumentDefinition(kind: 'notice', block: ['remedyRequired' => false]);
		$changes = $lifecycle->transition(definition: $optional, document: self::VALID, to: 'approved', actor: 'alice');
		self::assertArrayNotHasKey(key: 'approvedUnder', array: $changes, message: 'Without an act nothing authorised it.');

		$required = new DecisionDocumentDefinition(kind: 'notice', block: ['remedyRequired' => false, 'authorityRequired' => true]);
		$this->refused(
			call: fn () => $lifecycle->transition(definition: $required, document: self::VALID, to: 'approved', actor: 'alice'),
			rule: 'decision-authority-undeclared',
			status: RefusedException::STATUS_REFUSED
		);
	}//end testARequiredActThatIsMissingRefuses()

	/**
	 * A beschikking is approved under mandate for a decision type with an act, and refused for one without.
	 *
	 * @spec openspec/specs/decision-document/spec.md
	 *
	 * @return void
	 */
	public function testABeschikkingIsApprovedUnderMandateOrNotAtAll(): void {
		$authority = $this->createMock(originalClassName: DecisionAuthority::class);
		$authority->expects(self::once())->method('assertMayDecide')
			->with('case-1', 'grant-act', 'alice', self::anything())
			->willReturn('allocation-7');
		$lifecycle = $this->lifecycle(container: $this->container(authority: $authority));
		$beschikking = new DecisionDocumentDefinition(
			kind: 'beschikking',
			block: [
				'remedyRequired' => false,
				'authorityRequired' => true,
				'statusNames' => ['approved' => 'approved-mandate'],
				'decisionActs' => ['toekenning' => 'grant-act'],
			]
		);

		$grant = array_merge(self::VALID, ['decisionType' => 'toekenning']);
		$changes = $lifecycle->transition(definition: $beschikking, document: $grant, to: 'approved', actor: 'alice');
		self::assertSame(expected: 'approved-mandate', actual: $changes['currentStatus']);
		self::assertSame(expected: 'grant-act', actual: $changes['approvedAct']);
		self::assertSame(expected: 'allocation-7', actual: $changes['approvedUnder']);

		$refusal = array_merge(self::VALID, ['decisionType' => 'afwijzing']);
		$this->refused(
			call: fn () => $lifecycle->transition(definition: $beschikking, document: $refusal, to: 'approved', actor: 'alice'),
			rule: 'decision-authority-undeclared',
			status: RefusedException::STATUS_REFUSED
		);
	}//end testABeschikkingIsApprovedUnderMandateOrNotAtAll()

	/**
	 * Signing needs the signature and gives the document its number, once.
	 *
	 * @return void
	 */
	public function testSigningNumbersTheDocument(): void {
		$numberer = $this->createMock(DocumentSeriesNumberer::class);
		$numberer->expects(self::once())->method('issue')->with('case-1', 'notice', 'N', self::anything())->willReturn('N-2026-000001');
		$lifecycle = $this->lifecycle(container: $this->container(), numberer: $numberer);
		$approved = array_merge(self::VALID, ['currentStatus' => 'approved']);

		$this->refused(
			fn () => $lifecycle->transition(definition: $this->definition(), document: $approved, to: 'signed', actor: 'alice'),
			'decision-document-unsigned',
			RefusedException::STATUS_UNPROCESSABLE
		);

		$changes = $lifecycle->transition(definition: $this->definition(), document: array_merge($approved, ['signature' => ['by' => 'alice']]), to: 'signed', actor: 'alice');
		self::assertSame('signed', $changes['currentStatus']);
		self::assertSame('N-2026-000001', $changes['reference']);

		$renumbered = $lifecycle->transition(
			definition: $this->definition(),
			document: array_merge($approved, ['signature' => ['by' => 'alice'], 'reference' => 'N-2026-000001']),
			to: 'signed',
			actor: 'alice',
		);
		self::assertArrayNotHasKey('reference', $renumbered);
	}//end testSigningNumbersTheDocument()

	/**
	 * Only the declared transitions exist.
	 *
	 * @return void
	 */
	public function testUndeclaredTransitionIsRefused(): void {
		$this->refused(
			fn () => $this->lifecycle(container: $this->container())->transition(
				definition: $this->definition(),
				document: array_merge(self::VALID, ['currentStatus' => 'signed']),
				to: 'draft',
				actor: 'alice',
			),
			'decision-document-transition',
			RefusedException::STATUS_REFUSED
		);

		$sent = $this->lifecycle(container: $this->container())->transition(
			definition: $this->definition(),
			document: array_merge(self::VALID, ['currentStatus' => 'signed']),
			to: 'sent',
			actor: 'alice',
			moment: new DateTimeImmutable('2026-10-11T08:00:00+00:00'),
		);
		self::assertSame(['currentStatus' => 'sent', 'sentAt' => '2026-10-11T08:00:00+00:00'], $sent);
	}//end testUndeclaredTransitionIsRefused()

	/**
	 * The kind's freeze entry holds a signed document's content still (C04).
	 *
	 * @return void
	 */
	public function testSignedDocumentIsFrozen(): void {
		$freeze = $this->definition()->freezeDefinition(schema: 'fixtureDecision');
		$guard = new FrozenRecordGuard();
		$signed = array_merge(self::VALID, ['currentStatus' => 'signed', 'reference' => 'N-2026-000001']);

		self::assertSame('decision-document-frozen', $freeze->rule);
		self::assertSame('notice', $freeze->successor['series'] ?? null);
		self::assertSame('N', $freeze->successor['defaultPrefix'] ?? null);
		self::assertSame('supersededBy', $freeze->successor['supersededByField'] ?? null);
		self::assertTrue($guard->isFrozen(definition: $freeze, stored: $signed));
		$this->refused(
			fn () => $guard->assertUpdatable(definition: $freeze, stored: $signed, incoming: array_merge($signed, ['decision' => 'refused'])),
			'decision-document-frozen',
			RefusedException::STATUS_REFUSED
		);
		$guard->assertUpdatable(definition: $freeze, stored: $signed, incoming: array_merge($signed, ['currentStatus' => 'sent', 'sentAt' => '2026-10-11']));
	}//end testSignedDocumentIsFrozen()

	/**
	 * A block without a kind name is refused.
	 *
	 * @return void
	 */
	public function testDefinitionWithoutKindIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A decision document definition must name its kind.');
		new DecisionDocumentDefinition(kind: '  ', block: ['remedyRequired' => false]);
	}//end testDefinitionWithoutKindIsRefused()

	/**
	 * A freeze status that is not a decision document status is refused.
	 *
	 * @return void
	 */
	public function testUnknownFrozenStatusIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Decision document notice freezes at a status that is not a decision document status.');
		new DecisionDocumentDefinition(kind: 'notice', block: ['remedyRequired' => false, 'frozenStatuses' => ['signed', 'published']]);
	}//end testUnknownFrozenStatusIsRefused()

	/**
	 * A block that freezes at no status at all is refused.
	 *
	 * @return void
	 */
	public function testEmptyFrozenStatusesAreRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Decision document notice freezes at a status that is not a decision document status.');
		new DecisionDocumentDefinition(kind: 'notice', block: ['remedyRequired' => false, 'frozenStatuses' => []]);
	}//end testEmptyFrozenStatusesAreRefused()

	/**
	 * A sent document is archived with the moment it was archived.
	 *
	 * @return void
	 */
	public function testSentDocumentIsArchived(): void {
		$archived = $this->lifecycle(container: $this->container())->transition(
			definition: $this->definition(),
			document: array_merge(self::VALID, ['currentStatus' => 'sent']),
			to: 'archived',
			actor: 'alice',
			moment: new DateTimeImmutable('2026-10-12T09:30:00+00:00'),
		);

		self::assertSame(['currentStatus' => 'archived', 'archivedAt' => '2026-10-12T09:30:00+00:00'], $archived);
	}//end testSentDocumentIsArchived()
}//end class
