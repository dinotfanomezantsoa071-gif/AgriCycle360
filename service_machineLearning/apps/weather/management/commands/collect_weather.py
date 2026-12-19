from apps.weather.management.commands.base_weather import BaseWeatherCommand
from apps.weather.models import WeatherObservation


class Command(BaseWeatherCommand):
    help = "Collect current OpenWeather observations for configured farms."
    data_type = WeatherObservation.DataType.CURRENT
