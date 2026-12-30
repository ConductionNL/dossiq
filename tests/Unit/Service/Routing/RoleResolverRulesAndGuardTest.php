<?php

/**
 * Unit tests for RoleResolverService: rule normalisation, fallback, area fallback logging and the execute guard.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Routing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Routing;

use OCA\Dossiq\Service\RoleResolverService;
use OCA\Dossiq\Service\Routing\AreaRouting;
use OCA\Dossiq\Service\Routing\CaseRoleSource;
use OCA\Dossiq\Service\Routing\RoleDelegationResolver;
use OCA\Dossiq\Service\Routing\RoleResolutionCache;
use OCA\Dossiq\Service\Routing\RoutingStrategyInterface;
use OCA\Dossiq\Service\Routing\StrategyRegistry;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * How a case-type entry becomes a rule, when the fallback role steps in, and who may execute.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\RoleResolverService::class)]
#[UsesClass(\OCA\Dossiq\Service\Routing\CaseRoleSource::class)]
#[UsesClass(\OCA\Dossiq\Service\Routing\RoutingStrategyMissingException::class)]
final class RoleResolverRulesAndGuardTest extends TestCase {

	/**
	 * Rules each strategy was called with, by strategy name.
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $calls = [];

	/**
	 * The cache double, to check remember/forget.
	 *
	 * @var RoleResolutionCache&\PHPUnit\Framework\MockObject\MockObject
	 */
	private RoleResolutionCache $cache;

	/**
	 * The resolver over strategies answering fixed members, a pass-through delegation and the given area answer.
	 *
	 * @param array<string, list<string>> $answers  Members by strategy name; a name absent is not registered.
	 * @param array<string, mixed>        $area     What the area routing answers.
	 * @param ?LoggerInterface            $logger   The logger.
	 * @param ?array                      $cached   What the cache remembers, or null for a miss.
	 *
	 * @return RoleResolverService
	 */
	private function resolver(array $answers, array $area=['team' => '', 'roleType' => '', 'fallbackUsed' => false, 'reason' => ''], ?LoggerInterface $logger=null, ?array $cached=null): RoleResolverService {
		$registry = $this->createMock(StrategyRegistry::class);
		$registry->method('has')->willReturnCallback(static fn (string $name): bool => array_key_exists($name, $answers));
		$registry->method('get')->willReturnCallback(
			function (string $name) use ($answers): RoutingStrategyInterface {
				$strategy = $this->createMock(RoutingStrategyInterface::class);
				$strategy->method('resolve')->willReturnCallback(
					function (array $rule) use ($name, $answers): array {
						$this->calls[] = [$name, $rule];
						return $answers[$name];
					}
				);
				return $strategy;
			}
		);
		$this->cache = $this->createMock(RoleResolutionCache::class);
		$this->cache->method('get')->willReturn($cached);
		$delegation = $this->createMock(RoleDelegationResolver::class);
		$delegation->method('apply')->willReturnCallback(static fn (array $participants): array => $participants);
		$areaRouting = $this->createMock(AreaRouting::class);
		$areaRouting->method('resolve')->willReturn($area);
		$settings = $this->createMock(SettingsService::class);
		$logger = ($logger ?? $this->createMock(LoggerInterface::class));

		return new RoleResolverService($registry, new CaseRoleSource($settings, $logger), $this->cache, $delegation, $areaRouting, $logger);
	}//end resolver()

	/**
	 * A routing rule is taken as is; an assignee role is a single-role rule; allowed roles an or-set; else none.
	 *
	 * @return void
	 */
	public function testAnEntryIsNormalisedToARule(): void {
		$resolver = $this->resolver([]);

		self::assertSame(['strategy' => 'round-robin', 'team' => 't'], $resolver->normaliseRule(['routingRule' => ['strategy' => 'round-robin', 'team' => 't'], 'assigneeRole' => 'x']));
		self::assertSame(['strategy' => 'single-role', 'roleType' => 'behandelaar'], $resolver->normaliseRule(['routingRule' => ['team' => 't'], 'assigneeRole' => 'behandelaar']));
		self::assertSame(['strategy' => 'or-set', 'roleTypes' => ['a', '7']], $resolver->normaliseRule(['allowedRoles' => ['x' => 'a', 'y' => 7]]));
		self::assertNull($resolver->normaliseRule(['allowedRoles' => []]));
		self::assertNull($resolver->normaliseRule(['allowedRoles' => 'a']));
		self::assertNull($resolver->normaliseRule([]));
	}//end testAnEntryIsNormalisedToARule()

	/**
	 * An empty answer falls back to the rule's fallback role through single-role, unless the strategy is hierarchical.
	 *
	 * @return void
	 */
	public function testAnEmptyAnswerFallsBackToTheFallbackRole(): void {
		$members = $this->resolver(['round-robin' => [], 'single-role' => ['anna']])->resolve(['strategy' => 'round-robin', 'fallback' => 'teamleider'], ['id' => 'c-1']);

		self::assertSame(['anna'], $members);
		self::assertSame(['single-role', ['strategy' => 'single-role', 'roleType' => 'teamleider']], $this->calls[1]);

		$this->calls = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with('Dossiq: routing rule resolved to empty set', $this->callback(fn (array $c) => $c['event'] === 'RoleRoutingEmpty' && $c['caseId'] === 'c-1'));
		self::assertSame([], $this->resolver(['hierarchical' => [], 'single-role' => ['anna']], logger: $logger)->resolve(['strategy' => 'hierarchical', 'fallback' => 'teamleider'], ['id' => 'c-1']));
		self::assertCount(1, $this->calls);
	}//end testAnEmptyAnswerFallsBackToTheFallbackRole()

	/**
	 * The area's team and role type go into the rule; a fallback placement is logged with its reason.
	 *
	 * @return void
	 */
	public function testTheAreaFallbackIsSaidOutLoud(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'Dossiq: a case was routed by the area fallback',
			['event' => 'RoleRoutingAreaFallback', 'caseId' => 'u-9', 'reason' => 'no district', 'app' => 'dossiq']
		);
		$resolver = $this->resolver(['single-role' => ['piet']], ['team' => ' noord ', 'roleType' => ' wijkteam ', 'fallbackUsed' => true, 'reason' => 'no district'], $logger);

		self::assertSame(['piet'], $resolver->resolve(['strategy' => 'single-role', 'roleType' => 'x'], ['uuid' => 'u-9']));
		self::assertSame(['strategy' => 'single-role', 'roleType' => 'wijkteam', 'team' => 'noord'], $this->calls[0][1]);
	}//end testTheAreaFallbackIsSaidOutLoud()

	/**
	 * A remembered answer is returned without running a strategy.
	 *
	 * @return void
	 */
	public function testARememberedAnswerSkipsTheStrategy(): void {
		self::assertSame(['kees'], $this->resolver(['single-role' => ['anna']], cached: ['kees'])->resolve(['strategy' => 'single-role'], ['id' => 'c']));
		self::assertSame([], $this->calls);
	}//end testARememberedAnswerSkipsTheStrategy()

	/**
	 * Only a resolved member may execute; no user, or a missing strategy (logged), may not.
	 *
	 * @return void
	 */
	public function testOnlyAResolvedMemberMayExecute(): void {
		$resolver = $this->resolver(['single-role' => ['anna']]);
		self::assertTrue($resolver->canExecute(['strategy' => 'single-role'], ['id' => 'c'], 'anna'));
		self::assertFalse($resolver->canExecute(['strategy' => 'single-role'], ['id' => 'c'], 'piet'));
		self::assertFalse($this->resolver(['single-role' => ['']])->canExecute(['strategy' => 'single-role'], ['id' => 'c'], ''), 'no user, even against a blank member');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('Routing strategy "ghost" is not registered'));
		self::assertFalse($this->resolver([], logger: $logger)->canExecute(['strategy' => 'ghost'], ['id' => 'c'], 'anna'));
	}//end testOnlyAResolvedMemberMayExecute()

	/**
	 * Invalidating a case forgets its remembered answers.
	 *
	 * @return void
	 */
	public function testInvalidatingForgetsTheCase(): void {
		$resolver = $this->resolver([]);
		$this->cache->expects($this->once())->method('forget')->with('c-1');

		$resolver->invalidateCache('c-1');
	}//end testInvalidatingForgetsTheCase()
}//end class
