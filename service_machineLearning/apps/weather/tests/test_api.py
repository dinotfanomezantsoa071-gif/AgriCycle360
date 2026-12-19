from datetime import datetime, timedelta, timezone
from unittest.mock import patch

from django.core.cache import cache
from django.test import TestCase, override_settings
from rest_framework.test import APIClient

from apps.weather.models import WeatherLocation, WeatherObservation


class FakeResponse:
    status_code = 200
    ok = True

    def __init__(self, payload, status_code=200):
        self.payload = payload
        self.status_code = status_code
        self.ok = 200 <= status_code < 300

    def json(self):
        return self.payload


@override_settings(ML_ADMIN_TOKEN="weather-service-token")
class WeatherApiTests(TestCase):
    def setUp(self):
        cache.clear()
        self.client = APIClient()
        self.client.credentials(HTTP_X_ML_ADMIN_TOKEN="weather-service-token")
        self.location = WeatherLocation.objects.create(
            farm_id=74,
            name="Farm 74",
            latitude="-19.100000",
            longitude="47.200000",
        )

    def test_weather_endpoint_rejects_requests_without_service_token(self):
        self.client.credentials()

        response = self.client.get("/api/weather/status/", {"farm_id": 74})

        self.assertEqual(response.status_code, 403)

    def test_location_endpoint_rejects_invalid_coordinates(self):
        response = self.client.post(
            "/api/weather/locations/",
            {"farm_id": 75, "name": "Invalid", "latitude": 91, "longitude": 47},
            format="json",
        )

        self.assertEqual(response.status_code, 400)
        self.assertFalse(WeatherLocation.objects.filter(farm_id=75).exists())

    def test_location_endpoint_updates_existing_farm_location_without_duplicates(self):
        payload = {
            "farm_id": 74,
            "name": "Updated farm location",
            "latitude": "-20.250000",
            "longitude": "46.750000",
        }

        response = self.client.post("/api/weather/locations/", payload, format="json")

        self.assertEqual(response.status_code, 200)
        self.assertEqual(WeatherLocation.objects.filter(farm_id=74).count(), 1)
        self.location.refresh_from_db()
        self.assertEqual(self.location.name, "Updated farm location")
        self.assertEqual(str(self.location.latitude), "-20.250000")

    def test_changing_coordinates_preserves_history_without_serving_old_location_as_current(self):
        observed_at = datetime.now(timezone.utc) - timedelta(minutes=5)
        observation = WeatherObservation.objects.create(
            location=self.location,
            data_type=WeatherObservation.DataType.CURRENT,
            observed_at=observed_at,
            retrieved_at=observed_at,
            latitude=self.location.latitude,
            longitude=self.location.longitude,
            temperature_c=22,
        )

        self.client.post("/api/weather/locations/", {
            "farm_id": 74,
            "name": "Moved farm",
            "latitude": "-20.250000",
            "longitude": "46.750000",
        }, format="json")
        current_response = self.client.get("/api/weather/current/", {"farm_id": 74})
        summary_response = self.client.get("/api/weather/summary/", {"farm_id": 74})

        self.assertEqual(current_response.status_code, 404)
        self.assertEqual(len(summary_response.json()["history"]), 1)
        self.assertEqual(summary_response.json()["history"][0]["id"], observation.id)
        self.assertEqual(summary_response.json()["history"][0]["latitude"], "-19.100000")

    def test_current_endpoint_returns_saved_observation_and_freshness(self):
        observation = WeatherObservation.objects.create(
            location=self.location,
            data_type=WeatherObservation.DataType.CURRENT,
            observed_at=datetime.now(timezone.utc) - timedelta(minutes=5),
            retrieved_at=datetime.now(timezone.utc) - timedelta(minutes=1),
            latitude=self.location.latitude,
            longitude=self.location.longitude,
            temperature_c=22.5,
            humidity_pct=70,
        )

        response = self.client.get("/api/weather/current/", {"farm_id": 74})

        self.assertEqual(response.status_code, 200)
        self.assertEqual(response.json()["data"]["id"], observation.id)
        self.assertEqual(response.json()["data"]["temperature_c"], 22.5)
        self.assertFalse(response.json()["stale"])

    def test_current_endpoint_reports_missing_data_explicitly(self):
        response = self.client.get("/api/weather/current/", {"farm_id": 74})

        self.assertEqual(response.status_code, 404)
        self.assertEqual(response.json()["code"], "WEATHER_DATA_UNAVAILABLE")

    def test_forecast_endpoint_returns_only_forecast_observations(self):
        now = datetime.now(timezone.utc)
        forecast = WeatherObservation.objects.create(
            location=self.location,
            data_type=WeatherObservation.DataType.FORECAST,
            observed_at=now + timedelta(hours=3),
            retrieved_at=now,
            latitude=self.location.latitude,
            longitude=self.location.longitude,
            temperature_c=24,
        )
        WeatherObservation.objects.create(
            location=self.location,
            data_type=WeatherObservation.DataType.CURRENT,
            observed_at=now - timedelta(minutes=1),
            retrieved_at=now,
            latitude=self.location.latitude,
            longitude=self.location.longitude,
            temperature_c=22,
        )

        response = self.client.get("/api/weather/forecast/", {"farm_id": 74})

        self.assertEqual(response.status_code, 200)
        self.assertEqual(len(response.json()["data"]), 1)
        self.assertEqual(response.json()["data"][0]["id"], forecast.id)
        self.assertEqual(response.json()["data"][0]["data_type"], "forecast")

    def test_air_quality_endpoint_returns_saved_pollutant_values(self):
        observation = WeatherObservation.objects.create(
            location=self.location,
            data_type=WeatherObservation.DataType.AIR_QUALITY,
            observed_at=datetime.now(timezone.utc),
            retrieved_at=datetime.now(timezone.utc),
            latitude=self.location.latitude,
            longitude=self.location.longitude,
            aqi=2,
            pm2_5=4.2,
        )

        response = self.client.get("/api/weather/air-quality/", {"farm_id": 74})

        self.assertEqual(response.status_code, 200)
        self.assertEqual(response.json()["data"]["id"], observation.id)
        self.assertEqual(response.json()["data"]["aqi"], 2)
        self.assertIsNone(response.json()["data"]["pm10"])

    def test_history_endpoint_rejects_reversed_period(self):
        response = self.client.get(
            "/api/weather/history/",
            {
                "farm_id": 74,
                "start_at": "2026-12-17T00:00:00Z",
                "end_at": "2026-12-16T00:00:00Z",
            },
        )

        self.assertEqual(response.status_code, 400)
        self.assertIn("start_at", response.json())

    @override_settings(OPENWEATHER_ENABLED=True, OPENWEATHER_API_KEY="test-weather-key")
    @patch("apps.weather.clients.openweather.requests.get")
    def test_sync_saves_current_weather_and_repeated_sync_does_not_duplicate(self, get):
        observed_at = datetime.now(timezone.utc)
        get.return_value = FakeResponse({
            "dt": int(observed_at.timestamp()),
            "main": {"temp": 19, "humidity": 60},
            "wind": {"speed": 2.4},
        })
        payload = {"farm_id": 74, "data_type": WeatherObservation.DataType.CURRENT}

        first = self.client.post("/api/weather/sync/", payload, format="json")
        second = self.client.post("/api/weather/sync/", payload, format="json")

        self.assertEqual(first.status_code, 200)
        self.assertEqual(second.status_code, 200)
        self.assertEqual(WeatherObservation.objects.filter(
            location=self.location,
            data_type=WeatherObservation.DataType.CURRENT,
        ).count(), 1)
        self.assertEqual(get.call_count, 1)

    @override_settings(OPENWEATHER_ENABLED=True, OPENWEATHER_API_KEY="")
    @patch("apps.weather.clients.openweather.requests.get")
    def test_sync_returns_key_configuration_error_without_calling_openweather(self, get):
        response = self.client.post(
            "/api/weather/sync/",
            {"farm_id": 74, "data_type": WeatherObservation.DataType.CURRENT},
            format="json",
        )

        self.assertEqual(response.status_code, 503)
        self.assertEqual(response.json()["code"], "WEATHER_API_KEY_MISSING")
        get.assert_not_called()

    @override_settings(OPENWEATHER_ENABLED=True, OPENWEATHER_API_KEY="test-weather-key")
    @patch("apps.weather.clients.openweather.requests.get")
    def test_upstream_rate_limit_keeps_the_last_valid_observation(self, get):
        previous = WeatherObservation.objects.create(
            location=self.location,
            data_type=WeatherObservation.DataType.CURRENT,
            observed_at=datetime.now(timezone.utc) - timedelta(hours=1),
            retrieved_at=datetime.now(timezone.utc) - timedelta(hours=1),
            temperature_c=18,
        )
        get.return_value = FakeResponse({}, status_code=429)

        response = self.client.post(
            "/api/weather/sync/",
            {"farm_id": 74, "data_type": WeatherObservation.DataType.CURRENT},
            format="json",
        )

        self.assertEqual(response.status_code, 429)
        self.assertEqual(WeatherObservation.objects.count(), 1)
        self.assertTrue(WeatherObservation.objects.filter(pk=previous.pk, temperature_c=18).exists())

    def test_summary_exposes_ml_readiness_without_claiming_model_weather_features(self):
        WeatherObservation.objects.create(
            location=self.location,
            data_type=WeatherObservation.DataType.CURRENT,
            observed_at=datetime.now(timezone.utc) - timedelta(minutes=5),
            retrieved_at=datetime.now(timezone.utc) - timedelta(minutes=2),
            latitude=self.location.latitude,
            longitude=self.location.longitude,
            temperature_c=20,
        )
        WeatherObservation.objects.create(
            location=self.location,
            data_type=WeatherObservation.DataType.FORECAST,
            observed_at=datetime.now(timezone.utc) + timedelta(hours=3),
            retrieved_at=datetime.now(timezone.utc),
            latitude=self.location.latitude,
            longitude=self.location.longitude,
            temperature_c=25,
        )

        response = self.client.get("/api/weather/summary/", {"farm_id": 74})

        self.assertEqual(response.status_code, 200)
        self.assertEqual(len(response.json()["history"]), 1)
        self.assertEqual(response.json()["history"][0]["data_type"], "current")
        self.assertEqual(len(response.json()["forecast"]), 1)
        self.assertTrue(response.json()["ml_context"]["forecast_records_excluded_from_observed_history"])
        self.assertFalse(response.json()["ml_context"]["active_yield_model_uses_weather_features"])

    def test_ml_context_endpoint_excludes_forecasts_and_data_retrieved_after_cutoff(self):
        as_of = datetime.now(timezone.utc)
        start_at = as_of - timedelta(days=1)
        WeatherObservation.objects.create(
            location=self.location,
            data_type=WeatherObservation.DataType.CURRENT,
            observed_at=as_of - timedelta(minutes=10),
            retrieved_at=as_of - timedelta(minutes=5),
            latitude=self.location.latitude,
            longitude=self.location.longitude,
            temperature_c=20,
        )
        WeatherObservation.objects.create(
            location=self.location,
            data_type=WeatherObservation.DataType.CURRENT,
            observed_at=as_of - timedelta(minutes=2),
            retrieved_at=as_of + timedelta(minutes=1),
            latitude=self.location.latitude,
            longitude=self.location.longitude,
            temperature_c=30,
        )
        WeatherObservation.objects.create(
            location=self.location,
            data_type=WeatherObservation.DataType.FORECAST,
            observed_at=as_of - timedelta(minutes=1),
            retrieved_at=as_of - timedelta(minutes=1),
            latitude=self.location.latitude,
            longitude=self.location.longitude,
            temperature_c=35,
        )

        response = self.client.get("/api/weather/ml/context/", {
            "farm_id": 74,
            "start_at": start_at.isoformat(),
            "end_at": as_of.isoformat(),
            "as_of": as_of.isoformat(),
        })

        self.assertEqual(response.status_code, 200)
        self.assertEqual(response.json()["count"], 1)
        self.assertEqual(response.json()["data"][0]["temperature_c"], 20)
        self.assertFalse(response.json()["forecast_records_included"])
