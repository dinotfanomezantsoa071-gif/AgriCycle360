from datetime import datetime, timezone
from pathlib import Path

import joblib
import pandas as pd
from django.conf import settings
from sklearn.cluster import KMeans
from sklearn.ensemble import RandomForestClassifier, RandomForestRegressor
from sklearn.metrics import accuracy_score, mean_absolute_error, r2_score, silhouette_score
from sklearn.model_selection import train_test_split
from sklearn.pipeline import Pipeline

from .model_registry import ModelRegistry
from .preprocessing import clustering_preprocessor, load_dataset, supervised_preprocessor

BASE_DIR = Path(__file__).resolve().parents[1]
MODELS_DIR = BASE_DIR / "models"


class TrainingManager:
    def __init__(self):
        self.models_dir = MODELS_DIR
        self.registry = ModelRegistry(self.models_dir)

    def _save(self, name: str, pipeline: Pipeline, source: str, metrics: dict, rows: int) -> dict:
        self.models_dir.mkdir(parents=True, exist_ok=True)
        previous = self.registry.get(name)
        version = (previous.get("version", 0) + 1) if previous else 1
        path = self.models_dir / f"{name}_v{version}.joblib"
        joblib.dump(pipeline, path)
        record = {
            "name": name,
            "version": version,
            "source": source,
            "path": str(path),
            "metrics": metrics,
            "rows": rows,
            "status": "candidate",
            "registered_at": datetime.now(timezone.utc).isoformat(),
        }
        self.registry.register(record)
        return record

    def load(self, name: str):
        record = self.registry.get_active(name) or self.registry.get(name)
        if not record or not Path(record["path"]).exists():
            raise FileNotFoundError(f"No trained model named '{name}'")
        return joblib.load(record["path"]), record

    def train_supervised(self, name: str, dataset: str, target: str, features: list[str], categorical: list[str], source: str) -> dict:
        frame = load_dataset(dataset, source)
        frame = frame.dropna(subset=[target]).copy()
        X = frame[[column for column in features if column in frame.columns]]
        y = frame[target]
        preprocessor = supervised_preprocessor(list(X.columns), categorical)
        if y.dtype.kind in "biufc":
            model = RandomForestRegressor(n_estimators=120, random_state=2026)
            task = "regression"
        else:
            model = RandomForestClassifier(n_estimators=120, random_state=2026)
            task = "classification"
        pipeline = Pipeline([("preprocessor", preprocessor), ("model", model)])

        if len(frame) < 20:
            pipeline.fit(X, y)
            metrics = {"rows": len(frame), "task": task}
            if task == "classification":
                metrics["accuracy"] = round(float(accuracy_score(y, pipeline.predict(X))), 4)
            else:
                metrics["r2"] = round(float(r2_score(y, pipeline.predict(X))), 4)
                metrics["mae"] = round(float(mean_absolute_error(y, pipeline.predict(X))), 4)
        else:
            X_train, X_test, y_train, y_test = train_test_split(X, y, test_size=0.2, random_state=2026, stratify=y if task == "classification" and y.nunique() > 1 else None)
            pipeline.fit(X_train, y_train)
            prediction = pipeline.predict(X_test)
            if task == "classification":
                metrics = {"accuracy": round(float(accuracy_score(y_test, prediction)), 4), "task": task}
            else:
                metrics = {"r2": round(float(r2_score(y_test, prediction)), 4), "mae": round(float(mean_absolute_error(y_test, prediction)), 4), "task": task}
        return self._save(name, pipeline, source, metrics, len(frame))

    def train_clustering(self, name: str, dataset: str, features: list[str], categorical: list[str], source: str, clusters: int = 3) -> dict:
        frame = load_dataset(dataset, source)
        available = [column for column in features if column in frame.columns]
        X = frame[available].copy()
        preprocessor = clustering_preprocessor(available, categorical)
        pipeline = Pipeline([("preprocessor", preprocessor), ("model", KMeans(n_clusters=min(clusters, max(2, len(X))), random_state=2026, n_init=10))])
        pipeline.fit(X)
        transformed = pipeline.named_steps["preprocessor"].transform(X)
        try:
            score = float(silhouette_score(transformed, pipeline.predict(X)))
        except Exception:
            score = None
        metrics = {"silhouette": round(score, 4) if score is not None else None, "clusters": pipeline.named_steps["model"].n_clusters, "task": "clustering"}
        return self._save(name, pipeline, source, metrics, len(frame))

    def train_all(self, source: str | None = None) -> list[dict]:
        source = source or getattr(settings, "ML_DATA_SOURCE", "synthetic")
        if source not in {"synthetic", "real", "hybrid"}:
            raise ValueError("source must be synthetic, real, or hybrid")
        specs = [
            ("compost_quality", "compost", "quality", ["temperature_c", "humidity_pct", "ph", "duration_days", "material_type"], ["material_type"]),
            ("compost_maturation", "compost_maturation", "remaining_days", ["temperature_c", "humidity_pct", "ph", "material_type"], ["material_type"]),
            ("inventory", "inventory", "future_stock", ["initial_stock", "entries", "outputs", "consumption_history", "product_type", "period", "usage_frequency"], ["product_type"]),
            ("agriculture_yield", "agriculture", "yield_t_ha", ["area_ha", "crop", "season", "seeds_kg", "fertilizer_kg", "irrigation_index"], ["crop", "season"]),
            ("waste_classification", "waste", "waste_type", ["quantity_kg", "humidity_pct", "origin"], ["origin"]),
        ]
        records = [self.train_supervised(*spec, source=source) for spec in specs]
        records.append(self.train_clustering("waste_clustering", "waste", ["quantity_kg", "humidity_pct", "origin"], ["origin"], source))
        records.append(self.train_clustering("farm_segmentation", "farms", ["surface_ha", "annual_production_t", "farm_type", "resource_score", "activity_score"], ["farm_type"], source))
        return records
