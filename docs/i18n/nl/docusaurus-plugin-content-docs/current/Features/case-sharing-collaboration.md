# Zaken delen en samenwerken

Met de functie zaken delen en samenwerken werken meerdere gebruikers en organisaties samen aan zaken.

## Overzicht

Bij de overheid vraagt het behandelen van een zaak vaak om samenwerking tussen afdelingen, organisaties of externe partijen. Deze functie geeft je de middelen om zaken te delen en veilig samen te werken. Dat kan binnen één Nextcloud-instantie en tussen instanties (federatie).

## Geleverde functies

- **Zaken delen (zelfde instantie)**: deel zaken met een partnerorganisatie via `CaseSharingService::createPartnerShare()`, of maak een openbare tokenlink "volg je zaak" via de leaf voor delen van OpenRegister.
- **Zaken gefedereerd delen (tussen instanties)**: deel een geschoonde momentopname van een zaak, beperkt tot bepaalde velden, met een externe organisatie via de OCM-federatieleaf van OpenRegister (`FederationShareService`). Alleen expliciet gekozen velden gaan over de grens. Die komen uit een vaste lijst die de server afdwingt: title, description, status, caseType, priority, dueDate, requestedDate. Daarnaast gaan alleen *verwijzingen* naar documenten bij de zaak mee. Nooit de live zaak, nooit de hele objectgraaf, nooit velden buiten de lijst. De externe organisatie krijgt **alleen-lezen**-toegang tot de momentopname. Ze kan de zaak niet wijzigen.
- **Gefedereerde activiteitenstroom voor samenwerking**: een asynchrone activiteitenstroom waaraan je alleen kunt toevoegen, voor één gefedereerd gedeelde zaak. Zowel de eigenaar (lokale sessie) als de externe organisatie (aangemeld met haar eigen bearer-token) kan erin plaatsen. Dit is asynchroon samenwerken, geen gelijktijdig bewerken (zie "Nog niet gebouwd" hieronder).
- **Overdrachtsworkflows (zaakoverdracht)**: draag de verantwoordelijkheid voor een zaak formeel over tussen organisaties via `CaseTransferService` (starten, accepteren, afwijzen). Dit werkt nu ook **gefedereerd tussen instanties**. Een overdracht is idempotent per combinatie van zaak, doelorganisatie en externe cloud-ID. Elke statusovergang komt in een audittrail van de bewaring. Een apart token voor de overdracht zorgt dat een externe organisatie met accepteren of afwijzen alleen de status van die ene overdracht kan wijzigen. Nooit andere velden, nooit een andere overdracht.
- **Toegang op basis van rollen**: slugs voor het toegangsniveau (view / comment / contribute) bij delen met partners binnen dezelfde instantie.
- **Intrekken**: trek je een gefedereerde deling in, dan wordt het token dat OpenRegister heeft aangemaakt direct ongeldig. Elke controle verderop (het endpoint van OpenRegister, de activiteitenstroom, de authenticatie bij overdracht) kijkt naar dezelfde status.
- **Audittrail**: elke federatieactie tussen organisaties (deling aanmaken of intrekken, een bericht in de activiteitenstroom van een van beide kanten, overdracht starten, accepteren of afwijzen) wordt gelogd via `TenantAuditTrailService`.

## Nog niet gebouwd en open vragen

- **Federatie van de *inhoud* van documenten**: alleen *verwijzingen* naar documenten (id en bestandsnaam) gaan mee in de momentopname van de zaak. De bestanden zelf worden niet overgedragen. Echte toegang tot bestanden tussen instanties zou lopen via de `federatedfilesharing`/OCM-webdavlaag van Nextcloud. Die bouwt deze functie niet.
- **Gelijktijdig documenten bewerken**: niet gebouwd. Wat geleverd is, is een asynchrone activiteitenstroom, geen gezamenlijk bewerken van documenten.
- **Live controle tussen instanties**: de gefedereerde paden van deze functie (de OCM-`shareReceived()`-rondgang, een externe partij zonder OpenRegister) zijn in deze omgeving niet getest tegen een tweede, live Nextcloud-instantie. Zie het ontwerpdocument van de change `federated-case-collaboration` voor alle open vragen.

## Status

Delen en overdragen binnen dezelfde instantie is beschreven in `openspec/specs/retrofit-2026-05-24-case-management` (achteraf gespecificeerd). Gefedereerd delen (tussen instanties), de activiteitenstroom voor samenwerking en gefedereerde overdracht zijn beschreven in `openspec/specs/federated-case-collaboration/spec.md`.
