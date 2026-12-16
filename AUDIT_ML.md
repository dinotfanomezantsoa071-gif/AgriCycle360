# Rapport d'audit ML — AgriCycle360

## 1. Structure actuelle

- Application principale Laravel avec PHP 8.3 et Laravel 13.
- Base SQL avec MySQL en production et SQLite possible pour les tests.
- Authentification Sanctum/Breeze, rôles plateforme et rôles par exploitation.
- Service cryptographique Python indépendant déjà présent sous `crypto_service/`.
- Ebauche Django déjà présente sous `service_machineLearning/` avec génération synthétique, registre minimal et endpoint santé.

## 2. Données disponibles

- Exploitations : `farms` (surface, type, statut).
- Campagnes agricoles : dates, culture, parcelle et statut.
- Productions : `production_outputs` avec quantité, produit et date.
- Stocks : articles, catégorie, unité, quantité actuelle et seuil.
- Mouvements de stock : entrées/sorties, dates, lien campagne ou lot de compost.
- Compost : lots, dates de début/maturation, quantité, composants et contrôles de température, humidité et pH.
- Résultat/check du compost : `continue`, `to_verify`, `accepted`.
- Utilisateurs et exploitations : identités, membres, rôles et isolation des fermes.

## 3. Données manquantes

- Module dédié aux déchets avec type, quantité, humidité et origine.
- Cible réelle systématique de qualité finale du compost indépendante du statut/check.
- Historique climatique associé aux campagnes.
- Surface exploitable par campagne et intrants semences/engrais/irrigation détaillés.
- Séries temporelles suffisantes de consommation de stock.
- Libellé de matière compostable normalisé pour tous les composants.
- Observations réelles validées pour les rendements agricoles.

## 4. Modèles réalisables

- Compost : maturation et qualité lorsque des cibles validées sont disponibles.
- Inventaire : prévision à partir des mouvements chronologiques.
- Agriculture : rendement à partir des sorties de production agrégées par campagne lorsque les variables explicatives sont disponibles.
- Exploitations : segmentation KMeans réalisable dès qu'il existe plusieurs exploitations avec données agrégées.
- Déchets : clustering uniquement, classification supervisée seulement après collecte d'étiquettes réelles.

## 5. Endpoints existants vérifiés

- API Sanctum `/api/v1/farms`
- API Sanctum `/api/v1/farms/{farm}/compost-batches`
- Contrôles, approbation, rejet et utilisation des lots existants.
- Authentification par token `/api/v1/auth/token`.

## 6. Endpoints Laravel à créer

- Exports ML agrégés et protégés pour Django : compost, stocks, agriculture, exploitations.
- Proxy utilisateur pour prédictions compost, stock, agriculture et segmentation.
- Endpoint admin pour état des modèles et entraînement.

## 7. Modifications Laravel envisagées

- Ajouter un client HTTP dédié vers Django.
- Ajouter une configuration `ml` hors code applicatif.
- Ajouter des routes API protégées par Sanctum/farm.member.
- Ajouter des routes d'export réservées au token de service.
- Ajouter un contrôleur ML/API focalisé.
- Conserver le service cryptographique indépendant sans modifier ses mécanismes.

## 8. Risques techniques

- Django ne doit jamais accéder directement à MySQL/SQLite Laravel.
- Les données synthétiques peuvent masquer leur rôle si elles ne sont pas marquées explicitement.
- Les séries liées à une ferme peuvent provoquer une fuite entre entraînement/test si elles sont mélangées aléatoirement.
- Les tables SQLite MySQL peuvent différer légèrement dans les contraintes et les types.
- Les données réelles peuvent être insuffisantes au démarrage.

## 9. Recommandations

- Commencer en mode synthétique.
- Importer uniquement via endpoints Laravel authentifiés.
- Distinguer systématiquement source, validité, observations et jeu réel de test.
- Ne remplacer aucun modèle actif automatiquement sans seuil explicite.
- Réserver l'entraînement aux administrateurs ou services autorisés.
