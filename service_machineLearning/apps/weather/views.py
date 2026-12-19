from datetime import timedelta

from django.conf import settings
from django.shortcuts import get_object_or_404
from django.utils import timezone
from rest_framework.decorators import api_view, permission_classes
from rest_framework.response import Response

from apps.weather.clients.openweather import OpenWeatherError
from apps.weather.models import WeatherLocation, WeatherObservation
from apps.weather.permissions import IsWeatherServiceRequest
from apps.weather.selectors import get_observed_weather_for_ml
from apps.weather.serializers import (
    FarmQuerySerializer,
    WeatherHistoryQuerySerializer,
    WeatherLocationWriteSerializer,
    WeatherMlContextQuerySerializer,
    WeatherObservationSerializer,
    WeatherSyncSerializer,
)
from apps.weather.services.collection import WeatherCollectionService, observations_for_location


def _validated(serializer_class, data):
    serializer = serializer_class(data=data)
    serializer.is_valid(raise_exception=True)
    return serializer.validated_data


def _location_for_farm(farm_id):
    return get_object_or_404(WeatherLocation, farm_id=farm_id)


def _freshness(observations):
    retrieved_at = max(
        (observation.retrieved_at for observation in observations if observation is not None),
        default=None,
    )
    stale_after = getattr(settings, "OPENWEATHER_CACHE_DURATION", 1800)
    stale = retrieved_at is None or timezone.now() - retrieved_at > timedelta(seconds=stale_after)
    return {"last_updated_at": retrieved_at, "stale": stale}


def _serialized(observations):
    return WeatherObservationSerializer(
        observations,
        many=isinstance(observations, (list, tuple)),
    ).data


@api_view(["POST"])
@permission_classes([IsWeatherServiceRequest])
def location(request):
    payload = _validated(WeatherLocationWriteSerializer, request.data)
    weather_location, _ = WeatherLocation.objects.update_or_create(
        farm_id=payload["farm_id"],
        defaults=payload,
    )
    return Response({
        "status": "saved",
        "location": {
            "farm_id": weather_location.farm_id,
            "name": weather_location.name,
            "latitude": weather_location.latitude,
            "longitude": weather_location.longitude,
        },
    })


@api_view(["GET"])
@permission_classes([IsWeatherServiceRequest])
def current(request):
    query = _validated(FarmQuerySerializer, request.query_params)
    weather_location = _location_for_farm(query["farm_id"])
    observation = WeatherCollectionService().latest(
        weather_location,
        WeatherObservation.DataType.CURRENT,
    )
    if observation is None:
        return Response(
            {"code": "WEATHER_DATA_UNAVAILABLE", "detail": "Aucune observation météo actuelle n'est disponible."},
            status=404,
        )
    return Response({
        "data": WeatherObservationSerializer(observation).data,
        **_freshness([observation]),
    })


@api_view(["GET"])
@permission_classes([IsWeatherServiceRequest])
def forecast(request):
    query = _validated(FarmQuerySerializer, request.query_params)
    weather_location = _location_for_farm(query["farm_id"])
    observations = list(
        weather_location.observations.filter(
            data_type=WeatherObservation.DataType.FORECAST,
            latitude=weather_location.latitude,
            longitude=weather_location.longitude,
            observed_at__gte=timezone.now(),
        ).order_by("observed_at")[:40]
    )
    if not observations:
        return Response(
            {"code": "WEATHER_DATA_UNAVAILABLE", "detail": "Aucune prévision météo n'est disponible."},
            status=404,
        )
    return Response({"data": _serialized(observations), **_freshness(observations)})


@api_view(["GET"])
@permission_classes([IsWeatherServiceRequest])
def air_quality(request):
    query = _validated(FarmQuerySerializer, request.query_params)
    weather_location = _location_for_farm(query["farm_id"])
    observation = WeatherCollectionService().latest(
        weather_location,
        WeatherObservation.DataType.AIR_QUALITY,
    )
    if observation is None:
        return Response(
            {"code": "WEATHER_DATA_UNAVAILABLE", "detail": "Aucune mesure de qualité de l'air n'est disponible."},
            status=404,
        )
    return Response({
        "data": WeatherObservationSerializer(observation).data,
        **_freshness([observation]),
    })


@api_view(["GET"])
@permission_classes([IsWeatherServiceRequest])
def history(request):
    query = _validated(WeatherHistoryQuerySerializer, request.query_params)
    weather_location = _location_for_farm(query["farm_id"])
    observations = list(observations_for_location(
        weather_location,
        query["data_type"],
        start_at=query.get("start_at"),
        end_at=query.get("end_at"),
    )[:query["limit"]])
    return Response({
        "count": len(observations),
        "data": _serialized(observations),
        **_freshness(observations),
    })


