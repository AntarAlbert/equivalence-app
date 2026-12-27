# Guide de Style & Design System — Equivalence App (CNEAT)

> **Référentiel officiel harmonisé (`STYLE_GUIDE.md`)**  
> Source unique de vérité CSS : `assets/styles/app.css`, servie via **Symfony AssetMapper** (`{{ asset('styles/app.css') }}`) dans `templates/base.html.twig` par-dessus **Bootstrap `5.3.3`** et **Bootstrap Icons `1.11.3`**.  
> **Zéro bloc `<style>` local** dans les gabarits Web (`templates/` hors documents autonomes `templates/pdf/*.html.twig` dédiés à `mPDF` `PDF/A-3b`) et **zéro style statique en dur `style="..."`**.

---

## 1. Typographie

### 1.1. Polices utilisées (`font-family`)

| Famille CSS | Source | Graisses | Usage & portée |
| :--- | :--- | :--- | :--- |
| `'Inter', system-ui, -apple-system, "Segoe UI", Roboto, sans-serif` | Google Fonts (`ASSET_FONT_INTER_URL`) + pile système | `300`, `400`, `500`, `600`, `700`, `800` | `--bs-font-sans-serif` / `--bs-body-font-family` dans `assets/styles/app.css` — 100 % des vues Web, y compris `.login-title` |
| `bootstrap-icons` | CDN (`ASSET_BOOTSTRAP_ICONS_URL`, `1.11.3`) | Vectorielle | `<i class="bi bi-*">` + chevron `.submenu-toggle::after` (`\F285`) |
| `--bs-font-monospace` (`SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace`) | Polices système locales | `400`, `600` | `.font-monospace`, `<code>` : empreintes `SHA-256`, numéros CNI, journaux système (`templates/admin/logs.html.twig`) |
| `dejavusans, sans-serif` | Police TTF locale embarquée par `mPDF` | `400`, `700` | Arrêtés officiels `PDF/A-3b` (`ArreteGenerator.php`, `templates/pdf/arrete.html.twig`, `templates/pdf/arrete_document.html.twig`) |

### 1.2. Échelle typographique Web & PDF (`1rem = 16px`)

| Élément | Sélecteur / Classes | Taille (`px` / `rem`) | Graisse (`font-weight`) | Hauteur de ligne (`line-height`) | Couleur |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **`body` (Web)** | `body` | `1rem` (`16px`) | `400` | `1.5` | `#111827` (`var(--text)`) |
| **`h1` — Tableaux & listes** | `<h1 class="h2 fw-bold text-primary">` | `2rem` (`32px`) | `700` | `1.2` | `#1d4ed8` (`var(--primary)`) |
| **`h1` — Formulaires & fiches** | `<h1 class="h3 fw-bold text-primary">` | `1.75rem` (`28px`) | `700` | `1.2` | `#1d4ed8` (`var(--primary)`) |
| **`h1` — Connexion & Auth** | `.login-title` / `<h1 class="h3 fw-bold">` | `1.6rem` (`25.6px`) / `1.75rem` (`28px`) | `700` | `1.2` | `#111827` (`var(--text)`) |
| **`h2` — En-tête de carte / section** | `<h2 class="h5 fw-bold">` / `<h2 class="h6 fw-bold">` | `1.25rem` (`20px`) / `1rem` (`16px`) | `700` | `1.2` | `#111827` (ou `#ffffff` sur `.bg-primary`) |
| **`h3` — Sous-section** | `<h3 class="h6 fw-bold">` | `1rem` (`16px`) | `700` | `1.2` | `#111827` |
| **Compteurs KPI** | `.display-5.fw-bold` / `.display-6.fw-bold` / `.fs-2.fw-bold` | `3rem` (`48px`) / `2.5rem` (`40px`) / `2rem` (`32px`) | `700` | `1.2` | `#111827`, `#1d4ed8`, `#15803d`, `#b91c1c`, `#b45309`, `#0369a1` |
| **Tableau (`table` — `th` / `td`)** | `.table thead.table-light th` / `.table td` | `0.875rem` (`14px` `.small`) à `1rem` (`16px`) | `600`–`700` (`th`) / `400` (`td`) | `1.5` | `#111827` (`#4b5563` si `.text-muted`) |
| **Badge (`badge`)** | `.badge` / `.badge.rounded-pill` | `0.75em` (`12px`) | `700` | `1` | `#ffffff`, `#111827` (`.bg-warning`), `#082f49` (`.bg-info`), ou `*-emphasis` sur `.bg-*-subtle` |
| **Bouton (`btn`)** | `.btn` / `.btn-sm` / `.btn-lg` / `.btn-login` | `1rem` (`16px`) / `0.875rem` (`14px`) / `1.25rem` (`20px`) / `0.95rem` (`15.2px`) | `400`, `600` ou `700` | `1.5` | `#ffffff` (pleins), `#111827` (`.btn-warning`), `#082f49` (`.btn-info`) |
| **Label de formulaire** | `.form-label.fw-semibold` | `1rem` (`16px`) | `600` | `1.5` | `#111827` (`var(--text)`) |
| **Petit texte & utilitaires** | `small`, `.small`, `.form-text`, `.fs-xs` (`.smaller`), `.fs-2xs` (`.brand-subtitle`) | `0.875rem` (`14px`), `0.75rem` (`12px`), `0.72rem` (`11.52px`) | `400` (`800` uppercase sur `.sidebar-section`) | `1.5` | `#4b5563` (`var(--text-muted)`) |
| **Champ OTP** | `.otp-input` | `1.5rem` (`24px`), `letter-spacing: 5px` | `400` | `1.5` | `#111827` |
| **Arrêté officiel PDF (`PDF/A-3b`)** | `templates/pdf/*.html.twig` | Corps `10.5px` / Titre `11.5px` / Tableau `10px` / Scellé `8.5px` / URL `7.5px` | `400` / `700` | `1.25` | `#000000` |

