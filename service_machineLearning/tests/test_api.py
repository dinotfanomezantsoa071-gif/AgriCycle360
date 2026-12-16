import hashlib
import hmac
import json
from unittest.mock import patch

from django.test import TestCase, override_settings
from rest_framework.test import APIClient

from ml_engine.real_client import LaravelRealDataClient, laravel_headers


class MachineLearningApiTests(TestCase):
    def setUp(self):
        self.client = APIClient()

    def test_health(self):
        response = self.client.get("/api/health/")
        self.assertEqual(response.status_code, 200)
        self.assertEqual(response.json()["status"], "ok")

    @override_settings(LARAVEL_API_TOKEN="shared-token", ML_HMAC_SHARED_KEY="")
    def test_laravel_export_uses_the_service_token_header(self):
        with patch("ml_engine.real_client.requests.post") as post:
            post.return_value.json.return_value = {"data": []}
            rows = LaravelRealDataClient(base_url="http://laravel.test/api/v1").fetch_export("farms", 1)

        self.assertEqual(rows, [])
        self.assertEqual(post.call_args.args[0], "http://laravel.test/api/v1/ml/export")
        self.assertEqual(post.call_args.kwargs["headers"]["X-ML-Service-Token"], "shared-token")
        self.assertNotIn("Authorization", post.call_args.kwargs["headers"])

    @override_settings(LARAVEL_API_TOKEN="api-token", ML_HMAC_SHARED_KEY="")
    def test_laravel_api_fetch_keeps_bearer_authentication(self):
        headers = laravel_headers()

        self.assertEqual(headers["Authorization"], "Bearer api-token")
        self.assertNotIn("X-ML-Service-Token", headers)

    @override_settings(ML_ADMIN_TOKEN="test-admin", ML_HMAC_SHARED_KEY="")
    def test_sync_skips_an_empty_laravel_export(self):
        with patch("apps.integration.views.LaravelRealDataClient.fetch_export", return_value=[]), patch(
            "apps.integration.views.LaravelRealDataClient.import_csv"
        ) as import_csv:
            response = self.client.post(
                "/api/integration/sync/",
                {"domain": "waste", "farm_id": 1},
                format="json",
                HTTP_AUTHORIZATION="Bearer test-admin",
            )

        self.assertEqual(response.status_code, 200)
        self.assertEqual(response.json()["status"], "skipped")
        self.assertEqual(response.json()["reason"], "no_data")
        import_csv.assert_not_called()

    def test_training_requires_admin_authentication(self):
        response = self.client.post("/api/train/", {"source": "synthetic"}, format="json")
        self.assertIn(response.status_code, (401, 503))

    @override_settings(ML_ADMIN_TOKEN="test-admin", ML_HMAC_SHARED_KEY="")
    def test_train_and_status(self):
        response = self.client.post(
            "/api/train/",
            {"source": "synthetic"},
            format="json",
            HTTP_X_ML_ADMIN_TOKEN="test-admin",
        )
        self.assertEqual(response.status_code, 200, response.content)
        self.assertGreaterEqual(response.json()["count"], 7)
        status = self.client.get("/api/status/")
        self.assertEqual(status.status_code, 200)
        self.assertEqual(status.json()["status"], "ready")

    def test_hmac_authorized_real_import_with_payload(self):
        secret = "test-hmac"
        payload = {"resource": "compost", "rows": [{"batch_id": 9001, "temperature_c": 55, "quality": "high"}]}
        body = json.dumps(payload).encode()
        signature = hmac.new(secret.encode(), body, hashlib.sha256).hexdigest()
        with override_settings(ML_ADMIN_TOKEN="", ML_HMAC_SHARED_KEY=secret), patch(
            "apps.integration.views.LaravelRealDataClient.import_csv",
            return_value={"name": "compost", "path": "datasets/real/imported/compost.csv", "rows": 1},
        ):
            response = self.client.post(
                "/api/integration/import-real/",
                payload,
                format="json",
                HTTP_X_ML_SIGNATURE=signature,
            )
        self.assertEqual(response.status_code, 200, response.content)

    def test_canonical_api_aliases(self):
        status = self.client.get("/api/models/status/")
        training_status = self.client.get("/api/training/status/")
        integration_status = self.client.get("/api/integration/status/")
        self.assertEqual(status.status_code, 200)
        self.assertEqual(training_status.status_code, 200)
        self.assertEqual(integration_status.status_code, 200)

    def test_lazy_compost_prediction(self):
        response = self.client.post(
            "/api/predict/compost-quality/",
            {"temperature_c": 55, "humidity_pct": 60, "ph": 7.0, "duration_days": 45, "material_type": "mixed"},
            format="json",
        )
        self.assertEqual(response.status_code, 200, response.content)
        self.assertIn("prediction", response.json())

    def test_invalid_prediction_payload(self):
        response = self.client.post("/api/predict/compost-quality/", [], format="json")
        self.assertEqual(response.status_code, 400)
