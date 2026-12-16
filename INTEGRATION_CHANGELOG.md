# Journal d’intégration Machine Learning

## Initialisation

- Date: 2026-12-14
- Structure: aucune modification Laravel ou cryptographique pour cette étape.
- Motif: début de l’audit obligatoire et préparation du service Django indépendant.
- Impact: aucun changement sur les fonctionnalités existantes.
- Tests réalisés: audit des fichiers, routes, modèles, migrations et service cryptographique.
- Migrations: aucune.
- Retour arrière: supprimer les fichiers du dossier `service_machineLearning/` si cette intégration est abandonnée.

## Audit détaillé

- Fichier: `AUDIT_ML.md`
- Motif: décrire les données réelles disponibles, les données absentes, les modèles réalisables et les risques.
- Modification: rapport d’audit ajouté.
- Impact: aucun changement runtime.
- Tests réalisés: inspection des modèles, migrations, routes API, rôles et cryptographie.
- Migrations: aucune.
- Retour arrière: supprimer le rapport.

## Configuration Laravel ML

- Fichier: `config/ml.php` et `.env.example`
- Motif: centraliser l’adresse, le jeton et les délais du service Django.
- Modification: configuration additive hors code.
- Impact: aucune requête externe tant que les routes ML ne sont pas appelées.
- Migrations: aucune.
- Retour arrière: supprimer les clés et routes ML.

## Client HTTP Laravel

- Fichier: `app/Services/MachineLearningClient.php`
- Motif: communiquer avec Django avec des délais explicites et une gestion d’indisponibilité.
- Modification: ajout des méthodes GET/POST authentifiées par jeton.
- Impact: protège Laravel contre les connexions HTTP bloquantes.
- Tests réalisés: test de proxy avec façade HTTP simulée.
- Retour arrière: retirer l’usage du client.

## Export réel Laravel

- Fichier: `app/Http/Controllers/Api/V1/MachineLearningDataController.php`
- Motif: permettre à Django d’importer uniquement les données réelles disponibles.
- Modification: export compost, inventaire, agriculture, exploitations et absence explicite du domaine déchets sans table.
- Impact: accès réservé par secret partagé; aucune écriture directe dans Django vers MySQL.
- Tests réalisés: jeton absent/refusé, payload ferme autorisé.
- Retour arrière: désactiver la route `/api/v1/ml/export`.

## API Laravel ML

- Fichier: `app/Http/Controllers/Api/V1/MachineLearningController.php`
- Motif: exposer les prédictions et commandes ML aux utilisateurs autorisés.
- Modification: proxy des modèles, statuts, entraînement, synchronisation et prédictions par exploitation.
- Impact: l’entraînement reste réservé aux administrateurs ou responsables.
- Tests réalisés: test du proxy du statut avec Sanctum et HTTP factice.
- Retour arrière: retirer les routes ML ajoutées.

## Relation et routes Laravel

- Fichiers: `app/Models/Farm.php`, `routes/api.php`, `tests/Feature/MachineLearningIntegrationTest.php`
- Motif: relier les productions à l’exploitation et créer les routes ML.
- Modification: relation additive `productionOutputs()` et routes API v1 ML.
- Impact: aucune suppression ni changement des routes existantes.
- Migrations: aucune.
- Retour arrière: supprimer les ajouts de route et la relation.

## Cryptographie

- Aucun fichier du service cryptographique modifié.

## Service Django Machine Learning

- Répertoire: `service_machineLearning/`
- Motif: séparer l'entraînement, les modèles et les prédictions du backend Laravel.
- Modification: ajout des clients réels Laravel, prétraitements, entraînement synthétique/réel/hybridé, registre Joblib, API DRF, datasets synthétiques et tests.
- Modèles: qualité compost, maturation compost, stock, rendement agricole, classification déchets, clustering déchets, segmentation exploitations.
- Impact: Django reste indépendant de la base SQL Laravel et importe uniquement via HTTP.
- Tests réalisés: 7 tests Django API, génération synthétique reproductible et entraînement synthétique.
- Migrations Django: aucune table métier; SQLite interne Django inchangé.
- Retour arrière: retirer le dossier service ou désactiver les routes ML Laravel.

## Alignement des contrats Django/Laravel

- Fichiers: `service_machineLearning/config/urls.py`, `service_machineLearning/apps/integration/views.py`, `service_machineLearning/ml_engine/real_client.py`
- Motif: rendre compatibles les chemins canoniques attendus par Laravel et fournir les données réelles via `/api/v1/ml/export`.
- Modification: ajout des alias `/api/predictions/*`, `/api/models/status/`, `/api/training/start/`, `/api/integration/status/`; ajout du jeton `X-ML-Service-Token` et du Bearer export Laravel.
- Impact: les prévisions Laravel peuvent appeler Django sans endpoint absent.
- Tests réalisés: tests Django API avec alias canoniques et tests Laravel HTTP factices.
- Retour arrière: retirer les alias ou restaurer les anciennes URLs.
