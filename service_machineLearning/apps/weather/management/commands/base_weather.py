from django.core.management.base import BaseCommand, CommandError

from apps.weather.clients.openweather import OpenWeatherError
from apps.weather.models import WeatherLocation
from apps.weather.services.collection import WeatherCollectionService


class BaseWeatherCommand(BaseCommand):
    data_type = None

    def add_arguments(self, parser):
        parser.add_argument("--farm-id", type=int)

    def handle(self, *args, **options):
        locations = WeatherLocation.objects.order_by("farm_id")
        if options["farm_id"] is not None:
            locations = locations.filter(farm_id=options["farm_id"])
        if not locations.exists():
            raise CommandError("Aucune localisation météo configurée pour cette collecte.")

        collected = 0
        failures = 0
        service = WeatherCollectionService()
        for location in locations:
            try:
                collected += len(service.sync(location, self.data_type))
            except OpenWeatherError as exception:
                failures += 1
                self.stderr.write(
                    f"Farm {location.farm_id}: {exception.code} (HTTP {exception.status_code})."
                )

        self.stdout.write(f"{collected} observation(s) {self.data_type} collectée(s) ; {failures} échec(s).")
        if failures:
            raise CommandError(f"Échec de collecte pour {failures} localisation(s).")
