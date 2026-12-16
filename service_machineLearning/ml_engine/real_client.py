import csv
import hashlib
import hmac
import io
from pathlib import Path

import requests
from django.conf import settings

BASE_DIR = Path(__file__).resolve().parents[1]
REAL_IMPORT_DIR = BASE_DIR / "datasets" / "real" / "imported"


def laravel_headers(payload: bytes = b"", *, service_token: bool = False) -> dict[str, str]:
    headers = {"Accept": "application/json", "Content-Type": "application/json"}
    token = getattr(settings, "LARAVEL_API_TOKEN", "")
    if token:
        if service_token:
            headers["X-ML-Service-Token"] = token
        else:
            headers["Authorization"] = f"Bearer {token}"
    shared = getattr(settings, "ML_HMAC_SHARED_KEY", "")
    if shared:
        headers["X-ML-Signature"] = hmac.new(shared.encode(), payload, hashlib.sha256).hexdigest()
    return headers


class LaravelRealDataClient:
    def __init__(self, base_url: str | None = None, timeout: int = 20):
        self.base_url = (base_url or getattr(settings, "LARAVEL_API_BASE_URL", "http://127.0.0.1:8000/api/v1")).rstrip("/")
        self.timeout = timeout

    def fetch(self, resource: str) -> list[dict]:
        response = requests.get(f"{self.base_url}/{resource}", headers=laravel_headers(), timeout=self.timeout)
        response.raise_for_status()
        body = response.json()
        if isinstance(body, dict):
            for key in ("data", "items", "results"):
                if isinstance(body.get(key), list):
                    return body[key]
            return [body]
        return body if isinstance(body, list) else []

    def fetch_export(self, resource: str, farm_id: int | None = None, since: str | None = None) -> list[dict]:
        payload = {"domain": resource, "farm_id": farm_id, "since": since}
        body = __import__("json").dumps({key: value for key, value in payload.items() if value is not None}).encode()
        response = requests.post(
            f"{self.base_url}/ml/export",
            data=body,
            headers=laravel_headers(body, service_token=True),
            timeout=self.timeout,
        )
        response.raise_for_status()
        result = response.json()
        rows = result.get("data", []) if isinstance(result, dict) else []
        if not isinstance(rows, list):
            return []
        return rows

    def import_csv(self, name: str, rows: list[dict]) -> dict:
        if not rows:
            raise ValueError("No rows returned")
        REAL_IMPORT_DIR.mkdir(parents=True, exist_ok=True)
        path = REAL_IMPORT_DIR / f"{name}.csv"
        text = io.StringIO()
        writer = csv.DictWriter(text, fieldnames=list(rows[0].keys()))
        writer.writeheader()
        writer.writerows(rows)
        path.write_text(text.getvalue(), encoding="utf-8")
        return {"name": name, "path": str(path), "rows": len(rows)}
