from datetime import datetime

from apps.weather.models import WeatherLocation, WeatherObservation
from apps.weather.services.collection import observations_for_location


def get_observed_weather_for_ml(
    farm_id: int,
    start_at: datetime,
    end_at: datetime,
    as_of: datetime,
) -> list[WeatherObservation]:
    """Return only real current observations known by the prediction cutoff."""
    location = WeatherLocation.objects.filter(farm_id=farm_id).first()
    if location is None:
        return []

    return list(observations_for_location(
        location,
        WeatherObservation.DataType.CURRENT,
        start_at=start_at,
        end_at=end_at,
        as_of=as_of,
    ))