---

## 2. Palette de couleurs unifiée (`:root` ↔ `--bs-*`, WCAG 2 AA)

Toutes les variables métier `:root` de `assets/styles/app.css` sont synchronisées avec les variables Bootstrap 5.3 (`--bs-primary`, `--bs-success`, `--bs-danger`, `--bs-body-*`, `--bs-btn-*`) et respectent les seuils de contraste **WCAG 1.4.3 (≥ 4.5:1)** et **WCAG 1.4.11 (≥ 3:1)**.

| Rôle | Variable `:root` / Classe Bootstrap | Valeur exacte | Contraste & utilisation |
| :--- | :--- | :--- | :--- |
| **Primaire** | `--primary` / `--bs-primary` / `.btn-primary` / `.text-primary` / `.bg-primary` | `#1d4ed8` (`rgb: 29, 78, 216`) | **6.70:1** sur `#ffffff` — Marque CNEAT, titres `h1.text-primary`, boutons primaires, liens, contour `:focus-visible`, `.timeline-dot` actif |
| **Primaire foncé / actif** | `--primary-dark` / `--primary-darker` | `#1e40af` / `#1e3a8a` | **8.72:1** et **10.36:1** sur `#ffffff` — Dégradé `.brand-icon`, `.auth-brand-icon`, `.sidebar .nav-link.active`, `.skip-link`, états `:hover` / `:active` |
| **Fond applicatif** | `--bg` / `--bs-body-bg` | `#f4f7fb` | Fond général `body` et fond radial des écrans `.layout-auth` |
| **Surfaces** | `--surface` / `--surface-subtle` | `#ffffff` / `#f8fafc` | Cartes `.card`, `.sidebar`, `.auth-card` (`#ffffff`) ; sous-cartes `.info-card` et `.doc-icon` (`#f8fafc`) |
| **Bordures** | `--border` / `--border-subtle` / `--border-input` | `#cbd5e1` / `#e2e8f0` / `#64748b` | Structure topbar/sidebar (`#cbd5e1`), encadrés internes (`#e2e8f0`), champs `.form-control` / `.form-select` / `.form-check-input` (`#64748b`, contraste ≥ **3:1**) |
| **Texte principal & navigation** | `--text` (`--bs-body-color`) / `--text-nav` | `#111827` / `#374151` | Texte principal (**17.7:1** sur blanc) et liens latéraux inactifs (**10.3:1** sur blanc) |
| **Texte secondaire / muet** | `--text-muted` / `.text-muted`, `.text-secondary`, `.info-label` | `#4b5563` | **≥ 7.0:1** sur `#ffffff`, `#f8fafc` et `#f4f7fb` |
| **Succès** | `--success` / `--bs-success` / `.btn-success` / `.bg-success` / `.text-success` | `#15803d` (hover `#166534`) | **5.02:1** avec texte `#ffffff` — Statut `approved`, scellement PAdES, validations |
| **Erreur / Danger** | `--danger` / `--bs-danger` / `.btn-danger` / `.bg-danger` / `.text-danger` | `#b91c1c` (hover `#991b1b`) | **6.47:1** avec texte `#ffffff` — Statut `rejected`, suppressions, erreurs et astérisques `*` |
| **Alerte / Avertissement** | `--warning` (`.text-warning`) / `--warning-bg` (`.badge.bg-warning`, `.btn-warning`) | Texte/icône `#b45309` (**5.02:1** sur blanc) ; Fond `#fbbf24` + Bordure `#f59e0b` + Texte `#111827` (**11.1:1**) | Statuts `in_review` & `pending`, KPI, bannière `.session-timeout-banner` ; badges subtils en `.bg-warning-subtle.text-warning-emphasis` |
| **Information** | `--info` (`.text-info`) / `--info-bg` (`.badge.bg-info`, `.btn-info`) | Texte/icône `#0369a1` (**5.93:1** sur blanc) ; Fond `#38bdf8` + Bordure `#0284c7` + Texte `#082f49` (**9.2:1**) | Statut `submitted`, compteurs KPI ; badges/pastilles subtils en `.bg-info-subtle.text-info-emphasis` |
| **PDF Officiel (`PDF/A-3b`)** | `templates/pdf/arrete*.html.twig` | `#000000`, `#f4f4f4`, `#444444` | Arrêtés officiels imprimables / scellés PAdES |

