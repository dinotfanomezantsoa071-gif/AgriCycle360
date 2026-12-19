import hashlib
import logging
from datetime import datetime
from typing import Any

import requests
from django.conf import settings
from django.core.cache import cache
from django.utils import timezone

logger = logging.getLogger(__name__)


class OpenWeatherError(Exception):
    def __init__(
        self,
        code: str,
        message: str,
        *,
        status_code: int = 502,
        upstream_status: int | None = None,
    ):
        super().__init__(message)
        self.code = code
        self.message = message
        self.status_code = status_code
        self.upstream_status = upstream_status


class OpenWeatherClient:
    def _get(self, endpoint: str, latitude: float, longitude: float) -> tuple[dict[str, Any], datetime]:
        api_key = getattr(settings, "OPENWEATHER_API_KEY", "")
        if not getattr(settings, "OPENWEATHER_ENABLED", False):
            raise OpenWeatherError(
                "WEATHER_DISABLED",
                "La collecte OpenWeather est désactivée.",
                status_code=503,
            )
        if not api_key:
            raise OpenWeatherError(
                "WEATHER_API_KEY_MISSING",
                "La clé OpenWeather n'est pas configurée dans le service météo.",
                status_code=503,
            )

        cache_material = f"{endpoint}:{latitude:.6f}:{longitude:.6f}"
        cache_digest = hashlib.sha256(cache_material.encode()).hexdigest()
        cache_key = f"openweather:{cache_digest}"
        cached = cache.get(cache_key)
        if cached is not None:
            return cached

        url = f"{getattr(settings, 'OPENWEATHER_BASE_URL').rstrip('/')}/{endpoint}"
        try:
            response = requests.get(
                url,
                params={
                    "lat": latitude,
                    "lon": longitude,
                    "appid": api_key,
                    "units": "metric",
                    "lang": "fr",
                },
                timeout=getattr(settings, "OPENWEATHER_TIMEOUT", 8),
            )
        except requests.RequestException as exception:
            logger.warning("OpenWeather request failed for endpoint %s (%s).", endpoint, type(exception).__name__)
            raise OpenWeatherError(
                "OPENWEATHER_UNAVAILABLE",
                "Le service OpenWeather est injoignable.",
                status_code=502,
            ) from exception

        if not response.ok:
            upstream_status = response.status_code
            logger.warning("OpenWeather returned HTTP %s for endpoint %s.", upstream_status, endpoint)
            if upstream_status == 429:
                status_code = 429
                code = "OPENWEATHER_RATE_LIMITED"
                message = "La limite de requêtes OpenWeather a été atteinte."
            elif upstream_status == 404:
                status_code = 404
                code = "OPENWEATHER_LOCATION_NOT_FOUND"
                message = "OpenWeather ne dispose pas de données pour cette localisation."
            elif upstream_status in {401, 403}:
                status_code = 502
                code = "OPENWEATHER_AUTHENTICATION_FAILED"
                message = "OpenWeather a refusé les identifiants configurés."
            else:
                status_code = 502
                code = "OPENWEATHER_UPSTREAM_ERROR"
                message = "OpenWeather a retourné une erreur."
            raise OpenWeatherError(
                code,
                message,
                status_code=status_code,
                upstream_status=upstream_status,
            )

        try:
            payload = response.json()
        except ValueError as exception:
            raise OpenWeatherError(
                "OPENWEATHER_INVALID_RESPONSE",
                "OpenWeather a retourné un JSON invalide.",
                status_code=502,
            ) from exception

        if not isinstance(payload, dict):
            raise OpenWeatherError(
                "OPENWEATHER_INVALID_RESPONSE",
                "OpenWeather a retourné une réponse inattendue.",
                status_code=502,
            )

        result = (payload, timezone.now())
        cache.set(cache_key, result, timeout=getattr(settings, "OPENWEATHER_CACHE_DURATION", 1800))
        return result

    def current(self, latitude: float, longitude: float) -> tuple[dict[str, Any], datetime]:
        return self._get("weather", latitude, longitude)

    def forecast(self, latitude: float, longitude: float) -> tuple[dict[str, Any], datetime]:
        return self._get("forecast", latitude, longitude)

    def air_quality(self, latitude: float, longitude: float) -> tuple[dict[str, Any], datetime]:
        return self._get("air_pollution", latitude, longitude)
