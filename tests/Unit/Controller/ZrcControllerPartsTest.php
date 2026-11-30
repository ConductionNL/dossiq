<?php

/**
 * ZrcController Parts Tests
 *
 * Pins the collaborators the controller builds on first use.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\Support\ZrcCaseBodyChecks;
use OCA\Dossiq\Controller\Support\ZrcCaseReadAccess;
use OCA\Dossiq\Controller\Support\ZrcCreateChecks;
use OCA\Dossiq\Controller\Support\ZrcCreate;
use OCA\Dossiq\Controller\Support\ZrcDestroy;
use OCA\Dossiq\Controller\Support\ZrcDocumentLinkSync;
use OCA\Dossiq\Controller\Support\ZrcRelatedCases;
use OCA\Dossiq\Controller\Support\ZrcUpdate;
use OCA\Dossiq\Controller\ZrcController;
use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentJoinHomingInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZrcStatusEffectsInterface;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The collaborators ZrcController builds on first use: each is built once per controller and
 * reused, and two controllers never share one (method-decomposition 8zr3).
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
class ZrcControllerPartsTest extends TestCase {

	/**
	 * Every accessor and the class it builds.
	 *
	 * @return array<string, array{string, class-string}>
	 */
	public static function parts(): array {
		return [
			'body checks'      => ['bodyChecks', ZrcCaseBodyChecks::class],
			'related cases'    => ['relatedCases', ZrcRelatedCases::class],
			'document links'   => ['documentLinks', ZrcDocumentLinkSync::class],
			'update path'      => ['updatePath', ZrcUpdate::class],
			'destroy path'     => ['destroyPath', ZrcDestroy::class],
			'case read access' => ['caseReadAccess', ZrcCaseReadAccess::class],
			'create checks'    => ['createChecks', ZrcCreateChecks::class],
			'create path'      => ['createPath', ZrcCreate::class],
		];
	}//end parts()

	/**
	 * A part is built on first use and the same instance answers every later call.
	 *
	 * @param string       $accessor The private accessor.
	 * @param class-string $class    The class it builds.
	 *
	 * @return void
	 */
	#[DataProvider('parts')]
	public function testAPartIsBuiltOnceAndReused(string $accessor, string $class): void {
		$controller = $this->controller();
		$first      = $this->part(controller: $controller, accessor: $accessor);

		$this->assertInstanceOf(expected: $class, actual: $first);
		$this->assertSame(expected: $first, actual: $this->part(controller: $controller, accessor: $accessor));
		$this->assertNotSame(expected: $first, actual: $this->part(controller: $this->controller(), accessor: $accessor));
	}//end testAPartIsBuiltOnceAndReused()

	/**
	 * The update path is built on the same related-cases mapping the controller hands out.
	 *
	 * @return void
	 */
	public function testTheUpdatePathSharesTheRelatedCases(): void {
		$controller = $this->controller();
		$update     = $this->part(controller: $controller, accessor: 'updatePath');
		$related    = (new \ReflectionProperty($update, 'relatedCases'))->getValue($update);

		$this->assertSame(expected: $this->part(controller: $controller, accessor: 'relatedCases'), actual: $related);
	}//end testTheUpdatePathSharesTheRelatedCases()

	/**
	 * The create path is built on the create checks the controller hands out (method-decomposition 8zr5).
	 *
	 * @return void
	 */
	public function testTheCreatePathSharesTheCreateChecks(): void {
		$controller = $this->controller();
		$create     = $this->part(controller: $controller, accessor: 'createPath');
		$checks     = (new \ReflectionProperty($create, 'checks'))->getValue($create);

		$this->assertSame(expected: $this->part(controller: $controller, accessor: 'createChecks'), actual: $checks);
	}//end testTheCreatePathSharesTheCreateChecks()

	/**
	 * Call a private accessor.
	 *
	 * @param ZrcController $controller The controller.
	 * @param string        $accessor   The accessor.
	 *
	 * @return object
	 */
	private function part(ZrcController $controller, string $accessor): object {
		return (new \ReflectionMethod($controller, $accessor))->invoke($controller);
	}//end part()

	/**
	 * A controller over mocks.
	 *
	 * @return ZrcController
	 */
	private function controller(): ZrcController {
		return new ZrcController(
			request: $this->createMock(originalClassName: IRequest::class),
			zgwService: $this->createMock(originalClassName: ZgwServiceInterface::class),
			l10n: $this->createMock(originalClassName: IL10N::class),
			caseRelationService: $this->createMock(originalClassName: CaseRelationServiceInterface::class),
			statusEffects: $this->createMock(originalClassName: ZrcStatusEffectsInterface::class),
			joinHoming: $this->createMock(originalClassName: DocumentJoinHomingInterface::class),
		);
	}//end controller()
}//end class
