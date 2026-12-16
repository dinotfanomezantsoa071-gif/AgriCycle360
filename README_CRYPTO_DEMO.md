# AgriCycle360 - Guide de démonstration cryptographique

Ce guide permet de présenter le module cryptographique Django intégré au backend Laravel AgriCycle360.

## 1. Architecture

```text
Navigateur
    |
    v
Laravel 13 - logique métier, autorisations, interface et MySQL
    |
    | HTTP loopback + HMAC-SHA-256
    v
Django REST Framework - chiffrement, hash, signature
    |
    v
cryptography - AES-GCM, HKDF, RSA-PSS
```

Laravel reste maître des données et de la persistance. Django ne se connecte pas directement à MySQL.

## 2. Comptes de démonstration

Mot de passe commun : `password`

- Responsable Ferme A : `dinot@agricycle.test`
- Agent Ferme A : `rina@agricycle.test`
- Responsable Ferme B : `hery@agricycle.test`
- Administrateur plateforme : `admin@agricycle.test`

## 3. Démarrage depuis CMD

### Terminal 1 - service Django

```cmd
cd /d C:\DINOT_PROJET\AgriCycle360\crypto_service
.venv\Scripts\python.exe -m uvicorn crypto_service.asgi:application --host 127.0.0.1 --port 8001
```

Ne pas relancer Django si le port 8001 est déjà utilisé. Le serveur local déjà actif sur `127.0.0.1:8001` est suffisant.

### Terminal 2 - application Laravel

```cmd
cd /d C:\DINOT_PROJET\AgriCycle360
php artisan serve --host=127.0.0.1 --port=8000
```

### Terminal 3 - interface Vite

```cmd
cd /d C:\DINOT_PROJET\AgriCycle360
npm run dev
```

Ouvrir ensuite : `http://127.0.0.1:8000`

## 4. Démonstration AES-GCM

1. Se connecter avec `dinot@agricycle.test` et le mot de passe `password`.
2. Ouvrir le menu **Finances**.
3. Ajouter une transaction avec une description, par exemple :
   - Type : recette
   - Catégorie : Vente
   - Montant : `500000`
   - Date : une date valide non future
   - Description : `Paiement confidentiel client 123`
4. Retourner dans la liste des finances.
5. Vérifier que la description originale apparaît normalement dans l'interface.

### Vérification dans MySQL

Ouvrir phpMyAdmin, MySQL Workbench ou Laragon et consulter :

```sql
USE agricycle360_db;

SELECT
    id,
    description,
    description_ciphertext,
    description_nonce,
    description_key_version,
    description_algorithm,
    description_aad,
    description_sha256
FROM financial_transactions
ORDER BY id DESC
LIMIT 10;
```

Résultat attendu :

- `description` : `NULL` pour une nouvelle transaction cryptée;
- `description_ciphertext` : données chiffrées;
- `description_nonce` : nonce Base64 unique de 12 octets;
- `description_key_version` : version de clé;
- `description_algorithm` : `AES-128-GCM`;
- `description_aad` : identifiant du champ associé;
- `description_sha256` : empreinte numérique hexadécimale.

## 5. Démonstration HMAC

Dans Django, les endpoints internes exigent :

- `X-AgriCycle-Timestamp`;
- `X-AgriCycle-Request-ID`;
- `X-AgriCycle-Signature`.

Ces valeurs authentifient la requête Laravel. Une clé différente est utilisée pour chaque usage cryptographique.

Le professeur peut vérifier :

- une requête sans signature obtient `403`;
- une même requête rejouée est refusée;
- une signature modifiée est refusée;
- une requête ancienne dépassant la fenêtre de 300 secondes est refusée.

## 6. Démonstration SHA-256

SHA-256 est utilisé pour l'empreinte de la description financière. Ce n'est pas du chiffrement.

Exemple :

```text
Description originale -> SHA-256 -> description_sha256
```

Cet empreinte permet de détecter une modification du texte déchiffré par rapport à sa valeur authentifiée.

## 7. Démonstration RSA-PSS

Le module Django prépare les opérations RSA-PSS avec SHA-256.

- Clé privée : utilisée uniquement pour signer;
- Clé publique : utilisée pour vérifier;
- Les fichiers sont générés dans `crypto_service/.secrets`;
- Ils ne doivent pas être publiés dans le dépôt.

Cette fonctionnalité est prévue pour signer des rapports ou documents importants.

## 8. Lancer les tests

### Tests Laravel

```cmd
cd /d C:\DINOT_PROJET\AgriCycle360
php artisan test tests\Feature\CryptoServiceTest.php tests\Feature\CryptoMigrationCommandTest.php
```

### Tests Django/Python

```cmd
cd /d C:\DINOT_PROJET\AgriCycle360\crypto_service
.venv\Scripts\python.exe -m pytest tests\test_crypto.py tests\test_api.py -q
```

Résultat de démonstration attendu :

- tests Laravel crypto : passent;
- 12 tests Django cryptographiques : passent.

## 9. Démonstration manuelle Laravel-Django

Depuis CMD :

```cmd
cd /d C:\DINOT_PROJET\AgriCycle360
php artisan tinker
```

Dans Tinker, utiliser une seule ligne selon l'environnement :

