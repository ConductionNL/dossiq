# Dossiq: handleiding voor ontwikkelaars

## Branchstrategie

Dit project volgt een strikt branchmodel op basis van promotie. Code stroomt omhoog door de omgevingen, en elke branch heeft regels over welke bronbranches hij accepteert.

```
feature/* → development → beta → main
hotfix/*  → (any branch)
```

### Rollen van de branches

| Branch | Doel | Accepteert PR's van |
|--------|---------|-----------------|
| `main` | Releases die klaar zijn voor productie | `beta`, `hotfix/*` |
| `beta` | Testen en stabiliseren vóór de release | `development`, `hotfix/*` |
| `development` | Integratie van afgeronde features | `feature/*`, `hotfix/*` |
| `feature/*` | Werk aan één feature | Aangemaakt vanaf `development` |
| `hotfix/*` | Dringende fixes voor productie | Aangemaakt vanaf `main`, gemerged in elke branch |

### Stroomdiagram

```mermaid
gitGraph
    commit id: "v1.0.0"
    branch beta order: 1
    commit id: "beta-start"
    branch development order: 2
    commit id: "dev-start"
    branch feature/my-feature order: 3
    commit id: "implement"
    commit id: "tests"
    checkout development
    merge feature/my-feature id: "PR: feature → dev"
    branch feature/another order: 4
    commit id: "work"
    checkout development
    merge feature/another id: "PR: feature → dev" tag: "ready"
    checkout beta
    merge development id: "PR: dev → beta"
    checkout main
    merge beta id: "PR: beta → main" tag: "v1.1.0"
    branch hotfix/critical-fix order: 5
    commit id: "fix"
    checkout main
    merge hotfix/critical-fix id: "PR: hotfix → main" tag: "v1.1.1"
    checkout beta
    merge hotfix/critical-fix id: "PR: hotfix → beta"
    checkout development
    merge hotfix/critical-fix id: "PR: hotfix → dev"
```

### Handhaving van het branchbeleid

Een **Branch Policy Check** draait op elke PR naar `main`, `beta` en `development`. Die blokkeert automatisch PR's vanuit bronbranches die niet zijn toegestaan:

- PR naar `main` vanuit `feature/x` → **geblokkeerd**
- PR naar `main` vanuit `beta` → **toegestaan**
- PR naar `beta` vanuit `feature/x` → **geblokkeerd**
- PR naar `beta` vanuit `development` → **toegestaan**
- PR naar `development` vanuit `some-random-branch` → **geblokkeerd**
- PR naar `development` vanuit `feature/x` → **toegestaan**
- PR naar elke branch vanuit `hotfix/x` → **altijd toegestaan**

### Werken met hotfixes

Hotfixes slaan de normale promotiestroom over voor dringende problemen in productie:

1. Maak `hotfix/description` aan vanaf `main`
2. Bouw en test de fix
3. Open PR's naar `main`, `beta` **en** `development` (zodat alle branches gelijk blijven)

## Kwaliteitscontroles

Alle PR's naar `main`, `beta` en `development` moeten deze **blokkerende** controles doorstaan voordat ze worden gemerged:

| Controle | Tool | Commando |
|-------|------|---------|
| PHP Lint | `php -l` | `composer lint` |
| PHP-codeerstandaarden | PHPCS (Conduction-standaard) | `composer phpcs` |
| PHP Mess Detection | PHPMD | `composer phpmd` |
| PHP-codemetrieken | phpmetrics (ter informatie) | `composer phpmetrics` |
| ESLint + Stylelint | ESLint + Stylelint | `npm run lint && npm run stylelint` |
| Branchbeleid | GitHub Actions | Automatisch |

### Kwaliteitscontroles lokaal draaien

Draai alle controles lokaal voordat je pusht, zodat je problemen vroeg vindt:

```bash
# PHP checks
composer phpcs          # Coding standards (auto-fix: composer cs:fix)
composer phpmd          # Mess detection
composer phpmetrics     # Code metrics report

# Frontend checks
npm run lint && npm run stylelint
```

### Automatisch herstellen

PHPCS kan veel overtredingen van de codeerstandaard automatisch herstellen:

```bash
composer cs:fix         # Auto-fix what PHPCBF can handle (~60% of issues)
```

## Aan de slag

### Vereisten

- PHP 8.1+
- Composer 2.x
- Node.js 20+
- npm

### Installatie

```bash
# Install PHP dependencies
composer install

# Install frontend dependencies
npm ci

# Run the app in development mode
npm run dev
```

`npm ci` registreert de l10n-merge-driver voor je. In een clone die al geïnstalleerd is, registreer je hem met de hand:

```bash
git config merge.l10n.name 'l10n catalogue key-wise merge'
git config merge.l10n.driver 'node tools/merge-l10n.js %O %A %B %P'
```

Zonder deze driver worden `l10n/source/en.json` en `l10n/source/nl.json` regel voor regel gemerged, en conflicteert elke branch die een string toevoegt met elke andere. Zie [de pagina over de merge-driver](./l10n-merge-driver.md).

### Een nieuwe feature beginnen

```bash
# Start from development
git checkout development
git pull origin development

# Create your feature branch
git checkout -b feature/my-feature

# ... implement, commit, push ...
git push -u origin feature/my-feature

# Open a PR to development
```
