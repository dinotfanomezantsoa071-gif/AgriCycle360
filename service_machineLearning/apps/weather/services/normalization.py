import math
from datetime import datetime, timezone
from typing import Any

from apps.weather.clients.openweather import OpenWeatherError
from apps.weather.models import WeatherObservation


UNITS = {
    "temperature": "°C",
    "humidity": "%",
    "pressure": "hPa",
    "wind_speed": "m/s",
    "wind_direction": "degrees",
    "cloud_cover": "%",
    "precipitation": "mm",
    "air_pollutants": "µg/m³",
}


def _mapping(value: Any) -> dict[str, Any]:
    return value if isinstance(value, dict) else {}


def _number(data: dict[str, Any], key: str) -> float | None:
    value = data.get(key)
    if isinstance(value, bool) or not isinstance(value, (int, float)):
        return None
    result = float(value)
    return result if math.isfinite(result) else None


def _timestamp(value: Any):
    if isinstance(value, bool) or not isinstance(value, (int, float)):
        raise OpenWeatherError(
            "OPENWEATHER_INVALID_RESPONSE",
            "La réponse OpenWeather ne contient pas d'heure d'observation valide.",
            status_code=502,
        )
    try:
        return datetime.fromtimestamp(value, tz=timezone.utc)
    except (OverflowError, OSError, ValueError) as exception:
        raise OpenWeatherError(
            "OPENWEATHER_INVALID_RESPONSE",
            "La réponse OpenWeather contient une heure d'observation invalide.",
            status_code=502,
        ) from exception


def _weather_values(payload: dict[str, Any]) -> dict[str, Any]:
    main = _mapping(payload.get("main"))
    wind = _mapping(payload.get("wind"))
    clouds = _mapping(payload.get("clouds"))
    rain = _mapping(payload.get("rain"))
    weather = payload.get("weather")
    descriptor = weather[0] if isinstance(weather, list) and weather and isinstance(weather[0], dict) else {}

    precipitation = _number(rain, "1h")
    if precipitation is None:
        precipitation = _number(rain, "3h")
    if precipitation is None:
        snow = _mapping(payload.get("snow"))
        precipitation = _number(snow, "1h")
        if precipitation is None:
            precipitation = _number(snow, "3h")

    return {
        "temperature_c": _number(main, "temp"),
        "temperature_min_c": _number(main, "temp_min"),
        "temperature_max_c": _number(main, "temp_max"),
        "humidity_pct": _number(main, "humidity"),
        "pressure_hpa": _number(main, "pressure"),
        "wind_speed_ms": _number(wind, "speed"),
        "wind_direction_deg": _number(wind, "deg"),
        "cloud_cover_pct": _number(clouds, "all"),
        "precipitation_mm": precipitation,
        "weather_condition": descriptor.get("main") if isinstance(descriptor.get("main"), str) else None,
        "description": descriptor.get("description") if isinstance(descriptor.get("description"), str) else None,
        "units": UNITS,
    }


def normalize_current(payload: dict[str, Any]) -> dict[str, Any]:
    return {
        "data_type": WeatherObservation.DataType.CURRENT,
        "observed_at": _timestamp(payload.get("dt")),
        **_weather_values(payload),
    }


def normalize_forecast(payload: dict[str, Any]) -> list[dict[str, Any]]:
    entries = payload.get("list")
    if not isinstance(entries, list) or not entries:
        raise OpenWeatherError(
            "OPENWEATHER_INVALID_RESPONSE",
            "La réponse OpenWeather ne contient aucune prévision.",
            status_code=502,
        )

    result = []
    for item in entries:
        if not isinstance(item, dict):
            continue
        result.append({
            "data_type": WeatherObservation.DataType.FORECAST,
            "observed_at": _timestamp(item.get("dt")),
            **_weather_values(item),
        })
    return result


def normalize_air_quality(payload: dict[str, Any]) -> dict[str, Any]:
    entries = payload.get("list")
    if not isinstance(entries, list) or not entries or not isinstance(entries[0], dict):
        raise OpenWeatherError(
            "OPENWEATHER_INVALID_RESPONSE",
            "La réponse OpenWeather ne contient aucune mesure de qualité de l'air.",
            status_code=502,
        )

    item = entries[0]
    main = _mapping(item.get("main"))
    components = _mapping(item.get("components"))
    aqi = main.get("aqi")
    return {
        "data_type": WeatherObservation.DataType.AIR_QUALITY,
        "observed_at": _timestamp(item.get("dt")),
        "aqi": aqi if isinstance(aqi, int) and not isinstance(aqi, bool) else None,
        "pm2_5": _number(components, "pm2_5"),
        "pm10": _number(components, "pm10"),
        "co": _number(components, "co"),
        "no": _number(components, "no"),
        "no2": _number(components, "no2"),
        "o3": _number(components, "o3"),
        "so2": _number(components, "so2"),
        "nh3": _number(components, "nh3"),
        "units": UNITS,
    }
