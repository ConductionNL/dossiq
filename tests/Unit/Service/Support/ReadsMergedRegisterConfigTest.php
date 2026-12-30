<?php

/**
 * ReadsMergedRegisterConfig — the shipped register JSON with its fragments.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\ReadsMergedRegisterConfig;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The shipped register is read and handed to the fragment merger.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Support\ReadsMergedRegisterConfig::class)]
final class ReadsMergedRegisterConfigTest extends TestCase {

	/**
	 * The merger receives the shipped register and the register.d directory, and its answer is returned.
	 *
	 * @return void
	 */
	public function testMergesTheShippedRegister(): void {
		$fragments = new class() {
			/**
			 * The calls made, as [base, fragmentDir].
			 *
			 * @var array<int, array<int, mixed>>
			 */
			public array $calls = [];

			/**
			 * A merge that tags the base.
			 *
			 * @param array<string, mixed> $base        The base config.
			 * @param string               $fragmentDir The fragment directory.
			 *
			 * @return array<int, mixed>
			 */
			public function merge(array $base, string $fragmentDir): array {
				$this->calls[] = [$base, $fragmentDir];
				return [['merged' => true, 'hadComponents' => isset($base['components'])], []];
			}
		};
		$subject = new class($fragments) {
			use ReadsMergedRegisterConfig {
				mergedRegisterConfig as public;
			}

			/**
			 * Constructor.
			 *
			 * @param object $fragments The fragment merger.
			 */
			public function __construct(private readonly object $fragments) {
			}
		};

		self::assertSame(['merged' => true, 'hadComponents' => true], $subject->mergedRegisterConfig());
		self::assertCount(1, $fragments->calls);
		self::assertStringEndsWith('/Settings/register.d', $fragments->calls[0][1]);
		self::assertDirectoryExists($fragments->calls[0][1]);
	}//end testMergesTheShippedRegister()

	/**
	 * A missing register file, or one that is not a JSON object, reads as null and nothing is merged.
	 *
	 * @return void
	 */
	public function testAMissingOrUnreadableRegisterIsNull(): void {
		$fragments = new class() {
			/**
			 * How many merges ran.
			 *
			 * @var integer
			 */
			public int $merges = 0;

			/**
			 * A merge that only counts.
			 *
			 * @param array<string, mixed> $base        The base config.
			 * @param string               $fragmentDir The fragment directory.
			 *
			 * @return array<int, mixed>
			 */
			public function merge(array $base, string $fragmentDir): array {
				$this->merges++;
				return [$base, []];
			}
		};
		$subject = new class($fragments) {
			use ReadsMergedRegisterConfig {
				mergedRegisterConfig as public;
			}

			/**
			 * Constructor.
			 *
			 * @param object $fragments The fragment merger.
			 */
			public function __construct(private readonly object $fragments) {
			}
		};
		$isRegister = static fn (string $path): bool => str_ends_with($path, '/Settings/dossiq_register.json');

		try {
			FunctionShadow::override('file_exists', static fn (string $path): bool => ($isRegister($path) === true ? false : \file_exists($path)));
			self::assertNull($subject->mergedRegisterConfig(), 'no register file');
			FunctionShadow::reset();

			foreach (['{not json', '"a string"'] as $body) {
				FunctionShadow::override(
					'file_get_contents',
					static fn (string $path, mixed ...$rest): string|false => ($isRegister($path) === true ? $body : \file_get_contents($path, ...$rest))
				);
				self::assertNull($subject->mergedRegisterConfig(), 'register body '.$body);
			}
		} finally {
			FunctionShadow::reset();
		}

		self::assertSame(0, $fragments->merges);
	}//end testAMissingOrUnreadableRegisterIsNull()
}//end class
