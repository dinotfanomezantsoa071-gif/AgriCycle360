from datetime import datetime, timedelta, timezone

from django.test import TestCase

from apps.weather.models import WeatherLocation, WeatherObservation
from apps.weather.selectors import get_observed_weather_for_ml
from apps.weather.services.collection import WeatherCollectionService


class FakeOpenWeatherClient:
    def __init__(self, current=None, forecast=None, air_quality=None, retrieved_at=None):
        self.current_payload = current
        self.forecast_payload = forecast
        self.air_quality_payload = air_quality
        self.retrieved_at = retrieved_at or datetime.now(timezone.utc)

    def current(self, latitude, longitude):
        return self.current_payload, self.retrieved_at

    def forecast(self, latitude, longitude):
        return self.forecast_payload, self.retrieved_at

    def air_quality(self, latitude, longitude):
        return self.air_quality_payload, self.retrieved_at


class WeatherCollectionTests(TestCase):
    def setUp(self):
        self.location = WeatherLocation.objects.create(
            farm_id=74,
            name="Farm 74",
            latitude="-19.100000",
            longitude="47.200000",
        )

    def test_current_observation_saves_missing_fields_as_null_and_upserts_duplicates(self):
        retrieved_at = datetime.now(timezone.utc) - timedelta(minutes=1)
        payload = {
            "dt": int(datetime(2026, 12, 16, 9, 0, tzinfo=timezone.utc).timestamp()),
            "main": {"temp": 0},
            "weather": [{"main": "Clouds", "description": "nuageux"}],
        }
        service = WeatherCollectionService(FakeOpenWeatherClient(current=payload, retrieved_at=retrieved_at))

        first = service.sync(self.location, WeatherObservation.DataType.CURRENT)[0]
        second = service.sync(self.location, WeatherObservation.DataType.CURRENT)[0]

        self.assertEqual(WeatherObservation.objects.count(), 1)
        self.assertEqual(first.pk, second.pk)
        self.assertEqual(second.temperature_c, 0)
        self.assertIsNone(second.humidity_pct)
        self.assertIsNone(second.precipitation_mm)
        self.assertEqual(second.source, "openweather")
        self.assertEqual(str(second.latitude), "-19.100000")
        self.assertEqual(str(second.longitude), "47.200000")

    def test_recent_database_observation_is_a_cross_process_cache(self):
        retrieved_at = datetime.now(timezone.utc) - timedelta(minutes=1)
        observation = WeatherObservation.objects.create(
            location=self.location,
            data_type=WeatherObservation.DataType.CURRENT,
            observed_at=retrieved_at,
            retrieved_at=retrieved_at,
            latitude=self.location.latitude,
            longitude=self.location.longitude,
            temperature_c=20,
        )

        class NoRequestClient:
            def current(self, latitude, longitude):
                raise AssertionError("A recent database observation must be reused.")

        result = WeatherCollectionService(NoRequestClient()).sync(
            self.location,
            WeatherObservation.DataType.CURRENT,
        )

        self.assertEqual([item.pk for item in result], [observation.pk])

    def test_forecast_saves_each_three_hour_record_as_forecast_data(self):
        timestamps = [
            int(datetime(2026, 12, 16, hour, 0, tzinfo=timezone.utc).timestamp())
            for hour in (12, 15)
        ]
        service = WeatherCollectionService(FakeOpenWeatherClient(
            forecast={"list": [{"dt": timestamp, "main": {"temp": 21}} for timestamp in timestamps]},
        ))

        observations = service.sync(self.location, WeatherObservation.DataType.FORECAST)

        self.assertEqual(len(observations), 2)
        self.assertEqual(
            set(WeatherObservation.objects.values_list("data_type", flat=True)),
            {WeatherObservation.DataType.FORECAST},
        )

    def test_air_quality_maps_available_components_without_zero_filling(self):
        payload = {
            "list": [{
                "dt": int(datetime(2026, 12, 16, 9, 0, tzinfo=timezone.utc).timestamp()),
                "main": {"aqi": 2},
                "components": {"pm2_5": 3.5, "no2": 1.2},
            }],
        }
        observation = WeatherCollectionService(
            FakeOpenWeatherClient(air_quality=payload),
        ).sync(self.location, WeatherObservation.DataType.AIR_QUALITY)[0]

        self.assertEqual(observation.aqi, 2)
        self.assertEqual(observation.pm2_5, 3.5)
        self.assertIsNone(observation.pm10)
        self.assertIsNone(observation.co)
        self.assertEqual(observation.units["air_pollutants"], "µg/m³")

    def test_ml_selector_uses_only_current_observations_available_at_cutoff(self):
        as_of = datetime(2026, 12, 16, 12, 0, tzinfo=timezone.utc)
        start_at = as_of - timedelta(days=2)
        end_at = as_of
        WeatherObservation.objects.create(
            location=self.location,
            data_type=WeatherObservation.DataType.CURRENT,
            observed_at=as_of - timedelta(hours=1),
            retrieved_at=as_of - timedelta(minutes=30),
            latitude=self.location.latitude,
            longitude=self.location.longitude,
            temperature_c=23,
        )
        WeatherObservation.objects.create(
            location=self.location,
            data_type=WeatherObservation.DataType.CURRENT,
            observed_at=as_of - timedelta(minutes=20),
            retrieved_at=as_of + timedelta(minutes=5),
            latitude=self.location.latitude,
            longitude=self.location.longitude,
            temperature_c=28,
        )
        WeatherObservation.objects.create(
            location=self.location,
            data_type=WeatherObservation.DataType.FORECAST,
            observed_at=as_of - timedelta(minutes=10),
            retrieved_at=as_of - timedelta(minutes=5),
            latitude=self.location.latitude,
            longitude=self.location.longitude,
            temperature_c=31,
        )

        observations = get_observed_weather_for_ml(74, start_at, end_at, as_of)

        self.assertEqual(len(observations), 1)
        self.assertEqual(observations[0].temperature_c, 23)
