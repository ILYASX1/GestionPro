# GestionPro — Backend Laravel (Étape 7.4)

API REST de GestionPro : gestion des clients, produits, devis, factures, paiements,
relances, notifications et statistiques du tableau de bord.

- **Framework** : Laravel 13 (PHP 8.3+)
- **Authentification** : Laravel Sanctum (tokens Bearer)
- **Base de données** : MySQL (`gestionpro`)
- **Tests** : PHPUnit sur SQLite en mémoire (jamais la base de développement)

---

## 1. Installation et exécution

```bash
cp .env.example .env        # uniquement si .env n'existe pas encore
composer install
php artisan key:generate
php artisan migrate          # migrations normales, jamais migrate:fresh
php artisan serve            # http://127.0.0.1:8000
```

Sous Windows avec XAMPP, si `php` n'est pas dans le PATH :

```bash
/c/xampp/php/php.exe artisan serve
```

> Ne jamais exécuter `migrate:fresh`, `migrate:reset` ni `db:wipe` sur la base
> de développement : les données existantes doivent être conservées.

### Tests

```bash
php artisan test
# ou
composer test
# un fichier précis
php artisan test tests/Feature/DevisConversionTest.php
```

`phpunit.xml` force `DB_CONNECTION=sqlite` et `DB_DATABASE=:memory:` : la suite
est totalement isolée de la base MySQL de développement.

---

## 2. Authentification

Toutes les routes protégées attendent l'en-tête :

```
Authorization: Bearer <token>
Accept: application/json
```

| Méthode | Endpoint | Accès | Description |
|---|---|---|---|
| POST | `/api/register-admin` | Public + `X-Admin-Setup-Key` | Crée l'unique compte administrateur (clé `ADMIN_SETUP_KEY`) |
| POST | `/api/login` | Public | Retourne l'utilisateur et un token Sanctum |
| POST | `/api/logout` | Authentifié | Supprime le token courant |
| GET | `/api/user` | Authentifié | Utilisateur courant |
| POST | `/api/register-manager` | Administrateur | Crée un compte gestionnaire |

Rôles : `administrateur` et `gestionnaire` (colonne `users.role`).
Le rôle et l'identifiant du propriétaire sont **toujours** lus depuis le token,
jamais depuis la requête.
Les endpoints publics de connexion et d'initialisation administrateur sont
limités à cinq tentatives par minute et par couple adresse IP / e-mail.

Exemple de connexion :

```bash
curl -X POST http://127.0.0.1:8000/api/login \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@example.com","password":"password123"}'
```

```json
{
  "message": "Login successful.",
  "user": { "id": 1, "name": "Admin", "email": "admin@example.com", "role": "administrateur" },
  "token": "1|xxxxxxxx"
}
```

Codes d'erreur d'authentification : `401` non authentifié, `403` rôle insuffisant
ou ressource appartenant à un autre utilisateur.

---

## 3. Ressources et règles d'accès

Chaque enregistrement est rattaché à un `user_id`. Un utilisateur ne voit et ne
modifie que ses propres données :

- accès à la ressource d'un autre utilisateur → **403** ;
- ressource inexistante → **404** ;
- données invalides → **422** avec `{ "message": ..., "errors": { ... } }`.

### 3.1 Clients — `clients`

| Méthode | Endpoint | Description |
|---|---|---|
| GET | `/api/clients` | Liste paginée |
| POST | `/api/clients` | Création |
| GET | `/api/clients/{id}` | Détail |
| PUT/PATCH | `/api/clients/{id}` | Mise à jour |
| DELETE | `/api/clients/{id}` | Suppression logique (soft delete) |
| POST | `/api/clients/{id}/restore` | Restauration |

Paramètres de liste : `search` (nom, prénom, entreprise, email, téléphone),
`per_page` (1–100, défaut 15), `sort` (`nom`, `prenom`, `entreprise`, `created_at`),
`direction` (`asc`/`desc`), `trashed` (`with`/`only`).

Champs : `nom` (requis, ≤100), `prenom` (requis, ≤100), `entreprise`, `email`,
`telephone` (≤20), `adresse`.

```json
{
  "nom": "Durand",
  "prenom": "Alice",
  "entreprise": "ACME",
  "email": "alice@example.com",
  "telephone": "0102030405",
  "adresse": "2 avenue des Tests"
}
```

### 3.2 Produits — `produits`

Mêmes routes que les clients (CRUD + `POST /api/produits/{id}/restore`).

Champs : `reference` (requis, ≤50, **unique par utilisateur**), `nom` (requis),
`description`, `marque`, `processeur`, `ram`, `stockage`, `carte_graphique`,
`taille_ecran`, `prix_unitaire` (requis, ≥0).

La contrainte SQL `UNIQUE(user_id, reference)` reste la référence : un produit
supprimé (soft delete) conserve sa référence et doit donc être restauré plutôt
que recréé avec la même référence.

### 3.3 Devis — `devis`

