<?php

/**
 * Role delegation swaps a routed participant for the role's delegate, but only inside the delegation window.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Routing;

use DateTimeImmutable;
use OCA\Dossiq\Service\Routing\RoleDelegationResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class RoleDelegationResolverTest extends TestCase {

	private function resolver(?LoggerInterface $logger = null): RoleDelegationResolver {
		return new RoleDelegationResolver($logger ?? $this->createMock(LoggerInterface::class));
	}

	private function window(string $delegate, string $from = '-1 day', string $until = '+1 day'): array {
		return [
			'participant' => 'user:alice',
			'delegate' => $delegate,
			'delegateFrom' => (new DateTimeImmutable($from))->format('c'),
			'delegateUntil' => (new DateTimeImmutable($until))->format('c'),
		];
	}

	public function testAnActiveDelegationReplacesTheParticipant(): void {
		$result = $this->resolver()->apply(['user:alice', 'user:bob'], [$this->window('user:carol')]);

		$this->assertSame(['user:carol', 'user:bob'], $result);
	}

	public function testADelegationOutsideItsWindowIsIgnored(): void {
		$resolver = $this->resolver();

		$this->assertSame(['user:alice'], $resolver->apply(['user:alice'], [$this->window('user:carol', '+1 day', '+2 days')]));
		$this->assertSame(['user:alice'], $resolver->apply(['user:alice'], [$this->window('user:carol', '-3 days', '-2 days')]));
	}

	public function testAnOpenOrUnreadableWindowIsIgnored(): void {
		$resolver = $this->resolver();

		$this->assertSame(['user:alice'], $resolver->apply(['user:alice'], [['participant' => 'user:alice', 'delegate' => 'user:carol']]));
		$this->assertSame(
			['user:alice'],
			$resolver->apply(['user:alice'], [['participant' => 'user:alice', 'delegate' => 'user:carol', 'delegateFrom' => 'garbage', 'delegateUntil' => 'garbage']])
		);
	}

	public function testARoleWithoutADelegateOrAParticipantChangesNothing(): void {
		$resolver = $this->resolver();

		$this->assertSame(['user:alice'], $resolver->apply(['user:alice'], [$this->window('')]));
		$this->assertSame(['user:alice'], $resolver->apply(['user:alice'], [['delegate' => 'user:carol']]));
		$this->assertSame([], $resolver->apply([], [$this->window('user:carol')]));
	}

	public function testADelegateThatIsTheParticipantKeepsThemAndLogsACycle(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('delegation cycle'),
			$this->callback(static fn (array $context): bool => $context['original'] === 'user:alice' && $context['event'] === 'RoleRoutingDelegationCycle')
		);

		$this->assertSame(['user:alice'], $this->resolver($logger)->apply(['user:alice'], [$this->window('user:alice')]));
	}
}
