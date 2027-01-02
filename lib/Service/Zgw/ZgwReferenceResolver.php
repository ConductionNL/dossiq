<?php

/**
 * The URL references a ZGW request body carries
 *
 * A body names a type, a document or an object in another register by URL.
 * These checks answer whether that URL can stand: a type URL must name a
 * published type the store holds, a document URL must carry a UUID, and an
 * external URL must end in one. Every rules class asks the same questions,
 * so they live here rather than in the rules base.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Kernel\Contracts\ZgwRuleResultsInterface;
use OCA\Dossiq\Service\FieldValidator;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Log\LoggerInterface;

/**
 * Checks the type, document and external URLs of a request body.
 *
 * Reads the store through the rules' own {@see ZgwRuleLookups}, so it sees
 * the request's context the moment the rules class is given it.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
 */
class ZgwReferenceResolver {
	/**
	 * The sentence of each URL error, around the field name.
	 *
	 * @var array<string, string>
	 */
	private const URL_ERRORS = [
		'bad-url' => 'De %s URL is ongeldig.',
		'invalid-resource' => 'De %s URL wijst niet naar een geldig object.',
	];

	/**
	 * Constructor.
	 *
	 * @param ZgwRuleResultsInterface  $results         Builds the refusals.
	 * @param ZgwRuleLookups  $lookups         Reads the store and the schema settings in the request's context.
	 * @param FieldValidator  $fieldValidator  Reads UUIDs and URLs.
	 * @param LoggerInterface $logger          Notes a document that is not held here.
	 */
	public function __construct(
		private readonly ZgwRuleResultsInterface $results,
		private readonly ZgwRuleLookups $lookups,
		private readonly FieldValidator $fieldValidator,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Validate a type URL (zaaktype, besluittype, informatieobjecttype).
	 *
	 * Checks: URL format, UUID extraction, exists in OpenRegister,
	 * publication status (concept=false).
	 *
	 * @param string $typeUrl   The type URL from the request body
	 * @param string $fieldName The field name for error reporting
	 * @param string $schemaKey The settings key for the type's schema
	 *
	 * @return array|null Validation error, or null if valid
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	public function typeUrlError(string $typeUrl, string $fieldName, string $schemaKey): ?array {
		$extractedUuid = $this->fieldValidator->extractUuid($typeUrl);
		if ($extractedUuid === null) {
			return $this->badTypeUrlError(fieldName: $fieldName);
		}

		return $this->storedTypeError(type: ['uuid' => $extractedUuid, 'schemaKey' => $schemaKey], fieldName: $fieldName);
	}//end typeUrlError()

	/**
	 * Validate an informatieobject URL resolves to an existing document.
	 *
	 * A document the own register does not hold is accepted: it may live in
	 * another DRC. Only a URL that is malformed or carries no UUID is refused.
	 *
	 * @param string $ioUrl The informatieobject URL
	 *
	 * @return array|null Validation error, or null if valid
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	public function informatieobjectUrlError(string $ioUrl): ?array {
		if ($this->fieldValidator->isValidUrl($ioUrl) === false) {
			return $this->informatieobjectRefusal(reason: 'Ongeldige URL.');
		}

		$ioUuid = $this->fieldValidator->extractUuid($ioUrl);

		// Brc-003a: If UUID extraction fails, the URL doesn't point to a valid resource.
		if ($ioUuid === null) {
			return $this->informatieobjectRefusal(reason: 'De informatieobject URL bevat geen geldig UUID.');
		}

		$this->probeLocalInformatieobject(ioUuid: $ioUuid);

		return null;
	}//end informatieobjectUrlError()

	/**
	 * Validate an external URL is reachable (basic URL + UUID format check).
	 *
	 * @param string $url       The URL to validate
	 * @param string $fieldName The field name for error reporting
	 *
	 * @return array|null Validation error, or null if valid
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	public function externalUrlError(string $url, string $fieldName): ?array {
		if ($this->fieldValidator->isValidUrl($url) === false) {
			return $this->urlRefusal(code: 'bad-url', fieldName: $fieldName);
		}

		if ($this->fieldValidator->isUuid($this->lastPathSegment(url: $url)) === false) {
			return $this->urlRefusal(code: 'invalid-resource', fieldName: $fieldName);
		}

		return null;
	}//end externalUrlError()

	/**
	 * The error for a type that the store does not hold or holds as a draft, or null when it is published.
	 *
	 * Without a register or a schema for the type there is nothing to check against, so it passes.
	 *
	 * @param array{uuid: string, schemaKey: string} $type      The type's UUID and the settings key for its schema
	 * @param string                                 $fieldName The field name for error reporting
	 *
	 * @return array|null Validation error, or null if valid
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	private function storedTypeError(array $type, string $fieldName): ?array {
		$register = $this->lookups->register();
		$schema = $this->lookups->schemaOf(schemaKey: $type['schemaKey']);

		if (empty($register) === true || empty($schema) === true) {
			return null;
		}

		try {
			$options = new ObjectFindOptions(register: $register, schema: $schema);
			$typeObject = $this->lookups->objectService()->find(id: $type['uuid'], options: $options);
		} catch (\Throwable $e) {
			return $this->badTypeUrlError(fieldName: $fieldName);
		}

		return $this->draftTypeError(typeObject: $typeObject, fieldName: $fieldName);
	}//end storedTypeError()

	/**
	 * The error for a type that is still a draft, or null when it is published.
	 *
	 * @param mixed  $typeObject The stored type
	 * @param string $fieldName  The field name for error reporting
	 *
	 * @return array|null Validation error, or null if published
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	private function draftTypeError(mixed $typeObject, string $fieldName): ?array {
		$typeData = $typeObject;
		if (is_array($typeObject) === false) {
			$typeData = $typeObject->jsonSerialize();
		}

		if (($typeData['isDraft'] ?? true) !== true) {
			return null;
		}

		$message = ucfirst($fieldName) . ' is nog in concept.';

		return $this->results->fieldRefusal(fieldName: $fieldName, code: 'not-published', detail: $message, reason: $message);
	}//end draftTypeError()

	/**
	 * The refusal of a type URL that is malformed or names no type.
	 *
	 * @param string $fieldName The field name for error reporting
	 *
	 * @return array The validation error.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	private function badTypeUrlError(string $fieldName): array {
		return $this->results->fieldRefusal(
			fieldName: $fieldName,
			code: 'bad-url',
			detail: "De {$fieldName} URL is ongeldig.",
			reason: "De {$fieldName} URL is ongeldig of wijst niet naar een {$fieldName} resource."
		);
	}//end badTypeUrlError()

	/**
	 * The refusal of an informatieobject URL, with its reason.
	 *
	 * @param string $reason Why the URL is refused.
	 *
	 * @return array The validation error.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	private function informatieobjectRefusal(string $reason): array {
		return $this->results->fieldRefusal(
			fieldName: 'informatieobject',
			code: 'bad-url',
			detail: 'De informatieobject URL is ongeldig.',
			reason: $reason
		);
	}//end informatieobjectRefusal()

	/**
	 * The refusal of an external URL: its code names the sentence.
	 *
	 * @param string $code      'bad-url' or 'invalid-resource'.
	 * @param string $fieldName The field name for error reporting.
	 *
	 * @return array The validation error.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	private function urlRefusal(string $code, string $fieldName): array {
		$message = sprintf(self::URL_ERRORS[$code], $fieldName);

		return $this->results->fieldRefusal(fieldName: $fieldName, code: $code, detail: $message, reason: $message);
	}//end urlRefusal()

	/**
	 * Look the informatieobject up in the own register; a miss is not an error.
	 *
	 * @param string $ioUuid The informatieobject UUID
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	private function probeLocalInformatieobject(string $ioUuid): void {
		$objectService = $this->lookups->objectService();
		$register = $this->lookups->register();
		$docSchema = $this->lookups->schemaOf(schemaKey: 'document_schema');
		if ($objectService === null || $register === '' || $docSchema === '') {
			return;
		}

		try {
			$objectService->find(id: $ioUuid, options: new ObjectFindOptions(register: $register, schema: $docSchema));
		} catch (\Throwable $e) {
			// Document not found locally — acceptable for external DRC URLs.
			$this->logger->debug('Informatieobject UUID not found locally, assuming external: ' . $ioUuid);
		}
	}//end probeLocalInformatieobject()

	/**
	 * The last segment of a URL's path, or an empty string.
	 *
	 * @param string $url The URL
	 *
	 * @return string The last path segment
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
	 */
	private function lastPathSegment(string $url): string {
		$path = parse_url($url, PHP_URL_PATH) ?? '';
		$segments = array_filter(explode('/', $path));
		$lastSegment = end($segments);
		if ($lastSegment === false) {
			return '';
		}

		return $lastSegment;
	}//end lastPathSegment()
}//end class
