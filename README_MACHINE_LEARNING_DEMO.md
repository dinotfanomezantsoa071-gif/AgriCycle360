# AgriCycle360 — Guide de démonstration Machine Learning

Ce guide permet de présenter le module Machine Learning intégré à AgriCycle360. La démonstration doit montrer la chaîne complète : données Laravel, service Django/REST, entraînement scikit-learn, prédiction, stockage de l'historique et météo associée.

## 1. Architecture de la démonstration

```text
Navigateur
    |
    v
Laravel 13 — interface, autorisations, données métiers, MySQL
    |  HTTP
    v
Django REST — API Machine Learning et données météo
    |
    v
scikit-learn — Random Forest, régression, classification et K-Means
    |
    v
service_machineLearning/models/ + models/registry.json
```

Laravel reste responsable de l'interface et de la persistance principale. Django sert de service ML indépendant sur le port `8002`. Les deux applications communiquent via HTTP local. Les résultats des prédictions sont enregistrés dans la table Laravel `ml_predictions` avec leur modèle, leur version et les données d'entrée.

Les modèles démontrés sont :

- qualité du compost — régression/classification aléatoire selon la cible;
- durée de maturation du compost — régression;
- stock futur — régression;
- rendement agricole — régression;
- classification des déchets — classification;
- regroupement des déchets — K-Means;
- segmentation des exploitations — K-Means;
- prévisions météo — collecte OpenWeather historique.

## 2. Prérequis

Depuis Laragon, XAMPP ou MySQL local :

- PHP, Composer et Node.js installés;
- MySQL démarré;
- base `agricycle360_db` configurée dans le fichier `.env` Laravel;
- dépendances Laravel installées avec `composer install`;
- dépendances Node.js installées avec `npm install`;
- environnement Python déjà configuré dans `service_machineLearning\.venv`.

À partir de la racine du projet, les migrations Laravel doivent être appliquées :

```cmd
cd /d C:\DINOT_PROJET\AgriCycle360
php artisan migrate
```

## 3. Configuration minimale

Dans le `.env` Laravel, vérifier :

```dotenv
ML_SERVICE_URL=http://127.0.0.1:8002
ML_ADMIN_TOKEN=<jeton_commun_demonstration>
ML_SERVICE_TOKEN=<jeton_export_laravel>
ML_CONNECT_TIMEOUT=3
ML_TIMEOUT=10
```

Dans `service_machineLearning\.env`, vérifier :

```dotenv
DJANGO_ALLOWED_HOSTS=127.0.0.1,localhost
LARAVEL_API_BASE_URL=http://127.0.0.1:8000/api/v1
LARAVEL_API_TOKEN=<même valeur que ML_SERVICE_TOKEN>
ML_DATA_SOURCE=synthetic
ML_HMAC_SHARED_KEY=
ML_ADMIN_TOKEN=<même valeur que ML_ADMIN_TOKEN Laravel>
OPENWEATHER_ENABLED=false
```

Les deux jetons `ML_ADMIN_TOKEN` doivent être identiques. Ne jamais exposer ces jetons dans une capture, une copie publique ou un dépôt Git.

Pour utiliser les données météo réelles, renseigner `OPENWEATHER_API_KEY` et mettre `OPENWEATHER_ENABLED=true`.

## 4. Comptes de démonstration

Mot de passe commun : `password`.

- Responsable Ferme A : `dinot@agricycle.test`
- Agent Ferme A : `rina@agricycle.test`
- Responsable Ferme B : `hery@agricycle.test`
- Administrateur plateforme : `admin@agricycle.test`

L'entraînement est réservé au responsable de l'exploitation ou à l'administrateur plateforme.

## 5. Démarrage depuis CMD

Ouvrir trois terminaux.

### Terminal 1 — service Django Machine Learning

```cmd
cd /d C:\DINOT_PROJET\AgriCycle360\service_machineLearning
.venv\Scripts\python.exe manage.py runserver 127.0.0.1:8002
```

