# Multi-tenant SaaS

Met de functie multi-tenant SaaS bedient Dossiq meerdere organisaties vanuit één Nextcloud-installatie.

## Overzicht

Voor SaaS-installaties moet Dossiq meerdere tenant-organisaties ondersteunen. Elke tenant heeft eigen zaakgegevens, een eigen configuratie en eigen toegangsrechten voor gebruikers.

## Geplande functies

- **Scheiding van tenants**: strikte scheiding van gegevens tussen tenants.
- **Configuratie per tenant**: elke tenant kan eigen zaaktypen, workflows en instellingen hebben.
- **Tenants toevoegen**: een eenvoudig proces om nieuwe tenant-organisaties toe te voegen.
- **Gedeelde infrastructuur**: alle tenants delen dezelfde Nextcloud-installatie en dezelfde installatie van Dossiq.
- **Huisstijl per tenant**: ondersteuning voor thematokens van NL Design System per tenant.
- **Gebruik meten**: houd het gebruik van middelen per tenant bij voor facturering.
- **Beheerdersrol per tenant**: een aparte beheerdersrol voor beheer op tenantniveau.
- **Delen tussen tenants**: optioneel, gecontroleerd delen tussen tenants voor zaakbehandeling over organisaties heen.

## Aanpak van de bouw

Multi-tenancy werkt via de scheiding op registerniveau van OpenRegister. Elke tenant krijgt een eigen register met eigen schema's en objecten.

## Status

Deze functie is beschreven in de spec `openspec/specs/multi-tenant-saas/spec.md` en staat gepland voor later.
