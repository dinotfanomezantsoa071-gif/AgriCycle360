# Integration météo OpenWeather

## Architecture

Le service Django `service_machineLearning` est le seul composant qui contacte OpenWeather. Il normalise et stocke les réponses dans sa base locale, séparément des jeux de données ML synthétiques. Laravel n'appelle que les endpoints internes Django au moyen du client Machine Learning existant ; la clé OpenWeather n'est jamais transmise au navigateur ni à Laravel.

Les localisations météo sont gérées dans Django avec l'identifiant de ferme Laravel et ses coordonnées GPS. Un responsable de ferme ou un administrateur peut enregistrer les coordonnées depuis la page **Machine Learning**. Les données météo sont consultables par les membres actifs de la ferme. La synchronisation manuelle est réservée aux administrateurs de la plateforme.

## Configuration

Configurer les variables dans `service_machineLearning/.env`, le service qui effectue les requêtes :

```env
OPENWEATHER_API_KEY=
OPENWEATHER_BASE_URL=https://api.openweathermap.org/data/2.5
OPENWEATHER_TIMEOUT=8
OPENWEATHER_CACHE_DURATION=1800
OPENWEATHER_ENABLED=true
```

Le modèle de configuration est dans `service_machineLearning/.env.example`. `OPENWEATHER_ENABLED` reste désactivé par défaut. Activer explicitement la collecte seulement après avoir ajouté une clé valide, puis redémarrer Django pour recharger la configuration. Ne jamais placer la clé dans Laravel, le frontend, une réponse HTTP, la documentation ou un dépôt Git.

Les tests automatisés utilisent des réponses simulées. Une collecte réelle nécessite une clé valide et au moins une localisation météo configurée ; ne jamais documenter ou partager la clé.

Les API utilisées sont Current Weather (`weather`), 5 Day / 3 Hour Forecast (`forecast`) et Air Pollution (`air_pollution`). Aucun endpoint historique payant n'est utilisé. Un refus du compte ou une limite de quota est retourné avec un code explicite ; les dernières observations enregistrées restent disponibles et leur ancienneté est indiquée.

## API interne Django

Toutes les routes météo exigent `Authorization: Bearer <ML_ADMIN_TOKEN>` ou `X-ML-Admin-Token`. Laravel applique d'abord Sanctum, l'appartenance à la ferme et les rôles, puis utilise le jeton de service existant pour parler à Django.

