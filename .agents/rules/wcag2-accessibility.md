---
description: Référentiel détaillé des Règles pour l’accessibilité des contenus Web (WCAG) 2 (2.1 / 2.2 Niveau AA) pour les templates Twig, formulaires Symfony, JS/Stimulus et PDF
---

# Règles d’Accessibilité Web — WCAG 2 (Niveau AA)

Toute création ou modification d’interface utilisateur (`templates/**/*.html.twig`, `src/Form/**/*.php`, `assets/**/*`, gabarits PDF) doit se conformer aux **Règles pour l’accessibilité des contenus Web (WCAG) 2.1 / 2.2 de niveau A et AA**.

---

## 1. Perceptible (`Perceivable`)

### 1.1 Équivalents textuels (Critère 1.1.1)
- **Images informatives** (`<img>`, logos officiels, QR Codes) : fournir un `alt` décrivant la fonction ou l’information transmise (ex. `alt="QR Code de vérification officielle de l’arrêté {{ arrete.numeroArrete }}"`).
- **Icônes décoratives** (Bootstrap Icons `<i class="bi ...">`) : ajouter systématiquement `aria-hidden="true"`.
- **Boutons / liens icônes seuls** : fournir obligatoirement un nom accessible via `aria-label="..."` contextualisé (ex. `aria-label="Supprimer le pays {{ pays.nomFrFr }}"`) ou `<span class="visually-hidden">...</span>`. L’attribut `title` seul ne suffit pas.

### 1.2 Structure sémantique et relations (Critères 1.3.1, 1.3.2, 1.3.5)
- **Landmarks HTML5** : structurer les pages avec `<header>`, `<nav aria-label="Navigation principale">`, `<main id="main-content">`, `<footer>`. En présence de plusieurs `<nav>` (menu principal, fil d’Ariane, pagination), différencier chacun par un `aria-label` unique.
- **Hiérarchie des titres** : un seul `<h1>` par page décrivant le sujet principal ; enchaîner `<h2>`, `<h3>`, `<h4>` sans sauter de niveau. Utiliser les classes CSS Bootstrap (`.h3`, `.h5`, `.fs-4`) pour ajuster l’apparence visuelle sans fausser la sémantique.
- **Tableaux de données** :
  - Inclure un `<caption>` (visible ou `.visually-hidden`) ou `aria-label` décrivant l’objet du tableau.
  - Utiliser `<thead>`, `<tbody>` et `<th scope="col">` (ainsi que `<th scope="row">` lorsque la première colonne identifie la ligne).
  - Ne pas utiliser `<table>` pour la mise en page Web (exception : gabarits `mPDF` où `role="presentation"` doit alors être ajouté).
- **Finalité des champs (`autocomplete`)** : renseigner `autocomplete` sur les champs personnels du candidat ou de l’utilisateur (`family-name`, `given-name`, `bday`, `email`, `username`, `current-password`, `new-password`, `one-time-code`).

### 1.3 Couleurs, contrastes et adaptation visuelle (Critères 1.4.1, 1.4.3, 1.4.4, 1.4.10, 1.4.11, 1.4.12)
- **Indépendance à la couleur** : aucun statut métier (brouillon, soumis, en analyse, approuvé, rejeté), champ requis ou erreur ne doit reposer uniquement sur la couleur ; associer systématiquement un libellé textuel clair.
- **Ratios de contraste (Niveau AA)** :
  - Texte standard (< 18pt / 24px, ou < 14pt / 18.66px gras) : contraste **≥ 4.5:1**.
  - Grand texte : contraste **≥ 3:1**.
  - Composants d’interface (bordures de champs de formulaire, icônes porteuses de sens, indicateurs de focus) : contraste **≥ 3:1**.
  - *Point de vigilance Bootstrap 5* : ne pas utiliser `.text-white` sur `.bg-warning` ou `.bg-info` par défaut ; privilégier `.bg-warning-subtle .text-warning-emphasis` ou `.bg-warning .text-dark`.
- **Zoom & Reflow** : garantir la lisibilité à un zoom de **200 %** et sur une largeur de **320 CSS px** sans chevauchement ni perte d’action.

---

## 2. Utilisable (`Operable`)

### 2.1 Accessibilité clavier complète (Critères 2.1.1, 2.1.2)
- Toutes les interactions doivent fonctionner exclusivement au clavier dans un ordre de tabulation logique (`tabindex="0"` uniquement si nécessaire, `tabindex` strictement positif `> 0` interdit).
- Utiliser `<a href="...">` pour naviguer vers une URL et `<button type="button|submit">` pour déclencher une action. Ne jamais attacher d’événements clic uniquement sur `<div>`, `<span>` ou `<tr>`.
- Dans les modales ou dialogues : piéger le focus à l’intérieur tant que la modale est ouverte, permettre la fermeture par `Échap` et restituer le focus au bouton déclencheur à la fermeture.

