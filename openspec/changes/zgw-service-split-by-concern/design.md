# Design

Same method as `method-decomposition` (archived): characterisation through the public callers, green
on the old class first, then the split, then the same tests again, unchanged.

Order, smallest blast radius first:
1. Request parts and parent state: already delegated (`ZgwRequestParts`, `ZgwParentStateResolver`);
   callers take those classes directly, the delegates on `ZgwService` go.
2. Consumer and scopes: one `ZgwConsumerAccess` interface for `validateJwtAuth`, `consumerHasScope`,
   `getConsumerAuthorisaties`.
3. Mapping: `ZgwMappingRunner` for the five mapping methods and `loadMappingConfig`.
4. Responses: the four response builders (`storeFailureResponse`, `notFoundResponse`,
   `unavailableResponse`, `mappingNotFoundResponse`, `buildValidationError`) become one small builder.
5. What is left on `ZgwService` is the resource operations; at that point measure again and remove
   whichever suppressions PHPMD no longer reports.

The getters (`getObjectService`, `getLogger`, ...) exist because controllers reach through the
service; each goes when its last caller injects the dependency itself.
