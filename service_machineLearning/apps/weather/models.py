from django.core.validators import MaxValueValidator, MinValueValidator
from django.db import models


class WeatherLocation(models.Model):
    farm_id = models.PositiveBigIntegerField(unique=True)
    name = models.CharField(max_length=255)
    latitude = models.DecimalField(
        max_digits=9,
        decimal_places=6,
        validators=[MinValueValidator(-90), MaxValueValidator(90)],
    )
    longitude = models.DecimalField(
        max_digits=10,
        decimal_places=6,
        validators=[MinValueValidator(-180), MaxValueValidator(180)],
    )
    created_at = models.DateTimeField(auto_now_add=True)
    updated_at = models.DateTimeField(auto_now=True)

    def __str__(self):
        return f"{self.name} (farm {self.farm_id})"


class WeatherObservation(models.Model):
    class DataType(models.TextChoices):
        CURRENT = "current", "Current weather"
        FORECAST = "forecast", "Forecast"
        AIR_QUALITY = "air_quality", "Air quality"

    location = models.ForeignKey(
        WeatherLocation,
        on_delete=models.CASCADE,
        related_name="observations",
    )
    data_type = models.CharField(max_length=20, choices=DataType.choices)
    source = models.CharField(max_length=30, default="openweather")
    observed_at = models.DateTimeField()
    retrieved_at = models.DateTimeField()
    latitude = models.DecimalField(max_digits=9, decimal_places=6, null=True, blank=True)
    longitude = models.DecimalField(max_digits=10, decimal_places=6, null=True, blank=True)

    temperature_c = models.FloatField(null=True, blank=True)
    temperature_min_c = models.FloatField(null=True, blank=True)
    temperature_max_c = models.FloatField(null=True, blank=True)
    humidity_pct = models.FloatField(null=True, blank=True)
    pressure_hpa = models.FloatField(null=True, blank=True)
    wind_speed_ms = models.FloatField(null=True, blank=True)
    wind_direction_deg = models.FloatField(null=True, blank=True)
    cloud_cover_pct = models.FloatField(null=True, blank=True)
    precipitation_mm = models.FloatField(null=True, blank=True)
    weather_condition = models.CharField(max_length=100, null=True, blank=True)
    description = models.CharField(max_length=255, null=True, blank=True)

    aqi = models.PositiveSmallIntegerField(null=True, blank=True)
    pm2_5 = models.FloatField(null=True, blank=True)
    pm10 = models.FloatField(null=True, blank=True)
    co = models.FloatField(null=True, blank=True)
    no = models.FloatField(null=True, blank=True)
    no2 = models.FloatField(null=True, blank=True)
    o3 = models.FloatField(null=True, blank=True)
    so2 = models.FloatField(null=True, blank=True)
    nh3 = models.FloatField(null=True, blank=True)
    units = models.JSONField(default=dict)

    class Meta:
        ordering = ["-observed_at", "-id"]
        constraints = [
            models.UniqueConstraint(
                fields=["location", "data_type", "observed_at", "latitude", "longitude"],
                name="weather_observation_unique_time",
            ),
        ]
        indexes = [
            models.Index(fields=["retrieved_at"], name="weather_retrieved_at_idx"),
        ]

    def __str__(self):
        return f"{self.data_type} at farm {self.location.farm_id}: {self.observed_at}"
