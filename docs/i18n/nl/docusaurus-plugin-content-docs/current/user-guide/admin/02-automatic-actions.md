---
sidebar_position: 2
title: Automatische acties instellen
description: "Automatische acties zijn flows van OpenRegister. Migreer de oude records en bouw en draai acties daarna in de flow-editor, met de stappen van de apps die ze leveren."
---

# Automatische acties instellen

Automatische acties zijn **flows van OpenRegister**. Een flow bestaat uit stappen, en elke stap komt van de app die verantwoordelijk is voor wat die stap doet:

| Wat de stap doet | Stap | App |
|---|---|---|
| Een e-mail versturen | `openregister.send-email` | OpenRegister |
| Een melding versturen | `openregister.send-notification` | OpenRegister |
| Een veld op de zaak schrijven | `openregister.object-write` | OpenRegister |
| Een beslistabel uitvoeren | `openregister.decision-table` | OpenRegister |
| Een document genereren | `filinq.generate-document` | Filinq |
| Een webhook aanroepen | `openconnector.source-call` | Integriq |
| Om een beslissing vragen | `decidiq.request-decision` | Decidiq |
| De status zetten, een taak of deelzaak aanmaken, een persoon iets vragen, een besluit publiceren | `dossiq.*` | Dossiq |

Dossiq biedt alleen stappen voor wat een zaak kan en wat geen andere app levert.