### 2.2 Navigation, évitement et repérage (Critères 2.4.1, 2.4.2, 2.4.3, 2.4.4, 2.4.6, 2.4.7)
- **Lien d’évitement (`Skip link`)** : premier élément focusable du `<body>` permettant de sauter directement à `#main-content`.
- **Titre de document (`<title>`)** : format cohérent `[Titre spécifique de la vue] — Equivalence CNEAT`. Préfixer par `Erreur : ` lorsque la page réaffiche un formulaire invalide.
- **Intitulés de liens et boutons explicites** : dans une liste ou un tableau (dossiers, diplômes, utilisateurs, pays), différencier les actions répétées par leur contexte (`aria-label="Voir le dossier {{ item.numeroDossier }}"`).
- **Focus visible** : conserver ou renforcer `:focus-visible` avec un contour net (contraste ≥ 3:1) sur tous les liens, boutons, contrôles de formulaire et onglets.
- **Taille des cibles (WCAG 2.2 — Critère 2.5.8)** : chaque zone cliquable doit mesurer au moins **24×24 CSS px** (ou disposer d’un espacement équivalent).

---

## 3. Compréhensible (`Understandable`)

### 3.1 Langue (Critères 3.1.1, 3.1.2)
- Déclarer `lang="fr"` sur la balise racine `<html>`.
- Annoter les libellés dans une autre langue (ex. colonne « Nom anglais » : `<td lang="en">{{ pays.nomEnGb }}</td>`).

### 3.2 Aide à la saisie et gestion des erreurs (Critères 3.3.1, 3.3.2, 3.3.3, 3.3.4)
- **Étiquettes visibles permanentes** : chaque champ Symfony Form doit posséder un `<label>` visible ; un `placeholder` ne remplace jamais un `<label>`.
- **Champs conditionnels** (ex. section CNI pour candidat majeur, champ Matricule pour fonctionnaire) : lorsqu’un bloc est masqué/affiché en JavaScript, synchroniser sa visibilité visuelle (`hidden` / `d-none`) afin que les champs masqués ne soient pas atteignables au clavier par erreur, et désactiver `required` côté client lorsqu’ils sont non applicables.
- **Formats attendus** : indiquer les contraintes de format dans une aide textuelle (`help` dans Symfony FormType) liée au champ par `aria-describedby` (ex. « 12 chiffres sans lettre », « PDF, JPEG ou PNG, max 10 Mo »).
- **Signalement des erreurs** :
  - Afficher en haut du formulaire une bannière d’erreur globale avec `role="alert"` listant ou signalant les champs à corriger.
  - Sur chaque champ invalide : poser `aria-invalid="true"` et lier le message d’erreur explicite via `aria-describedby`.
- **Prévention des erreurs administratives et juridiques** : toute transition sensible (`submit`, `approve`, `reject`, `ask_modification`) ou suppression définitive doit offrir une confirmation explicite ou une validation OTP réversible avant engagement.

---

## 4. Robuste (`Robust`) & Documents PDF

### 4.1 Composants ARIA et messages d’état (Critères 4.1.2, 4.1.3)
- **Navigation et pagination** : marquer l’élément actif avec `aria-current="page"`.
- **Onglets (ex. Tableau de bord Commission)** : respecter le motif ARIA Tabs (`role="tablist"`, `role="tab"`, `aria-selected="true|false"`, `aria-controls`, `role="tabpanel"`, `aria-labelledby`).
- **Messages Flash (`templates/partials/_flash.html.twig`)** :
  - Succès / info (`success`, `info`) : `role="status"` et `aria-live="polite"`.
  - Erreur / alerte (`danger`, `warning`) : `role="alert"` et `aria-live="assertive"`.
  - Bouton de fermeture des alertes : `aria-label="Fermer le message"`.

### 4.2 Accessibilité des documents PDF générés (`Arrêtés CNEAT`)
- Toujours définir `<html lang="fr">`, `<title>` et `$mpdf->SetTitle(...)`.
- Utiliser une hiérarchie logique (`<h1>`, `<p>`), des en-têtes `<th scope="col">` sur le tableau de classement administratif, `role="presentation"` sur les tables purement visuelles d’en-tête/pied de page, et un `alt` descriptif sur les armoiries et le QR Code.
