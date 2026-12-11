# App-basis

De basis van de Dossiq-applicatie: de standaardopzet van een Nextcloud PHP-app, het Webpack/Vue 2-buildsysteem, de koppeling met OpenRegister en de eerste registerconfiguratie.

## Overzicht

De app-basis legt het technische fundament voor de Nextcloud-app Dossiq:

- **PHP-appskelet**: AppInfo, de Application-klasse, de koppeling van de DI-container
- **Vue 2-frontend**: Webpack-build, Pinia voor state management, Vue Router
- **Koppeling met OpenRegister**: de reparatiestap `ConfigurationService::importFromApp()`, `dossiq_register.json` met 12 eerste schema's
- **Patroon voor object stores**: Pinia-stores per entiteitstype, aanroepen van de OpenRegister-API vanuit de frontend
- **Integratie met Nextcloud**: instellingen in het beheerpaneel, navigatie, zijbalk

## Gearchiveerde changes

Deze functie bundelt:
- `create-dossiq-app`: eerste registratie van de app en standaardopzet
- `dossiq-app-scaffold`: buildsysteem, opzet van Webpack/Vue
- `dossiq-object-store`: basis van de Pinia-store per entiteit
- `dossiq-case-management`: basisopzet voor het aanmaken, lezen, wijzigen en verwijderen van zaken

Zie [administration.md](administration.md) en [case-management.md](case-management.md) voor de functionele details.
