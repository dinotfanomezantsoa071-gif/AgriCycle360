from apps.weather.management.commands.base_weather import BaseWeatherCommand
from apps.weather.models import WeatherObservation


class Command(BaseWeatherCommand):
    help = "Collect OpenWeather air-quality measurements for configured farms."
    data_type = WeatherObservation.DataType.AIR_QUALITY
