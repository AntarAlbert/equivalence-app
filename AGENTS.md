---
description: Règles, conventions techniques (Symfony 7.4, Sécurité, PDF/A-3b & PAdES, WCAG 2 AA) et méthode structurée anti-régression du projet Equivalence App
---

# Conventions et Règles du Projet — Equivalence App (CNEAT)

Ce fichier définit les conventions techniques, de sécurité, de conformité documentaire et d’accessibilité Web (**WCAG 2 Niveau AA**) obligatoires pour toute modification du projet.

---

## 1. Architecture & Standards PHP / Symfony 7.4

- **Typage strict** : Toujours déclarer `declare(strict_types=1);` en tête de tout nouveau fichier ou fichier modifié dans `src/` et `tests/`.
- **Encodage UTF-8** : Toujours utiliser les fonctions multibytes (`mb_strtoupper(..., 'UTF-8')`, `mb_strtolower(..., 'UTF-8')`, `mb_substr`) — jamais `strtoupper()` / `strtolower()` sur des chaînes saisies (noms, prénoms, établissements, pays).
- **Injection de dépendances** : Privilégier l’injection par constructeur avec propriétés `private readonly`. Ne pas appeler `in_array('ROLE_...', $user->getRoles())` dans les Voters ou contrôleurs : injecter `Symfony\Bundle\SecurityBundle\Security` et utiliser `$this->security->isGranted('ROLE_...')` afin de respecter la hiérarchie des rôles (`security.yaml`).
- **Requêtes Doctrine & Pagination** :
  - **Zéro SQL plat dans les contrôleurs ou services (`AI_CONTEXT.md`)** : Interdiction absolue d’écrire du SQL brut (`createNativeQuery`, `executeQuery`, concaténation SQL, `PDO`) ni même de construire des `createQueryBuilder()` à la volée dans `src/Controller/` ou `src/Service/` — toute requête doit être encapsulée dans une méthode dédiée de `src/Repository/*Repository.php` avec `setParameter()` (exception SQL natif MySQL 8 uniquement dans un `Repository`, préparée `:param` et justifiée).
  - **Zéro valeur codée en dur (`AI_CONTEXT.md`)** : Variables d’environnement/chemins `.p12`/URLs via `.env` (`#[Autowire(env: '...')]` / `services.yaml`) ; statuts, rôles, codes métier et délais via **Backed Enums PHP 8.3** (`src/Enum/`) ou constantes de classe ; routes Twig exclusivement via `path('nom_de_la_route')` / `url('...')`. Rappeler brièvement ces règles lors des tâches sensibles.
  - Utiliser `$repository->count([...])` ou `SELECT COUNT(...)` plutôt que `count($repository->findAll())`.
  - Ne jamais inclure un `addSelect()` sur une relation `OneToMany` dans une requête paginée par `KnpPaginator` sans requête enveloppée.
  - Valider systématiquement les mappings avec `php bin/console doctrine:schema:validate --skip-sync`.

---

## 2. Sécurité & Protection des Données Personnelles (PII)

- **Secrets** : Ne jamais commiter d’identifiants SMTP, clés privées (`.p12`, `.key`) ou secrets en clair dans `.env`. Les secrets réels vont exclusivement dans `.env.local` ou le coffre Symfony Secrets.
- **Pièces justificatives (CNI, diplômes, relevés)** : Stockage obligatoire **hors de `public/`** (`var/uploads/documents/`) et accès exclusivement via `DocumentController` protégé par `EquivalenceVoter::VIEW`.
- **CSRF & Workflows** :
  - Toute action mutative (`POST`, `DELETE`, transition de workflow) doit passer par un `FormType` Symfony avec protection CSRF active ou vérifier `$this->isCsrfTokenValid(...)`.
  - Les transitions de `equivalence_state_machine` et `diplome_validation` doivent conserver leurs gardes (`guard`) dans `config/packages/workflow.yaml` et être vérifiées via `$workflow->can(...)` avant exécution.

---

