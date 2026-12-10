---
id: support-note
title: De steunmelding
sidebar_position: 6
description: Hoe je de melding "Support Dossiq" uitzet die voor elke gebruiker één keer opent, voor een demo of een organisatie die hem niet wil.
---

# De steunmelding

Als een gebruiker de welkomstrondleiding achter de rug heeft, opent Dossiq bij de volgende keer laden een korte melding van de makers: "Support Dossiq". Daarin kun je een review achterlaten, een functie aanvragen of doneren. De melding opent één keer per gebruiker.

Voor een demonstratie, of voor een organisatie die liever niet heeft dat medewerkers hem zien, kan een beheerder hem voor iedereen uitzetten:

```bash
occ config:app:set dossiq show_support_note --value=false
```

Zet hem weer aan door de waarde op `true` te zetten of de sleutel te verwijderen:

```bash
occ config:app:delete dossiq show_support_note
```

`false`, `0`, `no` en `off` zetten de melding uit. Elke andere waarde, en ook geen waarde, laat hem aan. De instelling werkt vanaf de volgende keer dat de pagina laadt en heeft geen invloed op de rondleiding.
