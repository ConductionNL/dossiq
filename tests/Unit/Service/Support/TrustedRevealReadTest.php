<?php

/**
 * dossiq's server reads that need the BSN run trusted in OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-11-28-bsn-reveal-logged/specs/party-pages/spec.md#requirement-the-bsn-is-shown-through-a-logged-server-reveal
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\TrustedRevealRead;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Support\TrustedRevealRead::class)]
class TrustedRevealReadTest extends TestCase {

	/**
	 * The read runs inside OpenRegister's trust.
	 *
	 * @return void
	 */
	public function testTheReadRunsTrusted(): void {
		$reveal = new class {
			public bool $trusted = false;

			/**
			 * @param callable $operation The read.
			 *
			 * @return mixed
			 */
			public function trustedDuring(callable $operation): mixed {
				$this->trusted = true;
				$result = $operation();
				$this->trusted = false;
				return $result;
			}
		};

		$seen = (new TrustedRevealRead(reveal: $reveal))->run(fn () => $reveal->trusted);

		$this->assertTrue($seen);
	}//end testTheReadRunsTrusted()

	/**
	 * Without explicit reveal in OpenRegister the read simply runs.
	 *
	 * @return void
	 */
	public function testWithoutExplicitRevealTheReadRuns(): void {
		$this->assertSame('rows', (new TrustedRevealRead())->run(fn () => 'rows'));
	}//end testWithoutExplicitRevealTheReadRuns()
	/**
	 * Where OpenRegister ships explicit reveal, it is looked up in the container
	 * and the read runs inside its trust; a lookup that fails runs the read as is.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testExplicitRevealIsLookedUpInTheContainer(): void {
		eval(<<<'PHP'
			namespace OCA\OpenRegister\Service\Rbac;
			final class ExplicitReveal {
				public int $runs = 0;
				public function trustedDuring(callable $operation): mixed {
					$this->runs++;
					return $operation();
				}
			}
			PHP);
		$revealClass = TrustedRevealRead::REVEAL_CLASS;
		$reveal = new $revealClass();

		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(TrustedRevealRead::REVEAL_CLASS)->willReturn($reveal);
		$this->assertSame('rows', (new TrustedRevealRead(container: $container))->run(fn () => 'rows'));
		$this->assertSame(1, $reveal->runs);

		$failing = $this->createMock(ContainerInterface::class);
		$failing->method('get')->willThrowException(new RuntimeException('not registered'));
		$this->assertSame('plain', (new TrustedRevealRead(container: $failing))->run(fn () => 'plain'));
		$this->assertSame(1, $reveal->runs);
	}//end testExplicitRevealIsLookedUpInTheContainer()
}//end class
