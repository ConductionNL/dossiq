# Filters voor inkomende mail

Een gemeentelijke postbus krijgt meer automatische antwoorden dan aanvragen. Elk bericht loopt nu door een benoemde pijplijn voordat het een zaak kan worden. Elk bericht laat een regel achter in het intakelogboek.

## Nextcloud Mail beheert het account

Je kiest een Nextcloud Mail-account in de mailinstellingen van Dossiq. Er is geen veld voor host, gebruikersnaam of wachtwoord, want Dossiq slaat geen inloggegevens van de mailbox op. Nextcloud Mail regelt de OAuth 2.0-aanmelding voor Microsoft 365 en Google al. Een gedeelde postbus bij een van beide werkt dus zonder tweede aanmelding.

Bij een upgrade wordt het wachtwoord verwijderd dat Dossiq vroeger opsloeg. Inloggegevens die niemand leest, zijn nog steeds inloggegevens in een databaseback-up.

Staat de Mail-app uit, dan meldt de intake dat die niet beschikbaar is. De cronrun mislukt daar niet door.

## De pijplijn loopt in een vastgelegde volgorde

Elk filter heeft een naam en geeft één antwoord: accepteren, weigeren, quarantaine, doorsturen of doorlaten. Het logboek legt vast welk filter besliste en waarom. Een bericht waartegen geen filter bezwaar heeft, wordt geaccepteerd. Die standaard staat expliciet vastgelegd en wordt niet stilzwijgend aangenomen.

De eerste filters vangen de mail die niemand hoeft te lezen:

- een automatisch antwoord, herkend aan de auto-submitted-header
- een blijvende afleverfout die terugkomt van een andere server
- onze eigen melding die terugkomt in de postbus, want zo begint een lus
- een afwezigheidsbericht

## Vier controles op elke afzender

Elk bericht heeft vier uitkomsten, elk geslaagd, mislukt, geen of niet beschikbaar:

- **SPF** en **DMARC**, gelezen uit de authentication-results-header die de ontvangende server schreef
- **DKIM**, uit de controle die Nextcloud Mail al uitvoert
- **threading**, dat nagaat of een bericht-id waarnaar verwezen wordt echt in dit account staat

Een controle die niemand heeft gedaan, staat als niet beschikbaar, nooit als geslaagd. Heeft een bericht geen authentication-results-header, dan staat dat op de regel.

De threadingcontrole is de enige die geen mailserver voor je kan beantwoorden, want alleen jij weet wat je hebt verstuurd. Een vervalste `In-Reply-To` op de zaaktag van een ander krijgt als threadinguitkomst mislukt. Dossiq weigert zo'n bericht dan te koppelen op alleen de onderwerptag.

## Elk zaaktype bepaalt wat een mislukte controle betekent

Een melding openbare ruimte van een niet-geverifieerde afzender is een gewone dinsdag. Een bezwaar van zo'n afzender heeft wettelijke gevolgen. Daarom staat het beleid op het zaaktype, niet op de instantie:

| beleid | wat er gebeurt |
|---|---|
| accepteren | er wordt een zaak aangemaakt, met de uitkomst erop vastgelegd |
| quarantaine | het bericht wacht tot de intakerol het vrijgeeft |
| weigeren | het bericht wordt geweigerd en vastgelegd, en de afzender krijgt bericht |

De standaard is quarantaine. Een vervalst bezwaar accepteren is slecht. Een echt bezwaar laten vallen is erger. Quarantaine is het antwoord dat geen van beide is.

## Doorsturen en verplaatsen zijn twee verschillende handelingen

**Doorsturen** (bounce) stuurt een bericht door naar een ander adres, met het origineel ongewijzigd. Awb 2:3 is de doorzendplicht. Een bericht voor een ander bestuursorgaan gaat daarheen, en Dossiq legt het adres en de reden vast. Er wordt geen zaak aangemaakt, want het bericht was nooit voor ons. De afzender krijgt geen afleverfout.

**Verplaatsen** zet een bericht in een andere map van hetzelfde account. Dat is een handeling op de mailbox, niet op een zaak.

## Er valt niets weg

Een bericht dat bij geen zaak en geen zaaktype past, komt in de intake-inbox, met de uitkomst erbij. Een bericht dat iemand moet oppakken, is een zichtbaar probleem. Een bericht dat verdwijnt, is een gemiste wettelijke termijn die niemand ziet.

## Wie per mail een zaak mag starten

De toestaan-kant is de lijst met vertrouwde afzenders van Nextcloud Mail, gelezen zoals die er staat. De blokkeerkant staat in Dossiq, want bepalen wie een zaak mag starten is een beslissing over zaken.

Een afzender die je in Dossiq blokkeert, kan je collega's nog steeds mailen. De blokkade voorkomt dat er een zaak wordt gestart, en het logboek legt elke keer vast dat dat gebeurde.

## De beoordeling als ongewenst noemt haar regel

Een bericht dat als ongewenst is ingedeeld, heeft de regel die het zo indeelde. Die regel lees je in het logboek. Verkeerde beoordelingen komen voor. De intakerol kan een bericht daarom markeren als **Niet ongewenst**. Het gaat dan opnieuw door de pijplijn en de correctie wordt vastgelegd.

## Filteren op de server met Sieve blijft mogelijk

Sommige gemeenten filteren liever op hun eigen mailserver. Nextcloud Mail biedt daar Sieve voor. Dossiq vereist het niet en vervangt het niet.

Eén gevolg is goed om te weten voordat je een Sieve-regel schrijft: **een bericht dat je mailserver wegfiltert, bereikt deze pijplijn nooit.** Dossiq kan een bericht dat nooit in de map is afgeleverd niet loggen, in quarantaine zetten of doorsturen. Het intakelogboek zegt dan dat de mailbox niets heeft afgeleverd. Dat is de eerlijke lezing van een lege tabel.

Houd dus de regels die nieuwsbrieven uit de postbus halen. Denk twee keer na over een regel die een afzender wegzet van wie je ook aanvragen ontvangt.

## Wie het logboek kan lezen

Het intakelogboek bevat de oorspronkelijke bron van elk bericht dat de postbus ontving. Daarom kan alleen de intakerol het openen. Het volgt de bewaartermijn van het zaaktype.

## Volgende stap

Open **Instellingen**, dan de mailintake, en kies het account waarop de postbus draait. Stel daarna het **Intakebeleid** in op je zaaktype voor bezwaar, voordat het eerste bezwaar binnenkomt.