## 3. Conformité Légale des Arrêtés PDF (Madagascar — Loi n° 2014-025)

- **Archivage pérenne (`PDF/A-3b`, ISO 19005-3)** : Les arrêtés PDF sont générés via `ArreteGenerator` (`mPDF` avec `PDFA => true`, `PDFAversion => '3-B'`, police `DejaVu Sans` embarquée et profil ICC `sRGB`).
- **Valeur probante (`PAdES-B-B`)** : Tout arrêté officiel est scellé par mise à jour incrémentale ISO 32000-1 via `PadesPdfSealer` (`ETSI.CAdES.detached`, SHA-256), archivé dans `var/storage/arretes/` avec son empreinte `pdfSha256` et doté d’un **QR Code** vérifiable publiquement sur `/verifier-arrete/{token}`.

---

## 4. Accessibilité Numérique — Règles WCAG 2 (WCAG 2.1 / 2.2 Niveau AA)

Toute interface Twig, composant Bootstrap 5, formulaire Symfony, contrôleur Stimulus/Turbo et gabarit PDF doit respecter les **Règles pour l’accessibilité des contenus Web (WCAG) 2 au niveau AA** (principes **Perceptible, Utilisable, Compréhensible, Robuste**). Le référentiel détaillé se trouve dans `.agents/rules/wcag2-accessibility.md`.

### Règles essentielles à appliquer systématiquement

1. **Langue et titres de page (WCAG 2.4.2, 3.1.1, 3.1.2)** :
   - `<html lang="fr">` obligatoire sur toutes les vues Web et PDF ; attribut `lang="en"` (ou code ISO approprié) sur les passages en langue étrangère (ex. `nomEnGb`).
   - `{% block title %}` unique, explicite et contextualisé sur chaque page (préfixé par `Erreur : ` lorsqu’un formulaire soumis est invalide).
2. **Structure sémantique, Landmarks et Tableaux (WCAG 1.3.1, 2.4.1)** :
   - Inclure un lien d’évitement (`<a class="visually-hidden-focusable" href="#main-content">Aller au contenu principal</a>`) et structurer chaque page avec `<header>`, `<nav aria-label="...">`, `<main id="main-content">`, `<footer>`.
   - Un seul `<h1>` par page et hiérarchie de titres séquentielle (`<h1>` → `<h2>` → `<h3>`) sans saut de niveau.
   - Tableaux de données : `<caption>` (ou `aria-label`), `<thead>` et `<th scope="col">` / `<th scope="row">`.
3. **Alternatives textuelles et boutons icônes (WCAG 1.1.1, 2.4.4, 4.1.2)** :
   - Attribut `alt` pertinent sur chaque `<img>` (`alt=""` si décorative).
   - Ajouter `aria-hidden="true"` sur toutes les icônes décoratives (`<i class="bi ...">`).
   - Tout bouton ou lien ne contenant qu’une icône (ex. voir, modifier, supprimer) **doit** posséder un nom accessible explicite et contextualisé (`aria-label="Modifier le dossier {{ item.numeroDossier }}"` ou `<span class="visually-hidden">...</span>`), jamais un simple `title`.
4. **Couleurs, contrastes et responsive (WCAG 1.4.1, 1.4.3, 1.4.10, 1.4.11)** :
   - Ne jamais transmettre un statut (`draft`, `approved`, `rejected`) ou une erreur uniquement par la couleur : toujours afficher un texte explicite.
   - Contraste minimal de **4.5:1** pour le texte normal et **3:1** pour les grands textes et composants UI (éviter `.text-white` sur `.bg-warning` ou `.bg-info` sans contraste vérifié ; préférer `.text-dark` ou `.bg-*-subtle .text-*-emphasis`).
   - Support du zoom navigateur à **200 %** et largeur `320px` sans perte d’information.
