<?php

/**
 * SeedVerwerkingsactiviteiten name and entity-shape tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/avg-verwerkingenlogging/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\SeedVerwerkingsactiviteiten;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * An activity entity without an organisation column is refreshed unbound; one without any known column is refused.
 */
#[CoversClass(\OCA\Dossiq\Repair\SeedVerwerkingsactiviteiten::class)]
class SeedVerwerkingsactiviteitenCoverageTest extends TestCase {

	/**
	 * The repair step over a container answering the given mapper.
	 *
	 * @param object          $mapper    The mapper.
	 * @param LoggerInterface $logger    The logger.
	 * @param IAppConfig      $appConfig The app config.
	 *
	 * @return SeedVerwerkingsactiviteiten The step.
	 */
	private function step(object $mapper, LoggerInterface $logger, IAppConfig $appConfig): SeedVerwerkingsactiviteiten {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($mapper);

		return new SeedVerwerkingsactiviteiten(settingsService: $settings, container: $container, logger: $logger, appConfig: $appConfig);
	}//end step()

	/**
	 * The step's name says what it does.
	 *
	 * @return void
	 */
	public function testName(): void {
		$step = $this->step(
			mapper: new \stdClass(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			appConfig: $this->createMock(originalClassName: IAppConfig::class)
		);

		self::assertSame(expected: 'Seed dossiq verwerkingsactiviteiten catalogue into OpenRegister (draft, upsert-by-code)', actual: $step->getName());
	}//end testName()

	/**
	 * Stored activities whose entity has no organisation column are refreshed without a binding;
	 * one whose entity declares none of a field's columns is refused and reported.
	 *
	 * @return void
	 */
	public function testEntityShapesDecideRefreshOrRefusal(): void {
		$mapper = new class {
			/**
			 * Entities updated, by code.
			 *
			 * @var array<string, object>
			 */
			public array $updated = [];

			/**
			 * The stored activity for a code: a shapeless one for `zaakafhandeling`, otherwise one without an organisation.
			 *
			 * @param string $code The code.
			 *
			 * @return object The stored activity.
			 */
			public function findByCode(string $code): object {
				if ($code === 'zaakafhandeling') {
					return new \stdClass();
				}

				return new class ($code) {
					/**
					 * The name.
					 *
					 * @var mixed
					 */
					public mixed $name = null;

					/**
					 * The description.
					 *
					 * @var mixed
					 */
					public mixed $description = null;

					/**
					 * The purpose.
					 *
					 * @var mixed
					 */
					public mixed $purpose = null;

					/**
					 * The legal basis.
					 *
					 * @var mixed
					 */
					public mixed $legalBasis = null;

					/**
					 * The retention period.
					 *
					 * @var mixed
					 */
					public mixed $retentionPeriod = null;

					/**
					 * The data subject categories.
					 *
					 * @var mixed
					 */
					public mixed $dataSubjectCategories = null;

					/**
					 * The personal data categories.
					 *
					 * @var mixed
					 */
					public mixed $personalDataCategories = null;

					/**
					 * The recipients.
					 *
					 * @var mixed
					 */
					public mixed $recipients = null;

					/**
					 * Constructor.
					 *
					 * @param string $code The code.
					 */
					public function __construct(public string $code) {
					}

					/**
					 * QBMapper-style setters.
					 *
					 * @param string            $method The setter.
					 * @param array<int, mixed> $args   The value.
					 *
					 * @return void
					 */
					public function __call(string $method, array $args): void {
						$this->{lcfirst(substr($method, 3))} = $args[0];
					}
				};
			}

			/**
			 * Record an update.
			 *
			 * @param object $entity The entity.
			 *
			 * @return object The entity.
			 */
			public function update(object $entity): object {
				$this->updated[$entity->code] = $entity;

				return $entity;
			}
		};

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Dossiq: failed to seed verwerkingsactiviteit',
			[
				'code' => 'zaakafhandeling',
				'exception' => 'The deployed Verwerkingsactiviteit entity declares none of: name, naam',
			]
		);
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->expects($this->never())->method('getValueString');

		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains(string: '1 REFUSED (zaakafhandeling)'));

		$this->step(mapper: $mapper, logger: $logger, appConfig: $appConfig)->run(output: $output);

		self::assertArrayNotHasKey(key: 'zaakafhandeling', array: $mapper->updated);
		self::assertArrayHasKey(key: 'zaak-archivering', array: $mapper->updated);
		self::assertNotSame(expected: '', actual: (string)$mapper->updated['zaak-archivering']->name, message: 'refreshed from the catalogue');
	}//end testEntityShapesDecideRefreshOrRefusal()

	/**
	 * Let the built-ins answer again.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A catalogue file that cannot be read, or holds no activities list, seeds nothing and says so.
	 *
	 * @return void
	 */
	public function testAnUnreadableOrEmptyCatalogueSeedsNothing(): void {
		foreach ([false, '{"version": 1}', 'not json'] as $content) {
			FunctionShadow::override('file_get_contents', static fn (string $path): string|false => $content);
			$output = $this->createMock(originalClassName: IOutput::class);
			$output->expects($this->once())->method('warning')
				->with('Dossiq verwerkingsactiviteiten catalogue is empty or unreadable; nothing seeded.');
			$container = $this->createMock(originalClassName: ContainerInterface::class);
			$container->expects($this->never())->method('get');
			$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
			$settings->method('isOpenRegisterAvailable')->willReturn(true);

			(new SeedVerwerkingsactiviteiten(
				settingsService: $settings,
				container: $container,
				logger: $this->createMock(originalClassName: LoggerInterface::class),
				appConfig: $this->createMock(originalClassName: IAppConfig::class),
			))->run($output);
		}
	}//end testAnUnreadableOrEmptyCatalogueSeedsNothing()

	/**
	 * An activity without a code is skipped: the mapper is never asked about it.
	 *
	 * @return void
	 */
	public function testAnActivityWithoutACodeIsSkipped(): void {
		FunctionShadow::override('file_get_contents', static fn (string $path): string => '{"activities": [{"name": "Zonder code"}, {"code": ""}]}');
		$mapper = new class {
			/**
			 * The calls the step made.
			 *
			 * @var array<int, string>
			 */
			public array $calls = [];

			/**
			 * Record any call.
			 *
			 * @param string            $method The method.
			 * @param array<int, mixed> $args   The arguments.
			 *
			 * @return mixed
			 */
			public function __call(string $method, array $args): mixed {
				$this->calls[] = $method;
				return null;
			}
		};
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->step(mapper: $mapper, logger: $logger, appConfig: $this->createMock(originalClassName: IAppConfig::class))
			->run($this->createMock(originalClassName: IOutput::class));

		self::assertSame(expected: [], actual: $mapper->calls);
	}//end testAnActivityWithoutACodeIsSkipped()
}//end class
