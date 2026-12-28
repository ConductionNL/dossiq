<?php

/**
 * Every controller registers under the dossiq app id.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\AppInfo\Application;
use OCP\AppFramework\Controller;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * A controller built the way the container builds it answers to the dossiq app id.
 *
 * The container passes the app id to a `string $appName` parameter; a
 * controller without one names Application::APP_ID itself. Either way the
 * parent controller must hold `dossiq`.
 *
 * @spec exclude Pins how the controllers are constructed; no product behaviour.
 */
#[CoversClass(\OCA\Dossiq\Controller\AcknowledgementController::class)]
#[CoversClass(\OCA\Dossiq\Controller\AiController::class)]
#[CoversClass(\OCA\Dossiq\Controller\CaseAssignmentController::class)]
#[CoversClass(\OCA\Dossiq\Controller\CaseAttentionController::class)]
#[CoversClass(\OCA\Dossiq\Controller\CaseCustodyController::class)]
#[CoversClass(\OCA\Dossiq\Controller\CaseHandoverController::class)]
#[CoversClass(\OCA\Dossiq\Controller\CaseTaskController::class)]
#[CoversClass(\OCA\Dossiq\Controller\DocumentAssessmentController::class)]
#[CoversClass(\OCA\Dossiq\Controller\FieldEvidenceController::class)]
#[CoversClass(\OCA\Dossiq\Controller\FileRequestController::class)]
#[CoversClass(\OCA\Dossiq\Controller\PipelinqContactMomentController::class)]
#[CoversClass(\OCA\Dossiq\Controller\StarterContentController::class)]
#[CoversClass(\OCA\Dossiq\Controller\StufController::class)]
#[CoversClass(\OCA\Dossiq\Controller\SubstitutionController::class)]
#[CoversClass(\OCA\Dossiq\Controller\TemplateStartController::class)]
#[CoversClass(\OCA\Dossiq\Controller\ZrcController::class)]
class ControllersNameTheirAppTest extends TestCase {

	/**
	 * The controllers.
	 *
	 * @return array<string, array{0: class-string<Controller>}>
	 */
	public static function controllers(): array {
		$names = [
			'Acknowledgement',
			'Ai',
			'CaseAssignment',
			'CaseAttention',
			'CaseCustody',
			'CaseHandover',
			'CaseTask',
			'DocumentAssessment',
			'FieldEvidence',
			'FileRequest',
			'PipelinqContactMoment',
			'StarterContent',
			'Stuf',
			'Substitution',
			'TemplateStart',
			'Zrc',
		];

		$out = [];
		foreach ($names as $name) {
			$out[$name] = ['OCA\\Dossiq\\Controller\\' . $name . 'Controller'];
		}

		return $out;
	}//end controllers()

	/**
	 * The controller holds the dossiq app id.
	 *
	 * @param class-string<Controller> $class The controller.
	 *
	 * @return void
	 */
	#[DataProvider('controllers')]
	public function testTheControllerHoldsTheAppId(string $class): void {
		$reflection = new ReflectionClass(objectOrClass: $class);
		$arguments = [];
		foreach ($reflection->getConstructor()->getParameters() as $parameter) {
			$type = $parameter->getType();
			$typeName = 'mixed';
			if ($type instanceof ReflectionNamedType) {
				$typeName = $type->getName();
			}

			$arguments[$parameter->getName()] = match ($typeName) {
				'string' => Application::APP_ID,
				'array' => [],
				default => $this->createMock(originalClassName: $typeName),
			};
		}

		$controller = $reflection->newInstanceArgs(args: $arguments);
		$appName = (new ReflectionClass(objectOrClass: Controller::class))->getProperty(name: 'appName');

		$this->assertSame(expected: 'dossiq', actual: $appName->getValue(object: $controller));
	}//end testTheControllerHoldsTheAppId()
}//end class
