<?php

/**
 * Dossiq TermResolution test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Service\Term\TermResolution;
use OCA\Dossiq\Service\TermDeclarationReader;
use OCA\Dossiq\Service\TermService;
use OCA\Dossiq\Service\TermKind;
use PHPUnit\Framework\TestCase;

/**
 * One case type, several agreed norms, and one declared order that decides
 * between them.
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md
 */
class TermResolutionTest extends TestCase {
	/**
	 * The whole answer for each rule, apart from the moment it was resolved.
	 *
	 * @return void
	 */
	public function testTheWholeAnswerForEachRule(): void {
		$general  = ['id' => 'general', 'kind' => ' ', 'standardDurationDays' => '30', 'organisation' => ' '];
		$service  = ['id' => 'svc', 'service' => ' balie ', 'standardDurationDays' => 20];
		$priority = ['id' => 'prio', 'priority' => 'spoed', 'standardDurationDays' => 5];
		$planned  = ['id' => 'plan', 'kind' => TermKind::PLANNED, 'organisation' => 'alkmaar'];
		$resolution = $this->resolution([$priority, $planned, $service, $general]);
		$answer = static function (?array $resolved): ?array {
			if ($resolved !== null) {
				unset($resolved['snapshot']['resolvedAt']);
			}

			return $resolved;
		};

		$this->assertSame(
			[
				'definition' => $service,
				'resolvedFrom' => 'service',
				'snapshot' => ['caseType' => 'vergunning', 'organisation' => 'alkmaar', 'service' => 'balie', 'priority' => 'spoed', 'durationDays' => 20, 'deadlineDefinition' => 'svc'],
			],
			$answer($resolution->resolve(caseType: 'vergunning', context: ['organisation' => ' alkmaar', 'service' => 'balie ', 'priority' => 'spoed']))
		);
		$this->assertSame(
			[
				'definition' => $general,
				'resolvedFrom' => TermResolution::FALLBACK,
				'snapshot' => ['caseType' => 'x', 'organisation' => '', 'service' => '', 'priority' => '', 'durationDays' => 30, 'deadlineDefinition' => 'general'],
			],
			$answer($resolution->resolve(caseType: 'x', context: ['priority' => ' ']))
		);
		$this->assertSame('prio', $resolution->resolve(caseType: 'x', context: ['priority' => 'spoed'])['definition']['id']);
		$this->assertSame($planned, $resolution->plannedDefinitionFor(caseType: 'x', context: ['organisation' => 'alkmaar']));
		$this->assertNull($resolution->plannedDefinitionFor(caseType: 'x', context: ['organisation' => 'bergen']));
		$this->assertNull($resolution->resolve(caseType: 'x', context: [], kind: 'internal'));
		$this->assertMatchesRegularExpression(
			'/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/',
			$resolution->resolve(caseType: 'x', context: [])['snapshot']['resolvedAt']
		);
	}//end testTheWholeAnswerForEachRule()

	/**
	 * Scenario: One case type, two municipal norms.
	 *
	 * @return void
	 */
	public function testEachOrganisationGetsItsOwnNorm(): void {
		$resolution = $this->resolution(
			[
				$this->definition(['id' => 'general', 'standardDurationDays' => 56]),
				$this->definition(['id' => 'alkmaar', 'organisation' => 'alkmaar', 'standardDurationDays' => 42]),
				$this->definition(['id' => 'bergen', 'organisation' => 'bergen', 'standardDurationDays' => 28]),
			]
		);

		$alkmaar = $resolution->resolve(caseType: 'vergunning', context: ['organisation' => 'alkmaar']);
		$bergen = $resolution->resolve(caseType: 'vergunning', context: ['organisation' => 'bergen']);

		$this->assertSame(42, $alkmaar['definition']['standardDurationDays']);
		$this->assertSame('organisation', $alkmaar['resolvedFrom']);
		$this->assertSame(28, $bergen['definition']['standardDurationDays']);
	}//end testEachOrganisationGetsItsOwnNorm()