@api_view(["GET"])
@permission_classes([IsWeatherServiceRequest])
def status(request):
    query = _validated(FarmQuerySerializer, request.query_params)
    weather_location = _location_for_farm(query["farm_id"])
    service = WeatherCollectionService()
    latest = [
        service.latest(weather_location, data_type)
        for data_type, _label in WeatherObservation.DataType.choices
    ]
    freshness = _freshness(latest)
    return Response({
        "enabled": getattr(settings, "OPENWEATHER_ENABLED", False),
        "api_key_configured": bool(getattr(settings, "OPENWEATHER_API_KEY", "")),
        "location_configured": True,
        **freshness,
    })


@api_view(["GET"])
@permission_classes([IsWeatherServiceRequest])
def summary(request):
    query = _validated(FarmQuerySerializer, request.query_params)
    weather_location = _location_for_farm(query["farm_id"])
    service = WeatherCollectionService()
    now = timezone.now()
    current_observation = service.latest(weather_location, WeatherObservation.DataType.CURRENT)
    forecast_observations = list(
        weather_location.observations.filter(
            data_type=WeatherObservation.DataType.FORECAST,
            latitude=weather_location.latitude,
            longitude=weather_location.longitude,
            observed_at__gte=now,
        ).order_by("observed_at")[:40]
    )
    historical_observations = list(
        weather_location.observations.filter(
            data_type=WeatherObservation.DataType.CURRENT,
            observed_at__lte=now,
        ).order_by("-observed_at")[:24]
    )
    air_observation = service.latest(weather_location, WeatherObservation.DataType.AIR_QUALITY)
    latest = [current_observation, *forecast_observations, air_observation]
    freshness_by_type = {
        "current": _freshness([current_observation]) if current_observation else {"last_updated_at": None, "stale": None},
        "forecast": _freshness(forecast_observations) if forecast_observations else {"last_updated_at": None, "stale": None},
        "air_quality": _freshness([air_observation]) if air_observation else {"last_updated_at": None, "stale": None},
    }
    return Response({
        "location": {
            "farm_id": weather_location.farm_id,
            "name": weather_location.name,
            "latitude": weather_location.latitude,
            "longitude": weather_location.longitude,
        },
        "current": WeatherObservationSerializer(current_observation).data if current_observation else None,
        "forecast": _serialized(forecast_observations),
        "history": _serialized(historical_observations),
        "air_quality": WeatherObservationSerializer(air_observation).data if air_observation else None,
        "freshness_by_type": freshness_by_type,
        "ml_context": {
            "observed_records_available": weather_location.observations.filter(
                data_type=WeatherObservation.DataType.CURRENT,
                observed_at__lte=now,
                retrieved_at__lte=now,
            ).count(),
            "forecast_records_excluded_from_observed_history": True,
            "active_yield_model_uses_weather_features": False,
        },
        "enabled": getattr(settings, "OPENWEATHER_ENABLED", False),
        "api_key_configured": bool(getattr(settings, "OPENWEATHER_API_KEY", "")),
        **_freshness(latest),
    })


@api_view(["GET"])
@permission_classes([IsWeatherServiceRequest])
def ml_context(request):
    query = _validated(WeatherMlContextQuerySerializer, request.query_params)
    as_of = query.get("as_of") or timezone.now()
    observations = get_observed_weather_for_ml(
        query["farm_id"],
        query["start_at"],
        query["end_at"],
        as_of,
    )
    return Response({
        "farm_id": query["farm_id"],
        "start_at": query["start_at"],
        "end_at": query["end_at"],
        "as_of": as_of,
        "count": len(observations),
        "data_type": WeatherObservation.DataType.CURRENT,
        "forecast_records_included": False,
        "active_yield_model_uses_weather_features": False,
        "data": _serialized(observations),
    })


@api_view(["POST"])
@permission_classes([IsWeatherServiceRequest])
def sync(request):
    payload = _validated(WeatherSyncSerializer, request.data)
    weather_location = _location_for_farm(payload["farm_id"])
    try:
        observations = WeatherCollectionService().sync(weather_location, payload["data_type"])
    except OpenWeatherError as exception:
        body = {"code": exception.code, "detail": exception.message}
        if exception.upstream_status is not None:
            body["upstream_status"] = exception.upstream_status
        return Response(body, status=exception.status_code)

    return Response({
        "status": "synced",
        "data_type": payload["data_type"],
        "count": len(observations),
        "data": _serialized(observations),
    })
