# Jeux de données Machine Learning

- `synthetic/` contient six jeux CSV simulés reproductibles avec la graine 2026.
- Ces fichiers ne représentent pas des observations agricoles réelles.
- `real/imported/` est réservé aux exports issus des endpoints Laravel validés ou aux CSV réels fournis explicitement.
- `processed/` contient uniquement des jeux préparés pour l’entraînement.
- Aucun fichier réel privé ne doit être commité dans Git.

Six fichiers synthétiques: `compost.csv`, `compost_maturation.csv`, `inventory.csv`, `agriculture.csv`, `waste.csv`, `farms.csv`.

Modes d'entraînement: `synthetic` charge uniquement les données synthétiques; `real` charge uniquement les fichiers importés; `hybrid` ajoute les fichiers réels disponibles aux données synthétiques sans inventer de données réelles.
