<?php

/**
 * Unit tests for CaseFlowPinListener.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/workflow-variants/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\CaseFlowPinListener;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\WorkflowTemplateLoader;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Listener\CaseFlowPinListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PreSaveCheck::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
class CaseFlowPinListenerTest extends TestCase {

	/**
	 * The definition the package installed: the default route dossiq resolves.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFINITION = ['id' => 'flow-standaard-2', 'variant' => 'standaard', 'version' => 2, 'transitions' => []];

	/**
	 * Build the listener over a loader that answers the given definition.
	 *
	 * @param array<string, mixed>|null $definition What the loader resolves, null for none.
	 * @param bool                      $fails      Whether the loader throws.
	 *
	 * @return CaseFlowPinListener The listener.
	 */
	private function listener(?array $definition = self::DEFINITION, bool $fails = false): CaseFlowPinListener {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => match ($key) {
				'case_schema' => 'case-schema-id',
				default => $default,
			}
		);

		$templates = $this->createMock(originalClassName: WorkflowTemplateLoader::class);
		if ($fails === true) {
			$templates->method('getTemplateForCase')->willThrowException(new RuntimeException('register down'));
		} else {
			$templates->method('getTemplateForCase')->willReturn($definition);
		}

		return new CaseFlowPinListener(
			settingsService: $settings,
			templates: $templates,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end listener()

	/**
	 * A case about to be created, after the listener ran.
	 *
	 * @param array<string, mixed> $payload  Its fields.
	 * @param CaseFlowPinListener  $listener The listener.
	 * @param string               $schemaId Its schema.
	 *
	 * @return array<string, mixed> The modified data the listener left.
	 */
	private function create(array $payload, CaseFlowPinListener $listener, string $schemaId = 'case-schema-id'): array {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schemaId);
		$entity->setUuid('case-1');

		$event = new ObjectCreatingEvent($entity);
		$listener->handle(event: $event);

		return $event->getModifiedData();
	}//end create()

	/**
	 * A new case on a case type is pinned to the definition it resolves to, with its version.
	 *
	 * @return void
	 */
	public function testANewCaseIsPinnedToTheDefinitionItResolvesTo(): void {
		$modified = $this->create(payload: ['caseType' => 'bezwaar', 'title' => 'Bezwaar'], listener: $this->listener());

		self::assertSame(expected: ['workflowTemplate' => 'flow-standaard-2', 'workflowVersion' => 2], actual: $modified);
	}//end testANewCaseIsPinnedToTheDefinitionItResolvesTo()

	/**
	 * A case on the route of the definition is pinned; a definition without a version pins version 1.
	 *
	 * @return void
	 */
	public function testACaseOnTheSameRouteIsPinned(): void {
		$modified = $this->create(
			payload: ['caseType' => ['id' => 'bezwaar'], 'variant' => 'standaard'],
			listener: $this->listener(definition: ['id' => 'flow-1', 'variant' => 'standaard'])
		);

		self::assertSame(expected: ['workflowTemplate' => 'flow-1', 'workflowVersion' => 1], actual: $modified);
	}//end testACaseOnTheSameRouteIsPinned()

	/**
	 * A pin the writer gave is kept.
	 *
	 * @return void
	 */
	public function testAPinTheWriterGaveIsKept(): void {
		self::assertSame(
			expected: [],
			actual: $this->create(payload: ['caseType' => 'bezwaar', 'workflowTemplate' => 'flow-spoed'], listener: $this->listener())
		);
		self::assertSame(
			expected: [],
			actual: $this->create(payload: ['caseType' => 'bezwaar', 'workflowTemplate' => ['id' => 'flow-spoed']], listener: $this->listener())
		);
	}//end testAPinTheWriterGaveIsKept()

	/**
	 * A case on another route than the resolved definition is left for OpenRegister to match.
	 *
	 * @return void
	 */
	public function testACaseOnAnotherRouteIsLeftUnpinned(): void {
		self::assertSame(
			expected: [],
			actual: $this->create(payload: ['caseType' => 'bezwaar', 'variant' => 'spoed'], listener: $this->listener())
		);
	}//end testACaseOnAnotherRouteIsLeftUnpinned()

	/**
	 * No case type, no definition, an unreadable loader, another schema: nothing is written.
	 *
	 * @return void
	 */
	public function testNothingToPinWritesNothing(): void {
		self::assertSame(expected: [], actual: $this->create(payload: ['title' => 'No type'], listener: $this->listener()));
		self::assertSame(expected: [], actual: $this->create(payload: ['caseType' => 'bezwaar'], listener: $this->listener(definition: null)));
		$noId = $this->listener(definition: ['variant' => 'standaard']);
		self::assertSame(expected: [], actual: $this->create(payload: ['caseType' => 'bezwaar'], listener: $noId));
		self::assertSame(expected: [], actual: $this->create(payload: ['caseType' => 'bezwaar'], listener: $this->listener(fails: true)));
		self::assertSame(
			expected: [],
			actual: $this->create(payload: ['caseType' => 'bezwaar'], listener: $this->listener(), schemaId: 'task-schema-id')
		);
	}//end testNothingToPinWritesNothing()

	/**
	 * An update is not a create: a case is pinned once, when it is made.
	 *
	 * @return void
	 */
	public function testAnUpdateIsLeftAlone(): void {
		$entity = new ObjectEntity();
		$entity->setObject(['caseType' => 'bezwaar']);
		$entity->setSchema('case-schema-id');
		$entity->setUuid('case-1');
		$event = new ObjectUpdatingEvent($entity, null);

		$this->listener()->handle(event: $event);

		self::assertSame(expected: [], actual: $event->getModifiedData());
	}//end testAnUpdateIsLeftAlone()
}//end class
