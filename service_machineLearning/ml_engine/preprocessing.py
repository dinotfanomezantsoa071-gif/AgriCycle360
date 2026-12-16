from pathlib import Path

import pandas as pd
from django.conf import settings
from sklearn.compose import ColumnTransformer
from sklearn.impute import SimpleImputer
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import OneHotEncoder, StandardScaler

BASE_DIR = Path(__file__).resolve().parents[1]
DATASETS_DIR = BASE_DIR / "datasets"


def _read_csv(name: str, source: str = "synthetic") -> pd.DataFrame:
    synthetic_path = DATASETS_DIR / "synthetic" / f"{name}.csv"
    real_path = DATASETS_DIR / "real" / "imported" / f"{name}.csv"

    if source == "real":
        if not real_path.exists():
            raise ValueError("REAL_DATA_INSUFFICIENT: no validated real dataset has been imported")
        frame = pd.read_csv(real_path)
        frame = frame.drop_duplicates().copy()
        frame["__provenance"] = "real"
        if len(frame) < 20:
            raise ValueError("REAL_DATA_INSUFFICIENT: at least 20 real observations are required")
        return frame

    if source == "hybrid":
        synthetic_frame = pd.read_csv(synthetic_path)
        synthetic_frame["__provenance"] = "synthetic"
        frames = [synthetic_frame]
        if real_path.exists():
            real_frame = pd.read_csv(real_path).drop_duplicates().copy()
            if len(real_frame) >= 20:
                ratio = float(getattr(settings, "ML_REAL_RATIO", 0.3))
                ratio = min(max(ratio, 0.0), 1.0)
                if ratio > 0:
                    synthetic_count = max(20, round(len(real_frame) * (1 - ratio) / ratio))
                    synthetic_frame = synthetic_frame.sample(n=min(len(synthetic_frame), synthetic_count), random_state=2026)
                real_frame["__provenance"] = "real"
                frames.append(real_frame)
            else:
                return synthetic_frame
        return pd.concat(frames, ignore_index=True).drop_duplicates()

    if not synthetic_path.exists():
        raise FileNotFoundError(f"Dataset not found: {synthetic_path}")
    frame = pd.read_csv(synthetic_path)
    frame["__provenance"] = "synthetic"
    return frame.drop_duplicates()


def load_dataset(name: str, source: str = "synthetic") -> pd.DataFrame:
    return _read_csv(name, source)


def clean(frame: pd.DataFrame, drop: tuple[str, ...] = ()) -> pd.DataFrame:
    cleaned = frame.drop(columns=list(drop), errors="ignore").replace([float("inf"), float("-inf")], pd.NA)
    return cleaned.dropna(how="all")


def regression_preprocessor(feature_names: list[str]) -> ColumnTransformer:
    numeric = [name for name in feature_names if name]
    return ColumnTransformer([
        ("numeric", Pipeline([("imputer", SimpleImputer(strategy="median")), ("scaler", StandardScaler())]), numeric),
    ])


def supervised_preprocessor(feature_names: list[str], categorical: list[str]) -> ColumnTransformer:
    categorical = [name for name in categorical if name in feature_names]
    numeric = [name for name in feature_names if name not in categorical]
    return ColumnTransformer([
        ("numeric", Pipeline([("imputer", SimpleImputer(strategy="median")), ("scaler", StandardScaler())]), numeric),
        ("categorical", Pipeline([("imputer", SimpleImputer(strategy="most_frequent")), ("encoder", OneHotEncoder(handle_unknown="ignore"))]), categorical),
    ])


def clustering_preprocessor(feature_names: list[str], categorical: list[str]) -> ColumnTransformer:
    return supervised_preprocessor(feature_names, categorical)
