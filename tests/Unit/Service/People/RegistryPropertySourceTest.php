<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-10-registry-backed-fields-take-over-the-fixed-slots/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\People;

use OCA\Dossiq\Service\People\RegistryPropertySource;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

require_once __DIR__.'/../../../Support/Integriq/PropertySourceResolverInterface.php';

/**
 * One registry record through integriq, or null (dossiq#3188 part 3).
 *
 */
#[CoversClass(\OCA\Dossiq\Service\People\RegistryPropertySource::class)]
class RegistryPropertySourceTest extends TestCase {

	/**
	 * A resolved value as integriq answers it.
	 *
	 * @param array<string, mixed>|null $value       The record.
	 * @param bool                      $unreachable Whether the registry was unreachable.
	 *
	 * @return object
	 */
	private function resolved(?array $value, bool $unreachable = false): object {
		return new class($value, $unreachable) {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed>|null $value       The record.
			 * @param bool                      $unreachable Unreachable.
			 */
			public function __construct(private ?array $value, private bool $unreachable) {
			}

			/**
			 * Whether the registry was unreachable.
			 *
			 * @return bool
			 */
			public function isUnreachable(): bool {
				return $this->unreachable;
			}

			/**
			 * The value with its provenance.
			 *
			 * @return array<string, mixed>
			 */
			public function toArray(): array {
				return ['value' => $this->value, 'provenance' => ['provider' => 'kvk']];
			}
		};
	}//end resolved()

	/**
	 * The source over a container that holds the given resolver, or none.
	 *
	 * @param object|null $resolver The resolver.
	 *
	 * @return RegistryPropertySource
	 */
	private function source(?object $resolver): RegistryPropertySource {
		$container = $this->createMock(ContainerInterface::class);
		// Nextcloud's app container answers has() = false for a service another
		// app registers, even when get() resolves it: the source must not ask.
		$container->method('has')->willReturn(false);
		if ($resolver === null) {
			$container->method('get')->willThrowException(new RuntimeException('Could not resolve the integriq resolver'));
		} else {
			$container->method('get')->willReturn($resolver);
		}

		return new RegistryPropertySource($container, $this->createMock(LoggerInterface::class));
	}//end source()

	/**
	 * Put every shadowed function back.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * Without integriq's resolver interface the container is not asked at all.
	 *
	 * @return void
	 */
	public function testWithoutTheResolverInterfaceTheContainerIsNotAsked(): void {
		FunctionShadow::override('interface_exists', static fn (string $name, bool $autoload = true): bool => ($name === RegistryPropertySource::RESOLVER ? false : \interface_exists($name, $autoload)));
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		self::assertNull((new RegistryPropertySource($container, $logger))->record(provider: 'kvk', identifier: '68750110'));
	}//end testWithoutTheResolverInterfaceTheContainerIsNotAsked()

	public function testWithoutIntegriqThereIsNoRecord(): void {
		self::assertNull($this->source(resolver: null)->record(provider: 'kvk', identifier: '68750110'));
	}//end testWithoutIntegriqThereIsNoRecord()

	public function testAResolvedRecordIsAnswered(): void {
		$resolver = $this->createMock(\OCA\Integriq\PropertySource\PropertySourceResolverInterface::class);
		$resolver->expects($this->once())->method('resolve')->with('kvk', '68750110')
			->willReturn($this->resolved(value: ['kvkNummer' => '68750110', 'naam' => 'Test BV Donald']));

		self::assertSame(
			['kvkNummer' => '68750110', 'naam' => 'Test BV Donald'],
			$this->source(resolver: $resolver)->record(provider: 'kvk', identifier: '68750110')
		);
	}//end testAResolvedRecordIsAnswered()

	public function testAnUnreachableRegistryOrAnEmptyValueIsNoRecord(): void {
		$resolver = $this->createMock(\OCA\Integriq\PropertySource\PropertySourceResolverInterface::class);
		$resolver->method('resolve')->willReturnOnConsecutiveCalls(
			$this->resolved(value: ['kvkNummer' => '68750110'], unreachable: true),
			$this->resolved(value: null),
			$this->resolved(value: []),
		);
		$source = $this->source(resolver: $resolver);

		self::assertNull($source->record(provider: 'kvk', identifier: '68750110'));
		self::assertNull($source->record(provider: 'kvk', identifier: '68750110'));
		self::assertNull($source->record(provider: 'kvk', identifier: '68750110'));
	}//end testAnUnreachableRegistryOrAnEmptyValueIsNoRecord()

	public function testAFailingResolveIsNoRecord(): void {
		$resolver = $this->createMock(\OCA\Integriq\PropertySource\PropertySourceResolverInterface::class);
		$resolver->method('resolve')->willThrowException(new RuntimeException('Unknown property source kvk'));

		self::assertNull($this->source(resolver: $resolver)->record(provider: 'kvk', identifier: '68750110'));
	}//end testAFailingResolveIsNoRecord()

	/**
	 * An answer that cannot be read as a record (no toArray()) is no record.
	 *
	 * @return void
	 */
	public function testAnAnswerWithoutARecordShapeIsNoRecord(): void {
		$resolver = $this->createMock(\OCA\Integriq\PropertySource\PropertySourceResolverInterface::class);
		$resolver->method('resolve')->willReturn(new \stdClass());

		self::assertNull($this->source(resolver: $resolver)->record(provider: 'kvk', identifier: '68750110'));
	}//end testAnAnswerWithoutARecordShapeIsNoRecord()
}//end class
