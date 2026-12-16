# Intégration Laravel ↔ Django Machine Learning

## Architecture

- Laravel authentifie les utilisateurs, contrôle les rôles et reste propriétaire de MySQL/SQLite.
- Django ne se connecte jamais directement à la base Laravel.
- Django récupère les données via `POST /api/v1/ml/export` avec `X-ML-Service-Token`.
- Laravel appelle Django via `MachineLearningClient` pour les prédictions, le statut, l'entraînement et la synchronisation.
- Le service cryptographique reste indépendant et n'est pas utilisé pour remplacer l'authentification ML.

## Configuration Laravel

Ajouter dans `.env` :

```env
ML_SERVICE_URL=http://127.0.0.1:8001
ML_ADMIN_TOKEN=<secret partagé Django>
ML_SERVICE_TOKEN=<secret partagé export Laravel>
ML_CONNECT_TIMEOUT=3
ML_TIMEOUT=10
```

Ces valeurs sont aussi documentées dans `.env.example`. Utiliser des secrets différents en production.

## API utilisateur

Toutes les routes sont sous `/api/v1` et nécessitent un token Sanctum :

- `GET /api/v1/ml/models`
- `GET /api/v1/ml/status`
- `GET /api/v1/ml/training/status`
- `POST /api/v1/ml/training/start`
- `POST /api/v1/ml/integration/sync`
- `GET /api/v1/ml/integration/status`
- `POST /api/v1/farms/{farm}/ml/predictions/compost/quality`
- `POST /api/v1/farms/{farm}/ml/predictions/compost/maturation`
- `POST /api/v1/farms/{farm}/ml/predictions/inventory`
- `POST /api/v1/farms/{farm}/ml/predictions/agriculture/yield`

## Export Django

`POST /api/v1/ml/export` est réservé au service Django. Exemple PowerShell :

```powershell
Invoke-RestMethod -Method Post `
  -Uri 'http://127.0.0.1:8000/api/v1/ml/export' `
  -Headers @{ 'X-ML-Service-Token' = $env:ML_SERVICE_TOKEN } `
  -ContentType 'application/json' `
  -Body (@{ domain='farms'; farm_id=1 } | ConvertTo-Json)
```

Domaines disponibles : `compost`, `inventory`, `agriculture`, `farms`, `waste`. Le domaine `waste` reste vide tant qu'aucune table réelle n'existe.

## Sécurité

- Sanctum protège les utilisateurs.
- Les rôles plateforme et rôles d'exploitation restent gérés par Laravel.
- La synchronisation exportée vérifie le secret partagé.
- Les identifiants ne sont jamais lus directement depuis Django.
- Les secrets ne doivent pas être commités.