| Méthode | Endpoint | Description |
|---|---|---|
| GET | `/api/devis` | Liste paginée |
| POST | `/api/devis` | Création avec lignes |
| GET | `/api/devis/{id}` | Détail (client + lignes + facture éventuelle) |
| PUT/PATCH | `/api/devis/{id}` | Mise à jour (devis « En attente » uniquement) |
| DELETE | `/api/devis/{id}` | Suppression si non converti |
| PATCH | `/api/devis/{id}/status` | Changement de statut |
| POST | `/api/devis/{id}/convert` | Conversion en facture |

Filtres : `search` (numéro / nom du client), `statut`, `client_id`, `date_from`,
`date_to`, `per_page`.

Création :

```json
{
  "client_id": 1,
  "date": "2026-11-30",
  "statut": "En attente",
  "details": [
    { "produit_id": 4, "quantite": 2 },
    { "nom": "Installation", "quantite": 1, "prix_unitaire": 50 }
  ]
}
```

- `montant` n'est jamais accepté depuis le client : il est recalculé
  (`Σ prix_unitaire × quantite`, bcmath, 2 décimales).
- Pour une ligne issue du catalogue, `prix_catalogue` et les caractéristiques
  produit viennent de la base ; seul `prix_unitaire` peut être négocié.
- Un `produit_id` ou un `client_id` appartenant à un autre utilisateur est rejeté (422).

Statuts : `En attente`, `Envoyé`, `Accepté`, `Refusé`, `Annulé`, `Converti`.

Transitions autorisées via `PATCH /status` :

```
En attente → Envoyé | Refusé | Annulé
Envoyé     → Accepté | Refusé | Annulé
Accepté    → Annulé
Refusé / Annulé / Converti → (terminal)
```

`Converti` n'est jamais affectable manuellement : il est posé par la conversion.
Un devis n'est modifiable que s'il est « En attente » et sans facture.

### 3.4 Factures — `factures`

| Méthode | Endpoint | Description |
|---|---|---|
| GET | `/api/factures` | Liste paginée |
| POST | `/api/factures` | Création directe ou depuis un devis |
| GET | `/api/factures/{id}` | Détail (client, lignes, paiements, relances) |
| PUT/PATCH | `/api/factures/{id}` | Mise à jour (facture non payée, sans paiement) |
| PATCH | `/api/factures/{id}/status` | Annulation / réactivation |

Filtres : `search` (numéro, nom/prénom/entreprise du client), `statut`,
`client_id`, `date_from`, `date_to`, `per_page`.

Création directe :

```json
{
  "client_id": 1,
  "date_emission": "2026-11-30",
  "date_echeance": "2026-12-30",
  "details": [
    { "nom": "Ordinateur", "quantite": 2, "prix_unitaire": 750.25 }
  ]
}
```

La facture conserve une **photo** des informations client (`client_snapshot`) au
moment de l'émission, non modifiable a posteriori par la suite.

Conversion d'un devis (devis au statut `Accepté`, sans facture existante) :

```bash
curl -X POST http://127.0.0.1:8000/api/devis/12/convert \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"date_emission":"2026-11-30","date_echeance":"2026-12-30"}'
```

La conversion est transactionnelle (verrou pessimiste sur le devis) : elle crée
la facture (`numero` `FAC-AAAA-00001`), copie les lignes, reprend le montant du
devis et passe le devis à `Converti`. Une double conversion renvoie `422`.

La génération des numéros `DEV-AAAA-00001` et `FAC-AAAA-00001` est protégée
par un verrou nommé MySQL maintenu jusqu'à l'insertion du document ; deux
requêtes concurrentes ne peuvent donc pas réserver le même numéro. La contrainte
unique de la base reste une seconde protection. Les tests SQLite vérifient le
format et l'unicité séquentielle, mais ne peuvent pas reproduire ce verrou
multi-connexion MySQL.

Statuts facture : `En attente`, `Partiellement payée`, `Payée`, `Annulée`.

- `Partiellement payée` et `Payée` sont calculés à partir des paiements, jamais
  imposés par le client (422 sinon).
- `Annulée` est possible seulement sans paiement ; la réactivation repasse à
  `En attente`.
- Une facture n'est modifiable que si elle est `En attente` et sans paiement.

### 3.5 Paiements — `paiements`

| Méthode | Endpoint | Description |
|---|---|---|
| GET | `/api/paiements` | Liste paginée |
| POST | `/api/paiements` | Enregistrement d'un paiement |
| GET | `/api/paiements/{id}` | Détail |
| PUT/PATCH | `/api/paiements/{id}` | Mise à jour |
| DELETE | `/api/paiements/{id}` | Suppression |

Filtres : `facture_id`, `mode`, `search` (numéro de facture / client),
`date_from`, `date_to`, `per_page`.

```json
{
  "facture_id": 3,
  "montant": 400,
  "date": "2026-11-30",
  "mode": "Virement"
}
```

Modes : `Espèces`, `Virement`, `Carte bancaire`, `Chèque`.

Règles métier (transactionnelles) :

