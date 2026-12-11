# Mandaatmatrix (mandaat-matrix)

> **Handleiding voor beheerders:** zie [`docs/user/mandate-matrix-admin.md`](../user/mandate-matrix-admin.md) voor het Nederlandstalige draaiboek voor beheerders.

Automatiseert de Nederlandse mandaatregeling (Awb art. 10:3). Statische mandaattabellen in Word of Excel worden vervangen door een relationele, controleerbare matrix. Die matrix machtigt besluiten, escaleert overschrijdingen van het plafond en ondersteunt toewijzingen van een waarnemer.

## Mandaten staan nu in decidiq

Dossiq houdt geen eigen mandaattabel meer bij. Elke mandaatvraag gaat naar het register van delegaties en mandaten van decidiq (change `mandate-matrix-asks-decidiq`).

- **Een beschikking goedkeuren.** Het zaaktype legt onder `decisionActs` vast welke mandaathandeling elk soort besluit nodig heeft (bijvoorbeeld `toekenning` naar `vergunning-toekennen`). Dossiq vraagt decidiq of de goedkeurder die handeling heeft voor de heffing op de beschikking. Een soort besluit waarvoor het zaaktype geen handeling noemt, kan niet onder mandaat worden goedgekeurd.
- **Mijn mandaten.** De lijst op een zaak toont de mandaten die jij in decidiq hebt, beperkt tot de handeling van het besluit dat je gaat nemen.
- **Rechten per rol.** De kolom Besluiten toont het hoogste plafond in decidiq van de mensen die de rol vandaag hebben.
- **Escalatie.** Heb je het mandaat niet, dan opent escaleren een taak op de zaak voor iedereen die decidiq noemt als houder van die handeling. Een van hen keurt goed of wijst af.
- **Kan decidiq geen antwoord geven**, dan weigert dossiq. Het behandelt "kon het niet vragen" nooit als "niemand heeft een mandaat".

De oude mandaatregeling (`mandaatRegeling`) met goedkeuringsniveaus wordt niet meer gelezen. Die niveaus werden vergeleken met het begin van een accountnaam. Daarom kunnen ze niet betrouwbaar naar decidiq worden overgezet: richt de delegaties in decidiq in en leg `decisionActs` vast op het zaaktype. De `Mandaat`-rijen zelf kopieer je met `occ dossiq:mandates:copy-to-decidiq`.

## Specs

- Keten `mandaat-matrix-01-schema-foundation` ... `mandaat-matrix-09-tests-and-docs`.
- `openspec/changes/mandaat-matrix-01-schema-foundation/specs/mandaat-matrix/spec.md`

## Functies

### Schemabasis (V1, onderdeel 01)
- Zes OpenRegister-schema's: `MandateringsBesluit`, `Mandaat`, `OrganisatieRol`, `MedewerkerRolToewijzing`, `MandaatGebruik`, `MandaatEscalatie`.
- Idempotente seed van 7 organisatierollen, 5 toewijzingen (waaronder één waarnemer), 2 mandateringsbesluiten en 4 mandaten.

### Autorisatie-engine (V1, onderdeel 02)
- `MandaatCheckService::evaluate(zaak, handeling, bedrag)` geeft `authorized | niet_bevoegd | plafond_overschreden | subdelegatie_niet_toegestaan` terug.
- Elke gemachtigde uitoefening levert een onveranderlijke `MandaatGebruik`-momentopname op.

### Escalatie-engine (V1, onderdeel 03)
- Overschrijdingen van het plafond en niet-toegestane subdelegaties maken `MandaatEscalatie`-records aan. Die gaan omhoog langs de `OrganisatieRol`-hiërarchie.
- Goedkeuring wordt teruggelogd naar `MandaatGebruik`.

### Decidesk-import (V1, onderdeel 04)
- `DecideskImportService` haalt een mandateringsbesluit met bijlage op, leest de mandaattabel in Excel/CSV met PhpSpreadsheet, valideert de genoemde rollen en maakt een diff NEW/CHANGED/REMOVED ten opzichte van de vorige versie.
- De DIV-beheerder keurt de diff goed om het nieuwe besluit af te ronden.

### Integratie met zaken en besluiten (V1, onderdeel 05)
- Besluit-eindpunten raadplegen `MandaatCheckService` voordat ze opslaan.
- Niet-gemachtigde acties worden geblokkeerd en in de gebruikersinterface getoond, met een link naar de escalatiestroom.

### Tijd en conflictoplossing (V1, onderdeel 06)
- Queries op ingangsdatum (`asOf(date)`) voor rollen, toewijzingen en besluiten.
- Detectie van overlappende waarnemers: dubbele actieve toewijzingen voor dezelfde rol worden geweigerd.

### Beheerinterface (V1, onderdeel 07)
- Rolboomweergave, toewijzingen-tabel, import-wizard met diff-viewer, audit-log.

### Gebruikersinterface (V1, onderdeel 08)
- Escalatie-inbox, weergave "mijn mandaten", besluitbanner die toont welk mandaat een actie machtigt.

### Tests en documentatie (V1, onderdeel 09)
- Unittests voor alle uitkomsten van de controle, integratietests voor escalatie, waarnemer en personeelswisseling, `@spec`-tags op bestands- en methodeniveau, documentatie voor beheerders.

## Entiteiten

- `MandateringsBesluit`
- `Mandaat`
- `OrganisatieRol`
- `MedewerkerRolToewijzing`
- `MandaatGebruik` (eenmalig schrijven, audit)
- `MandaatEscalatie`

Zie [ADR-000](https://github.com/ConductionNL/dossiq/blob/development/openspec/architecture/adr-000-data-model.md) voor de velddefinities.