Le service doit répondre sur :

```text
http://127.0.0.1:8002/api/health/
```

Résultat attendu : statut `ok` et liste des modèles éventuellement enregistrés.

### Terminal 2 — application Laravel

```cmd
cd /d C:\DINOT_PROJET\AgriCycle360
php artisan serve --host=127.0.0.1 --port=8000
```

### Terminal 3 — interface Vite

```cmd
cd /d C:\DINOT_PROJET\AgriCycle360
npm run dev
```

Ouvrir ensuite : `http://127.0.0.1:8000`

## 6. Parcours de démonstration principal

1. Se connecter avec `dinot@agricycle.test` et le mot de passe `password`.
2. Ouvrir **Mes exploitations**, puis sélectionner Ferme A.
3. Ouvrir le menu **Dinot Machine**.
4. Vérifier que la page affiche l'état du service ML et la météo associée.
5. Sélectionner un modèle dans le formulaire de prédiction.
6. Fournir des valeurs cohérentes et lancer la prédiction.
7. Montrer le résultat, le nom du modèle, sa version et, lorsque disponible, les probabilités.
8. Actualiser la page : l'historique doit conserver les dernières prédictions.

## 7. Exemple de prédiction de qualité du compost

Dans le formulaire compost :

- Température : `55`
- Humidité : `62`
- pH : `7.2`
- Durée : `30`
- Type de matière : `green_waste` ou `organique`

Cliquer sur le bouton de prédiction qualité. Le service utilise les caractéristiques fournies, charge le modèle actif ou l'entraîne automatiquement en données synthétiques s'il n'existe pas encore, puis renvoie une prédiction.

## 8. Exemple de prédiction de rendement

Dans le formulaire rendement :

- Surface : `2.5` hectares
- Culture : `mais`
- Saison : `saison_humide`
- Semences : `25` kg
- Engrais : `150` kg
- Indice d'irrigation : `80`

Le résultat représente une estimation de rendement en tonnes par hectare. Il ne remplace pas une décision agronomique réelle et dépend fortement du jeu de données utilisé.

## 9. Démontrer l'entraînement

Sur la page ML, utiliser la section d'administration des modèles :

- Mode synthétique : utilise les jeux de données locaux synthétiques;
- Mode réel : tente d'importer les données disponibles depuis Laravel;
- Mode hybride : combine le jeu synthétique et les données réelles.

Pour une démonstration simple, commencer par le mode `synthetic`, puis montrer l'état des modèles.

Depuis CMD, l'entraînement peut aussi être lancé directement :

```cmd
curl -X POST http://127.0.0.1:8002/api/training/start/ ^
  -H "Authorization: Bearer <ML_ADMIN_TOKEN>" ^
  -H "Content-Type: application/json" ^
  -d "{\"source\":\"synthetic\",\"real_ratio\":0.3}"
```

Résultat attendu : `status: trained`, nombre de modèles entraînés égal à 7 et liste des métriques ou versions.

Important : une nouvelle version est enregistrée comme candidate. Elle n'est pas automatiquement déclarée active.

## 10. Vérifier les modèles enregistrés

Endpoint Django :

```cmd
curl http://127.0.0.1:8002/api/models/status/
```

Fichiers locaux :

```text
service_machineLearning/models/registry.json
service_machineLearning/models/*.joblib
```

Le registre contient notamment :

- nom du modèle;
- numéro de version;
- source d'entraînement;
- chemin du fichier `.joblib`;
- métriques;
- nombre de lignes;
- statut `candidate`, `active` ou `retired`;
- date d'enregistrement.

Dans MySQL, vérifier l'historique Laravel :

```sql
USE agricycle360_db;

SELECT
    id,
    farm_id,
    user_id,
    prediction_type,
    input,
    result,
    model_name,
    model_version,
    training_mode,
    training_source,
    created_at
FROM ml_predictions
ORDER BY id DESC
LIMIT 20;
```