:::info Wat er veranderd is
Dossiq had vroeger eigen stappen voor e-mail, meldingen, webhooks, veldwijzigingen, beslistabellen, documenten en beslissingen. Die zijn weg, omdat de apps hierboven ze nu leveren. Bij een upgrade herschrijft Dossiq elke opgeslagen Dossiq-flow die nog een oude stap gebruikt naar de stap die ervoor in de plaats kwam, en logt elke wijziging. Een stap die het niet getrouw kan overzetten blijft staan en wordt als waarschuwing gelogd (zie [Veelvoorkomende problemen](#common-issues)).

Wat Dossiq nog steeds voor je doet:

- Een e-mail die een flow over een zaak verstuurt, wordt bij de zaak opgeslagen en staat op de tijdlijn.
- Een document dat Filinq voor een zaak genereert, wordt in het zaakdossier opgeslagen als de stap een documenttype noemt.
- Een beslissing die Decidiq voor een zaak neemt, wordt het besluit van de zaak.
- Een webhookstap blijft zijn URL aanroepen. Integriq doet die aanroep nu, via een bron voor het schema, de host en de poort van de URL. De upgrade vraagt Integriq om die bron, en Integriq maakt hem de eerste keer aan: ingeschakeld, zonder inloggegevens en met een omschrijving die zegt dat Dossiq erom vroeg. De rest van de URL wordt het endpoint van de stap. De stap post de zaak, net als eerst. Een webhook die een zaaktype bij een statusovergang vastlegt, post ook nog steeds de overgang naast de zaak.
:::

:::warning Een eerdere versie van deze pagina klopte niet
Dossiq had vroeger een eigen instellingenpagina **Automatische acties**. Die is uitgefaseerd. Een eerdere versie van deze pagina beschreef een regelengine met *triggers*, *voorwaarden* en een kolom *Laatst gelopen*. **Niets daarvan bestond.** Een regel die je via die pagina maakte, werd opgeslagen en draaide daarna nooit. Heb je daar acties ingesteld, dan ben je niets kwijt: de records zijn nog opgeslagen, en de migratie hieronder maakt van elk een flow die wel draait.
:::

## Doel

Aan het eind heb je bestaande automatische acties omgezet naar flows en weet je waar je nieuwe bouwt.

## Wat je nodig hebt

- De rol beheerder op de Nextcloud-omgeving, en shell-toegang voor het migratiecommando.
- OpenRegister geïnstalleerd (Dossiq heeft het nodig).
- Filinq geïnstalleerd, voor elke stap die een document genereert, ook de knop **Document genereren** op een zaak.
- Decidiq geïnstalleerd, voor elke stap die om een beslissing vraagt.
- Integriq geïnstalleerd, voor elke stap die een webhook aanroept.
- De gebruiker waarmee je migreert moet bij een organisatie horen. Een flow neemt eigenaar en organisatie blijvend van die gebruiker over.

## Bestaande automatische acties migreren

Doe eerst een proefrun. Die schrijft niets en laat precies zien wat er zou worden aangemaakt:

```bash
occ dossiq:actions:migrate-to-flows --user=<uid> --dry-run
```

```
dossiq:actions:migrate-to-flows (dry run, nothing was written)
  total    = 1
  created  = 1
  updated  = 0
  skipped  = 0
  failed   = 0
  [created] dossiq:automaticAction:<tenant>:<slug> (dry run, no write)
```

Voer het daarna echt uit:

```bash
occ dossiq:actions:migrate-to-flows --user=<uid>
```

Elke actie wordt een flow rond de stap van de app die erover gaat: `sendEmail` en `notifyRole` worden de e-mail- en meldingsstappen van OpenRegister, `createDocument` en `mergeTemplate` worden de documentstap van Filinq. De configuratie wordt vertaald: `{{case.title}}` in een sjabloon wordt `{{ title }}` in een e-mail en `{{ item.title }}` in een document.

Je kunt het commando veilig opnieuw draaien: de tweede run meldt `updated` en maakt geen dubbele flow.

:::caution De gemigreerde flows staan aan
Deze acties zijn nog nooit afgegaan. Door ze te migreren kunnen ze draaien, dus bekijk ze één voor één in de flow-editor voordat je ze start. Een e-mailstap mailt alleen een adres dat in de zaak zelf staat. Een ander adres wordt geweigerd en staat in het runlog. Elke gemigreerde flow heeft een **handmatige** trigger, dus hij draait alleen als iemand hem start. Hij gaat niet uit zichzelf af.
:::

Zo lees je de samenvatting:

| Uitkomst | Betekenis |
|---|---|
| `created` | Er is een nieuwe flow voor deze actie gemaakt. |
| `updated` | De flow die dit commando eerder maakte, is bijgewerkt. |
| `skipped` | De actie kan geen flowstap worden. De regel zegt waarom: niets vervangt het type, de configuratie kan niet getrouw worden overgezet, of de app die de stap levert is niet geïnstalleerd. |
| `failed` | Het record mist zijn tenant of slug en is niet te herkennen. Herstel het record en draai opnieuw. |

## Acties bouwen en draaien

1. Open in de navigatie van Dossiq **Automatische acties** in het configuratieblok. Je komt dan op de pagina **Flows** van OpenRegister.
2. Gebruik **Nieuwe flow**, of open een gemigreerde flow om hem te bekijken.
3. Een flow die kan draaien heeft een begin en een eind nodig: een triggerstap, je actiestappen en een eindstap, verbonden met lijnen. De migratie bouwt precies die vorm.
4. Kies stappen uit de nodecatalogus op wat ze doen. De tabel bovenaan deze pagina laat zien welke app elke stap levert.

## Controle

Het werkt als de flow op de pagina **Flows** staat met app `dossiq`, en draaien het effect geeft dat je hebt ingesteld: de e-mail komt aan en staat op de tijdlijn van de zaak, het document verschijnt in het zaakdossier, het veld op de zaak verandert.

## Veelvoorkomende problemen {#common-issues}

| Wat je ziet | Oplossing |
|---|---|
| `occ dossiq:actions:migrate-to-flows` meldt `--user is required` | Er is bewust geen standaardwaarde: de aangemaakte flows nemen blijvend de identiteit en organisatie van die gebruiker over. Geef een echte uid op. |
| Het commando meldt `OpenRegister exposes no FlowService on this instance` | OpenRegister ontbreekt of is te oud. Flows staan in OpenRegister. |
| Het upgradelog zegt dat een webhookstap "niet kon worden overgezet" | Het log geeft de reden. Integriq is niet geïnstalleerd, of het weigerde de URL (geen http of https, of een lokaal of privéadres dat deze omgeving niet mag aanroepen), of de URL van de stap werd per tenant gekozen tijdens het draaien, of de stap stuurde een `Authorization`-header of een andere header met inloggegevens. Installeer Integriq, of stel de inloggegevens in op de bron in Integriq, en draai de upgrade daarna opnieuw. Of bouw de stap opnieuw met de bronaanroepstap van Integriq. Tot die tijd stopt de flow bij die stap. |
| Een webhook bij een statusovergang mislukt met de melding dat de run aan niemand is toegeschreven | Integriq doet een aanroep alleen namens een gebruiker, en deze overgang is door het systeem gedaan en niet door een persoon. Zet de webhook in een flow die draait als zijn eigenaar. |
| Een webhook heeft een geheim nodig | De bron die Integriq ervoor maakte, heeft er geen. Open de bron in Integriq en voeg daar de inloggegevens toe. Elke stap die die host aanroept, gebruikt ze. |
| Het upgradelog zegt om een andere reden dat een stap "niet kon worden overgezet" | Het log noemt de flow, de stap en de reden, bijvoorbeeld een sjabloon dat in een e-mail een genest zaakveld leest, of een e-mail die een opgeslagen e-mailsjabloon gebruikte. Bouw de stap opnieuw in de flow-editor. |
| Een actie `scheduleReminder` is `skipped` | Dossiq biedt geen herinneringsactie meer. Die stuurde ook nooit een herinnering: de taak die hij in de wachtrij zette, bestond niet. Het opgeslagen record blijft bewaard, maar er wordt geen flow van gemaakt. Bouw de herinnering in plaats daarvan als flow. |
| **Document genereren** zegt dat Filinq nodig is | Installeer en activeer Filinq. Dossiq maakt zelf geen documenten meer. |
| Een flow wordt opgeslagen maar draait niet | Controleer of hij zowel een triggerstap als een eindstap heeft. OpenRegister meldt een flow zonder die twee als niet uitvoerbaar. |
| Acties bij een statusovergang staan niet op deze pagina | Dat is een ander mechanisme: ze horen bij het proces van het zaaktype, niet hier. Een overgangsactie van een uitgefaseerd type (e-mail versturen, melden, veld zetten, webhook) draait nog steeds, als de stap die ervoor in de plaats kwam. Zie [Zaaktypen en processen inrichten](./01-configure-case-types.md). |

## Meer informatie

- [Zaaktypen en processen inrichten](./01-configure-case-types.md): acties bij statusovergangen, die je op het zaaktype instelt.
- [Zaakbeheer](../../Features/case-management.md): de levenscyclus van de zaak waar deze acties aan hangen.
