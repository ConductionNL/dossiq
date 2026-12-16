# Mandaatmatrix: beheerdersgids

De mandaatmatrix automatiseert het beheer van gemeentelijke mandaten volgens Awb art. 10:3. Deze gids beschrijft het beheerproces voor functioneel beheerders en juridische zaken: importeren vanuit Decidesk, rolhiërarchie configureren, waarnemers toewijzen, problemen oplossen en veelgestelde vragen.

> **Specs:** `openspec/changes/mandaat-matrix-01-schema-foundation/specs/mandaat-matrix/spec.md` t/m `mandaat-matrix-09-tests-and-docs`
> **Entiteiten:** `MandateringsBesluit`, `Mandaat`, `OrganisatieRol`, `MedewerkerRolToewijzing`, `MandaatGebruik`, `MandaatEscalatie`
> **Status:** in opbouw. De beheer-UI komt mee met `mandaat-matrix-07-admin-ui`.

## Wat doet de mandaatmatrix?

Bestuursorganen delegeren bevoegdheden via **mandateringsbesluiten** aan organisatierollen (niet aan personen). Een medewerker oefent een bevoegdheid uit doordat hij of zij aan die rol is toegewezen. Bij overschrijding van het plafond of bij subdelegatie zonder toestemming **escaleert** de matrix de beslissing automatisch naar de daarvoor bevoegde rol.

De matrix bestaat uit zes met elkaar verbonden entiteiten:

| Entiteit | Doel |
|----------|------|
| `MandateringsBesluit` | Het juridische besluit dat een set mandaten vaststelt (versie, datum, status). |
| `Mandaat` | Eén bevoegdheid binnen een besluit (welke handeling, plafond, voorwaarden). |
| `OrganisatieRol` | Een functie binnen de organisatie (Vergunningverlener, Hoofd VTH, …). |
| `MedewerkerRolToewijzing` | Wie heeft welke rol vanaf wanneer (inclusief waarnemer). |
| `MandaatGebruik` | Auditsnapshot van elke daadwerkelijk uitgeoefende bevoegdheid. |
| `MandaatEscalatie` | Een geblokkeerde of geëscaleerde besluitvorming. |

## Importworkflow vanuit Decidesk

Juridische Zaken onderhoudt het mandaatregister meestal in Decidesk. Dossiq haalt de actuele versie op, leest de bijgevoegde Excel/CSV, vergelijkt die met de huidige situatie en toont een diff ter goedkeuring.

### Stap 1: klaarzetten in Decidesk

