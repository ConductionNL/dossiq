<?php

/**
 * CaseGovernanceBodyListener unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md#requirement-req-fno-006-a-decision-a-flow-raises-about-a-case-names-the-body-its-case-type-declares
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\CaseGovernanceBodyListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Listener\CaseGovernanceBodyListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PreSaveCheck::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\CaseOnSave::class)]
class CaseGovernanceBodyListenerTest extends TestCase {

	/**
	 * The case schema id.
	 */
	private const SCHEMA = 'case-schema-id';

	/**
	 * The case types by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const TYPES = [
		'ct-body' => ['governanceBody' => 'body-operations'],
		'ct-blank' => ['governanceBody' => '  '],
		'ct-none' => ['title' => 'Melding'],
	];

	/**
	 * The listener over a resolver that answers TYPES, or throws.
	 *
	 * @param bool                 $fails  Whether reading a case type fails.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return CaseGovernanceBodyListener
	 */
	private function listener(bool $fails = false, ?LoggerInterface $logger = null): CaseGovernanceBodyListener {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'case_schema' => self::SCHEMA,
				default => '',
			}
		);

		$resolver = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		if ($fails === true) {
			$resolver->method('effectiveCaseType')->willThrowException(new RuntimeException('store down'));
		} else {
			$resolver->method('effectiveCaseType')->willReturnCallback(static fn (string $id): array => (self::TYPES[$id] ?? []));
		}

		return new CaseGovernanceBodyListener(
			settingsService: $settings,
			resolver: $resolver,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end listener()

	/**
	 * A saved object.
	 *
	 * @param array<string, mixed> $payload The fields.
	 * @param string               $schema  The schema id.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $payload, string $schema = self::SCHEMA): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schema);
		$entity->setUuid('case-1');

		return $entity;
	}//end entity()

	/**
	 * A new case takes the body its type declares, next to what the save already changes.
	 *
	 * @return void
	 */
	public function testANewCaseTakesItsTypesBody(): void {
		$created = new ObjectCreatingEvent($this->entity(payload: ['caseType' => 'ct-body']));
		$created->setModifiedData(['title' => 'Dakkapel']);
		$this->listener()->handle($created);
		$this->assertSame(
			expected: ['title' => 'Dakkapel', 'governanceBody' => 'body-operations'],
			actual: $created->getModifiedData()
		);
	}//end testANewCaseTakesItsTypesBody()

	/**
	 * A case moved to a type without a body (or a blank one) loses it; a case that carries its body is left alone.
	 *
	 * @return void
	 */
	public function testTheBodyFollowsTheType(): void {
		foreach (['ct-none', 'ct-blank'] as $type) {
			$moved = new ObjectUpdatingEvent($this->entity(payload: ['caseType' => $type, 'governanceBody' => 'body-operations']));
			$this->listener()->handle($moved);
			$this->assertSame(expected: ['governanceBody' => null], actual: $moved->getModifiedData());
		}

		$same = new ObjectUpdatingEvent($this->entity(payload: ['caseType' => 'ct-body', 'governanceBody' => 'body-operations']));
		$this->listener()->handle($same);
		$this->assertSame(expected: [], actual: $same->getModifiedData());

		$untouched = new ObjectUpdatingEvent($this->entity(payload: ['caseType' => 'ct-none']));
		$this->listener()->handle($untouched);
		$this->assertSame(expected: [], actual: $untouched->getModifiedData());
	}//end testTheBodyFollowsTheType()

	/**
	 * Another schema, a case without a type and an unreadable type leave the save as it was.
	 *
	 * @return void
	 */
	public function testNothingToStampLeavesTheSaveAlone(): void {
		$other = new ObjectCreatingEvent($this->entity(payload: ['caseType' => 'ct-body'], schema: 'permit-schema-id'));
		$this->listener()->handle($other);
		$this->assertSame(expected: [], actual: $other->getModifiedData());

		$untyped = new ObjectCreatingEvent($this->entity(payload: ['title' => 'Zonder type']));
		$this->listener()->handle($untyped);
		$this->assertSame(expected: [], actual: $untyped->getModifiedData());

		// Without a type there is no declared body to follow, so a body the case carries stays.
		$untypedWithBody = new ObjectUpdatingEvent($this->entity(payload: ['title' => 'Zonder type', 'governanceBody' => 'body-operations']));
		$this->listener()->handle($untypedWithBody);
		$this->assertSame(expected: [], actual: $untypedWithBody->getModifiedData());

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$failed = new ObjectUpdatingEvent($this->entity(payload: ['caseType' => 'ct-body']));
		$this->listener(fails: true, logger: $logger)->handle($failed);
		$this->assertSame(expected: [], actual: $failed->getModifiedData());
	}//end testNothingToStampLeavesTheSaveAlone()
}//end class
