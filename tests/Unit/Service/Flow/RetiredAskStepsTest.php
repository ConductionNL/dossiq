<?php

/**
 * Unit tests for RetiredAskSteps: a stored dossiq.askPerson step becomes a user-task step.
 *
 * The shapes are the ones measured in the shipped declarations and the demo
 * instance: a literal group, the case handler with a group fallback, a cast
 * area already filled with its group id, a role, and the values that cannot
 * be carried.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/ask-person-onto-the-user-task-node/specs/case-flow-human-steps/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Flow;

use OCA\Dossiq\Flow\OrganisationRoleMembers;
use OCA\Dossiq\Service\Flow\RetiredAskSteps;
use OCA\Dossiq\Service\Flow\RetiredNodeMap;
use OCA\Dossiq\Service\Flow\RetiredNodeRewriter;
use OCA\Dossiq\Service\Flow\RetiredNodeTranslator;
use OCA\Dossiq\Service\Flow\RetiredDocumentSteps;
use OCA\Dossiq\Service\Flow\RetiredTemplateSyntax;
use OCA\Dossiq\Service\Flow\RetiredWebhookSteps;
use OCA\Dossiq\Service\Flow\UnmappableStep;
use OCA\Dossiq\Service\SettingsService;
use OCP\IGroupManager;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * A stored ask moves onto the user-task step, or is refused with the reason.
 */
class RetiredAskStepsTest extends TestCase {

	/**
	 * The translation over two groups (behandelaars, and a cast area's filled id) and one role.
	 *
	 * @return RetiredAskSteps
	 */
	private function steps(): RetiredAskSteps {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('groupExists')->willReturnCallback(
			static fn (string $gid): bool => in_array($gid, ['behandelaars', 'vergunningen-team'], true)
		);
		$roles = $this->createMock(OrganisationRoleMembers::class);
		$roles->method('resolve')->willReturnCallback(
			static fn (string $id): array => ($id === 'Afdelingshoofd' ? ['marieke'] : [])
		);

		return new RetiredAskSteps(groups: $groups, roles: $roles);
	}//end steps()

	/**
	 * A literal group: every key mapped, the answer under the same field, and a withdrawn task fails.
	 *
	 * @return void
	 */
	public function testALiteralGroupAsk(): void {
		$step = $this->steps()->userTask(config: [
			'question' => 'Rond de inhoudelijke voorbereiding af',
			'details' => 'Controleer het dossier.',
			'assignee' => 'behandelaars',
			'dueInDays' => '7',
			'signalKey' => 'voorbereiding',
		]);

		self::assertSame(RetiredAskSteps::USER_TASK, $step['type']);
		self::assertSame([
			'title' => 'Rond de inhoudelijke voorbereiding af',
			'description' => 'Controleer het dossier.',
			'assignee' => ['type' => 'group', 'id' => 'behandelaars'],
			'dueAt' => '+7 days',
			'outcomeKey' => 'voorbereiding',
			'failOnWithdraw' => true,
		], $step['config']);
	}//end testALiteralGroupAsk()

	/**
	 * The case handler becomes `{{ assignee }}` with the fallback as a group; no signalKey means `answer`.
	 *
	 * @return void
	 */
	public function testTheCaseHandlerWithAFallback(): void {
		$config = $this->steps()->userTask(config: [
			'question' => 'Vraag de indiener om aanvulling',
			'assignee' => '{{ case.assignee }}',
			'assigneeFallback' => 'behandelaars',
			'dueInDays' => 14,
		])['config'];

		self::assertSame(['type' => 'user', 'id' => '{{ assignee }}'], $config['assignee']);
		self::assertSame(['type' => 'group', 'id' => 'behandelaars'], $config['routingFallback']);
		self::assertSame('+14 days', $config['dueAt']);
		self::assertSame('answer', $config['outcomeKey']);
	}//end testTheCaseHandlerWithAFallback()

	/**
	 * A cast area is a group id once the example set is installed; a role name resolves as a role.
	 *
	 * @return void
	 */
	public function testAFilledCastAreaAndARole(): void {
		$cast = $this->steps()->userTask(config: ['question' => 'Volledigheid toetsen', 'assignee' => 'vergunningen-team', 'dueInDays' => '5']);
		self::assertSame(['type' => 'group', 'id' => 'vergunningen-team'], $cast['config']['assignee']);

		$role = $this->steps()->userTask(config: ['question' => 'Akkoord geven', 'assignee' => 'Afdelingshoofd']);
		self::assertSame(['type' => 'role', 'id' => 'Afdelingshoofd'], $role['config']['assignee']);
		self::assertArrayNotHasKey('dueAt', $role['config']);
		self::assertArrayNotHasKey('routingFallback', $role['config']);

		$withFallback = $this->steps()->userTask(config: ['question' => 'Akkoord geven', 'assignee' => 'Afdelingshoofd', 'assigneeFallback' => 'behandelaars']);
		self::assertSame(['type' => 'group', 'id' => 'behandelaars'], $withFallback['config']['routingFallback']);
	}//end testAFilledCastAreaAndARole()

