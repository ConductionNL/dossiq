<?php

/**
 * Own test for ZrcCaseRemoval, the zaak delete's refusals, the delete and its announcement
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\ZrcCaseRemoval;
use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

/**
 * Each part of a zaak delete on its own.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\ZrcCaseRemoval::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
final class ZrcCaseRemovalTest extends TestCase {

	use StubsZgwServiceParts;

	/**
	 * The zaken mapping the refusals read.
	 */
	private const MAPPING = ['sourceRegister' => 'r', 'sourceSchema' => 's'];

	/**
	 * Whether the consumer holds zaken.geforceerd-verwijderen.
	 *
	 * @var boolean
	 */
	private bool $forced = false;

	/**
	 * The notifications published, as their resource URL.
	 *
	 * @var array<int, string>
	 */
	private array $published = [];

	/**
	 * A zaak that cannot be found, or whose find throws, is not found.
	 *
	 * @return void
	 */
	public function testAZaakThatCannotBeFoundIsNotFound(): void {
		$removal = $this->removal();

		$missing = $removal->storedCaseDeleteRefusal(objectService: $this->store(found: null), mappingConfig: self::MAPPING, uuid: 'z');
		$failing = $removal->storedCaseDeleteRefusal(
			objectService: $this->store(found: new \RuntimeException('down')),
			mappingConfig: self::MAPPING,
			uuid: 'z'
		);

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $missing?->getStatus());
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $failing?->getStatus());
	}//end testAZaakThatCannotBeFoundIsNotFound()

	/**
	 * An archived zaak needs the forced-delete scope; one still to be archived does not.
	 *
	 * @return void
	 */
	public function testAnArchivedZaakNeedsTheForcedDeleteScope(): void {
		$archived = $this->store(found: ['archiefstatus' => 'gearchiveerd']);

		$refused = $this->removal()->storedCaseDeleteRefusal(objectService: $archived, mappingConfig: self::MAPPING, uuid: 'z');
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $refused?->getStatus());
		$this->assertSame(expected: 'permission_denied', actual: $refused?->getData()['code']);

		$this->forced = true;
		$this->assertNull(
			actual: $this->removal()->storedCaseDeleteRefusal(objectService: $archived, mappingConfig: self::MAPPING, uuid: 'z')
		);

		$this->forced = false;
		$this->assertNull(
			actual: $this->removal()->storedCaseDeleteRefusal(
				objectService: $this->store(found: ['archiefstatus' => 'nog_te_archiveren']),
				mappingConfig: self::MAPPING,
				uuid: 'z'
			)
		);
	}//end testAnArchivedZaakNeedsTheForcedDeleteScope()

	/**
	 * A delete that succeeds answers null; one that fails for another reason answers the generic 400.
	 *
	 * @return void
	 */
	public function testTheDeleteAnswersNullOrTheGeneric400(): void {
		$store = $this->store(found: null);
		$this->assertNull(actual: $this->removal()->deleteCaseObject(objectService: $store, uuid: 'z'));
		$this->assertSame(expected: ['z'], actual: $store->deleted);

		$store->deleteThrows = new \RuntimeException('locked');
		$failed = $this->removal()->deleteCaseObject(objectService: $store, uuid: 'z');
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $failed?->getStatus());
		$this->assertSame(expected: 'Failed to delete case: locked', actual: $failed?->getData()['detail']);
	}//end testTheDeleteAnswersNullOrTheGeneric400()

	/**
	 * A deleted zaak is announced under its zaak URL and answers 204; a failed relation cleanup does not throw.
	 *
	 * @return void
	 */
	public function testADeletedZaakIsAnnouncedAndItsCleanupNeverThrows(): void {
		$relations = $this->createMock(originalClassName: CaseRelationServiceInterface::class);
		$relations->method('cleanupForDeletedCase')->willThrowException(new \RuntimeException('gone'));
		$removal = $this->removal(relations: $relations);

		$removal->cleanupRelationsOfDeletedCase(uuid: 'z');
		$response = $removal->caseDestroyed(uuid: 'z');

		$this->assertSame(expected: Http::STATUS_NO_CONTENT, actual: $response->getStatus());
		$this->assertSame(expected: ['https://nc/zaken/api/v1/zaken/z'], actual: $this->published);
	}//end testADeletedZaakIsAnnouncedAndItsCleanupNeverThrows()

	/**
	 * A removal over a mocked ZGW service whose scopes and notifications this test reads.
	 *
	 * @param CaseRelationServiceInterface|null $relations The relation service, a mock when null.
	 *
	 * @return ZrcCaseRemoval
	 */
	private function removal(?CaseRelationServiceInterface $relations = null): ZrcCaseRemoval {
		$zgw = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->authOf($zgw)->method('hasScope')->willReturnCallback(
			fn (IRequest $request, string $component, string $scope): bool => $this->forced && $scope === 'zaken.geforceerd-verwijderen'
		);
		$this->partsOf($zgw)->method('baseUrl')->willReturn('https://nc/zaken/api/v1/zaken');
		$this->notificationsOf($zgw)->method('publish')->willReturnCallback(
			function (string $api, string $resource, string $url): void {
				$this->published[] = $url;
			}
		);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new ZrcCaseRemoval(
			zgwService: $zgw,
			request: $this->createMock(originalClassName: IRequest::class),
			l10n: $l10n,
			caseRelationService: ($relations ?? $this->createMock(originalClassName: CaseRelationServiceInterface::class)),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end removal()

	/**
	 * A store whose find answers (or throws) what the test gives, and that records deletes.
	 *
	 * @param mixed $found The find() answer, or a Throwable to throw.
	 *
	 * @return object
	 */
	private function store(mixed $found): object {
		return new class($found) {
			/**
			 * The deleted uuids.
			 *
			 * @var array<int, string>
			 */
			public array $deleted = [];

			/**
			 * What deleteObject() throws.
			 *
			 * @var \Throwable|null
			 */
			public ?\Throwable $deleteThrows = null;

			/**
			 * Constructor.
			 *
			 * @param mixed $found The find() answer, or a Throwable to throw.
			 */
			public function __construct(private readonly mixed $found) {
			}//end __construct()

			/**
			 * The stored zaak.
			 *
			 * @param string $uuid The zaak.
			 * @param mixed  ...$args The find options.
			 *
			 * @return mixed
			 */
			public function find(string $uuid, mixed ...$args): mixed {
				if ($this->found instanceof \Throwable) {
					throw $this->found;
				}

				return $this->found;
			}//end find()

			/**
			 * Delete the zaak, or throw.
			 *
			 * @param ObjectDeletion $deletion The delete.
			 *
			 * @return void
			 */
			public function deleteObject(ObjectDeletion $deletion): void {
				if ($this->deleteThrows !== null) {
					throw $this->deleteThrows;
				}

				$this->deleted[] = $deletion->uuid;
			}//end deleteObject()
		};
	}//end store()
}//end class