	/**
	 * Scenario: The fallback is the case type.
	 *
	 * @return void
	 */
	public function testAnOrganisationThatDeclaresNothingFallsBackToTheCaseType(): void {
		$resolution = $this->resolution(
			[
				$this->definition(['id' => 'general', 'standardDurationDays' => 56]),
				$this->definition(['id' => 'alkmaar', 'organisation' => 'alkmaar', 'standardDurationDays' => 42]),
			]
		);

		$answer = $resolution->resolve(caseType: 'vergunning', context: ['organisation' => 'schagen']);

		$this->assertSame('caseType', $answer['resolvedFrom']);
		$this->assertSame(56, $answer['definition']['standardDurationDays']);
	}//end testAnOrganisationThatDeclaresNothingFallsBackToTheCaseType()

	/**
	 * Somebody else's agreed norm is not a fallback. A case type with only
	 * narrower declarations and no general one resolves to nothing, which is
	 * better than resolving to a norm that was agreed with another party.
	 *
	 * @return void
	 */
	public function testAnotherPartysNormIsNeverAFallback(): void {
		$resolution = $this->resolution(
			[$this->definition(['id' => 'alkmaar', 'organisation' => 'alkmaar', 'standardDurationDays' => 42])]
		);

		$this->assertNull($resolution->resolve(caseType: 'vergunning', context: ['organisation' => 'bergen']));
	}//end testAnotherPartysNormIsNeverAFallback()

	/**
	 * The order is organisation, then service, then priority. It is asserted
	 * rather than assumed, because leaving it implicit is how two
	 * municipalities end up with the same configuration and different dates.
	 *
	 * @return void
	 */
	public function testTheOrderIsOrganisationThenServiceThenPriority(): void {
		$resolution = $this->resolution(
			[
				$this->definition(['id' => 'general', 'standardDurationDays' => 56]),
				$this->definition(['id' => 'urgent', 'priority' => 'urgent', 'standardDurationDays' => 7]),
				$this->definition(['id' => 'spoed', 'service' => 'spoed', 'standardDurationDays' => 14]),
				$this->definition(['id' => 'alkmaar', 'organisation' => 'alkmaar', 'standardDurationDays' => 42]),
			]
		);

		$context = ['organisation' => 'alkmaar', 'service' => 'spoed', 'priority' => 'urgent'];
		$this->assertSame('organisation', $resolution->resolve(caseType: 'v', context: $context)['resolvedFrom']);

		unset($context['organisation']);
		$this->assertSame('service', $resolution->resolve(caseType: 'v', context: $context)['resolvedFrom']);

		unset($context['service']);
		$this->assertSame('priority', $resolution->resolve(caseType: 'v', context: $context)['resolvedFrom']);
	}//end testTheOrderIsOrganisationThenServiceThenPriority()

	/**
	 * Scenario: Priority resolves a shorter lead time, read from the case's
	 * own derived priority and from no second field.
	 *
	 * @return void
	 */
	public function testPriorityResolvesAShorterLeadTime(): void {
		$resolution = $this->resolution(
			[
				$this->definition(['id' => 'general', 'standardDurationDays' => 56]),
				$this->definition(['id' => 'urgent', 'priority' => 'urgent', 'standardDurationDays' => 7]),
			]
		);

		$answer = $resolution->resolve(caseType: 'vergunning', context: ['priority' => 'urgent']);

		$this->assertSame(7, $answer['definition']['standardDurationDays']);
		$this->assertSame('urgent', $answer['snapshot']['priority']);
	}//end testPriorityResolvesAShorterLeadTime()

	/**
	 * A first-response term and a statutory term are different clocks, and
	 * resolving one never answers the other.
	 *
	 * @return void
	 */
	public function testAKindOnlyResolvesItsOwnClock(): void {
		$resolution = $this->resolution(
			[
				$this->definition(['id' => 'statutory', 'standardDurationDays' => 56]),
				$this->definition(['id' => 'ack', 'kind' => TermKind::FIRST_RESPONSE, 'standardDurationDays' => 5]),
			]
		);

		$statutory = $resolution->resolve(caseType: 'klacht', context: []);
		$first = $resolution->resolve(caseType: 'klacht', context: [], kind: TermKind::FIRST_RESPONSE);

		$this->assertSame(56, $statutory['definition']['standardDurationDays']);
		$this->assertSame(5, $first['definition']['standardDurationDays']);
	}//end testAKindOnlyResolvesItsOwnClock()

