# Douceur

Application web de gestion pour une petite pâtisserie, construite avec [Flight PHP](https://docs.flightphp.com), PHP, SQLite et Twig.

## Prérequis

- PHP 8.2 ou plus récent (projet testé avec PHP 8.3)
- Composer
- Extensions PHP `pdo`, `pdo_sqlite` et `json` activées

Vérifie les extensions avec `php -m` et assure-toi que `PDO` et `pdo_sqlite` apparaissent.

## Installation et lancement sous Windows / PowerShell

Depuis le dossier où tu souhaites installer le projet :

```powershell
git clone https://github.com/Manohiaina-Etu/douceur.git
Set-Location douceur
composer install
if (-not (Test-Path app/config/config.php)) {
    Copy-Item app/config/config_sample.php app/config/config.php
}
php runway migrate
composer start
```

Ouvre ensuite <http://localhost:8000>. La configuration locale utilise SQLite et crée `database.sqlite` à la racine lors de la migration. Les fichiers `app/config/config.php`, `.env` et la base locale ne sont pas suivis par Git.

Pour lancer les tests et l'analyse statique :

```powershell
composer check
```

## Pages disponibles

- `/` : accueil
- `/register` et `/login` : création de compte et connexion
- L’adresse e-mail doit être vérifiée avant la première connexion ; le renvoi du lien est disponible depuis la page de connexion.
- `/forgot_password` : demande de réinitialisation du mot de passe par lien à usage unique
- `/dashboard` : accès aux utilisateurs connectés
- `/profile` : modification du profil et du mot de passe (connexion requise)
- `/management` : accès aux gestionnaires et administrateurs
- `/admin` : gestion des rôles, réservée aux administrateurs
- `/admin/journal` : journal d’audit paginé avec filtres par action, utilisateur et dates, réservé aux administrateurs
- `/customers` : liste paginée des clients (connexion requise)
- `/products` : catalogue des produits (connexion requise)
- `/categories` : catégories du catalogue (connexion requise)
- `/posts` et `/api/posts` : exemples Flight conservés dans le squelette

L'inscription attribue toujours le rôle `user`. Les rôles sont contrôlés côté serveur. Les mots de passe sont hachés et la connexion régénère l'identifiant de session. Les routes de tableau de bord, gestion et administration vérifient l'authentification et les rôles.

Depuis `/profile`, un utilisateur connecté peut modifier son nom et son adresse e-mail, ou changer son mot de passe après vérification de l'ancien. Le rôle est affiché en lecture seule et n'est jamais pris en compte lors de la mise à jour du profil.

Depuis `/customers`, un utilisateur connecté peut créer, consulter et modifier les clients. Les gestionnaires et administrateurs peuvent les archiver après confirmation; les gestionnaires peuvent les restaurer depuis `/customers/trash`. La suppression définitive dans cette corbeille est réservée à l'administrateur et bloquée si le client possède des commandes. La liste affiche dix clients par page et ignore les clients archivés.

Depuis `/products`, tout utilisateur connecté peut consulter le catalogue et les fiches produits. Les gestionnaires et administrateurs peuvent créer, modifier et archiver les produits, ainsi que gérer les catégories depuis `/categories`. Les corbeilles de produits et catégories permettent aux gestionnaires de restaurer un élément. La suppression définitive est réservée à l'administrateur et bloquée si le produit est référencé dans une commande ou si la catégorie contient encore des produits.

L'archivage d'une catégorie est refusé tant qu'elle contient des produits actifs; archivez d'abord ces produits. Une catégorie peut être restaurée avant ses produits archivés. Les catégories et produits sont protégés par les clés étrangères : aucune suppression définitive ne cascade vers les données liées.

Les migrations créent les tables métier ainsi que des données de démonstration. Après une migration réussie, tu peux créer ton propre compte à `/register`.

### Journal d’audit

La table `audit_logs` est déjà créée par les migrations SQLite et MySQL. Les événements suivants sont enregistrés :

| Action | Justification |
|---|---|
| `LOGIN_FAILED` | Repérer les tentatives de connexion échouées ; seul un motif générique est conservé, sans adresse e-mail ni mot de passe. |
| `SOFT_DELETE` | Conserver la trace des archivages de clients, produits et catégories. |
| `PERMANENT_DELETE` | Tracer les suppressions définitives, qui sont irréversibles. |
| `ROLE_CHANGED` | Identifier l’administrateur, le compte concerné et les rôles avant/après une modification de privilèges. |

Les détails sont limités à des métadonnées nécessaires ; aucun mot de passe, jeton, cookie ou identifiant de connexion n’est écrit dans le journal. Les suppressions et changements de rôle ainsi que leur entrée d’audit sont exécutés dans une même transaction.

### Historique des statuts des commandes

Chaque création de commande conserve son statut initial `draft`. Chaque changement autorisé conserve l’ancien statut, le nouveau statut, l’utilisateur ayant réalisé l’opération et la date. L’historique apparaît chronologiquement sur la page de détail de la commande.

Les transitions serveur acceptées sont :

| Statut de départ | Statut suivant | Rôle autorisé |
|---|---|---|
| `draft` | `en_attente` | Gestionnaire ou administrateur |
| `draft` | `annulee` | Créateur ou gestionnaire/administrateur |
| `en_attente` | `en_preparation` | Gestionnaire ou administrateur |
| `en_attente` | `annulee` | Gestionnaire ou administrateur |
| `en_preparation` | `prete` | Gestionnaire ou administrateur |
| `en_preparation` | `annulee` | Gestionnaire ou administrateur |
| `prete` | `livree` | Gestionnaire ou administrateur |
| `prete` | `annulee` | Gestionnaire ou administrateur |

## Configuration

La configuration locale est dans `app/config/config.php` (copiée depuis `app/config/config_sample.php`). Par défaut, la base SQLite est `database.sqlite`. Pour utiliser les variables d'environnement, copie `.env.example` vers `.env` puis adapte les valeurs ; ne committe jamais `.env` ni de secrets.

En environnement Laragon, vérifie que la version PHP utilisée par le terminal inclut `pdo_sqlite`. Si tu modifies la configuration de la base, relance `php runway migrate`.

Les demandes de réinitialisation sont simulées en développement : le lien est écrit dans `app/log/password-reset.log`. Pour les envois réels, configure `APP_PUBLIC_URL` et les paramètres `MAIL_*` dans `.env` avec un serveur SMTP. `APP_PUBLIC_URL` doit être l’origine publique absolue (HTTPS hors développement) ; ne mets jamais les identifiants SMTP dans les fichiers suivis par Git.

La vérification d’adresse et le changement d’e-mail utilisent le même transport : en développement, les liens sont écrits dans `app/log/email-verification.log` ; dans les autres environnements, ils sont envoyés par SMTP. Les demandes de vérification sont limitées à trois par compte et par type sur quinze minutes.

---

## Documentation technique du squelette Flight

Le projet conserve la structure du squelette Flight PHP afin de guider les développements : contrôleurs injectés, services partagés, vues Twig, modèles ActiveRecord et migrations Runway. Les règles détaillées se trouvent dans [AGENTS.md](AGENTS.md) et [SECURITY.md](SECURITY.md).

---

## Project structure

```
project-root/
├── README.md             # You are here (humans first)
├── AGENTS.md             # Root AI instructions (source of truth)
├── SECURITY.md           # Security policy (secrets, headers, reporting)
├── .env.example          # Documented env overlays (secrets / deploy)
├── public/index.php      # Web entry only
├── app/
│   ├── config/           # bootstrap, routes, services + AGENTS.md
│   ├── Utils/            # Config, Env, DatabaseFactory + AGENTS.md
│   ├── Controller/       # App\Controller\* + AGENTS.md
│   ├── Middleware/       # App\Middleware\* + AGENTS.md
│   ├── Model/            # App\Model\* + AGENTS.md
│   ├── commands/         # Runway CLI + AGENTS.md
│   ├── views/            # Twig + AGENTS.md
│   ├── cache/
│   └── log/
├── migrations/           # SQL + AGENTS.md
└── tests/                # PHPUnit + AGENTS.md
```

Namespaces are **`App\…`** (PascalCase folders: `Controller`, not `controllers`). Framework code stays **`flight\…`**.

---

## How you work day to day

You do not need an AI tool. The loop is:

1. **Route** — add a line in `app/config/routes.php`
2. **Controller** — class under `app/Controller/` with constructor injection
3. **View or JSON** — Twig under `app/views/`, or `$this->app->json(...)`
4. **Database (optional)** — migration in `migrations/`, model under `app/Model/`, inject `SimplePdo`

### Minimal controller

```php
namespace App\Controller;

use flight\Engine;

class HelloController
{
    private $app;

    public function __construct(Engine $app)
    {
        $this->app = $app;
    }

    public function index(): void
    {
        $this->app->render('welcome', [
            'message' => 'Hello from a controller',
        ]);
    }
}
```

```php
// app/config/routes.php
$router->get('/hello', [HelloController::class, 'index']);
```

Dice builds the controller and injects the **same** `Engine` instance used at boot (see `app/config/services.php`). That matches Flight’s dependency-injection and unit-testing guidance: prefer `$app` / injected services over the static `Flight::` facade in application classes.

### Configuration

Three layers:

1. **`.env`** — secrets and deploy overrides (`DB_PASSWORD`, `APP_ENV`, Docker)
2. **`app/config/config.php`** — structured **literal** defaults (safe for `runway config:set`)
3. **Bootstrap merge** — mapped env keys win when set (`App\Utils\Config::mergeEnv`)

| Task | Where |
|------|--------|
| Local defaults / non-secret flags | `config.php` or `php runway config:set …` |
| Secrets / production | `.env` (gitignored) |
| Read file config | `php runway config:get` |

Do **not** put `$_ENV[...]` expressions inside `config.php`. Runway rewrites that file as static PHP and would bake resolved values (including secrets) into the file.

Full env→config map: **`AGENTS.md`**.

### Useful commands

| Command | Purpose |
|---------|---------|
| `composer start` | PHP built-in server on port 8000 |
| `composer test` | PHPUnit |
| `composer analyse` | PHPStan level 8 |
| `composer check` | PHPUnit + PHPStan |
| `php runway migrate` | Apply migrations for active driver (`.sql` / `.mysql.sql`) |
| `php runway --help` | List CLI commands |
| `php runway config:get` / `config:set` | File config helpers |

Only rely on commands that actually appear in `php runway --help` for your install.

---

## Stack (this skeleton’s defaults)

| Concern | Choice | Why this default |
|---------|--------|------------------|
| Framework | [flightphp/core](https://docs.flightphp.com) (`Engine`, `SimplePdo`) | Long-term Flight APIs |
| DI | [Dice](https://docs.flightphp.com/en/v3/learn/dependency-injection-container) + Engine substitutions | Testable controllers; official DI pattern |
| Views | [Twig](https://twig.symfony.com/) | Wide ecosystem; `$app->render()` is mapped to Twig |
| Models | [ActiveRecord](https://docs.flightphp.com/awesome-plugins/active-record) | One model story |
| DB connection | [`SimplePdo`](https://docs.flightphp.com/en/v3/learn/simple-pdo) | Preferred over deprecated PdoWrapper |
| Sessions | [flightphp/session](https://docs.flightphp.com/awesome-plugins/session) | Injectable; avoid raw `$_SESSION` |
| CLI | [Runway](https://docs.flightphp.com/awesome-plugins/runway) | Migrations + scaffolding host |
| Debugger | Tracy (+ tracy-extensions in dev) | Error UX in development |

These are **deliberate product defaults for the official starter**, not the only way to use Flight. A micro app can still be a single file and `Flight::route()` — that path is documented in core docs / zip installs, not duplicated here.

---

## Flight docs ↔ this skeleton

Docs teach the **framework**. The skeleton fixes an **application shape** so copy-paste from tutorials does not fight the tree. When they differ, **prefer this repository’s layout for code you add under `app/`**, and use docs for method names, options, and plugins.

| Topic | Docs often show | This skeleton expects |
|-------|-----------------|------------------------|
| Entry / demo style | `Flight::route(...)`, sometimes one-file | `public/index.php` → bootstrap → `routes.php` + controllers |
| App handle | `Flight::…` static facade | Inject `flight\Engine $app` in controllers/middleware; bootstrap may still call `Flight::app()` |
| Controllers | Various namespaces / ad hoc classes | `App\Controller\…` → `app/Controller/` |
| Routing file | Inline in index or mixed | All HTTP routes in `app/config/routes.php` |
| Views | Built-in PHP views, Latte examples, etc. | **Twig only** under `app/views/`; `$app->render('name', $data)` |
| Database helper | Older **PdoWrapper** examples still around | **`SimplePdo`** (PdoWrapper is deprecated as of core 3.18) |
| Models | Raw SQL, or ActiveRecord in plugin docs | ActiveRecord under `App\Model\`; connection is SimplePdo |
| Config | Arrays, env snippets, register() | Literal `config.php` + `.env` overlay; inject `App\Utils\Config` |
| DI | Optional / several containers | Dice wired in `services.php` with **Engine substitutions** |
| Testing | Construct controller with `new Engine()` + mocks | Same idea; see `tests/Unit/` and the [unit testing guide](https://docs.flightphp.com/en/v3/guides/unit-testing) |

**Reading docs without fighting the skeleton**

1. Learn the API from docs (`request()`, `json()`, `route` patterns, middleware `before`, ActiveRecord methods, SimplePdo helpers).
2. Place new code in this tree (`Controller`, `Middleware`, `Model`, `views`, `routes.php`, `services.php`).
3. Prefer constructor injection over new static `Flight::` calls inside app classes.
4. If a doc example uses `Flight::db()` or `Flight::render()`, the equivalent here is usually injected `SimplePdo` / `$this->app->render()` (render is already mapped to Twig).

**Where docs and skeleton already agree**

Flight’s own [unit testing guide](https://docs.flightphp.com/en/v3/guides/unit-testing) steers away from `Flight::` globals toward `Engine` injection and DI — the same stance this skeleton takes for `app/` code. Short facade examples in learn pages remain valid for quick experiments; they are not the house style for this starter.

**Docs site updates**

Install / structure pages on docs.flightphp.com should stay in sync with this README (especially `App\` namespaces and Twig/SimplePdo defaults) whenever the skeleton ships a breaking layout change. Until then, **this README is the source of truth for create-project layout**.