Résultat attendu : une ligne pour chaque prédiction effectuée depuis Laravel.

## 11. Synchronisation des données réelles

Depuis la page ML, sélectionner un domaine :

- compost;
- maturation du compost;
- inventaire;
- agriculture;
- exploitations;
- déchets.

Puis cliquer sur **Synchroniser**. Django récupère les données Laravel via l'export interne `/api/v1/ml/export` avec le jeton de service.

Vérifier dans Django :

```cmd
curl http://127.0.0.1:8002/api/integration/status/
```

Cette vérification permet d'expliquer que le mode réel dépend de données réelles déjà présentes dans l'application. Si aucune donnée n'existe, Django peut retourner `skipped` ou continuer avec les données synthétiques selon le mode demandé.

## 12. Démonstration météo

1. Sur la page ML, localiser la section **Météo de l'exploitation**.
2. Si les coordonnées ne sont pas configurées, les saisir depuis la section dédiée.
3. Synchroniser les données météo.
4. Montrer les observations actuelles, l'historique et les prévisions par intervalles de trois heures.
5. Vérifier l'absence de données anciennes ou obsolètes.

Endpoint direct :

```cmd
curl "http://127.0.0.1:8002/api/weather/summary/?farm_id=1"
```

Si `OPENWEATHER_ENABLED=false`, la démonstration peut utiliser les données déjà historisées dans SQLite Django ou afficher clairement que la collecte externe est désactivée.

## 13. Appels API utiles

Santé du service :

```cmd
curl http://127.0.0.1:8002/api/health/
```

Entraîner tous les modèles :

```cmd
curl -X POST http://127.0.0.1:8002/api/train/ -H "Authorization: Bearer <ML_ADMIN_TOKEN>" -H "Content-Type: application/json" -d "{\"source\":\"synthetic\"}"
```

Prédire la qualité du compost :

```cmd
curl -X POST http://127.0.0.1:8002/api/predictions/compost/quality/ -H "Content-Type: application/json" -d "{\"temperature_c\":55,\"humidity_pct\":62,\"ph\":7.2,\"duration_days\":30,\"material_type\":\"organique\"}"
```

Prédire le rendement :

```cmd
curl -X POST http://127.0.0.1:8002/api/predictions/agriculture/yield/ -H "Content-Type: application/json" -d "{\"area_ha\":2.5,\"crop\":\"mais\",\"season\":\"saison_humide\",\"seeds_kg\":25,\"fertilizer_kg\":150,\"irrigation_index\":80}"
```

## 14. Tests

### Tests Laravel ciblés

```cmd
cd /d C:\DINOT_PROJET\AgriCycle360
php artisan test --compact tests\Feature\MachineLearningWebTest.php tests\Feature\MachineLearningIntegrationTest.php
```

Tests importants :

- accès à la page ML selon les rôles;
- autorisation de l'entraînement pour les responsables;
- isolation des prédictions par exploitation;
- persistance dans `ml_predictions`;
- communication avec le service Django;
- gestion des réponses d'erreur.

### Vérification Django

```cmd
cd /d C:\DINOT_PROJET\AgriCycle360\service_machineLearning
.venv\Scripts\python.exe manage.py check
.venv\Scripts\python.exe manage.py test
```

## 15. Points à expliquer au professeur

### Modèles supervisés

Les modèles de qualité, maturation, stock et rendement sont entraînés par régression ou classification selon la nature de la variable cible.

- Random Forest Regressor : valeur numérique continue;
- Random Forest Classifier : catégorie ou classe;
- Pipeline scikit-learn : prétraitement puis modèle;
- one-hot encoding : variables catégorielles converties en variables numériques;
- train/test split : séparation des données pour mesurer les performances;
- random_state fixé : reproductibilité des résultats.

### Modèles non supervisés

K-Means est utilisé pour :