| Méthode et endpoint | Fonction |
| --- | --- |
| `GET /api/weather/current/?farm_id=…` | Dernière observation réelle ; `404` si absente. |
| `GET /api/weather/forecast/?farm_id=…` | Prévisions futures, par pas de trois heures (jusqu'à 40 points). |
| `GET /api/weather/air-quality/?farm_id=…` | Dernière mesure de qualité de l'air. |
| `GET /api/weather/history/?farm_id=…&data_type=current&start_at=…&end_at=…&limit=…` | Historique borné et filtrable ; limite maximale de 500 lignes. |
| `GET /api/weather/status/?farm_id=…` | État, configuration et ancienneté, sans révéler la clé. |
| `GET /api/weather/summary/?farm_id=…` | Résumé de lecture utilisé par Laravel ; n'effectue aucune requête OpenWeather. |
| `GET /api/weather/ml/context/?farm_id=…&start_at=…&end_at=…&as_of=…` | Observations météo réelles admissibles pour un contexte ML à une date donnée. |
| `POST /api/weather/locations/` | Crée ou actualise la localisation d'une ferme. |
| `POST /api/weather/sync/` | Collecte un seul type : `current`, `forecast` ou `air_quality`. |

Les coordonnées doivent être comprises entre latitude `-90..90` et longitude `-180..180`. Les réponses distinguent les données indisponibles, les erreurs fournisseur, les limites `429` et les erreurs réseau ; aucun message d'erreur ne contient l'URL d'appel ou la clé.

## API Laravel

Toutes les routes nécessitent Sanctum et l'appartenance active à la ferme :

| Méthode et endpoint | Autorisation |
| --- | --- |
| `GET /api/v1/farms/{farm}/weather` | Membre actif : résumé météo. |
| `GET /api/v1/farms/{farm}/weather/status` | Membre actif : disponibilité et ancienneté. |
| `GET /api/v1/farms/{farm}/weather/history` | Membre actif : historique filtrable. |
| `GET /api/v1/farms/{farm}/weather/ml/context` | Membre actif : contexte réel filtré par période et date de décision. |
| `PUT /api/v1/farms/{farm}/weather/location` | Responsable ou administrateur : enregistrer les coordonnées. |
| `POST /api/v1/farms/{farm}/weather/sync` | Administrateur plateforme : synchroniser, avec limitation de débit. |

La page Machine Learning affiche les observations actuelles, l'historique mesuré, les prévisions, l'AQI et les principaux polluants. Elle signale l'indisponibilité et les données anciennes. Sa lecture interroge uniquement Django et sa base : elle ne déclenche jamais une requête OpenWeather.

## Collecte automatique sous Windows

Après configuration et migration Django, les commandes peuvent être lancées manuellement depuis PowerShell :

```powershell
Set-Location C:\DINOT_PROJET\AgriCycle360\service_machineLearning
& .\.venv\Scripts\python.exe manage.py migrate
& .\.venv\Scripts\python.exe manage.py collect_weather
& .\.venv\Scripts\python.exe manage.py collect_weather_forecast
& .\.venv\Scripts\python.exe manage.py collect_air_quality
```

Chaque commande accepte `--farm-id 42` pour limiter la collecte. Pour le Planificateur de tâches Windows, créer trois tâches avec l'exécutable `C:\DINOT_PROJET\AgriCycle360\service_machineLearning\.venv\Scripts\python.exe`, le dossier de démarrage `C:\DINOT_PROJET\AgriCycle360\service_machineLearning` et respectivement un argument `manage.py collect_weather`, `manage.py collect_weather_forecast` ou `manage.py collect_air_quality`.

Une cadence de départ prudente est : météo actuelle toutes les heures, prévisions toutes les trois heures et qualité de l'air toutes les six heures. Ajuster ces intervalles aux quotas et droits réels du compte OpenWeather. La durée `OPENWEATHER_CACHE_DURATION` s'applique également à la dernière collecte enregistrée ; une relance rapprochée réutilise donc les données persistées, y compris entre deux processus Windows.

Les erreurs de collecte n'effacent pas les observations valides antérieures. Les endpoints et la page Laravel ne lancent pas de collecte implicite.

## Stockage et Machine Learning

- `WeatherLocation` conserve le lien ferme, le nom et les coordonnées GPS.
- `WeatherObservation` sépare `current`, `forecast` et `air_quality`, avec heure observée, heure de récupération, coordonnées utilisées lors de la collecte, source, unités et mesures disponibles. Modifier les coordonnées d'une ferme ne réattribue donc pas son historique à son nouvel emplacement ; les lectures actuelles ignorent les mesures prises aux anciennes coordonnées.
- Les mesures absentes restent `NULL`. Une contrainte unique sur localisation, type et heure valide empêche les doublons ; les prévisions d'une même échéance sont actualisées, pas transformées en observations réelles.
- Le sélecteur ML ne retourne que les observations `current` dont l'heure observée **et** l'heure de récupération précèdent `as_of`. Il exclut les prévisions, ce qui évite la fuite temporelle.
- Le service expose ces observations comme contexte agricole, mais le modèle actif `agriculture_yield` conserve son schéma actuel et ne consomme pas encore les variables météo. Le corpus réel climatique doit d'abord s'accumuler et être associé à des périodes de campagne. Toute évolution devra être une nouvelle version évaluée séparément ; aucune régression ML, réactivation ou réentraînement automatique n'est introduit ici.
- La température extérieure ne remplace jamais la température interne mesurée d'un lot de compost. Aucune API météo historique payante, irrigation estimée ou prédiction climatique fictive n'est utilisée.

## Vérification

Les tests OpenWeather emploient des réponses simulées et ne consomment pas le quota :

```powershell
Set-Location C:\DINOT_PROJET\AgriCycle360\service_machineLearning
& .\.venv\Scripts\python.exe manage.py test apps.weather.tests
& .\.venv\Scripts\python.exe manage.py makemigrations --check --dry-run weather
```

Le test ML historique `tests.test_api.test_train_and_status` exécute un entraînement synthétique et écrit des artefacts candidats dans `models/registry.json`. Ne le lancer que si cette modification locale est souhaitée ; il n'active pas ces modèles. Les tests météo isolés n'écrivent pas dans le registre ML.

Les tests Laravel ciblés peuvent utiliser SQLite en mémoire sans toucher à une base de données locale :

```powershell
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
php artisan test --compact tests/Feature/WeatherIntegrationTest.php tests/Feature/MachineLearningWebTest.php tests/Feature/MachineLearningIntegrationTest.php
```

## Fichiers créés et modifiés

**Créés :**

- `WEATHER_INTEGRATION.md`
- `service_machineLearning/apps/weather/__init__.py`, `admin.py`, `apps.py`, `models.py`, `permissions.py`, `serializers.py`, `selectors.py`, `urls.py`, `views.py`
- `service_machineLearning/apps/weather/clients/__init__.py`, `clients/openweather.py`
- `service_machineLearning/apps/weather/services/__init__.py`, `services/collection.py`, `services/normalization.py`
- `service_machineLearning/apps/weather/management/__init__.py`, `management/commands/__init__.py`, `management/commands/base_weather.py`, `management/commands/collect_weather.py`, `management/commands/collect_weather_forecast.py`, `management/commands/collect_air_quality.py`
- `service_machineLearning/apps/weather/migrations/__init__.py`, `migrations/0001_initial.py`, `migrations/0002_remove_weatherobservation_weather_observation_unique_time_and_more.py`
- `service_machineLearning/apps/weather/tests/__init__.py`, `tests/test_api.py`, `tests/test_client.py`, `tests/test_collection.py`
- `app/Http/Controllers/Api/V1/WeatherController.php`
- `tests/Feature/WeatherIntegrationTest.php`

**Modifiés :** `service_machineLearning/config/settings.py`, `service_machineLearning/config/urls.py`, `service_machineLearning/.env.example`, `app/Http/Controllers/MachineLearningController.php`, `routes/api.php`, `routes/web.php`, `resources/views/ml/index.blade.php` et `tests/Feature/MachineLearningWebTest.php`.

Les fichiers de base de données existants, les modèles ML, les datasets synthétiques et la clé locale n'ont pas été remplacés ni réinitialisés.
