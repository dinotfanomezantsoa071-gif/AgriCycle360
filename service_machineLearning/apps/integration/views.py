import csv
import hashlib
import hmac
import json

import requests
from django.conf import settings
from rest_framework.decorators import api_view
from rest_framework.response import Response

from ml_engine.model_registry import ModelRegistry
from ml_engine.real_client import LaravelRealDataClient
from ml_engine.training import TrainingManager
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parents[2]
REGISTRY = ModelRegistry(BASE_DIR / "models")


def authorized(request) -> tuple[bool, str]:
    admin_token = getattr(settings, "ML_ADMIN_TOKEN", "")
    shared_key = getattr(settings, "ML_HMAC_SHARED_KEY", "")

    supplied_token = request.headers.get("X-ML-Admin-Token", "")
    authorization = request.headers.get("Authorization", "")
    if authorization.startswith("Bearer "):
        supplied_token = authorization[7:].strip()

    token_ok = bool(admin_token) and hmac.compare_digest(supplied_token, admin_token)

    signature_ok = False
    if shared_key:
        signature = request.headers.get("X-ML-Signature", "")
        body = request.body or b""
        candidates = [body]
        try:
            parsed = json.loads(body)
            candidates.extend([
                json.dumps(parsed, ensure_ascii=False).encode(),
                json.dumps(parsed, ensure_ascii=False, separators=(",", ":")).encode(),
                json.dumps(parsed, ensure_ascii=False, sort_keys=True).encode(),
                json.dumps(parsed, ensure_ascii=False, sort_keys=True, separators=(",", ":")).encode(),
            ])
        except Exception:
            pass
        signature_ok = any(
            hmac.compare_digest(signature.lower(), hmac.new(shared_key.encode(), candidate, hashlib.sha256).hexdigest().lower())
            for candidate in candidates
        )

    if token_ok or signature_ok:
        return True, "authorized"
    if not admin_token and not shared_key:
        return False, "ML_ADMIN_TOKEN or ML_HMAC_SHARED_KEY is not configured"
    return False, "invalid ML admin token or HMAC signature"


def predict(name: str, payload: dict):
    if not isinstance(payload, dict):
        raise ValueError("request body must be an object")
    manager = TrainingManager()
    try:
        model, record = manager.load(name)
    except FileNotFoundError:
        manager.train_all("synthetic")
        model, record = manager.load(name)
    features = payload.get("features", payload)
    if not isinstance(features, dict):
        raise ValueError("features must be an object")
    import pandas as pd
    frame = pd.DataFrame([features])
    prediction = model.predict(frame)
    result = {"prediction": prediction[0].item() if hasattr(prediction[0], "item") else prediction[0], "model": name, "version": record.get("version")}
    if hasattr(model, "predict_proba"):
        probabilities = model.predict_proba(frame)[0]
        result["probabilities"] = {str(label): round(float(prob), 6) for label, prob in zip(model.classes_, probabilities)}
    return result


@api_view(["GET"])
def health(request):
    return Response({"status": "ok", "service": "AgriCycle360 ML", "models": REGISTRY.list_models()})


@api_view(["GET"])
def models(request):
    return Response({"count": len(REGISTRY.list_models()), "models": REGISTRY.list_models()})


@api_view(["GET"])
def status(request):
    records = REGISTRY.list_models()
    return Response({"status": "ready" if records else "untrained", "count": len(records), "models": records})


@api_view(["POST"])
def train(request):
    ok, reason = authorized(request)
    if not ok:
        return Response({"detail": reason}, status=401)
    source = request.data.get("source") or getattr(settings, "ML_DATA_SOURCE", "synthetic")
    real_ratio = request.data.get("real_ratio")
    if real_ratio is not None:
        try:
            settings.ML_REAL_RATIO = min(max(float(real_ratio), 0.0), 1.0)
        except (TypeError, ValueError):
            return Response({"detail": "real_ratio must be between 0 and 1"}, status=400)
    try:
        records = TrainingManager().train_all(source)
    except (ValueError, FileNotFoundError) as exc:
        return Response({"detail": str(exc)}, status=400)
    return Response({"status": "trained", "source": source, "count": len(records), "models": records})