5. **Navigation clavier et focus visible (WCAG 2.1.1, 2.1.2, 2.4.7, 2.5.8)** :
   - Utiliser exclusivement des éléments natifs interactifs (`<button>`, `<a href>`) — jamais `<div onclick>` ou `<span onclick>`.
   - Ne jamais masquer le contour de focus (`outline: none` interdit sans style `:focus-visible` contrasté ≥ 3:1). Cibles cliquables d’au moins **24×24 CSS px**.
6. **Formulaires accessibles et gestion des erreurs (WCAG 1.3.5, 3.3.1, 3.3.2, 3.3.3, 3.3.4)** :
   - Chaque champ de formulaire Symfony doit avoir un `<label for="...">` visible, un attribut `autocomplete` adapté aux données personnelles (`family-name`, `given-name`, `bday`, `email`, `one-time-code`) et des instructions de format reliées par `aria-describedby`.
   - Indiquer explicitement les champs obligatoires, poser `aria-invalid="true"` sur les champs en erreur et relier leurs messages d’erreur via `aria-describedby`.
   - Maintenir une étape de confirmation ou de vérification explicite avant toute action juridique irréversible (approbation, rejet, suppression).
7. **Messages d’état dynamiques (WCAG 4.1.3)** :
   - Messages flash d’information/succès : `role="status"` (`aria-live="polite"`).
   - Alertes d’erreur bloquantes : `role="alert"` (`aria-live="assertive"`).
8. **Mise en page pleine largeur de l’espace contenu (`.main-content`)** :
   - Toutes les routes rendues dans la zone droite `<main id="main-content" class="main-content">` (hors pages d’authentification plein écran `/login`, `/register` et gabarits `templates/pdf/*`) doivent occuper **100 % de la largeur disponible** (`container-fluid`, sans colonnes centrées restrictives ni `max-width` fixe).

---

## 5. Méthode Structurée de Signalement, d’Audit & d’Anti-Régression

Afin de minimiser les allers-retours et d’éliminer les régressions (référentiel complet dans `.agents/rules/structured-qa-method.md`) :

1. **Formalisme obligatoire des fiches (`Fiche NN`)** pour tout audit, bug ou retour de recette :
   - **Écran / rôle :** Route / URL / template concerné, et rôle connecté (`PUBLIC_ACCESS`, `ROLE_CANDIDAT`, `ROLE_ETABLISSEMENT`, `ROLE_AGENT`, `ROLE_COMMISSION`, `ROLE_ADMIN`, `ROLE_SUPER_ADMIN`).
   - **Constat :** Comportement actuel factuel (capture d’écran, n° de dossier, n° d’arrêté / OV, statut du workflow, message ou erreur observée).
   - **Attendu :** Comportement cible précis (règle métier, action autorisée/bloquée, rendu UI, effet en base ou PDF).
2. **Analyse d’impact croisée systématique avant modification** :
   - Inspecter toute la chaîne **Route → Contrôleur → Voter / Workflow → FormType / Repository → Twig → Tests** en une seule passe.
   - Vérifier la hiérarchie des rôles (`ROLE_ADMIN` hérite de `ROLE_COMMISSION`, `ROLE_ETABLISSEMENT` et `ROLE_CANDIDAT` sans forcément avoir d’établissement rattaché ; `ROLE_ETABLISSEMENT` est séparé de `ROLE_CANDIDAT`).
   - Vérifier tous les statuts du cycle de vie (`draft`, `submitted`, `in_review`, `in_committee`, `approved`, `rejected`) : édition/suppression candidat uniquement en `draft`, PDF officiel d’arrêté uniquement en `approved`, approbation d’un diplôme conditionnée à une règle d’équivalence active.
   - Mettre à jour ou ajouter les assertions PHPUnit (`tests/`) dès qu’une règle de sécurité, de workflow ou de calcul métier évolue.

---

## 6. Vérification avant validation de tâche

Exécuter systématiquement avant de clôturer un développement :
- `php bin/console lint:yaml config --parse-tags`
- `php bin/console lint:container`
- `php bin/console lint:twig templates`
- `php bin/console doctrine:schema:validate --skip-sync`
- `php vendor/bin/phpunit`
