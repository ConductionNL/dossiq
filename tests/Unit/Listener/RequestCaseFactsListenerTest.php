<?php

/**
 * RequestCaseFactsListener unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\RequestCaseFactsListener;
use OCA\Dossiq\Service\ObjectSchemaSlugResolver;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Listener\RequestCaseFactsListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PreSaveCheck::class)]
class RequestCaseFactsListenerTest extends TestCase {

	/**
	 * The cases the object service holds, by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const CASES = [
		'case-parking' => ['title' => 'Parkeervergunning Lindelaan 14', 'portalSubject' => 'sanne', 'portalTheme' => 'parkeren'],
		'case-plain' => ['title' => 'Melding', 'portalSubject' => '', 'portalTheme' => ''],
	];

	/**
	 * The listener over an object service holding CASES, or one that fails.
	 *
	 * @param bool                 $fails  Whether reading the case fails.
	 * @param LoggerInterface|null $logger The logger.
	 * @param string               $caseSchema The configured case schema, '' when unconfigured.
	 *
	 * @return RequestCaseFactsListener
	 */
	private function listener(bool $fails = false, ?LoggerInterface $logger = null, string $caseSchema = 'case-schema-id'): RequestCaseFactsListener {
		$objects = new class ($fails) {
			/**
			 * @param bool $fails Whether find throws.
			 */
			public function __construct(private readonly bool $fails) {
			}

			/**
			 * The case by id.
			 *
			 * @param string $id      The id.
			 * @param mixed  ...$rest The find options.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, mixed ...$rest): ?array {
				if ($this->fails === true) {
					throw new RuntimeException('store down');
				}

				return (RequestCaseFactsListenerTest::cases()[$id] ?? null);
			}
		};

		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => $caseSchema,
				default => '',
			}
		);

		$slugs = $this->createMock(originalClassName: ObjectSchemaSlugResolver::class);
		$slugs->method('resolveFromPayload')->willReturnCallback(
			static fn (array $payload): string => match ((string)($payload['@self']['schema'] ?? '')) {
				'request-schema-id' => 'aanvullingsverzoek',
				default => 'other',
			}
		);

		return new RequestCaseFactsListener(
			settingsService: $settings,
			slugResolver: $slugs,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end listener()

	/**
	 * The cases, for the object service double.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function cases(): array {
		return self::CASES;
	}//end cases()

	/**
	 * A saved object.
	 *
	 * @param array<string, mixed> $payload The fields.
	 * @param string               $schema  The schema id.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $payload, string $schema = 'request-schema-id'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schema);
		$entity->setUuid('request-1');

		return $entity;
	}//end entity()

	/**
	 * A request an example set writes takes its case's portal account, title and theme.
	 *
	 * @return void
	 */
	public function testARequestWrittenWithoutTheSendTakesItsCasesFacts(): void {
		$event = new ObjectCreatingEvent($this->entity(payload: ['case' => 'case-parking', 'summary' => 'Stuur uw ID-bewijs']));
		$this->listener()->handle($event);

		$this->assertSame(
			expected: ['portalSubject' => 'sanne', 'caseTitle' => 'Parkeervergunning Lindelaan 14', 'portalTheme' => 'parkeren'],
			actual: $event->getModifiedData()
		);
	}//end testARequestWrittenWithoutTheSendTakesItsCasesFacts()

	/**
	 * What the writer gave is kept; a fact the case does not carry is left out, not written empty.
	 *
	 * @return void
	 */
	public function testTheWritersFactsWinAndEmptyOnesAreLeftOut(): void {
		$given = new ObjectCreatingEvent($this->entity(payload: ['case' => 'case-parking', 'caseTitle' => 'Uw aanvraag']));
		$given->setModifiedData(['portalTheme' => 'afval']);
		$this->listener()->handle($given);
		$this->assertSame(expected: ['portalTheme' => 'afval', 'portalSubject' => 'sanne'], actual: $given->getModifiedData());

		$plain = new ObjectCreatingEvent($this->entity(payload: ['case' => 'case-plain']));
		$this->listener()->handle($plain);
		$this->assertSame(expected: ['caseTitle' => 'Melding'], actual: $plain->getModifiedData());
	}//end testTheWritersFactsWinAndEmptyOnesAreLeftOut()

	/**
	 * An update, another schema, a request without a case and an unknown case leave the save alone.
	 *
	 * @return void
	 */
	public function testNothingToCopyLeavesTheSaveAlone(): void {
		$update = new ObjectUpdatingEvent($this->entity(payload: ['case' => 'case-parking']));
		$this->listener()->handle($update);
		$this->assertSame(expected: [], actual: $update->getModifiedData());

		$other = new ObjectCreatingEvent($this->entity(payload: ['case' => 'case-parking'], schema: 'case-schema-id'));
		$this->listener()->handle($other);
		$this->assertSame(expected: [], actual: $other->getModifiedData());

		$caseless = new ObjectCreatingEvent($this->entity(payload: ['summary' => 'Los verzoek']));
		$this->listener()->handle($caseless);
		$this->assertSame(expected: [], actual: $caseless->getModifiedData());

		$unknown = new ObjectCreatingEvent($this->entity(payload: ['case' => 'case-gone']));
		$this->listener()->handle($unknown);
		$this->assertSame(expected: [], actual: $unknown->getModifiedData());
	}//end testNothingToCopyLeavesTheSaveAlone()

	/**
	 * A case that cannot be read is logged and the request is saved as written.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseIsLogged(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$event = new ObjectCreatingEvent($this->entity(payload: ['case' => 'case-parking']));
		$this->listener(fails: true, logger: $logger)->handle($event);
		$this->assertSame(expected: [], actual: $event->getModifiedData());
	}//end testAnUnreadableCaseIsLogged()

	/**
	 * A request that already carries every fact does not read its case at all.
	 *
	 * @return void
	 */
	public function testACompleteRequestDoesNotReadItsCase(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$event = new ObjectCreatingEvent(
			$this->entity(payload: ['case' => 'case-parking', 'portalSubject' => 'subject-1', 'caseTitle' => 'Melding', 'portalTheme' => 'parking'])
		);
		$this->listener(fails: true, logger: $logger)->handle($event);
		$this->assertSame(expected: [], actual: $event->getModifiedData());
	}//end testACompleteRequestDoesNotReadItsCase()

	/**
	 * With no case schema configured the case is not read and the save is left alone.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredCaseSchemaLeavesTheSaveAlone(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$event = new ObjectCreatingEvent($this->entity(payload: ['case' => 'case-parking']));
		$this->listener(fails: true, logger: $logger, caseSchema: '')->handle($event);

		$this->assertSame(expected: [], actual: $event->getModifiedData());
	}//end testAnUnconfiguredCaseSchemaLeavesTheSaveAlone()
}//end class
