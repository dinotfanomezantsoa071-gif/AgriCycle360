from datetime import datetime, timedelta

from django.conf import settings
from django.utils import timezone

from apps.weather.clients.openweather import OpenWeatherClient
from apps.weather.models import WeatherLocation, WeatherObservation
from apps.weather.services.normalization import (
    normalize_air_quality,
    normalize_current,
    normalize_forecast,
)


class WeatherCollectionService:
    def __init__(self, client: OpenWeatherClient | None = None):
        self.client = client or OpenWeatherClient()

    def sync(self, location: WeatherLocation, data_type: str) -> list[WeatherObservation]:
        queryset = location.observations.filter(
            data_type=data_type,
            latitude=location.latitude,
            longitude=location.longitude,
        )
        if data_type == WeatherObservation.DataType.FORECAST:
            existing = list(
                queryset.filter(observed_at__gte=timezone.now()).order_by("observed_at")[:40]
            )
        else:
            latest = queryset.order_by("-observed_at").first()
            existing = [latest] if latest is not None else []
        latest_retrieval = max(
            (observation.retrieved_at for observation in existing),
            default=None,
        )
        cache_duration = timedelta(seconds=getattr(settings, "OPENWEATHER_CACHE_DURATION", 1800))
        if (
            existing
            and latest_retrieval is not None
            and timedelta(0) <= timezone.now() - latest_retrieval < cache_duration
        ):
            return sorted(existing, key=lambda observation: observation.observed_at)

        latitude = float(location.latitude)
        longitude = float(location.longitude)
        if data_type == WeatherObservation.DataType.CURRENT:
            payload, retrieved_at = self.client.current(latitude, longitude)
            rows = [normalize_current(payload)]
        elif data_type == WeatherObservation.DataType.FORECAST:
            payload, retrieved_at = self.client.forecast(latitude, longitude)
            rows = normalize_forecast(payload)
        elif data_type == WeatherObservation.DataType.AIR_QUALITY:
            payload, retrieved_at = self.client.air_quality(latitude, longitude)
            rows = [normalize_air_quality(payload)]
        else:
            raise ValueError(f"Unsupported weather data type: {data_type}")

        observations = []
        for row in rows:
            row["retrieved_at"] = retrieved_at
            row["latitude"] = location.latitude
            row["longitude"] = location.longitude
            observation, _ = WeatherObservation.objects.update_or_create(
                location=location,
                data_type=row["data_type"],
                observed_at=row["observed_at"],
                latitude=location.latitude,
                longitude=location.longitude,
                defaults=row,
            )
            observations.append(observation)
        return observations

    def latest(self, location: WeatherLocation, data_type: str) -> WeatherObservation | None:
        return location.observations.filter(
            data_type=data_type,
            latitude=location.latitude,
            longitude=location.longitude,
        ).order_by("-observed_at").first()


def observations_for_location(
    location: WeatherLocation,
    data_type: str,
    *,
    start_at: datetime | None = None,
    end_at: datetime | None = None,
    as_of: datetime | None = None,
):
    queryset = location.observations.filter(data_type=data_type)
    if start_at is not None:
        queryset = queryset.filter(observed_at__gte=start_at)
    if end_at is not None:
        queryset = queryset.filter(observed_at__lte=end_at)
    if as_of is not None:
        queryset = queryset.filter(observed_at__lte=as_of, retrieved_at__lte=as_of)
    return queryset.order_by("observed_at", "id")
