import json
from unittest.mock import patch

import requests
from django.core.cache import cache
from django.test import SimpleTestCase, override_settings

from apps.weather.clients.openweather import OpenWeatherClient, OpenWeatherError


class FakeResponse:
    def __init__(self, status_code, payload):
        self.status_code = status_code
        self.ok = 200 <= status_code < 300
        self.payload = payload

    def json(self):
        return self.payload


class OpenWeatherClientTests(SimpleTestCase):
    def setUp(self):
        cache.clear()

    @override_settings(
        OPENWEATHER_ENABLED=True,
        OPENWEATHER_API_KEY="test-weather-key",
        OPENWEATHER_BASE_URL="https://weather.test/data/2.5",
        OPENWEATHER_TIMEOUT=4,
        OPENWEATHER_CACHE_DURATION=900,
    )
    @patch("apps.weather.clients.openweather.requests.get")
    def test_successful_request_uses_configured_credentials_and_timeout(self, get):
        get.return_value = FakeResponse(200, {"main": {"temp": 18}, "dt": 1})

        payload, retrieved_at = OpenWeatherClient().current(-19.1, 47.2)

        self.assertEqual(payload["main"]["temp"], 18)
        self.assertIsNotNone(retrieved_at)
        self.assertEqual(get.call_args.args[0], "https://weather.test/data/2.5/weather")
        self.assertEqual(get.call_args.kwargs["params"]["appid"], "test-weather-key")
        self.assertEqual(get.call_args.kwargs["timeout"], 4)

    @override_settings(OPENWEATHER_ENABLED=True, OPENWEATHER_API_KEY="")
    @patch("apps.weather.clients.openweather.requests.get")
    def test_missing_api_key_returns_configuration_error_without_request(self, get):
        with self.assertRaises(OpenWeatherError) as raised:
            OpenWeatherClient().current(-19.1, 47.2)

        self.assertEqual(raised.exception.code, "WEATHER_API_KEY_MISSING")
        self.assertEqual(raised.exception.status_code, 503)
        get.assert_not_called()

    @override_settings(OPENWEATHER_ENABLED=False, OPENWEATHER_API_KEY="test-weather-key")
    @patch("apps.weather.clients.openweather.requests.get")
    def test_disabled_service_does_not_make_a_request(self, get):
        with self.assertRaises(OpenWeatherError) as raised:
            OpenWeatherClient().current(-19.1, 47.2)

        self.assertEqual(raised.exception.code, "WEATHER_DISABLED")
        get.assert_not_called()

    @override_settings(OPENWEATHER_ENABLED=True, OPENWEATHER_API_KEY="test-weather-key")
    @patch("apps.weather.clients.openweather.requests.get")
    def test_invalid_key_response_is_reported_without_returning_the_key(self, get):
        get.return_value = FakeResponse(401, {"message": "invalid API key"})

        with self.assertRaises(OpenWeatherError) as raised:
            OpenWeatherClient().current(-19.1, 47.2)

        self.assertEqual(raised.exception.code, "OPENWEATHER_AUTHENTICATION_FAILED")
        self.assertEqual(raised.exception.upstream_status, 401)
        self.assertNotIn("test-weather-key", str(raised.exception))

    @override_settings(OPENWEATHER_ENABLED=True, OPENWEATHER_API_KEY="test-weather-key")
    @patch("apps.weather.clients.openweather.requests.get")
    def test_forbidden_not_found_and_server_errors_are_mapped_explicitly(self, get):
        for upstream_status, expected_code, expected_status in [
            (403, "OPENWEATHER_AUTHENTICATION_FAILED", 502),
            (404, "OPENWEATHER_LOCATION_NOT_FOUND", 404),
            (503, "OPENWEATHER_UPSTREAM_ERROR", 502),
        ]:
            with self.subTest(upstream_status=upstream_status):
                cache.clear()
                get.return_value = FakeResponse(upstream_status, {})

                with self.assertRaises(OpenWeatherError) as raised:
                    OpenWeatherClient().current(-19.1, 47.2)

                self.assertEqual(raised.exception.code, expected_code)
                self.assertEqual(raised.exception.status_code, expected_status)
                self.assertEqual(raised.exception.upstream_status, upstream_status)

    @override_settings(OPENWEATHER_ENABLED=True, OPENWEATHER_API_KEY="test-weather-key")
    @patch("apps.weather.clients.openweather.requests.get")
    def test_upstream_rate_limit_is_reported_and_cached_successes_avoid_repeat_calls(self, get):
        get.return_value = FakeResponse(429, {})

        with self.assertRaises(OpenWeatherError) as raised:
            OpenWeatherClient().current(-19.1, 47.2)

        self.assertEqual(raised.exception.status_code, 429)
        self.assertEqual(raised.exception.upstream_status, 429)
        get.assert_called_once()

        cache.clear()
        get.return_value = FakeResponse(200, {"dt": 1})
        client = OpenWeatherClient()
        client.current(-19.1, 47.2)
        client.current(-19.1, 47.2)

        self.assertEqual(get.call_count, 2)

    @override_settings(OPENWEATHER_ENABLED=True, OPENWEATHER_API_KEY="test-weather-key")
    @patch("apps.weather.clients.openweather.requests.get")
    def test_network_failure_does_not_expose_request_url_or_key(self, get):
        get.side_effect = requests.Timeout("request timed out")

        with self.assertRaises(OpenWeatherError) as raised:
            OpenWeatherClient().current(-19.1, 47.2)

        self.assertEqual(raised.exception.code, "OPENWEATHER_UNAVAILABLE")
        self.assertNotIn("test-weather-key", str(raised.exception))

    @override_settings(OPENWEATHER_ENABLED=True, OPENWEATHER_API_KEY="test-weather-key")
    @patch("apps.weather.clients.openweather.requests.get")
    def test_invalid_json_response_is_rejected(self, get):
        response = FakeResponse(200, {})
        response.json = lambda: json.loads("{")
        get.return_value = response

        with self.assertRaises(OpenWeatherError) as raised:
            OpenWeatherClient().current(-19.1, 47.2)

        self.assertEqual(raised.exception.code, "OPENWEATHER_INVALID_RESPONSE")
