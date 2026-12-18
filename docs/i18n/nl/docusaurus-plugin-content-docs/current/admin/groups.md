---
id: groups
title: Groepen die Dossiq verwacht
sidebar_position: 5
description: De Nextcloud-groepen waaraan de meegeleverde zaakflows werk toewijzen, waarom Dossiq ze bij de installatie aanmaakt en wat je doet als je gebruikersbackend dat weigert.
---

# Groepen die Dossiq verwacht

De meegeleverde zaakflow wijst de behandelaarsstap toe aan de Nextcloud-groep `behandelaars`. Dossiq maakt die groep aan bij de installatie en bij elke upgrade. Die stap is idempotent: een bestaande groep blijft zoals hij is, ook wat leden betreft.

## Wie er bij de installatie in zit

Een lege groep is niet beter dan een ontbrekende. De afrondingscontrole vraagt "is deze gebruiker lid", en een lege groep zegt voor iedereen nee. Gemeten op een verse installatie: de groep bestond, en toch kon de meegeleverde route niet worden doorlopen.

Daarom zet Dossiq je beheerders in de groep als het die aanmaakt. Dat is het enige lidmaatschap dat een installatie kan weten. Zo is de meegeleverde route vanaf dag één af te ronden.

Vervang ze door je echte behandelaars:

```bash
occ group:adduser behandelaars <user>
occ group:removeuser behandelaars admin
```

Dossiq past alleen de leden aan van een groep die het net zelf heeft aangemaakt. Een groep die je al beheert, wordt nooit veranderd.

## Als de groep ontbreekt

Zonder de groep kan niemand een stap afronden die aan die groep is toegewezen. Het afrondingssignaal wordt geweigerd met "the user who completed the task is not the assignee of the awaiting step". Dat is bewust: de controle faalt dicht in plaats van iedereen te laten antwoorden.

Sommige gebruikersbackends weigeren het aanmaken van groepen, bijvoorbeeld opstellingen met alleen LDAP. Dossiq logt dan een waarschuwing tijdens de installatie. Maak de groep aan in je backend en de flow werkt zonder verdere aanpassingen.

## Welke groepen

| Groep | Gebruikt door | Doel |
|-------|---------------|------|
| `behandelaars` | meegeleverde zaakflow, stap `task-behandelaar` | behandelaars die de inhoudelijke voorbereiding afronden |

Een test bewaakt de codekant van deze tabel: een meegeleverde flow kan geen werk toewijzen aan een groep die de installatie niet aanmaakt.
