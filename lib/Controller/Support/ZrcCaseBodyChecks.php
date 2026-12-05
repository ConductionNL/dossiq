<?php

/**
 * The checks a zaak body passes before it is written (zrc-010, zrc-015).
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Support\NormalisesObjectRows;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Refuses a zaak body whose communicatiekanaal is not a resource URL (zrc-010) or that names a product its zaaktype does not list (zrc-015).
 *
 * Best effort: a check that cannot run lets the write go on, where the ZGW
 * business rules check the body again.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcCaseBodyChecks {
	use NormalisesObjectRows;

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param IRequest            $request    The request whose body is checked.
	 * @param IL10N               $l10n       The localization service.
	 * @param ZgwMappingServiceInterface $mappings The ZGW mapping configurations, by resource key.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly IRequest $request,
		private readonly IL10N $l10n,
		private readonly ZgwMappingServiceInterface $mappings,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
	}//end __construct()

	/**
	 * Pre-validate zaak body fields before calling handleUpdate (zrc-010/zrc-015).
	 *
	 * Validates communicatiekanaal URL format and productenOfDiensten
	 * without requiring the existing object from OpenRegister.
	 * This ensures validation errors are returned with proper invalidParams
	 * even when OpenRegister's find() call fails transiently.
	 *
	 * @return JSONResponse|null A 400 response if validation fails, null if valid
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function bodyRefusal(): ?JSONResponse {
		try {
			$body = $this->zgwService->requestParts()->body($this->request);

			// Zrc-010: Validate communicatiekanaal URL.
			$channelError = $this->communicationChannelRefusal(channel: ($body['communicatiekanaal'] ?? null));
			if ($channelError !== null) {
				return $channelError;
			}

			// Zrc-015: Validate productenOfDiensten.
			return $this->productsRefusal(body: $body);
		} catch (\Throwable $e) {
			// Pre-validation is best-effort; fall through to handleUpdate.
			$this->logger->debug(
				'preValidateZaakBody: ' . $e->getMessage()
			);
		}//end try

		return null;
	}//end bodyRefusal()

	/**
	 * The zrc-015 refusal of the productenOfDiensten in a body, or null when there is nothing to check.
	 *
	 * @param array $body The request body.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function productsRefusal(array $body): ?JSONResponse {
		if ($this->hasProductsToCheck(body: $body) === false) {
			return null;
		}

		$caseTypeUrl = ($body['zaaktype'] ?? ($body['caseType'] ?? ''));

		return $this->preValidateProductenOfDiensten(producten: $body['productenOfDiensten'], caseTypeUrl: $caseTypeUrl);
	}//end productsRefusal()

	/**
	 * Whether a body names products and a case type to check them against, with a store to read it from.
	 *
	 * @param array $body The request body.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function hasProductsToCheck(array $body): bool {
		$producten = $body['productenOfDiensten'] ?? null;
		$caseTypeUrl = ($body['zaaktype'] ?? ($body['caseType'] ?? ''));

		return is_array($producten) === true
			&& empty($producten) === false
			&& $this->openRegister->objectService() !== null
			&& empty($caseTypeUrl) === false;
	}//end hasProductsToCheck()

	/**
	 * The zrc-010 refusal of a communicatiekanaal that is not a resource URL, or null.
	 *
	 * A malformed URL or a garbled UUID is `bad-url`; a collection endpoint
	 * (no UUID at the end of the path) is `invalid-resource`.
	 *
	 * @param mixed $channel The communicatiekanaal as received.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function communicationChannelRefusal(mixed $channel): ?JSONResponse {
		$code = $this->communicationChannelProblem(channel: $channel);
		if ($code === null) {
			return null;
		}

		return new JSONResponse(
			data: [
				'detail' => 'De communicatiekanaal URL is ongeldig.',
				'invalidParams' => [
					[
						'name' => 'communicatiekanaal',
						'code' => $code,
						'reason' => 'De communicatiekanaal URL is ongeldig.',
					],
				],
			],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end communicationChannelRefusal()

	/**
	 * What is wrong with a communicatiekanaal: `bad-url`, `invalid-resource`, or null when nothing is.
	 *
	 * An absent or empty channel is not checked.
	 *
	 * @param mixed $channel The communicatiekanaal as received.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function communicationChannelProblem(mixed $channel): ?string {
		if ($channel === null || $channel === '') {
			return null;
		}

		$code = 'bad-url';
		if (filter_var($channel, FILTER_VALIDATE_URL) !== false) {
			$code = $this->resourceUrlProblem(path: (string)parse_url($channel, PHP_URL_PATH));
		}

		return $code;
	}//end communicationChannelProblem()

	/**
	 * What is wrong with a URL path that should end in a resource UUID, or null.
	 *
	 * @param string $path The URL path.
	 *
	 * @return string|null `bad-url` for a garbled UUID, `invalid-resource` for a collection endpoint.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function resourceUrlProblem(string $path): ?string {
		if (preg_match('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\/?$/i', $path) === 1) {
			return null;
		}

		$segments = array_filter(explode('/', trim($path, '/')));
		if (preg_match('/[0-9a-f]{4,}-/i', (string)end($segments)) === 1) {
			return 'bad-url';
		}

		return 'invalid-resource';
	}//end resourceUrlProblem()

	/**
	 * Pre-validate productenOfDiensten against zaaktype (zrc-015).
	 *
	 * @param array $producten The productenOfDiensten URLs
	 * @param string $caseTypeUrl The zaaktype URL
	 *
	 * @return JSONResponse|null A 400 response if invalid, null if valid
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function preValidateProductenOfDiensten(
		array $producten,
		string $caseTypeUrl,
	): ?JSONResponse {
		$ztData = $this->caseTypeDataFor(caseTypeUrl: $caseTypeUrl);
		if ($ztData === null) {
			return null;
		}

		$allowed = $this->allowedProductsOf(ztData: $ztData);
		if ($allowed === null) {
			return null;
		}

		return $this->refuseUnlistedProduct(producten: $producten, allowed: $allowed);
	}//end preValidateProductenOfDiensten()

	/**
	 * The stored zaaktype a zaaktype URL points at, or null when it cannot be found.
	 *
	 * @param string $caseTypeUrl The zaaktype URL.
	 *
	 * @return array|null The zaaktype data.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function caseTypeDataFor(string $caseTypeUrl): ?array {
		$uuidPattern = '/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/i';
		if (preg_match($uuidPattern, $caseTypeUrl, $matches) !== 1) {
			return null;
		}

		$ztConfig = $this->mappings->getMapping('caseType');
		if ($ztConfig === null) {
			return null;
		}

		try {
			$ztObj = $this->openRegister->objectService()->find(
				$matches[1],
				new ObjectFindOptions(
					register: $ztConfig['sourceRegister'],
					schema: $ztConfig['sourceSchema']
				)
			);
			$ztData = $this->objectToArray(row: $ztObj);
		} catch (\Throwable $e) {
			return null;
		}

		return $ztData;
	}//end caseTypeDataFor()

	/**
	 * The productenOfDiensten a zaaktype allows, or null when it lists none.
	 *
	 * @param array $ztData The zaaktype data.
	 *
	 * @return array|null The allowed products.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function allowedProductsOf(array $ztData): ?array {
		$allowed = $ztData['productsOrServices'] ?? ($ztData['productsAndServices'] ?? ($ztData['productenOfDiensten'] ?? []));
		if (is_string($allowed) === true) {
			$allowed = json_decode($allowed, true) ?? [];
		}

		if (is_array($allowed) === false || empty($allowed) === true) {
			return null;
		}

		return $allowed;
	}//end allowedProductsOf()

	/**
	 * Refuse the first product the zaaktype does not allow.
	 *
	 * @param array $producten The productenOfDiensten URLs.
	 * @param array $allowed The products the zaaktype allows.
	 *
	 * @return JSONResponse|null A 400 response if a product is not allowed, null if all are.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function refuseUnlistedProduct(array $producten, array $allowed): ?JSONResponse {
		foreach ($producten as $product) {
			if (in_array($product, $allowed, true) === false) {
				return new JSONResponse(
					data: [
						'detail' => $this->l10n->t('productenOfDiensten contains a value not present in the zaaktype.'),
						'invalidParams' => [
							[
								'name' => 'productenOfDiensten',
								'code' => 'invalid-products-services',
								'reason' => $this->l10n->t('Product \'%s\' is not allowed for this zaaktype.', [$product]),
							],
						],
					],
					statusCode: Http::STATUS_BAD_REQUEST
				);
			}
		}

		return null;
	}//end refuseUnlistedProduct()
}//end class
