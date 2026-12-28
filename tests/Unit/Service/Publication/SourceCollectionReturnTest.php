<?php

/**
 * A published decision comes back to the dossier the request was started from, once.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Publication
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-a-decision-comes-back-to-the-dossier-it-was-asked-from-req-wpi-008
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Publication;

use OCA\Dossiq\Service\Publication\SourceCollectionReturn;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Disclosure\DisclosureDecisionNotice;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Runs the return against an in-memory register holding a C1-shaped dossier.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Publication\SourceCollectionReturn::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\UnscopedObjectReader::class)]
class SourceCollectionReturnTest extends TestCase {

	private const COLLECTION = '0c0c0c0c-0000-4000-a000-000000000001';

	/**
	 * The store.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * The service under test.
	 *
	 * @var SourceCollectionReturn
	 */
	private SourceCollectionReturn $return;

	/**
	 * Seed one dossier with one item.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		// The resident's dossier lives in another app's register and tenant: a
		// read or write under the handler's own scope does not reach it, the way
		// OpenRegister answered in rehearsal R3.
		$this->store = new class extends InMemoryRegister {
			/**
			 * Find one object; a scoped read does not see the collection.
			 *
			 * @param int|string $id            The uuid.
			 * @param mixed      $_extend       Ignored.
			 * @param bool       $files         Ignored.
			 * @param int|string $register      Ignored.
			 * @param int|string $schema        The schema slug.
			 * @param bool       $_rbac         Whether the read is scoped by access rules.
			 * @param bool       $_multitenancy Whether the read is scoped to the caller's tenant.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(int|string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$_extend = $options?->extend;
				$files = $options?->files ?? false;
				$register = $options?->register ?? '';
				$schema = $options?->schema ?? '';
				if ((string)$schema === 'collection' && ($_rbac === true || $_multitenancy === true)) {
					return null;
				}

				return parent::find(id: $id, options: new ObjectFindOptions(register: $register, schema: $schema));
			}

			/**
			 * Save one object; a scoped write to the collection is refused.
			 *
			 * @param array<string, mixed> $object        The object.
			 * @param int|string           $register      Ignored.
			 * @param int|string           $schema        The schema slug.
			 * @param string|null          $uuid          The uuid.
			 * @param bool                 $_rbac         Whether the write is scoped by access rules.
			 * @param bool                 $_multitenancy Whether the write is scoped to the caller's tenant.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register ?? '';
				$schema = $options->target->schema ?? '';
				$uuid = $options->uuid;
				if ((string)$schema === 'collection' && ($_rbac === true || $_multitenancy === true)) {
					throw new \RuntimeException('not permitted');
				}

				return parent::saveObject(object: $object, options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $uuid));
			}
		};
		$this->store->seed(
			schema: 'collection',
			uuid: self::COLLECTION,
			row: [
				'title' => 'Parkeren',
				'owner' => 'subject-ref-anna',
				'items' => [
					['id' => 'item-1', 'publication' => 'pub-a', 'attachment' => null, 'note' => 'Het besluit', 'addedAt' => '2026-09-01T10:00:00+00:00', 'addedBy' => 'resident'],
				],
				'share' => ['token' => 'tok', 'createdAt' => '2026-09-02T10:00:00+00:00'],
				'sourceOf' => ['dossiq:case:case-1'],
			]
		);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getWooPublicationConfigValue')->willReturnCallback(
			fn (string $key): string => SettingsService::WOO_PUBLICATION_DEFAULTS[$key] ?? ''
		);
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturn('0123456789abcdef0123456789abcdef');

		$this->return = new SourceCollectionReturn(settingsService: $settings, random: $random, logger: $this->createMock(LoggerInterface::class));
	}//end setUp()

	/**
	 * The case of a request started from the dossier.
	 *
	 * @return array<string, mixed>
	 */
	private function case(): array {
		return ['id' => 'case-1', 'portalSubject' => 'subject-ref-anna', 'wooRequest' => ['collectionId' => self::COLLECTION]];
	}//end case()

	/**
	 * The publication is appended as a dossiq item; nothing else changes.
	 *
	 * @return void
	 */
	public function testThePublicationIsAddedByDossiq(): void {
		$before = $this->store->row(schema: 'collection', uuid: self::COLLECTION);

		self::assertTrue($this->return->append(case: $this->case(), publicationId: 'pub-new', title: 'Besluit op uw Woo-verzoek'));

		$after = $this->store->row(schema: 'collection', uuid: self::COLLECTION);
		self::assertCount(2, $after['items']);
		self::assertSame($before['items'][0], $after['items'][0]);
		$item = $after['items'][1];
		self::assertSame('01234567-89ab-4def-8123-456789abcdef', $item['id']);
		self::assertSame('pub-new', $item['publication']);
		self::assertArrayNotHasKey('attachment', $item);
		self::assertSame('Besluit op uw Woo-verzoek', $item['note']);
		self::assertSame('dossiq', $item['addedBy']);
		self::assertNotSame('', $item['addedAt']);
		foreach (['title', 'owner', 'share', 'sourceOf'] as $field) {
			self::assertSame($before[$field], $after[$field], $field);
		}
	}//end testThePublicationIsAddedByDossiq()

	/**
	 * The appended item fits opencatalogi's real `collection.items[]` fragment
	 * (register.d/citizen-collections.json): `id` is a uuid, every property is
	 * a string, and a whole-publication item leaves `attachment` out rather
	 * than writing null. OpenRegister refused the null on :8080, so the
	 * decision never came back to the dossier (Woo journey e2e J5, 1 Oct 2026).
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-a-decision-comes-back-to-the-dossier-it-was-asked-from-req-wpi-008
	 *
	 * @return void
	 */
	public function testTheItemFitsTheCollectionItemSchema(): void {
		$this->return->append(case: $this->case(), publicationId: 'pub-new', title: 'Besluit op uw Woo-verzoek');

		$item = $this->store->row(schema: 'collection', uuid: self::COLLECTION)['items'][1];
		foreach (['id', 'publication', 'addedAt', 'addedBy'] as $required) {
			self::assertArrayHasKey($required, $item);
		}

		foreach ($item as $key => $value) {
			self::assertIsString($value, 'items[].' . $key . ' is typed string in the collection schema');
		}

		self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $item['id']);
	}//end testTheItemFitsTheCollectionItemSchema()

	/**
	 * Republishing does not add the item twice.
	 *
	 * @return void
	 */
	public function testRepublishingAddsNothing(): void {
		$this->return->append(case: $this->case(), publicationId: 'pub-new', title: 'x');
		$writes = $this->store->writes;

		self::assertTrue($this->return->append(case: $this->case(), publicationId: 'pub-new', title: 'x'));

		self::assertSame($writes, $this->store->writes);
		self::assertCount(2, $this->store->row(schema: 'collection', uuid: self::COLLECTION)['items']);
	}//end testRepublishingAddsNothing()

	/**
	 * A request without a dossier writes no collection.
	 *
	 * @return void
	 */
	public function testARequestWithoutADossierWritesNothing(): void {
		self::assertFalse($this->return->append(case: ['id' => 'case-2'], publicationId: 'pub-new', title: 'x'));
		self::assertSame(0, $this->store->writes);
	}//end testARequestWithoutADossierWritesNothing()

	/**
	 * A dossier that is no longer the requester's gets nothing, though it exists.
	 *
	 * @return void
	 */
	public function testADossierOfSomebodyElseGetsNothing(): void {
		$case = ['portalSubject' => 'subject-ref-bert'] + $this->case();

		self::assertFalse($this->return->append(case: $case, publicationId: 'pub-new', title: 'x'));
		self::assertSame(0, $this->store->writes);
		self::assertCount(1, $this->store->row(schema: 'collection', uuid: self::COLLECTION)['items']);
	}//end testADossierOfSomebodyElseGetsNothing()

	/**
	 * A dossier that is gone is logged and answered false, never thrown.
	 *
	 * @return void
	 */
	public function testAGoneDossierIsNotAFailure(): void {
		unset($this->store->rows['collection'][self::COLLECTION]);
		self::assertFalse($this->return->append(case: $this->case(), publicationId: 'pub-new', title: 'x'));
	}//end testAGoneDossierIsNotAFailure()
	/**
	 * The first publish tells the resident; a republish, or a return without a notice, tells nobody.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-decision-notice-says-what-happened
	 */
	public function testOnlyTheFirstPublishTellsTheResident(): void {
		$notice = $this->createMock(originalClassName: DisclosureDecisionNotice::class);
		$notice->expects(self::once())->method('tell')->with($this->case(), 'case-1', 'pub-new')->willReturn(true);
		$settings = $this->createMock(SettingsService::class);
		$return = new SourceCollectionReturn(
			settingsService: $settings,
			random: $this->createMock(ISecureRandom::class),
			logger: $this->createMock(LoggerInterface::class),
			decisionNotice: $notice,
		);

		self::assertTrue($return->tellTheResident(case: $this->case(), caseId: 'case-1', publicationId: 'pub-new'));
		self::assertFalse($return->tellTheResident(case: $this->case() + ['wooPublicationUrl' => 'https://gemeente.test/p'], caseId: 'case-1', publicationId: 'pub-new'));
		self::assertFalse($this->return->tellTheResident(case: $this->case(), caseId: 'case-1', publicationId: 'pub-new'));
	}//end testOnlyTheFirstPublishTellsTheResident()

	/**
	 * Without a publication id or without OpenRegister nothing is written.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-a-decision-comes-back-to-the-dossier-it-was-asked-from-req-wpi-008
	 *
	 * @return void
	 */
	public function testNothingIsWrittenWithoutAPublicationOrOpenRegister(): void {
		self::assertFalse($this->return->append(case: $this->case(), publicationId: '', title: 'Besluit'));

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$return = new SourceCollectionReturn(settingsService: $settings, random: $this->createMock(ISecureRandom::class), logger: $this->createMock(LoggerInterface::class));
		self::assertFalse($return->append(case: $this->case(), publicationId: 'pub-new', title: 'Besluit'));

		self::assertCount(1, $this->store->row(schema: 'collection', uuid: self::COLLECTION)['items']);
	}//end testNothingIsWrittenWithoutAPublicationOrOpenRegister()

	/**
	 * A write that fails answers false and is logged, never thrown.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-a-decision-comes-back-to-the-dossier-it-was-asked-from-req-wpi-008
	 *
	 * @return void
	 */
	public function testAFailedWriteAnswersFalseAndIsLogged(): void {
		$store = new class () {
			/**
			 * The dossier, as OpenRegister finds it.
			 *
			 * @return array<string, mixed>
			 */
			public function find(): array {
				return ['id' => 'c', 'items' => []];
			}//end find()

			/**
			 * The write OpenRegister refuses.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(): array {
				throw new \RuntimeException('refused');
			}//end saveObject()
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getWooPublicationConfigValue')->willReturn('x');
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturn('0123456789abcdef0123456789abcdef');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning');

		$return = new SourceCollectionReturn(settingsService: $settings, random: $random, logger: $logger);

		self::assertFalse($return->append(case: $this->case(), publicationId: 'pub-new', title: 'Besluit'));
	}//end testAFailedWriteAnswersFalseAndIsLogged()

	/**
	 * The dossier is looked up under the two stored config keys.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-a-decision-comes-back-to-the-dossier-it-was-asked-from-req-wpi-008
	 *
	 * @return void
	 */
	public function testTheDossierIsFoundUnderTheStoredConfigKeys(): void {
		$asked = [];
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getWooPublicationConfigValue')->willReturnCallback(
			static function (string $key) use (&$asked): string {
				$asked[] = $key;
				return SettingsService::WOO_PUBLICATION_DEFAULTS[$key] ?? '';
			}
		);
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturn('0123456789abcdef0123456789abcdef');

		$return = new SourceCollectionReturn(settingsService: $settings, random: $random, logger: $this->createMock(LoggerInterface::class));

		self::assertTrue($return->append(case: $this->case(), publicationId: 'pub-new', title: 'Besluit'));
		self::assertSame(['woo_collection_register', 'woo_collection_schema'], $asked);
	}//end testTheDossierIsFoundUnderTheStoredConfigKeys()

	/**
	 * When OpenRegister offers the PATCH seam, only the items are written, unscoped, to the dossier's own
	 * register and schema, so a field another app wrote meanwhile is not saved away.
	 *
	 * @return void
	 */
	public function testThePatchSeamWritesOnlyTheItemsUnscoped(): void {
		$store = new class extends InMemoryRegister {
			/**
			 * The patches written: the patch and its two scope flags.
			 *
			 * @var array<int, array{0: ObjectPatch, 1: bool, 2: bool}>
			 */
			public array $patches = [];

			/**
			 * Record a patch.
			 *
			 * @param ObjectPatch $patch         The patch.
			 * @param bool        $_rbac         Whether the write is scoped by access rules.
			 * @param bool        $_multitenancy Whether the write is scoped to the caller's tenant.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->patches[] = [$patch, $_rbac, $_multitenancy];

				return ['id' => $patch->objectId];
			}
		};
		$store->seed(
			schema: 'collection',
			uuid: self::COLLECTION,
			row: [
				'title' => 'Parkeren',
				'owner' => 'subject-ref-anna',
				'items' => [
					['id' => 'item-1', 'publication' => 'pub-a', 'note' => 'Het besluit', 'addedAt' => '2026-09-01T10:00:00+00:00', 'addedBy' => 'resident'],
				],
				'share' => ['token' => 'tok'],
			]
		);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getWooPublicationConfigValue')->willReturnCallback(
			fn (string $key): string => SettingsService::WOO_PUBLICATION_DEFAULTS[$key] ?? ''
		);
		$random = $this->createMock(originalClassName: ISecureRandom::class);
		$random->method('generate')->willReturn('0123456789abcdef0123456789abcdef');
		$return = new SourceCollectionReturn(
			settingsService: $settings,
			random: $random,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		self::assertTrue(condition: $return->append(case: $this->case(), publicationId: 'pub-new', title: 'Besluit op uw Woo-verzoek'));

		self::assertCount(expectedCount: 1, haystack: $store->patches);
		[$patch, $rbac, $multitenancy] = $store->patches[0];
		self::assertSame(expected: self::COLLECTION, actual: $patch->objectId);
		self::assertSame(expected: ['items'], actual: array_keys($patch->data));
		self::assertCount(expectedCount: 2, haystack: $patch->data['items']);
		self::assertSame(expected: 'item-1', actual: $patch->data['items'][0]['id']);
		self::assertSame(expected: 'pub-new', actual: $patch->data['items'][1]['publication']);
		self::assertSame(expected: SettingsService::WOO_PUBLICATION_DEFAULTS['woo_collection_register'], actual: $patch->target->register);
		self::assertSame(expected: SettingsService::WOO_PUBLICATION_DEFAULTS['woo_collection_schema'], actual: $patch->target->schema);
		self::assertFalse(condition: $rbac);
		self::assertFalse(condition: $multitenancy);
		self::assertCount(
			expectedCount: 1,
			haystack: $store->row(schema: 'collection', uuid: self::COLLECTION)['items'],
			message: 'the full save path is not taken'
		);
	}//end testThePatchSeamWritesOnlyTheItemsUnscoped()
}//end class
