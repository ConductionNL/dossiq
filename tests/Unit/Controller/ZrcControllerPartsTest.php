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

use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Controller\Support\ZrcCaseBodyChecks;
use OCA\Dossiq\Controller\Support\ZrcCaseParts;
use OCA\Dossiq\Controller\Support\ZrcCaseReadAccess;
use OCA\Dossiq\Controller\Support\ZrcCreateChecks;
use OCA\Dossiq\Controller\Support\ZrcCreate;
use OCA\Dossiq\Controller\Support\ZrcDestroy;
use OCA\Dossiq\Controller\Support\ZrcDocumentLinkSync;
use OCA\Dossiq\Controller\Support\ZrcRelatedCases;
use OCA\Dossiq\Controller\Support\ZrcUpdate;
use OCA\Dossiq\Controller\Support\ZrcWriteParts;
use OCA\Dossiq\Controller\ZrcController;
use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentJoinHomingInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZrcStatusEffectsInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\ZrcControllerOver;

/**
 * The collaborators ZrcController builds on first use, through its two bundles (ZrcCaseParts and
 * ZrcWriteParts, method-decomposition 8zc1): each is built once per controller and reused, and two
 * controllers never share one (method-decomposition 8zr3).
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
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
	 * Each bundle is built once per controller, and the write paths stand on the controller's own case parts.
	 *
	 * @return void
	 */
	public function testTheBundlesAreBuiltOnceAndTheWritePathsShareTheCaseParts(): void {
		$controller = $this->controller();
		$caseParts  = $this->bundle(controller: $controller, accessor: 'caseParts');
		$writeParts = $this->bundle(controller: $controller, accessor: 'writeParts');

		$this->assertInstanceOf(expected: ZrcCaseParts::class, actual: $caseParts);
		$this->assertInstanceOf(expected: ZrcWriteParts::class, actual: $writeParts);
		$this->assertSame(expected: $caseParts, actual: $this->bundle(controller: $controller, accessor: 'caseParts'));
		$this->assertSame(expected: $writeParts, actual: $this->bundle(controller: $controller, accessor: 'writeParts'));
		$this->assertSame(expected: $caseParts, actual: (new \ReflectionProperty($writeParts, 'caseParts'))->getValue($writeParts));
	}//end testTheBundlesAreBuiltOnceAndTheWritePathsShareTheCaseParts()

	/**
	 * The delete path is built on the same DRC document links the case parts hand out.
	 *
	 * @return void
	 */
	public function testTheDestroyPathSharesTheDocumentLinks(): void {
		$controller = $this->controller();
		$destroy    = $this->part(controller: $controller, accessor: 'destroyPath');
		$links      = (new \ReflectionProperty($destroy, 'documentLinks'))->getValue($destroy);

		$this->assertSame(expected: $this->part(controller: $controller, accessor: 'documentLinks'), actual: $links);
	}//end testTheDestroyPathSharesTheDocumentLinks()

	/**
	 * The part an accessor answers, reached through the bundle that builds it (method-decomposition 8zc1).
	 *
	 * @param ZrcController $controller The controller.
	 * @param string        $accessor   The accessor on ZrcCaseParts or ZrcWriteParts.
	 *
	 * @return object
	 */
	private function part(ZrcController $controller, string $accessor): object {
		$bundle = $this->bundle(controller: $controller, accessor: 'writeParts');
		if (method_exists(object_or_class: ZrcCaseParts::class, method: $accessor) === true) {
			$bundle = $this->bundle(controller: $controller, accessor: 'caseParts');
		}

		return $bundle->$accessor();
	}//end part()

	/**
	 * Call one of the controller's private bundle accessors.
	 *
	 * @param ZrcController $controller The controller.
	 * @param string        $accessor   caseParts or writeParts.
	 *
	 * @return object
	 */
	private function bundle(ZrcController $controller, string $accessor): object {
		return (new \ReflectionMethod($controller, $accessor))->invoke($controller);
	}//end bundle()

	/**
	 * A controller over mocks.
	 *
	 * @return ZrcController
	 */
	private function controller(): ZrcController {
		return ZrcControllerOver::build(
			request: $this->createMock(originalClassName: IRequest::class),
			zgwService: $this->createMock(originalClassName: ZgwServiceInterface::class),
			l10n: $this->createMock(originalClassName: IL10N::class),
			caseRelationService: $this->createMock(originalClassName: CaseRelationServiceInterface::class),
			statusEffects: $this->createMock(originalClassName: ZrcStatusEffectsInterface::class),
			joinHoming: $this->createMock(originalClassName: DocumentJoinHomingInterface::class),
			mappings: $this->createMock(originalClassName: ZgwMappingServiceInterface::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->createMock(originalClassName: OpenRegisterBridge::class),
		);
	}//end controller()
}//end class
