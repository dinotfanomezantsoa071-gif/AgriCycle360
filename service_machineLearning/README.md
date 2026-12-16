# AgriCycle360 Machine-Learning Service

Django REST service for compost quality, maturation, inventory, agriculture, yield, waste classification, waste clustering, and farm segmentation.

## Setup

```powershell
cd C:\DINOT_PROJET\AgriCycle360\service_machineLearning
.\.venv\Scripts\python.exe -m pip install -r requirements.txt
Copy-Item .env.example .env
.\.venv\Scripts\python.exe manage.py migrate
.\.venv\Scripts\python.exe scripts\generate_datasets.py
.\.venv\Scripts\python.exe manage.py runserver 127.0.0.1:8002
```

## Training sources

`ML_DATA_SOURCE=synthetic|real|hybrid`. The synthetic source uses `datasets/synthetic/`. Real imports are stored in `datasets/real/imported/`; this directory is never populated with fake real data. Hybrid combines synthetic rows with successfully imported real rows.

Protected training/import operations accept `X-ML-Admin-Token` or `Authorization: Bearer <ML_ADMIN_TOKEN>`. They can alternatively authenticate with `X-ML-Signature: HMAC-SHA256(raw_body, ML_HMAC_SHARED_KEY)`.

## API

- `GET /api/health/`, `GET /api/status/`, `GET /api/models/`
- `POST /api/train/` with `{"source":"synthetic|real|hybrid"}`
- `POST /api/training/<model_name>/`
- `POST /api/predict/compost-quality/`
- `POST /api/predict/maturation/`
- `POST /api/predict/inventory/`
- `POST /api/predict/agriculture/` and `/api/predict/yield/`
- `POST /api/predict/waste-classification/`
- `POST /api/predict/clustering/`
- `POST /api/predict/farm-segmentation/`
- `POST /api/integration/import-real/<resource>/`
- `POST /api/integration/sync/<resource>/`

Prediction request bodies contain feature fields directly or under `features`. Imported real payloads use `{"resource":"compost","rows":[...]}`.

Laravel real-data fetches use `LARAVEL_API_BASE_URL`, `LARAVEL_API_TOKEN`, and optionally `ML_HMAC_SHARED_KEY`.
Set `LARAVEL_API_TOKEN` in this service to the same value as Laravel's `ML_SERVICE_TOKEN`. The service sends it as `X-ML-Service-Token` when reading Laravel's ML export endpoint. Set the same `ML_ADMIN_TOKEN` in Laravel and this service for Laravel-to-ML requests.

## Tests

```powershell
.\.venv\Scripts\python.exe manage.py test tests.test_api
```