- regrouper les déchets selon quantité, humidité et origine;
- segmenter les exploitations selon superficie, production, type et scores d'activité.

Le score de silhouette permet d'évaluer la séparation des groupes.

### Évaluation

Les métriques utilisées dépendent du modèle :

- exactitude pour la classification;
- coefficient R² pour la régression;
- erreur absolue moyenne pour la régression;
- score de silhouette pour le clustering.

Ces métriques dépendent du jeu de données utilisé. Une forte exactitude sur les données synthétiques ne garantit pas une performance équivalente sur le terrain.

### Enregistrement

Le service ne remplace pas automatiquement un modèle actif par un nouveau candidat. Le registre conserve les versions et permet une activation ou un retour arrière ultérieur.

### Limites

- les données synthétiques sont principalement destinées à démontrer le fonctionnement;
- la disponibilité des données réelles varie selon les exploitations;
- aucune prédiction ne constitue une certitude;
- le module doit être intégré à une validation agronomique humaine;
- les performances peuvent varier selon la saison, la région et la qualité des données.

## 16. Dépannage rapide

### Le service ML est indisponible

- vérifier que Django tourne sur `127.0.0.1:8002`;
- vérifier `ML_SERVICE_URL` dans Laravel;
- vérifier que les ports ne sont pas déjà occupés;
- ouvrir `/api/health/` directement dans le navigateur.

### Erreur d'autorisation 401

- vérifier `ML_ADMIN_TOKEN` dans les deux fichiers `.env`;
- redémarrer Django après toute modification de sa configuration;
- vider le cache Laravel si nécessaire :

```cmd
php artisan optimize:clear
```

### Aucun modèle enregistré

Lancer l'entraînement synthétique depuis la page ou via `POST /api/train/`.

### Erreur Laravel vers Django

Vérifier :

- que Laravel tourne sur le port `8000`;
- que `LARAVEL_API_BASE_URL` pointe vers `/api/v1`;
- que `LARAVEL_API_TOKEN` correspond à `ML_SERVICE_TOKEN`;
- que les migrations Laravel ont été appliquées.

### Données météo anciennes ou absentes

- configurer les coordonnées GPS de la ferme;
- vérifier la clé OpenWeather;
- vérifier `OPENWEATHER_ENABLED=true`;
- lancer la commande de synchronisation météo ou attendre le prochain cycle planifié.

## 17. Fichiers principaux du module

### Laravel

- `app/Http/Controllers/MachineLearningController.php` — interface web ML;
- `app/Http/Controllers/Api/V1/MachineLearningController.php` — API v1 des prédictions;
- `app/Services/MachineLearningClient.php` — client HTTP vers Django;
- `app/Models/MlPrediction.php` — historique des prédictions;
- `app/Jobs/RetrainMachineLearningJob.php` — réentraînement différé;
- `app/Console/Commands/RetrainMachineLearning.php` — commande de réentraînement;
- `database/migrations/2026_12_14_175327_create_ml_predictions_table.php` — persistance;
- `resources/views/ml/index.blade.php` — interface de démonstration;
- `routes/web.php` — routes web ML;
- `routes/api.php` — routes API ML;
- `config/ml.php` — configuration du service.

### Django

- `service_machineLearning/config/urls.py` — routes REST ML;
- `service_machineLearning/apps/integration/views.py` — entraînement, prédictions, synchronisation;
- `service_machineLearning/ml_engine/training.py` — entraînement des modèles;
- `service_machineLearning/ml_engine/model_registry.py` — versions et activation;
- `service_machineLearning/ml_engine/preprocessing.py` — chargement des données et prétraitement;
- `service_machineLearning/ml_engine/real_client.py` — import des données Laravel;
- `service_machineLearning/datasets/synthetic/` — jeux de données synthétiques;
- `service_machineLearning/models/` — fichiers joblib et registre;
- `service_machineLearning/apps/weather/` — météo, historique et prévisions.
