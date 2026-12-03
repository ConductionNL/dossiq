# Default ZGW mappings

The repair step `LoadDefaultZgwMappings` writes these mappings into the app
config (`zgw_mapping_<resource key>`) of an instance that does not have them
yet. `Repair/Support/ZgwMappingFiles` reads them; which app setting names each
resource's source schema, and the order they are written in, is
`Repair/Support/DefaultMappingTables::SCHEMA_SETTINGS`.

| File | Resources |
|------|-----------|
| `zaak_mappings.json` | a case and what it records: zaak, status, result, role, zaakeigenschap, zaakinformatieobject, zaakobject, klantcontact |
| `catalogi_mappings.json` | the catalogue and its types: catalogus, caseType, statustype, resultaattype, roltype, eigenschap, besluittype, informatieobjecttype, zaaktypeinformatieobjecttype |
| `besluit_mappings.json` | a decision and its documents: decision, besluitinformatieobject |
| `documents_mappings.json` | documents, and the consumer and notification resources: enkelvoudiginformatieobject, objectinformatieobject, gebruiksrechten, verzending, applicatie, kanaal, abonnement |

## Shape

```json
{
    "version": 1,
    "mappings": {
        "<resource key>": {
            "zgwResource": "<the ZGW resource name>",
            "propertyMapping": { "<ZGW field>": "<Twig template over the stored object>" },
            "reverseMapping": { "<stored field>": "<Twig template over the ZGW body>" },
            "valueMapping": { "<stored field>": { "<stored value>": "<ZGW value>" } },
            "queryParameterMapping": { "<ZGW query parameter>": { "field": "<stored field>", "extractUuid": true } },
            "nullableFields": ["<ZGW field>"]
        }
    }
}
```

`version` is a positive integer and `mappings` an object keyed by resource
key; every key of `SCHEMA_SETTINGS` sits in exactly one file
(`ZgwMappingFilesTest`). A sourced mapping is stored with `zgwApiVersion` 1,
`enabled`, its register and schema, and the record's `url` and `uuid` ahead of
its own properties.

## Changing a default

Raise the file's `version` when a change must reach instances that already
hold the mapping. On the next upgrade every resource of that file is written
again from the file, by resource key, replacing what is stored (operator edits
included). The imported version per file is kept in the app setting
`zgw_default_mapping_versions`; an instance that has no version recorded yet
only records it. Without a version change an instance keeps its mappings and
only gets the ones it is missing.
