---
id: flows
title: De flows van Dossiq in gebruik nemen
sidebar_position: 6
description: Dossiq levert twee OpenRegister-flows mee. Ze komen binnen zonder eigenaar en staan uit. Neem ze één keer in gebruik, dan loopt de meegeleverde zaakreis.
---

# De flows van Dossiq in gebruik nemen

Dossiq levert twee flows mee. `Case behandeling` leidt een zaak van intake tot afsluiting. `Bezwaar advies` handelt een adviesverzoek bij een bezwaar af.

Beide komen binnen **zonder eigenaar en uitgeschakeld**. Er draait niets tot je ze in gebruik neemt. Dat is zo bedoeld, en het kost één commando.

## Doe dit na de installatie

```bash
occ dossiq:flows:adopt --user <your-admin-uid> --enable
```

Kijk eerst wat het zou doen:

```bash
occ dossiq:flows:adopt --user <your-admin-uid> --dry-run
```

Het commando is idempotent. Draai het na een upgrade opnieuw, dan meldt het wat al gedaan is.

## Waarom ze niet klaar voor gebruik binnenkomen

OpenRegister is eigenaar van de flow-engine en bepaalt hoe een meegeleverde flow binnenkomt. De regel: een flow importeren is niet hetzelfde als ermee instemmen dat hij draait.

Een flow draait namens iemand. Elke run gebruikt de inloggegevens en rechten van die persoon. Een app installeren betekent niet dat die persoon zich daarvoor aanbiedt. Daarom slaat OpenRegister de flow op zonder eigenaar en weigert hij hem uit te voeren.

Als je een flow in gebruik neemt, word je de eigenaar. Vanaf dat moment draaien de runs als jou. Daarom kan niemand dit namens jou doen.

Drie aparte vragen, drie aparte antwoorden:

| Vraag | Beantwoord door |
|----------|-------------|
| Welke graaf zou draaien? | publiceren, gebeurt bij de import |
| Met wiens identiteit draait hij? | in gebruik nemen, dit commando |
| Mag hij überhaupt draaien? | inschakelen, de vlag `--enable` |

## Zo zie je dat ze niet in gebruik zijn genomen

Draai `occ maintenance:repair`. Het eindigt met een waarschuwing die elke flow noemt die nog op jou wacht, plus het commando hierboven. `occ upgrade` en de web-updater tonen dezelfde waarschuwing.

`occ app:enable dossiq` toont niets, en dat verrast mensen. Nextcloud voert de repair-stappen op dat pad wel uit. Alleen `maintenance:repair` en `upgrade` luisteren naar wat die stappen melden. Op het docker-pad blijft de terminal daarom stil. Het log legt het wel vast:

```
Dossiq: shipped flows await adoption {"pending":2,"total":2,"command":"occ dossiq:flows:adopt --user <admin> --enable"}
```

Op een draaiende instantie toont de flowlijst de eigenaar en de schakelaar. In het log laat een flow die niet in gebruik is genomen deze regel achter, elke keer dat er een zaak wordt aangemaakt:

```
[FlowLocator] matched trigger "object.created" but was not dispatched: it has no owner
```

Er gaat niets mis. Zaken worden opgeslagen, de app werkt, en de meegeleverde zaakreis start nooit.

## Als je een andere eigenaar wilt

In gebruik nemen is nooit overnemen. Een flow die al van iemand anders is, wordt gemeld en met rust gelaten.

Wil je een flow naar een andere gebruiker verplaatsen? Vraag die gebruiker dan om het commando zelf te draaien, nadat de huidige eigenaar de flow heeft vrijgegeven in de flow-editor.

## Volgende stap

Voeg je zaakbehandelaars toe aan de groepen waaraan de flows werk toewijzen: [Groepen die Dossiq verwacht](./groups.md).