- facture appartenant à l'utilisateur et non annulée ;
- `montant` > 0 et ≤ solde restant dû (422 sinon) ;
- `date` non future ;
- après création / modification / suppression, le statut de la facture est
  recalculé : `En attente` (0 €), `Partiellement payée`, `Payée` (solde ≤ 0).

La facture expose `montant_paye` et `montant_restant` dans toutes les réponses.

### 3.6 Relances — `relances`

| Méthode | Endpoint | Description |
|---|---|---|
| GET | `/api/relances` | Liste paginée |
| POST | `/api/relances` | Création |
| GET | `/api/relances/{id}` | Détail |
| PUT/PATCH | `/api/relances/{id}` | Mise à jour |
| DELETE | `/api/relances/{id}` | Suppression |

Filtres : `facture_id`, `statut`, `per_page`.

```json
{ "facture_id": 3, "date_relance": "2026-11-30", "statut": "En attente" }
```

Statuts : `En attente`, `Envoyée`, `Traitée`, `Annulée`.

Une relance n'est créée que pour une facture possédée, non annulée et dont le
solde restant est supérieur à 0 (422 sinon).

### 3.7 Notifications — `notifications`

| Méthode | Endpoint | Description |
|---|---|---|
| GET | `/api/notifications` | Notifications de l'utilisateur (`non_lues` dans la réponse) |
| GET | `/api/notifications/{id}` | Détail |
| PATCH | `/api/notifications/{id}/read` | Marquer comme lue |
| POST | `/api/notifications/read-all` | Tout marquer comme lu |
| DELETE | `/api/notifications/{id}` | Suppression |

Filtres : `lue` (`0`/`1`), `non_lues=1`, `per_page`. Toute notification d'un
autre utilisateur renvoie 403.

Les notifications sont créées automatiquement pour chaque paiement enregistré,
pour une facture devenue intégralement payée, et par le planificateur pour les
factures proches de leur échéance (7 jours) ou en retard. Chaque événement a
une clé de déduplication stockée en base : relancer la commande ne crée pas de
doublon.

```bash
php artisan gestionpro:generate-invoice-notifications
php artisan schedule:work
```

En production, faites exécuter `php artisan schedule:run` chaque minute par le
planificateur système. La tâche est quotidienne et protégée contre les
recouvrements dans une même instance.

### 3.8 Tableau de bord — `dashboard`

`GET /api/dashboard/stats` retourne des statistiques calculées sur les données
réelles de l'utilisateur authentifié :

```json
{
  "data": {
    "total_clients": 12,
    "total_produits": 8,
    "total_devis": 15,
    "total_factures": 9,
    "total_encaisse": "4500.00",
    "total_impaye": "2750.50",
    "factures_payees": 3,
    "factures_non_payees": 4,
    "factures_partiellement_payees": 2,
    "factures_annulees": 0,
    "devis_en_attente": 5,
    "notifications_non_lues": 2,
    "recent_factures": [],
    "recent_paiements": []
  }
}
```

`total_encaisse` = somme des paiements liés aux factures non annulées ;
`total_impaye` = somme des soldes restants des factures ni annulées ni payées.

---

## 4. Format des réponses

- Liste : `{ "data": [...], "links": {...}, "meta": { "current_page": 1, ... } }`
- Détail / création : `{ "data": { ... } }`
- Suppression : `204 No Content`
- Erreur de validation : `422` + `errors`
- Non authentifié : `401` — Interdit : `403` — Introuvable : `404`

Les montants sont des chaînes décimales à 2 chiffres (`"1250.00"`) et les dates
au format `YYYY-MM-DD`.

---

## 5. Architecture

```
app/
  Http/Controllers/Api/       Contrôleurs REST (Auth, Clients, Produits, Devis,
                              Factures, Paiements, Relances, Notifications, Dashboard)
  Http/Requests/              Validation par ressource (Form Requests)
  Http/Resources/             Sérialisation JSON
  Http/Middleware/            EnsureUserHasRole (rôle:administrateur)
  Models/                     Modèles Eloquent et relations existants
  Services/                   DevisService, FactureService, PaiementService,
                              NotificationGenerationService, DashboardService,
                              NumeroService
  Support/                    Statuts (valeurs métier), Money (bcmath)
routes/api.php                Toutes les routes /api
tests/Feature/                Tests fonctionnels (80 tests, 364 assertions)
```

---

## 6. Hypothèses documentées

- Les colonnes `statut` étant des `VARCHAR(30)` sans contrainte SQL, les valeurs
  autorisées sont centralisées dans `App\Support\Statuts`.
- `devis`, `factures`, `paiements`, `relances` et `notifications` n'ont pas de
  `deleted_at` : leurs suppressions sont physiques, encadrées par les règles
  métier (facture convertie non supprimable, etc.).
- `clients` et `produits` utilisent le soft delete existant.
- La migration `add_invoice_notification_identity_to_notifications_table` ajoute
  les clés métier nécessaires à la déduplication des notifications. Elle est
  additive, préserve les notifications existantes et doit être appliquée avec
  `php artisan migrate`.