---

## 3. Cartographie des composants & conventions de mise en page

1. **Coquille applicative (`templates/base.html.twig`)** :
   - `<a class="visually-hidden-focusable skip-link" href="#main-content">` (WCAG 2.4.1).
   - `<header><nav class="navbar topbar px-4">` fixe (`74px`), `<aside class="sidebar">` fixe (`290px`, tiroir mobile `< 991px` avec `.sidebar-overlay`).
   - `<main id="main-content" class="main-content">` occupant **100 % de la largeur droite disponible** (`.main-content > .container-fluid { max-width: 100%; width: 100%; }`).
2. **Écrans d’authentification plein écran (`{% block body_class %}layout-auth{% endblock %}`)** :
   - Activé sur `templates/security/{login,register,forgot_password,reset_password}.html.twig`.
   - Masque automatiquement `.topbar` et `.sidebar` via `body.layout-auth` dans `assets/styles/app.css` et centre `.login-card` (`440px`), `.auth-card` (`480px`) ou `.register-card` (`560px`) avec `.auth-brand-icon` (`56×56px`).
3. **Conteneurs d’icônes normalisés (`assets/styles/app.css`)** :
   - `.icon-box-xs` (`34×34px`), `.icon-sm` / `.doc-icon` (`42×42px`, rayon `12px`), `.icon-small` (`46×46px`, cercle), `.icon-box-md` (`48×48px`), `.icon-box-lg` (`52×52px`), `.icon-circle` (`58×58px`, cercle), `.icon-wrapper` (`70×70px`, rayon `20px`).
   - Toujours poser `aria-hidden="true"` sur les icônes décoratives `<i class="bi ...">` et `aria-label="..."` contextualisé sur les boutons icônes seuls.
4. **Cartes, Tableaux, Formulaires & Alertes** :
   - Cartes : `card border-0 shadow-sm rounded-4`.
   - Tableaux : `.table-responsive` > `table.table.table-hover.align-middle.mb-0` avec `<caption class="visually-hidden">`, `<thead class="table-light">`, `<th scope="col|row">`, classes de colonnes `.col-w-130` / `.col-w-35pct` et barres `.progress.progress-sm`.
   - Formulaires : thème unique `templates/form/wcag_bootstrap_5_layout.html.twig` (`aria-invalid="true"`, `aria-describedby`, astérisque `*`, bordure `--border-input` `#64748b`).
   - Session & notifications : `templates/partials/_flash.html.twig` (`role="alert"` vs `role="status"`) et `.session-timeout-banner` dans `templates/partials/_session_timeout.html.twig`.

---

## 4. Règles anti-régression CSS

- **Aucun `<style>` dans les templates Web** : ajouter tout nouveau composant ou utilitaire réutilisable dans `assets/styles/app.css` en utilisant exclusivement les variables `:root` (`var(--primary)`, `var(--border)`, `var(--text-muted)`, `var(--radius-*)`).
- **Aucun `style="..."` statique** : seul un style calculé dynamiquement par les données (ex. `style="width: {{ pct }}%;"` d’une barre de progression dans `templates/admin/statistics.html.twig:100`) est toléré côté Web ; les gabarits `templates/pdf/*.html.twig` conservent leurs styles propres pour l’autonomie `mPDF` `PDF/A-3b`.
- **Badges subtils Bootstrap 5.3** : toujours associer `.bg-warning-subtle` à `.text-warning-emphasis` (et `.bg-info-subtle` à `.text-info-emphasis`, `.bg-success-subtle` à `.text-success-emphasis`) afin de garantir un contraste ≥ `4.5:1`.