	/**
	 * A case type that declares no term at all resolves to nothing.
	 *
	 * @return void
	 */
	public function testACaseTypeWithNoTermResolvesToNothing(): void {
		$this->assertNull($this->resolution([])->resolve(caseType: 'vergunning', context: []));
	}//end testACaseTypeWithNoTermResolvesToNothing()

	/**
	 * Scenario: A disputed date can be explained. The snapshot is a copy of
	 * what the decision was made from, not a reference to configuration that
	 * will have moved by the time anyone asks.
	 *
	 * @return void
	 */
	public function testTheSnapshotExplainsTheResolutionWithoutTheConfiguration(): void {
		$resolution = $this->resolution(
			[$this->definition(['id' => 'alkmaar', 'organisation' => 'alkmaar', 'standardDurationDays' => 42])]
		);

		$snapshot = $resolution->resolve(
			caseType: 'vergunning',
			context: ['organisation' => 'alkmaar', 'service' => 'regulier', 'priority' => 'normal']
		)['snapshot'];

		$this->assertSame('vergunning', $snapshot['caseType']);
		$this->assertSame('alkmaar', $snapshot['organisation']);
		$this->assertSame('regulier', $snapshot['service']);
		$this->assertSame('normal', $snapshot['priority']);
		$this->assertSame(42, $snapshot['durationDays']);
		$this->assertSame('alkmaar', $snapshot['deadlineDefinition']);
		$this->assertNotSame('', $snapshot['resolvedAt']);
	}//end testTheSnapshotExplainsTheResolutionWithoutTheConfiguration()

	/**
	 * A case type that picks its second statutory term gets it; one that picks
	 * nothing gets its default, and a pick-only definition never is that default.
	 *
	 * @return void
	 */
	public function testACaseTypePicksItsSecondStatutoryTerm(): void {
		$resolution = $this->resolution(definitions: [
			$this->definition(overrides: ['id' => 'td-committee', 'standardDurationDays' => 70, 'pickedByCaseType' => true]),
			$this->definition(overrides: ['id' => 'td-default', 'standardDurationDays' => 42]),
		]);

		$picked = $resolution->resolve(caseType: 'vergunning', context: ['termDefinition' => 'td-committee']);
		$this->assertSame('td-committee', $picked['definition']['id']);
		$this->assertSame(TermResolution::PICKED, $picked['resolvedFrom']);

		$default = $resolution->resolve(caseType: 'vergunning', context: []);
		$this->assertSame('td-default', $default['definition']['id']);
		$this->assertSame(TermResolution::FALLBACK, $default['resolvedFrom']);
	}//end testACaseTypePicksItsSecondStatutoryTerm()

	/**
	 * Every source a resolution can answer is one the term instance schema
	 * accepts in `resolvedFrom`, so a resolved term can be saved.
	 *
	 * @return void
	 */
	public function testEveryResolutionSourceIsInTheInstanceSchemaEnum(): void {
		$fragment = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../../lib/Settings/register.d/60-termijnbewaking.json'),
			true,
			flags: JSON_THROW_ON_ERROR
		);
		$enums = [];
		$this->collectResolvedFromEnums(node: $fragment, enums: $enums);
		$this->assertNotSame(expected: [], actual: $enums, message: 'no resolvedFrom enum found in the term schemas');