1. Stel het mandateringsbesluit vast in Decidesk (status `vastgesteld`).
2. Voeg de mandaattabel toe als bijlage. Verplichte kolommen:
    - `mandaatNummer` (bijvoorbeeld `MAN-2026-005`)
    - `omschrijving`
    - `bevoegdheidsgrondslag` (artikel + wet)
    - `gemandateerdeRol` (exacte naam, moet bestaan in `OrganisatieRol`)
    - `plafond` (bedrag in EUR, leeg = geen plafond)
    - `voorwaarden` (vrije tekst, gescheiden door puntkomma's)
    - `subdelegatieToegestaan` (`ja` / `nee`)
    - `geldigVanaf`, `geldigTot` (ISO-datum, leeg = onbepaald)
3. Onthoud het `besluitId` van het Decidesk-besluit.

### Stap 2: import starten in Dossiq

1. Open **Beheer → Dossiq → Mandaat-matrix → Import**.
2. Plak het besluitId uit Decidesk of kies het uit de lijst (de koppeling met Decidesk loopt via `openconnector`).
3. Klik op **Voorbeeld genereren**. Dossiq:
    - Haalt het besluit en de bijlage op.
    - Leest de tabel in (PhpSpreadsheet).
    - Controleert of elke `gemandateerdeRol` overeenkomt met een bestaande `OrganisatieRol`.
    - Bouwt een diff `NIEUW / GEWIJZIGD / VERVALLEN` ten opzichte van het huidige besluit.

### Stap 3: diff beoordelen

In het diffoverzicht zie je per rij:

- **NIEUW** (groen): een mandaat dat in de vorige versie niet bestond.
- **GEWIJZIGD** (geel): wijzigingen in plafond, voorwaarden of subdelegatie. Het oude en nieuwe veld staan naast elkaar.
- **VERVALLEN** (rood): een mandaat dat in deze versie verdwijnt.

Klik op een rij om de details te zien. Eventuele **rolvalidatiefouten** (verwijzing naar een onbekende `OrganisatieRol`) blokkeren de goedkeuring. Maak eerst de ontbrekende rol aan (zie [Rolhiërarchie](#rolhiërarchie-beheren)) en genereer de voorbeelddiff opnieuw.

### Stap 4: goedkeuren

Klopt de diff?

1. Klik op **Goedkeuren en activeren**.
2. Vul de juridische datum van inwerkingtreding (`vanaf`) in.
3. Dossiq:
    - Markeert het vorige `MandateringsBesluit` als `vervallen` (op `vanaf - 1 dag`).
    - Zet het nieuwe besluit op `vastgesteld`, geldig vanaf de gekozen datum.
    - Legt de juiste relatie tussen de Mandaat-records en het nieuwe besluit.

Vanaf dat moment past de autorisatie-engine automatisch de nieuwe matrix toe.

## Rolhiërarchie beheren {#rolhiërarchie-beheren}

De rolhiërarchie bepaalt hoe escalaties verlopen wanneer een plafond wordt overschreden.

1. Open **Beheer → Dossiq → Mandaat-matrix → Rollen**.
2. Bekijk de boomweergave: bovenaan staat meestal het **College van B&W**, daaronder de afdelingshoofden en daaronder de senior- en operationele rollen.
3. Voor elke rol:
    - **Naam** (verplicht, uniek).
    - **Bovenliggende rol** (verplicht, behalve voor de top): bepaalt de escalatieroute.
    - **Beschrijving**: wordt getoond in de UI.
    - **Subdelegatie toegestaan**: bepaalt of houders van deze rol bevoegdheden mogen doorgeven aan onderliggende rollen.

Sleep rollen in de boom om de hiërarchie aan te passen. Wijzigingen gelden direct voor nieuwe besluiten; bestaande `MandaatGebruik`-snapshots blijven ongewijzigd (onveranderlijke audit).

### Rollen in bulk importeren

Voor een grootschalige eerste inrichting staat een Excel-sjabloon klaar: **Rollen → Sjabloon downloaden**. Zie [Bijlage A](#bijlage-a--rollen-sjabloon-excel) voor de kolommen.

## Waarnemer toewijzen

Tijdens vakantie of ziekte kan een waarnemer een rol tijdelijk vervullen. Een waarnemerstoewijzing is een `MedewerkerRolToewijzing` met `toewijzingType = waarnemer`.

1. Open **Beheer → Dossiq → Mandaat-matrix → Toewijzingen**.
2. Klik op **Waarnemer toevoegen**.
3. Selecteer:
    - **Te vervangen medewerker** (de vaste houder van de rol).
    - **Waarnemer** (de Nextcloud-gebruiker die de rol tijdelijk overneemt).
    - **Vanaf** en **t/m** (ISO-datum; verplicht om afwijkingen in de audit te voorkomen).
    - **Reden** (vrije tekst, verschijnt in de audit).
4. Klik op **Opslaan**. De autorisatie-engine erkent de waarnemer binnen de periode; daarbuiten geldt weer de vaste houder.

> Volgens BIO 8.3.1 wordt elk besluit van een waarnemer expliciet met `waarnemerFlag = true` gelogd in `MandaatGebruik`.

## Probleemoplossing

| Symptoom | Oorzaak | Oplossing |
|----------|---------|-----------|
| Import faalt met "OrganisatieRol niet gevonden" | De Excel-tabel verwijst naar een rol die niet bestaat | Maak de rol aan in **Rollen** of corrigeer de spelling in Decidesk. |
| Diff toont GEWIJZIGD terwijl er niets veranderd lijkt | Verborgen witruimte, of decimale komma tegenover punt | Maak de Excel-cel op als tekst; gebruik `;` als scheidingsteken in `voorwaarden`. |
| Medewerker kan geen besluit nemen en krijgt "niet bevoegd" | Geen actieve `MedewerkerRolToewijzing` op deze datum | Controleer onder **Toewijzingen** of de toewijzing nog geldig is. |
| Besluit wordt geblokkeerd met "plafond overschreden" | Bedrag hoger dan `mandaat.plafond` voor de rol | De escalatie klopt; laat het hogere echelon goedkeuren via de escalatie-inbox. |
| Subdelegatie geweigerd | `subdelegatieToegestaan = nee` in het mandaat | Wijzig het brondocument in Decidesk en importeer opnieuw. Overrule niet ad hoc met de hand. |
| Waarnemer verschijnt in de audit niet als waarnemer | Toewijzing buiten de geldigheidsperiode | Pas `vanaf`/`t/m` aan en genereer het escalatierapport opnieuw via **Rapporten → Audit**. |

## Veelgestelde vragen

**Mag ik een `MandaatGebruik`-record met de hand aanpassen?**
Nee. Het schema is gemarkeerd als write-once; corrigeren gaat via een nieuw record met een verwijzing in `correctieVan`.

**Hoe ga ik om met overlappende waarnemers?**
Een rol kan maar één actieve waarnemer tegelijk hebben. Dossiq weigert overlap bij het opslaan. Los het op door de eerste waarnemer te beëindigen voordat de tweede begint.

**Wat gebeurt er bij een vervallen mandaat dat nog open zaken raakt?**
Lopende zaken houden hun oorspronkelijke `MandaatGebruik`-snapshot. Nieuwe besluiten op die zaak gebruiken het nieuwe besluit zodra dat geldig is.

**Kan ik de matrix tijdelijk uitzetten?**
Nee. De autorisatie is een vast onderdeel van de procesvoering. Voor ad-hocbeheer (bijvoorbeeld bij urgentie buiten kantooruren) is er de noodroute in [openspec/changes/mandaat-matrix-06-temporal-and-conflict](https://github.com/ConductionNL/dossiq/tree/development/openspec/changes/archive/2026-06-13-mandaat-matrix-06-temporal-and-conflict).

## Bijlage A: rollensjabloon (Excel) {#bijlage-a--rollen-sjabloon-excel}

| Kolom | Type | Verplicht | Toelichting |
|-------|------|-----------|-------------|
| `naam` | string | ja | Unieke rolnaam (max. 80 tekens). |
| `bovenliggende_rol` | string | ja (behalve top) | Exacte naam van de bovenliggende rol. |
| `beschrijving` | string | nee | Verschijnt in de tooltip in de UI. |
| `subdelegatie_toegestaan` | enum | ja | `ja` / `nee`. |
| `actief` | enum | ja | `ja` / `nee` (een gearchiveerde rol blijft beschikbaar voor historische audit). |

Importeer via **Rollen → Importeren**. Dossiq controleert op kringverwijzingen en weigert imports met cycli.

## Specs

- `openspec/changes/mandaat-matrix-01-schema-foundation/specs/mandaat-matrix/spec.md`
- `openspec/changes/mandaat-matrix-04-decidesk-import/proposal.md`
- `openspec/changes/mandaat-matrix-07-admin-ui/proposal.md`
- `openspec/architecture/adr-000-data-model.md`: de entries `MandateringsBesluit`, `Mandaat`, `OrganisatieRol`, `MedewerkerRolToewijzing`, `MandaatGebruik`, `MandaatEscalatie` (worden geseed door member-01).
