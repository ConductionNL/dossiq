# Meertaligheid van het register (i18n)

De functie register-i18n maakt Dossiq meertalig, met minimaal Nederlands (nl) en Engels (en).

## Overzicht

Dossiq is een applicatie voor de Nederlandse overheid. Nederlands is daarom de hoofdtaal. Daarnaast zijn er Engelse vertalingen voor internationale gebruikers en ontwikkelaars.

## Reikwijdte

- **UI-labels**: alle onderdelen van de gebruikersinterface zijn vertaald.
- **Namen van zaaktypen**: titels en omschrijvingen van zaaktypen zijn vertaalbaar.
- **Statuslabels**: namen van statussen zijn vertaalbaar.
- **Foutmeldingen**: fout- en validatiemeldingen zijn vertaald.
- **Documentatie**: de functiedocumentatie is in meerdere talen beschikbaar.
- **E-mailsjablonen**: sjablonen voor meldingen zijn vertaalbaar.

## Implementatie

- Gebruikt de standaard i18n-infrastructuur van Nextcloud (gettext/l10n).
- Vertaalbestanden staan in de map `l10n/`.
- Vertaalbare teksten zijn gemarkeerd met `t()` in Vue-componenten en `$this->l->t()` in PHP.

## Verplichte talen

- **nl** (Nederlands): hoofdtaal voor gebruikers bij de overheid.
- **en** (Engels): verplichte tweede taal.

## Status

Deze functie is beschreven in de spec op `openspec/specs/register-i18n/spec.md` en is deels gebouwd.