@api_view(["POST"])
def train_model(request, model_name=None):
    ok, reason = authorized(request)
    if not ok:
        return Response({"detail": reason}, status=401)
    name = model_name or request.data.get("name")
    source = request.data.get("source") or getattr(settings, "ML_DATA_SOURCE", "synthetic")
    specs = {
        "compost_quality": ("compost_quality", "compost", "quality", ["temperature_c", "humidity_pct", "ph", "duration_days", "material_type"], ["material_type"]),
        "compost_maturation": ("compost_maturation", "compost_maturation", "remaining_days", ["temperature_c", "humidity_pct", "ph", "material_type"], ["material_type"]),
        "inventory": ("inventory", "inventory", "future_stock", ["initial_stock", "entries", "outputs", "consumption_history", "product_type", "period", "usage_frequency"], ["product_type"]),
        "agriculture_yield": ("agriculture_yield", "agriculture", "yield_t_ha", ["area_ha", "crop", "season", "seeds_kg", "fertilizer_kg", "irrigation_index"], ["crop", "season"]),
        "waste_classification": ("waste_classification", "waste", "waste_type", ["quantity_kg", "humidity_pct", "origin"], ["origin"]),
    }
    try:
        manager = TrainingManager()
        if name in specs:
            record = manager.train_supervised(*specs[name], source=source)
        elif name == "waste_clustering":
            record = manager.train_clustering(name, "waste", ["quantity_kg", "humidity_pct", "origin"], ["origin"], source)
        elif name == "farm_segmentation":
            record = manager.train_clustering(name, "farms", ["surface_ha", "annual_production_t", "farm_type", "resource_score", "activity_score"], ["farm_type"], source)
        else:
            return Response({"detail": "unknown model name"}, status=404)
    except (ValueError, FileNotFoundError) as exc:
        return Response({"detail": str(exc)}, status=400)
    return Response({"status": "trained", "model": record})


@api_view(["POST"])
def predict_compost(request):
    try:
        return Response(predict("compost_quality", request.data))
    except (ValueError, FileNotFoundError) as exc:
        return Response({"detail": str(exc)}, status=400)


@api_view(["POST"])
def predict_maturation(request):
    try:
        return Response(predict("compost_maturation", request.data))
    except (ValueError, FileNotFoundError) as exc:
        return Response({"detail": str(exc)}, status=400)


@api_view(["POST"])
def predict_inventory(request):
    try:
        return Response(predict("inventory", request.data))
    except (ValueError, FileNotFoundError) as exc:
        return Response({"detail": str(exc)}, status=400)


@api_view(["POST"])
def predict_agriculture(request):
    try:
        return Response(predict("agriculture_yield", request.data))
    except (ValueError, FileNotFoundError) as exc:
        return Response({"detail": str(exc)}, status=400)


@api_view(["POST"])
def predict_yield(request):
    return predict_agriculture(request)


@api_view(["POST"])
def predict_waste(request):
    try:
        return Response(predict("waste_classification", request.data))
    except (ValueError, FileNotFoundError) as exc:
        return Response({"detail": str(exc)}, status=400)


@api_view(["POST"])
def predict_clustering(request):
    try:
        return Response(predict("waste_clustering", request.data))
    except (ValueError, FileNotFoundError) as exc:
        return Response({"detail": str(exc)}, status=400)


@api_view(["POST"])
def predict_farm(request):
    try:
        return Response(predict("farm_segmentation", request.data))
    except (ValueError, FileNotFoundError) as exc:
        return Response({"detail": str(exc)}, status=400)


@api_view(["POST"])
def import_real(request, resource=None):
    ok, reason = authorized(request)
    if not ok:
        return Response({"detail": reason}, status=401)
    name = resource or request.data.get("resource")
    allowed = {"compost", "compost_maturation", "inventory", "agriculture", "waste", "farms"}
    if name not in allowed:
        return Response({"detail": "unknown resource"}, status=400)
    if request.data.get("rows"):
        try:
            imported = LaravelRealDataClient().import_csv(name, request.data["rows"])
            return Response({"status": "imported", "data": imported})
        except (ValueError, csv.Error) as exc:
            return Response({"detail": str(exc)}, status=400)
    try:
        rows = LaravelRealDataClient().fetch(request.data.get("endpoint", name))
        imported = LaravelRealDataClient().import_csv(name, rows)
    except requests.RequestException as exc:
        return Response({"detail": f"Laravel import failed: {exc}"}, status=502)
    except ValueError as exc:
        return Response({"detail": str(exc)}, status=400)
    return Response({"status": "imported", "data": imported})


@api_view(["POST"])
def sync_from_laravel(request, resource=None):
    ok, reason = authorized(request)
    if not ok:
        return Response({"detail": reason}, status=401)

    name = resource or request.data.get("domain") or request.data.get("resource")
    allowed = {"compost", "compost_maturation", "inventory", "agriculture", "waste", "farms"}
    if name not in allowed:
        return Response({"detail": "unknown resource"}, status=400)

    try:
        rows = LaravelRealDataClient().fetch_export(
            name,
            request.data.get("farm_id"),
            request.data.get("since"),
        )
        if not rows:
            return Response({"status": "skipped", "reason": "no_data", "data": {"name": name, "rows": 0}})
        imported = LaravelRealDataClient().import_csv(name, rows)
    except requests.RequestException as exc:
        return Response({"detail": f"Laravel import failed: {exc}"}, status=502)
    except ValueError as exc:
        return Response({"detail": str(exc)}, status=400)
    return Response({"status": "synced", "data": imported})