	/**
	 * Form keys and the heartbeat carry over unchanged.
	 *
	 * @return void
	 */
	public function testFormKeysCarryOver(): void {
		$config = $this->steps()->userTask(config: [
			'question' => 'Vul het formulier in',
			'assignee' => 'behandelaars',
			'formKind' => 'fields',
			'formFields' => ['description'],
			'heartbeatMinutes' => 30,
		])['config'];

		self::assertSame('fields', $config['formKind']);
		self::assertSame(['description'], $config['formFields']);
		self::assertSame(30, $config['heartbeatMinutes']);
		self::assertSame(['heartbeatMinutes', 'formKind', 'formFields'], array_slice(array_keys($config), -3), 'carried in the step\'s own key order');
		self::assertArrayNotHasKey('description', $config, 'no details, no description');
	}//end testFormKeysCarryOver()

	/**
	 * Every value the step cannot carry faithfully is refused, with the reason.
	 *
	 * @return void
	 */
	public function testUnmappableValuesAreRefused(): void {
		$refusals = [
			'nobody' => [['question' => 'Q', 'assignee' => 'onbekend'], 'neither a group nor a role'],
			'handler without fallback' => [['question' => 'Q', 'assignee' => '{{ case.assignee }}'], 'no assigneeFallback'],
			'other template' => [['question' => 'Q', 'assignee' => '{{ case.owner }}'], 'template the migration does not know'],
			'unfilled cast' => [['question' => 'Q', 'assignee' => '{{cast:vergunningen.gid}}'], 'template the migration does not know'],
			'templated fallback' => [['question' => 'Q', 'assignee' => '{{ case.assignee }}', 'assigneeFallback' => '{{ x }}'], 'assigneeFallback'],
			'templated days' => [['question' => 'Q', 'assignee' => 'behandelaars', 'dueInDays' => '{{ termijn }}'], 'whole number'],
			'no question' => [['assignee' => 'behandelaars'], 'asks nothing'],
			'no assignee' => [['question' => 'Q'], 'it names no assignee'],
			'unknown key' => [['question' => 'Q', 'assignee' => 'behandelaars', 'priority' => 'high'], 'priority'],
		];

		foreach ($refusals as $name => [$config, $reason]) {
			try {
				$this->steps()->userTask(config: $config);
				self::fail($name . ' was carried');
			} catch (UnmappableStep $refused) {
				self::assertStringContainsString($reason, $refused->getMessage(), $name);
			}
		}
	}//end testUnmappableValuesAreRefused()

	/**
	 * Through the rewriter: a mappable ask is replaced in place, an unmappable one stays and is reported.
	 *
	 * @return void
	 */
	public function testTheRewriterReplacesOneAndReportsTheOther(): void {
		$syntax = new RetiredTemplateSyntax();
		$translator = new RetiredNodeTranslator(
			$this->createMock(SettingsService::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(IL10N::class),
			$syntax,
			new RetiredDocumentSteps($syntax),
			$this->createMock(RetiredWebhookSteps::class),
			$this->steps()
		);
		$nodes = [
			['id' => 'ok', 'type' => 'dossiq.askPerson', 'config' => ['question' => 'Q', 'assignee' => 'behandelaars']],
			['id' => 'bad', 'type' => 'dossiq.askPerson', 'config' => ['question' => 'Q', 'assignee' => 'onbekend']],
		];
		$edges = [['id' => 'e', 'from' => 'ok', 'to' => 'bad']];

		$result = (new RetiredNodeRewriter(new RetiredNodeMap(), $translator))->rewrite(nodes: $nodes, edges: $edges);

		self::assertSame('openregister.user-task', $result['nodes'][0]['type']);
		self::assertSame(['type' => 'group', 'id' => 'behandelaars'], $result['nodes'][0]['config']['assignee']);
		self::assertSame('dossiq.askPerson', $result['nodes'][1]['type'], 'an unmappable ask is left in place');
		self::assertSame($nodes[1]['config'], $result['nodes'][1]['config']);

		$outcomes = array_column($result['changes'], 'outcome', 'step');
		self::assertSame('unmappable', ($outcomes['bad'] ?? null), json_encode($result['changes']));
		self::assertStringContainsString('onbekend', json_encode($result['changes']));
	}//end testTheRewriterReplacesOneAndReportsTheOther()
}//end class
