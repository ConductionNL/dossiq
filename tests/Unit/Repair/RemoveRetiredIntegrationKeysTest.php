<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * RemoveRetiredIntegrationKeys: the BRK and WOZ address and key settings
 * are deleted from the app config, the mode settings stay.
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\RemoveRetiredIntegrationKeys;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Dossiq\Repair\RemoveRetiredIntegrationKeys::class)]
final class RemoveRetiredIntegrationKeysTest extends TestCase {

	/**
	 * The stored app config the step reads and changes.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * The step over an in-memory app config.
	 *
	 * @param LoggerInterface|null $logger The logger, or a mock.
	 * @param bool                 $fails  True when deleting a key throws.
	 *
	 * @return RemoveRetiredIntegrationKeys
	 */
	private function step(?LoggerInterface $logger=null, bool $fails=false): RemoveRetiredIntegrationKeys {
		$config = $this->createMock(IAppConfig::class);
		$config->method('hasKey')->willReturnCallback(fn (string $app, string $key): bool => array_key_exists($key, $this->stored));
		$config->method('deleteKey')->willReturnCallback(
			function (string $app, string $key) use ($fails): void {
				if ($fails === true) {
					throw new \RuntimeException('locked');
				}

				unset($this->stored[$key]);
			}
		);

		return new RemoveRetiredIntegrationKeys(appConfig: $config, logger: ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end step()

	/**
	 * The four retired keys go, the mode keys stay, and a second run changes nothing.
	 *
	 * @return void
	 */
	public function testTheRetiredKeysAreDeletedAndTheModesStay(): void {
		$this->stored = [
			'integration.brk.mode' => 'live',
			'integration.brk.baseUrl' => 'https://brk.example',
			'integration.brk.apiKey' => 'secret',
			'integration.woz.mode' => 'test',
			'integration.woz.apiKey' => 'secret-2',
		];
		$step = $this->step();

		$first = $this->createMock(IOutput::class);
		$first->expects($this->once())->method('info')->with($this->stringContains('Removed 3'));
		$step->run($first);

		self::assertSame(['integration.brk.mode' => 'live', 'integration.woz.mode' => 'test'], $this->stored);

		$second = $this->createMock(IOutput::class);
		$second->expects($this->never())->method('info');
		$step->run($second);
	}//end testTheRetiredKeysAreDeletedAndTheModesStay()

	/**
	 * A key that cannot be deleted is logged, the step does not throw, and the value stays.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedAndNeverThrown(): void {
		$this->stored = ['integration.brk.apiKey' => 'secret'];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('retired setting'));

		$this->step(logger: $logger, fails: true)->run($this->createMock(IOutput::class));

		self::assertSame(['integration.brk.apiKey' => 'secret'], $this->stored);
	}//end testAFailureIsLoggedAndNeverThrown()

	/**
	 * The step's name says what it does.
	 *
	 * @return void
	 */
	public function testTheNameSaysWhatItRemoves(): void {
		self::assertStringContainsString('BRK and WOZ', $this->step()->getName());
	}//end testTheNameSaysWhatItRemoves()
}//end class
