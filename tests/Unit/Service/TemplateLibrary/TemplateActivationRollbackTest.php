<?php

/**
 * A template activation that fails half-way leaves nothing behind (#601 d).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\TemplateLibrary;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TemplateLibraryService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\TemplateLibraryService::class)]
#[UsesClass(\OCA\Dossiq\Service\TemplateLibrary\TemplateActivation::class)]
#[UsesClass(\OCA\Dossiq\Service\TemplateLibrary\TemplateRows::class)]
class TemplateActivationRollbackTest extends TestCase {

	/**
	 * The third save fails: the two saved before it are deleted, newest first,
	 * and the failure reaches the caller.
	 *
	 * @return void
	 */
	public function testAFailedActivationDeletesWhatItSaved(): void {
		$objects = new class {
			/** @var array<int, string> */
			public array $saved = [];
			/** @var array<int, array{0: string, 1: string}> */
			public array $deleted = [];

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): object {
				if (count($this->saved) === 2) {
					throw new RuntimeException('schema refused');
				}

				$uuid = 'uuid-' . (count($this->saved) + 1);
				$this->saved[] = $uuid;

				return new class ($uuid) {
					public function __construct(private string $uuid) {
					}

					public function getUuid(): string {
						return $this->uuid;
					}
				};
			}

			public function deleteObject(ObjectDeletion $deletion): bool {
				$this->deleted[] = [$deletion->uuid, (string)$deletion->target->register];
				return true;
			}
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($key === 'register' ? 'dossiq' : 'schema:' . $key)
		);

		$template = [
			'caseType' => ['title' => 'Kapvergunning'],
			'statusTypes' => [['name' => 'Ontvangen'], ['name' => 'Besloten']],
		];
		$service = new class ($settings, $this->createMock(LoggerInterface::class), $template) extends TemplateLibraryService {
			/**
			 * @param array<string, mixed> $template The one template.
			 */
			public function __construct(SettingsService $settings, LoggerInterface $logger, private array $template) {
				parent::__construct(settingsService: $settings, logger: $logger);
			}

			public function loadTemplate(string $templateId): ?array {
				return $this->template;
			}
		};

		try {
			$service->activateTemplate('kap');
			$this->fail('The activation failure must reach the caller');
		} catch (RuntimeException $e) {
			$this->assertSame('schema refused', $e->getMessage());
		}

		$this->assertSame([['uuid-2', 'dossiq'], ['uuid-1', 'dossiq']], $objects->deleted);
	}//end testAFailedActivationDeletesWhatItSaved()
}//end class
