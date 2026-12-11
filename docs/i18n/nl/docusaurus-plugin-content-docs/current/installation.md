---
sidebar_position: 2
title: Installatie
---

# Installatie

Deze handleiding beschrijft hoe je Dossiq installeert en inricht in een Nextcloud-omgeving.

## Wat je nodig hebt

- **Nextcloud 28 of hoger**: Dossiq vraagt Nextcloud 28 of nieuwer.
- **De app OpenRegister**: Dossiq bewaart alle zaakgegevens (zaken, taken, besluiten, zaaktypen) in OpenRegister. Installeer en activeer OpenRegister voordat je Dossiq installeert.
- **PHP 8.1 of hoger**: nodig voor Nextcloud 28.
- **Database**: elke database die Nextcloud ondersteunt (PostgreSQL raden we aan voor productie).

## Installeren uit de App Store

1. Log in op Nextcloud als beheerder.
2. Open **Apps** in het menu rechtsboven (of ga naar `/index.php/settings/apps`).
3. Zoek **Dossiq** in de catalogus.
4. Klik op **Downloaden en inschakelen**.
5. Nextcloud installeert de app en voert de eerste herstelstap zelf uit. Die stap maakt het register `dossiq` aan en importeert de 12 basisschema's (case, task, caseType, statusType, resultType, roleType enzovoort) in OpenRegister.

## Inrichten na de installatie

### Controleer het Dossiq-register

Controleer na de installatie of het register er is:

1. Ga in de linkerzijbalk naar **OpenRegister**.
2. Kijk onder **Registers** of er een register `dossiq` met 12 schema's staat.
3. Ontbreekt het register? Voer de herstelstap opnieuw uit: ga naar **Beheerinstellingen** > **Dossiq** > klik op **Configuratie opnieuw importeren**.

### Zaaktypen inrichten

Dossiq levert voorbeeldgegevens met voorbeeldzaaktypen mee. Zo richt je je eigen zaaktypen in:

1. Open **Dossiq** in de linkerzijbalk.
2. Klik in de navigatie links op **Zaaktypen**.
3. Klik op **Zaaktype toevoegen** om een nieuw type te maken. Vul in:
   - **Naam** en **Omschrijving**
   - **Behandeltermijn** (in dagen; de uiterste datum van de zaak wordt hieruit berekend)
   - **Toegestane statussen** (geordende lijst van statustypen)
   - **Toegestane rollen** (initiator, behandelaar, adviseur)
4. Zet de status van het type op **Gepubliceerd** als het klaar is voor gebruik.

### ZGW API-adressen koppelen

Gebruikt je organisatie systemen die de ZGW API's volgen (OpenZaak, Rx.Mission en dergelijke)?

1. Ga naar **Beheerinstellingen** > **Basisinstellingen** > **Dossiq**.
2. Vul onder **ZGW-configuratie** in:
   - **Zaken API-URL**, bijvoorbeeld `https://api.example.nl/zaken/api/v1`
   - **Catalogi API-URL**, bijvoorbeeld `https://api.example.nl/catalogi/api/v1`
   - **Besluiten API-URL**, bijvoorbeeld `https://api.example.nl/besluiten/api/v1`
   - **API-token of clientgegevens**, zoals je ZGW-leverancier die vraagt.
3. Klik op **Opslaan** en controleer de verbinding met de knop **Verbinding testen**.

## Problemen oplossen

### Register niet gevonden na de installatie

**Wat je ziet**: Dossiq opent, maar lijsten tonen "Geen items gevonden" en de beheerinstellingen melden een ontbrekend register.

**Oplossing**: voer de herstelstap met de hand uit:

```bash
php occ maintenance:repair --include-expensive
```

Of in de beheeromgeving: **Beheerinstellingen** > **Dossiq** > **Configuratie opnieuw importeren**.

### ZGW-fouten 400 en 422

**Wat je ziet**: een zaak aanmaken of een status wijzigen mislukt met een fout van de ZGW API.

**Oorzaken en oplossingen**:
- **400 Bad Request**: controleer of de Catalogi API-URL het `zaaktype`-UUID bevat dat je in het zaaktype hebt ingesteld. Het UUID moet bestaan in de Catalogi van de ZGW-leverancier.
- **422 Unprocessable Entity**: een verplicht ZGW-veld (bijvoorbeeld `bronorganisatie` of `verantwoordelijkeOrganisatie`) ontbreekt. Controleer de ZGW-veldkoppeling onder **Beheerinstellingen** > **Dossiq** > **ZGW-koppeling**.

### Zaaktypen ontbreken na de import

**Wat je ziet**: de lijst Zaaktypen is na de installatie leeg.

**Oplossing**: de voorbeeldgegevens worden door de herstelstap geïmporteerd. Voer uit:

```bash
php occ maintenance:repair
```

Verschijnen de zaaktypen nog steeds niet? Bekijk dan de logboeken van OpenRegister via **OpenRegister** > **Logboeken** op importfouten.

### App niet zichtbaar in de navigatie

**Wat je ziet**: Dossiq staat niet in de linkerzijbalk van Nextcloud.

**Oplossing**: controleer of de app voor je account is ingeschakeld. Een beheerder ziet dit onder **Beheerinstellingen** > **Apps** > **Dossiq**. Is de app beperkt tot een groep? Zorg dan dat je account lid is van die groep.
