# AI_CONTEXT.md — Référentiel Contextuel & Interdictions Explicites (Equivalence App — CNEAT)

Ce fichier constitue le référentiel de contexte technique et de règles impératives pour tout assistant IA intervenant sur **Equivalence App** (PHP 8.3, Symfony 7.4, Doctrine ORM 3.6, MySQL 8.0, API Platform 4.3, Twig 3.24, AssetMapper, mPDF `PDF/A-3b`, TCPDF/FPDI `PAdES-B-B`, WCAG 2 AA).

> **Instruction pour l’assistant IA :** Lors de toute tâche sensible (accès aux données, requêtes Doctrine, sécurité, configuration, génération PDF/scellement PAdES, ou modification de routes/templates), rappeler brièvement le respect des interdictions et alternatives obligatoires ci-dessous avant ou pendant l’implémentation.

---

## Règles de développement strictes

## Architecture & Accès aux données (Règles impératives)
- **Zéro SQL plat dans les contrôleurs ou services :** Interdiction absolue d'écrire du SQL brut (`createNativeQuery`, `executeQuery`, concaténation de chaînes SQL, `PDO`) dans `src/Controller/` ou `src/Service/`.
- **Passage obligatoire par les Repositories :** Toute requête vers la base de données doit être encapsulée dans une méthode dédiée du Repository Doctrine correspondant (`src/Repository/*Repository.php`), en utilisant `QueryBuilder` (ou DQL) avec des paramètres liés (`setParameter()`).
- **Exception technique :** Si une requête SQL native MySQL 8 est réellement indispensable (performance, CTE, fonction spécifique), elle doit rester dans le `Repository`, utiliser des requêtes préparées (`:param`), et être justifiée avant implémentation.
- **Zéro valeur codée en dur (hardcoding) :**
  - Paramètres d'environnement, URLs, identifiants, clés, chemins de certificats `.p12`, mots de passe → toujours via `.env` / variables d'environnement (`#[Autowire(env: '...')]` ou `services.yaml`).
  - Statuts, rôles, libellés techniques, codes métier, délais → toujours via des **Backed Enums PHP 8.3** (`src/Enum/`), des constantes de classe ou la configuration `services.yaml`.
  - Dans les templates Twig, ne jamais écrire de chemins en dur (`/login`, `/verify/...`) : utiliser exclusivement `path('nom_de_la_route')`.

---

## Sécurité, Conformité Légale & Qualité (Rappels complémentaires)

- **Sécurité & PII :**
  - **Interdit :** Commiter des secrets (`APP_SECRET`, DSN SMTP/SQL réels, clés `.p12`/`.secret`) dans `.env` ou stocker des pièces justificatives dans `public/`.
  - **Alternative obligatoire :** Placer les secrets locaux dans `.env.local` ou Symfony Secrets ; stocker les uploads privés dans `var/uploads/documents/` servis exclusivement via `DocumentController` protégé par `EquivalenceVoter::VIEW` et en-têtes CSP `sandbox`.
- **Signature électronique & Archivage (Loi n° 2014-025) :**
  - **Interdit :** Émettre un arrêté PDF officiel sur un dossier non `approved`, accepter un certificat X.509 hors truststore CNEAT/UGD ou basculer sur un certificat auto-signé en `APP_ENV=prod`.
  - **Alternative obligatoire :** Générer en `PDF/A-3b` (`ArreteGenerator`), sceller en `PAdES-B-B` SHA-256 (`PadesPdfSealer`), archiver dans `var/storage/arretes/` avec `pdfSha256` et jeton QR 256 bits vérifiable sur `path('public_arrete_verify', { token: ... })`.
- **Interface & Accessibilité Web :**
  - **Interdit :** Utiliser des conteneurs étroits centrés dans `.main-content`, omettre les libellés accessibles sur les boutons icônes ou ignorer les contrastes WCAG 2 AA.
  - **Alternative obligatoire :** Utiliser `container-fluid` pleine largeur sur toutes les vues connectées (`.main-content`), respecter `.agents/rules/wcag2-accessibility.md` et suivre la méthode structurée `Fiche NN : Écran / rôle — Constat — Attendu` (`.agents/rules/structured-qa-method.md`).
