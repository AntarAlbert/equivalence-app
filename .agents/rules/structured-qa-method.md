---
description: Méthode structurée de signalement, d’audit et de résolution anti-régression (Protocole Écran / Rôle — Constat — Attendu) pour Equivalence App
---

# Méthode Structurée — Audit, Recette & Développement Anti-Régression

Pour réduire drastiquement les allers-retours et prévenir les régressions fonctionnelles ou de sécurité, tout signalement d’anomalie, audit fonctionnel, retour sur capture d’écran ou demande d’évolution dans **Equivalence App (CNEAT)** suit ce protocole standardisé.

---

## 1. Format Standard des Fiches (« Écran / Rôle — Constat — Attendu »)

Chaque point identifié (par l’utilisateur ou lors d’un audit par l’agent) est formalisé avec ces **3 champs obligatoires** :

```markdown
#### Fiche NN — Titre court et explicite
- **Écran / rôle :** Route ou URL exacte (+ fichier Contrôleur / Twig si connu), et rôle connecté (`PUBLIC_ACCESS`, `ROLE_CANDIDAT`, `ROLE_ETABLISSEMENT`, `ROLE_AGENT`, `ROLE_COMMISSION`, `ROLE_ADMIN`, `ROLE_SUPER_ADMIN` — préciser si propriétaire du dossier ou rattaché à un établissement).
- **Constat :** Ce qui se passe réellement (capture d’écran, n° de dossier `EQ-YYYY-NNNNN`, n° d’arrêté, référence OV, statut workflow courant, message flash ou erreur HTTP).
- **Attendu :** Ce qui doit se passer exactement (règle métier, visibilité UI, garde de workflow, droit `Voter`, résultat en base ou PDF).
```

---

## 2. Protocole d’Exécution par l’Agent (Réduction des Allers-Retours)

1. **Qualification complète en une passe** :
   - Lorsqu’une capture d’écran ou un constat est fourni, inspecter immédiatement la chaîne complète (**Route → Contrôleur → Voter / Workflow → FormType / Repository → Template Twig**) avant de proposer ou d’appliquer le correctif.
   - En cas d’audit demandé, livrer une liste numérotée (`Fiche 01`, `Fiche 02`, …) directement actionnable en lot (`corrige l’ensemble` ou sélection par numéros).
   - Si une règle métier comporte une ambiguïté réelle, regrouper toutes les questions de clarification en un seul message concis avant modification.

2. **Matrice de vérification croisée Anti-Régression (avant tout commit/édition)** :
   Chaque modification doit être confrontée systématiquement aux 4 axes suivants :
   - **Axe Rôles (`config/packages/security.yaml`)** :
     - `PUBLIC_ACCESS` : `/login`, `/register`, `/verifier-arrete` uniquement.
     - `ROLE_CANDIDAT` : accès restreint à ses propres dossiers ; édition et suppression autorisées **uniquement** au statut `draft` ; OTP requis sur `submit`.
     - `ROLE_ETABLISSEMENT` : isolé de `ROLE_CANDIDAT` ; accès à `/etablissement/diplome` et `/etablissement/diplomes-obtenus` uniquement pour son établissement rattaché.
     - `ROLE_COMMISSION` : instruction complète sur `/commission/dossier/{id}` (observations, contrôle croisé des diplômés certifiés, transitions) et validation des diplômes sur `/commission/diplome/` (avec règle d’équivalence active requise avant approbation).
     - `ROLE_ADMIN` / `ROLE_SUPER_ADMIN` : hérite de `ROLE_COMMISSION`, `ROLE_ETABLISSEMENT` et `ROLE_CANDIDAT` — **ne jamais supposer** qu’un utilisateur testant `is_granted('ROLE_ETABLISSEMENT')` possède un `$user->getEtablissement()` non nul (un Admin n’a généralement pas d’établissement rattaché).
   - **Axe Statuts Workflow (`config/packages/workflow.yaml`)** :
     - Vérifier le comportement sur les 6 états d’un dossier (`draft`, `submitted`, `in_review`, `in_committee`, `approved`, `rejected`) et les 3 états d’un diplôme (`pending`, `approved`, `rejected`).
     - Interdire toute génération ou téléchargement d’arrêté PDF officiel tant que le dossier n’est pas `approved`.
   - **Axe Mise en page & Accessibilité UI (`templates/`)** :
     - Toute vue intégrée dans l’espace droit `<main id="main-content" class="main-content">` (hors écrans autonomes plein écran `/login`, `/register` et gabarits d’impression `templates/pdf/*`) doit occuper **100 % de la largeur disponible** (`container-fluid`, sans wrapper restrictif `col-xl-8` / `max-width` centré).
     - Respect strict de **WCAG 2 Niveau AA** (`.agents/rules/wcag2-accessibility.md`).
   - **Axe Données & Performance Doctrine** :
     - Pagination `KnpPaginator` obligatoire sur toutes les listes susceptibles de croître, sans jamais inclure `addSelect()` sur une relation `OneToMany`.
     - Interception propre des contraintes d’intégrité référentielle (`ForeignKeyConstraintViolationException`) sur toute action de suppression afin d’éviter toute erreur HTTP 500.

3. **Traitement groupé et Tests de non-régression** :
   - Appliquer de concert la modification métier, la sécurité (`Voter` / `CSRF` / `Workflow`), l’affichage Twig et la mise à jour des tests unitaires PHPUnit (`tests/`).
   - Exécuter systématiquement la suite complète des 5 vérifications (`lint:yaml`, `lint:container`, `lint:twig`, `doctrine:schema:validate --skip-sync`, `phpunit`) en fin de lot avant de rendre la main.