```php
$crypto = app(App\Services\CryptoService::class);
$encrypted = $crypto->encrypt('Texte confidentiel', 'demo:1:description');
$crypto->decrypt($encrypted);
$crypto->sha256('document.pdf');
```

Cette démonstration appelle réellement le service Django. Elle ne produit pas uniquement une fausse simulation locale.

## 10. Fichiers PHP ajoutés ou reliés

- `app/Services/CryptoService.php` : client Laravel vers Django, sérialisation HMAC et appels AES-GCM/SHA-256.
- `app/Services/FinanceService.php` : création et annulation des transactions financières, intégration du chiffrement.
- `app/Models/FinancialTransaction.php` : déchiffrement automatique et vérification SHA-256 à la lecture.
- `app/Console/Commands/CryptoMigrateFinancialDescriptions.php` : migration des descriptions anciennes encore en clair.
- `app/Http/Controllers/FinanceController.php` : transmission de la description saisie au service financier.
- `app/Http/Requests/StoreFinancialTransactionRequest.php` : validation de la description.
- `config/services.php` : URL du service Django, clé HMAC et timeouts.
- `.env.example` : variables Laravel nécessaires.
- `database/migrations/2026_12_13_170155_add_crypto_fields_to_financial_transactions.php` : colonnes ciphertext, nonce, clé, algorithme, AAD et empreinte.
- `tests/Feature/CryptoServiceTest.php` : tests du client Laravel.
- `tests/Feature/CryptoMigrationCommandTest.php` : tests dry-run et migration rétroactive.

## 11. Fichiers Python ajoutés

- `crypto_service/manage.py` : gestion Django.
- `crypto_service/crypto_service/settings.py` : configuration Django et clés.
- `crypto_service/crypto_service/urls.py` : routage interne Django.
- `crypto_service/api/crypto.py` : AES-GCM, HKDF, SHA-256, HMAC, RSA-PSS.
- `crypto_service/api/serializers.py` : validation des requêtes DRF.
- `crypto_service/api/views.py` : endpoints encrypt, decrypt, hash, sign, verify.
- `crypto_service/api/permissions.py` : HMAC, timestamp et rejeu.
- `crypto_service/api/urls.py` : routes API internes.
- `crypto_service/generate_keys.py` : génération locale des clés.
- `crypto_service/tests/test_crypto.py` : tests unitaires cryptographiques.
- `crypto_service/tests/test_api.py` : tests des endpoints, HMAC et rejeu.
- `crypto_service/.env.example` : modèle de configuration Django.
- `crypto_service/requirements.txt` : dépendances Python.

## 12. Explications théoriques pour le professeur

### AES-128-GCM

AES-GCM protège simultanément la confidentialité, l'intégrité et l'authenticité du plaintext. GCM utilise un nonce de 12 octets généré aléatoirement. Le nonce ne doit jamais être réutilisé avec la même clé dérivée.

### AAD

Les AAD associent le ciphertext à un contexte authentifié, sans chiffrer cet contexte. Exemple : `financial_transaction:123:description`.

### SHA-256

SHA-256 produit une empreinte numérique. Il ne chiffre pas les données et ne remplace pas un mécanisme d'authentification.

### HKDF

HKDF dérive des sous-clés indépendantes à partir du secret maître. L'application sépare AES-GCM et les usages HMAC par contexte de dérivation.

### HMAC-SHA-256

HMAC vérifie l'intégrité et l'authenticité des échanges. Dans ce projet, il protège le canonical contenant timestamp, identifiant de requête et body.

### Protection contre le rejeu

Le timestamp limite l'âge d'une requête. L'identifiant unique est conservé pendant la fenêtre de validité pour rejeter une répétition.

### RSA-PSS

RSA-PSS utilise la clé privée pour signer le document et la clé publique pour vérifier la signature. RSA-PSS avec SHA-256 fournit une authentification numérique.

## 13. Dépannage rapide

### Port 8001 déjà utilisé

La seconde instance Django est déjà active. Ne lancez pas une nouvelle commande tant que le serveur 8001 répond.

### Django refuse une requête

Vérifier :

- `crypto_service/.env` existe;
- `CRYPTO_MASTER_KEY` et `HMAC_REQUEST_KEY` sont configurés;
- Django et Laravel utilisent la même clé HMAC;
- le timestamp système est correct.

### Description toujours visible en clair dans MySQL

Créer une nouvelle transaction après avoir appliqué la migration. Les anciennes transactions peuvent être traitées avec :

```cmd
cd /d C:\DINOT_PROJET\AgriCycle360
php artisan agricycle:crypto-migrate-financial-descriptions --limit=500
```

## 14. Ordre de présentation recommandé

1. Présenter Laravel comme application principale.
2. Présenter Django comme service cryptographique isolé.
3. Créer une transaction avec une description sensible.
4. Montrer l'interface déchiffrée.
5. Montrer les colonnes cryptographiques dans MySQL.
6. Expliquer nonce, AAD, key_version et empreinte.
7. Démontrer un appel sans HMAC refusé.
8. Exécuter les tests automatisés.
9. Expliquer les limites locales actuelles : loopback, cache local et clés dans `.secrets`.
