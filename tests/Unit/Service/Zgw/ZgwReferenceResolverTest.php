<?php

/**
 * The URL reference checks a rules class hands to ZgwReferenceResolver.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\FieldValidator;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Zgw\ZgwReferenceResolver;
use OCA\Dossiq\Service\Zgw\ZgwRuleLookups;
use OCA\Dossiq\Service\Zgw\ZgwRuleResults;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Each answer of the three checks, with the store holding, missing or drafting the object.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwReferenceResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\FieldValidator::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRuleLookups::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRuleResults::class)]
class ZgwReferenceResolverTest extends TestCase {

	/**
	 * A UUID the URLs end in.
	 */
	private const UUID = '0f0e8a5c-3c2b-4c1d-9a7e-1b2c3d4e5f60';

	/**
	 * The logger the resolver notes a document miss on.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up the logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * A published type the store holds passes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	public function testAPublishedTypePasses(): void {
		$resolver = $this->resolver(store: $this->store(answer: ['isDraft' => false]));

		$this->assertNull(actual: $this->checkType(resolver: $resolver, path: 'zaaktypen', field: 'zaaktype'));
	}//end testAPublishedTypePasses()

	/**
	 * A stored object serialises itself before its draft flag is read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	public function testAStoredObjectIsReadThroughItsSerialisation(): void {
		$row = new class implements \JsonSerializable {
			/**
			 * The row as stored.
			 *
			 * @return array<string, bool>
			 */
			public function jsonSerialize(): array {
				return ['isDraft' => false];
			}//end jsonSerialize()
		};

		$resolver = $this->resolver(store: $this->store(answer: $row));

		$this->assertNull(actual: $this->checkType(resolver: $resolver, path: 'besluittypen', field: 'besluittype'));
	}//end testAStoredObjectIsReadThroughItsSerialisation()

	/**
	 * A type still in draft, or one that says nothing about it, is refused as not published.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	public function testADraftTypeIsRefused(): void {
		$expected = $this->refusal(field: 'zaaktype', code: 'not-published', detail: 'Zaaktype is nog in concept.', reason: 'Zaaktype is nog in concept.');

		foreach ([['isDraft' => true], []] as $row) {
			$resolver = $this->resolver(store: $this->store(answer: $row));
			$this->assertSame(
				expected: $expected,
				actual: $this->checkType(resolver: $resolver, path: 'zaaktypen', field: 'zaaktype')
			);
		}
	}//end testADraftTypeIsRefused()

	/**
	 * A type the store cannot find, or a URL without a UUID, is a bad URL.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	public function testAMissingTypeIsABadUrl(): void {
		$expected = $this->refusal(
			field: 'zaaktype',
			code: 'bad-url',
			detail: 'De zaaktype URL is ongeldig.',
			reason: 'De zaaktype URL is ongeldig of wijst niet naar een zaaktype resource.'
		);
		$resolver = $this->resolver(store: $this->store(answer: new \RuntimeException('not found')));

		$this->assertSame(expected: $expected, actual: $this->checkType(resolver: $resolver, path: 'zaaktypen', field: 'zaaktype'));
		$this->assertSame(
			expected: $expected,
			actual: $resolver->typeUrlError(typeUrl: 'https://example.org/zaaktypen/geen-uuid', fieldName: 'zaaktype', schemaKey: 'zaaktype_schema')
		);
	}//end testAMissingTypeIsABadUrl()

	/**
	 * Without a register or a schema to look in, a type URL with a UUID passes unread.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	public function testWithoutARegisterOrSchemaTheTypeIsNotRead(): void {
		$store = $this->store(answer: new \RuntimeException('must not be read'));

		$this->assertNull(actual: $this->checkType(resolver: $this->resolver(store: $store, register: ''), path: 'zaaktypen', field: 'zaaktype'));
		$this->assertNull(actual: $this->checkType(resolver: $this->resolver(store: $store, schema: ''), path: 'zaaktypen', field: 'zaaktype'));
		$this->assertSame(expected: 0, actual: $store->reads);
	}//end testWithoutARegisterOrSchemaTheTypeIsNotRead()

	/**
	 * A document URL that does not end in a UUID is refused; a local miss is noted and passes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	public function testADocumentUrlIsRefusedOnlyWhenItCannotNameADocument(): void {
		$store = $this->store(answer: new \RuntimeException('not here'));
		$resolver = $this->resolver(store: $store);

		$this->assertSame(
			expected: $this->refusal(field: 'informatieobject', code: 'bad-url', detail: 'De informatieobject URL is ongeldig.', reason: 'Ongeldige URL.'),
			actual: $resolver->informatieobjectUrlError(ioUrl: 'geen url')
		);
		$this->assertSame(
			expected: $this->refusal(field: 'informatieobject', code: 'bad-url', detail: 'De informatieobject URL is ongeldig.', reason: 'Ongeldige URL.'),
			actual: $resolver->informatieobjectUrlError(ioUrl: 'https://example.org/documenten/geen-uuid'),
			message: 'A URL counts as one only when it ends in a UUID, so this is the first refusal.'
		);

		$this->logger->expects($this->once())->method('debug')
			->with('Informatieobject UUID not found locally, assuming external: ' . self::UUID);
		$this->assertNull(actual: $resolver->informatieobjectUrlError(ioUrl: $this->url(path: 'enkelvoudiginformatieobjecten')));
		$this->assertSame(expected: 1, actual: $store->reads);
	}//end testADocumentUrlIsRefusedOnlyWhenItCannotNameADocument()

	/**
	 * Without a store a document URL with a UUID passes without a read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	public function testWithoutAStoreADocumentUrlPasses(): void {
		$this->logger->expects($this->never())->method('debug');

		$this->assertNull(actual: $this->resolver(store: null)->informatieobjectUrlError(ioUrl: $this->url(path: 'enkelvoudiginformatieobjecten')));
	}//end testWithoutAStoreADocumentUrlPasses()

	/**
	 * An external URL must be a URL ending in a UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	public function testAnExternalUrlMustEndInAUuid(): void {
		$resolver = $this->resolver(store: null);

		$this->assertSame(
			expected: $this->refusal(field: 'besluit', code: 'bad-url', detail: 'De besluit URL is ongeldig.', reason: 'De besluit URL is ongeldig.'),
			actual: $resolver->externalUrlError(url: 'geen url', fieldName: 'besluit')
		);
		$this->assertSame(
			expected: $this->refusal(field: 'besluit', code: 'bad-url', detail: 'De besluit URL is ongeldig.', reason: 'De besluit URL is ongeldig.'),
			actual: $resolver->externalUrlError(url: 'https://example.org/besluiten/', fieldName: 'besluit'),
			message: 'A URL counts as one only when it ends in a UUID, so this is the first refusal.'
		);
		$this->assertNull(actual: $resolver->externalUrlError(url: $this->url(path: 'besluiten'), fieldName: 'besluit'));
	}//end testAnExternalUrlMustEndInAUuid()

	/**
	 * The resolver over a store, with a register and schema unless told otherwise.
	 *
	 * @param object|null $store    The object service, or null for none.
	 * @param string      $register The mapping's register.
	 * @param string      $schema   The schema every key names.
	 *
	 * @return ZgwReferenceResolver
	 */
	private function resolver(?object $store, string $register='5', string $schema='7'): ZgwReferenceResolver {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getConfigValue')->willReturn($schema);

		$lookups = new ZgwRuleLookups(settingsService: $settings);
		$lookups->setContext(objectService: $store, mappingConfig: ['sourceRegister' => $register]);

		return new ZgwReferenceResolver(
			results: new ZgwRuleResults(logger: $this->logger),
			lookups: $lookups,
			fieldValidator: new FieldValidator(),
			logger: $this->logger
		);
	}//end resolver()

	/**
	 * A store whose find answers one row, or throws.
	 *
	 * @param mixed $answer The row, or the exception to throw.
	 *
	 * @return object The store, counting its reads.
	 */
	private function store(mixed $answer): object {
		return new class($answer) {
			/**
			 * How often find was called.
			 *
			 * @var int
			 */
			public int $reads = 0;

			/**
			 * Constructor.
			 *
			 * @param mixed $answer The row, or the exception to throw.
			 */
			public function __construct(private readonly mixed $answer) {
			}//end __construct()

			/**
			 * Answer the row, or throw.
			 *
			 * @param string $id      The id.
			 * @param mixed  $options The find options.
			 *
			 * @return mixed The row.
			 */
			public function find(string $id, mixed $options=null): mixed {
				$this->reads++;
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}

				return $this->answer;
			}//end find()
		};
	}//end store()

	/**
	 * Check a type URL under a path, ending in the test UUID.
	 *
	 * @param ZgwReferenceResolver $resolver The resolver.
	 * @param string               $path     The collection.
	 * @param string               $field    The field the URL is in.
	 *
	 * @return array|null The refusal, or null.
	 */
	private function checkType(ZgwReferenceResolver $resolver, string $path, string $field): ?array {
		return $resolver->typeUrlError(typeUrl: $this->url(path: $path), fieldName: $field, schemaKey: $field . '_schema');
	}//end checkType()

	/**
	 * A URL under a path, ending in the test UUID.
	 *
	 * @param string $path The collection.
	 *
	 * @return string The URL.
	 */
	private function url(string $path): string {
		return 'https://example.org/api/' . $path . '/' . self::UUID;
	}//end url()

	/**
	 * The refusal shape: a 400 with one field.
	 *
	 * @param string $field  The field refused.
	 * @param string $code   Its code.
	 * @param string $detail The detail.
	 * @param string $reason The reason.
	 *
	 * @return array<string, mixed> The refusal.
	 */
	private function refusal(string $field, string $code, string $detail, string $reason): array {
		return [
			'valid' => false,
			'status' => 400,
			'detail' => $detail,
			'invalidParams' => [['name' => $field, 'code' => $code, 'reason' => $reason]],
			'enrichedBody' => [],
		];
	}//end refusal()
}//end class