		foreach ($enums as $enum) {
			foreach (['organisation', 'service', 'priority', TermResolution::FALLBACK, TermResolution::PICKED] as $source) {
				$this->assertContains(needle: $source, haystack: $enum);
			}
		}
	}//end testEveryResolutionSourceIsInTheInstanceSchemaEnum()

	/**
	 * Collect every `resolvedFrom.enum` in a decoded register fragment.
	 *
	 * @param mixed                   $node  The node to walk.
	 * @param array<int, array<mixed>> $enums The enums found so far.
	 *
	 * @return void
	 */
	private function collectResolvedFromEnums(mixed $node, array &$enums): void {
		if (is_array($node) === false) {
			return;
		}

		if (isset($node['resolvedFrom']['enum']) === true && is_array($node['resolvedFrom']['enum']) === true) {
			$enums[] = $node['resolvedFrom']['enum'];
		}

		foreach ($node as $child) {
			$this->collectResolvedFromEnums(node: $child, enums: $enums);
		}
	}//end collectResolvedFromEnums()

	/**
	 * An organisation's own norm still wins over the case type's pick, and a
	 * pick naming nothing known falls back to the default.
	 *
	 * @return void
	 */
	public function testAnOrganisationNormBeatsThePickAndAnUnknownPickFallsBack(): void {
		$resolution = $this->resolution(definitions: [
			$this->definition(overrides: ['id' => 'td-committee', 'standardDurationDays' => 70, 'pickedByCaseType' => true]),
			$this->definition(overrides: ['id' => 'td-org', 'organisation' => 'org-a', 'standardDurationDays' => 30]),
			$this->definition(overrides: ['id' => 'td-default', 'standardDurationDays' => 42]),
		]);

		$this->assertSame('td-org', $resolution->resolve(caseType: 'vergunning', context: ['organisation' => 'org-a', 'termDefinition' => 'td-committee'])['definition']['id']);
		$this->assertSame('td-default', $resolution->resolve(caseType: 'vergunning', context: ['termDefinition' => 'td-gone'])['definition']['id']);
	}//end testAnOrganisationNormBeatsThePickAndAnUnknownPickFallsBack()

	/**
	 * Without a named pick, the pick is read off the case type behind the case.
	 *
	 * @return void
	 */
	public function testThePickIsReadOffTheCaseType(): void {
		$terms = $this->createMock(originalClassName: TermService::class);
		$terms->method('definitionsFor')->willReturn([
			$this->definition(overrides: ['id' => 'td-committee', 'standardDurationDays' => 70, 'pickedByCaseType' => true]),
			$this->definition(overrides: ['id' => 'td-default', 'standardDurationDays' => 42]),
		]);
		$declarations = $this->createMock(TermDeclarationReader::class);
		$declarations->method('forCaseType')->with('ct-uuid')->willReturn(['statutoryTermDefinition' => 'td-committee']);

		$resolved = (new TermResolution(terms: $terms, declarations: $declarations))
			->resolve(caseType: 'vergunning', context: ['caseTypeId' => 'ct-uuid']);

		$this->assertSame('td-committee', $resolved['definition']['id']);
		$this->assertSame(70, $resolved['snapshot']['durationDays']);
	}//end testThePickIsReadOffTheCaseType()

	/**
	 * A case type that cannot be read picks nothing: the case still gets its
	 * default term instead of the read failure escaping the resolution.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseTypeFallsBackToTheDefaultTerm(): void {
		$terms = $this->createMock(originalClassName: TermService::class);
		$terms->method('definitionsFor')->willReturn([
			$this->definition(overrides: ['id' => 'td-committee', 'standardDurationDays' => 70, 'pickedByCaseType' => true]),
			$this->definition(overrides: ['id' => 'td-default', 'standardDurationDays' => 42]),
		]);
		$declarations = $this->createMock(TermDeclarationReader::class);
		$declarations->expects($this->once())->method('forCaseType')->with('ct-uuid')
			->willThrowException(new \RuntimeException('read failed'));

		$resolved = (new TermResolution(terms: $terms, declarations: $declarations))
			->resolve(caseType: 'vergunning', context: ['caseTypeId' => 'ct-uuid']);

		$this->assertSame('td-default', $resolved['definition']['id']);
		$this->assertSame(TermResolution::FALLBACK, $resolved['resolvedFrom']);
	}//end testAnUnreadableCaseTypeFallsBackToTheDefaultTerm()

	/**
	 * A derived case type declares no term of its own and runs on its parent's: the Zuiddrecht site's
	 * Woo form files a `woo-verzoek-site` case, whose parent `woo-verzoek` carries the statutory term.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-armed-means-a-term-runs-counted-from-when-the-requester-sent-it-req-wto-002
	 */
	public function testADerivedCaseTypeRunsOnItsParentsTerm(): void {
		$woo = $this->definition(['id' => 'woo', 'caseType' => 'woo-verzoek', 'standardDurationDays' => 28]);
		$terms = $this->createMock(originalClassName: TermService::class);
		$terms->method('definitionsFor')->willReturnCallback(
			static fn (string $caseType): array => ($caseType === 'woo-verzoek' ? [$woo] : [])
		);
		$types = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		$types->method('chainFor')->willReturnCallback(
			static fn (string $id): array => ($id === 'site-uuid'
				? [['id' => 'site-uuid', 'identifier' => 'woo-verzoek-site'], ['id' => 'woo-uuid', 'identifier' => ' '], ['id' => 'woo-uuid', 'identifier' => 'woo-verzoek']]
				: [])
		);
		$resolution = new TermResolution(terms: $terms, types: $types);

		$answer = $resolution->resolve(caseType: 'woo-verzoek-site', context: ['caseTypeId' => 'site-uuid']);

		$this->assertSame('woo', $answer['definition']['id']);
		$this->assertSame(TermResolution::FALLBACK, $answer['resolvedFrom']);
		$this->assertSame('woo-verzoek-site', $answer['snapshot']['caseType']);
		$this->assertNull($resolution->plannedDefinitionFor(caseType: 'woo-verzoek-site', context: ['caseTypeId' => 'site-uuid']));
		// Without the case type's uuid, or without the resolver, nothing is inherited.
		$this->assertNull($resolution->resolve(caseType: 'woo-verzoek-site', context: []));
		$this->assertNull((new TermResolution(terms: $terms))->resolve(caseType: 'woo-verzoek-site', context: ['caseTypeId' => 'site-uuid']));
	}//end testADerivedCaseTypeRunsOnItsParentsTerm()

	/**
	 * An ancestor named only by `slug` is found by it, and an ancestor without a name is skipped without asking for its terms.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-armed-means-a-term-runs-counted-from-when-the-requester-sent-it-req-wto-002
	 */
	public function testAnAncestorIsFoundByItsSlugAndANamelessOneIsSkipped(): void {
		$woo = $this->definition(['id' => 'woo', 'caseType' => 'woo-verzoek', 'standardDurationDays' => 28]);
		$asked = [];
		$terms = $this->createMock(originalClassName: TermService::class);
		$terms->method('definitionsFor')->willReturnCallback(
			static function (string $caseType) use ($woo, &$asked): array {
				$asked[] = $caseType;
				return ($caseType === 'woo-verzoek' ? [$woo] : []);
			}
		);
		$types = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		$types->method('chainFor')->willReturn(
			[['id' => 'site-uuid', 'identifier' => 'woo-verzoek-site'], ['id' => 'blank-uuid'], ['id' => 'woo-uuid', 'slug' => 'woo-verzoek']]
		);

		$answer = (new TermResolution(terms: $terms, types: $types))->resolve(caseType: 'woo-verzoek-site', context: ['caseTypeId' => 'site-uuid']);

		$this->assertSame('woo', $answer['definition']['id']);
		$this->assertSame(['woo-verzoek-site', 'woo-verzoek'], $asked);
	}//end testAnAncestorIsFoundByItsSlugAndANamelessOneIsSkipped()

	/**
	 * A child's own definition wins over its parent's.
	 *
	 * @return void
	 */
	public function testAChildsOwnTermWinsOverItsParents(): void {
		$own = $this->definition(['id' => 'own', 'standardDurationDays' => 10]);
		$terms = $this->createMock(originalClassName: TermService::class);
		$terms->method('definitionsFor')->willReturn([$own]);
		$types = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		$types->expects($this->never())->method('chainFor');

		$answer = (new TermResolution(terms: $terms, types: $types))->resolve(caseType: 'child', context: ['caseTypeId' => 'child-uuid']);

		$this->assertSame('own', $answer['definition']['id']);
	}//end testAChildsOwnTermWinsOverItsParents()

	/**
	 * Scenario: two definitions on one case type, the case's procedure type picks.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
	 *
	 * @return void
	 */
	public function testTheCasesProcedureTypePicksTheDefinition(): void {
		$resolution = $this->resolution(
			[
				$this->definition(['id' => 'regular', 'standardDurationWeeks' => 8]),
				$this->definition(['id' => 'extended', 'standardDurationDays' => 182, 'whenCase' => ['procedureType' => ' uitgebreide ']]),
			]
		);

		$extended = $resolution->resolve(caseType: 'vergunning', context: ['case' => ['procedureType' => 'uitgebreide']]);
		$regular = $resolution->resolve(caseType: 'vergunning', context: ['case' => ['procedureType' => 'reguliere']]);
		$noField = $resolution->resolve(caseType: 'vergunning', context: ['service' => 'balie']);
		$flat = $resolution->resolve(caseType: 'vergunning', context: ['procedureType' => 'uitgebreide']);

		$this->assertSame('extended', $extended['definition']['id']);
		$this->assertSame(TermResolution::CONDITION, $extended['resolvedFrom']);
		$this->assertSame(['procedureType' => 'uitgebreide'], $extended['snapshot']['whenCase']);
		$this->assertSame('regular', $regular['definition']['id']);
		$this->assertSame(TermResolution::FALLBACK, $regular['resolvedFrom']);
		$this->assertArrayNotHasKey('whenCase', $regular['snapshot']);
		$this->assertSame('regular', $noField['definition']['id']);
		$this->assertSame('extended', $flat['definition']['id']);
	}//end testTheCasesProcedureTypePicksTheDefinition()

	/**
	 * A definition whose condition does not hold is never chosen, not even as the fallback.
	 *
	 * @return void
	 */
	public function testANonMatchingConditionIsNoCandidate(): void {
		$resolution = $this->resolution(
			[
				$this->definition(['id' => 'extended', 'whenCase' => ['procedureType' => 'uitgebreide', 'priority' => 'spoed']]),
			]
		);

		$this->assertNull($resolution->resolve(caseType: 'vergunning', context: ['case' => ['procedureType' => 'uitgebreide']]));
		$this->assertNull($resolution->resolve(caseType: 'vergunning', context: ['case' => ['procedureType' => ['value' => 'uitgebreide'], 'priority' => 'spoed']]));
		$this->assertSame(
			'extended',
			$resolution->resolve(caseType: 'vergunning', context: ['case' => ['procedureType' => 'uitgebreide', 'priority' => 'spoed']])['definition']['id']
		);
	}//end testANonMatchingConditionIsNoCandidate()

	/**
	 * A conditioned definition scoped to another organisation does not win; the general term does.
	 *
	 * @return void
	 */
	public function testAConditionedDefinitionStillHonoursItsScope(): void {
		$resolution = $this->resolution(
			[
				$this->definition(['id' => 'general']),
				$this->definition(['id' => 'bergen-ext', 'organisation' => 'bergen', 'whenCase' => ['procedureType' => 'uitgebreide']]),
			]
		);

		$alkmaar = $resolution->resolve(caseType: 'vergunning', context: ['organisation' => 'alkmaar', 'case' => ['procedureType' => 'uitgebreide']]);
		$bergen = $resolution->resolve(caseType: 'vergunning', context: ['organisation' => 'bergen', 'case' => ['procedureType' => 'uitgebreide']]);

		$this->assertSame('general', $alkmaar['definition']['id']);
		$this->assertSame('bergen-ext', $bergen['definition']['id']);
		$this->assertSame('organisation', $bergen['resolvedFrom']);
	}//end testAConditionedDefinitionStillHonoursItsScope()

	/**
	 * One definition row.
	 *
	 * @param array<string, mixed> $overrides What this one declares.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function definition(array $overrides): array {
		return ($overrides + [
			'caseType' => 'vergunning',
			'kind' => TermKind::STATUTORY,
			'standardDurationDays' => 56,
		]);
	}//end definition()

	/**
	 * The resolution over a store that answers these definitions.
	 *
	 * @param array<int, array<string, mixed>> $definitions The active definitions.
	 *
	 * @return TermResolution The service under test.
	 */
	private function resolution(array $definitions): TermResolution {
		$terms = $this->createMock(originalClassName: TermService::class);
		$terms->method('definitionsFor')->willReturn($definitions);

		return new TermResolution(terms: $terms);
	}//end resolution()
}//end class
