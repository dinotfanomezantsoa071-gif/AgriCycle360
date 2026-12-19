from apps.weather.management.commands.base_weather import BaseWeatherCommand
from apps.weather.models import WeatherObservation


class Command(BaseWeatherCommand):
    help = "Collect OpenWeather 5-day / 3-hour forecasts for configured farms."
    data_type = WeatherObservation.DataType.FORECAST
