from rest_framework import serializers

from .models import WeatherLocation, WeatherObservation


class WeatherLocationWriteSerializer(serializers.ModelSerializer):
    farm_id = serializers.IntegerField(min_value=1)
    latitude = serializers.DecimalField(
        max_digits=9,
        decimal_places=6,
        min_value=-90,
        max_value=90,
    )
    longitude = serializers.DecimalField(
        max_digits=10,
        decimal_places=6,
        min_value=-180,
        max_value=180,
    )

    class Meta:
        model = WeatherLocation
        fields = ["farm_id", "name", "latitude", "longitude"]


class WeatherObservationSerializer(serializers.ModelSerializer):
    class Meta:
        model = WeatherObservation
        fields = [
            "id",
            "data_type",
            "source",
            "observed_at",
            "retrieved_at",
            "latitude",
            "longitude",
            "temperature_c",
            "temperature_min_c",
            "temperature_max_c",
            "humidity_pct",
            "pressure_hpa",
            "wind_speed_ms",
            "wind_direction_deg",
            "cloud_cover_pct",
            "precipitation_mm",
            "weather_condition",
            "description",
            "aqi",
            "pm2_5",
            "pm10",
            "co",
            "no",
            "no2",
            "o3",
            "so2",
            "nh3",
            "units",
        ]
        read_only_fields = fields


class FarmQuerySerializer(serializers.Serializer):
    farm_id = serializers.IntegerField(min_value=1)


class WeatherHistoryQuerySerializer(FarmQuerySerializer):
    data_type = serializers.ChoiceField(
        choices=WeatherObservation.DataType.choices,
        required=False,
        default=WeatherObservation.DataType.CURRENT,
    )
    start_at = serializers.DateTimeField(required=False)
    end_at = serializers.DateTimeField(required=False)
    limit = serializers.IntegerField(required=False, min_value=1, max_value=500, default=100)

    def validate(self, attrs):
        start_at = attrs.get("start_at")
        end_at = attrs.get("end_at")
        if start_at and end_at and start_at > end_at:
            raise serializers.ValidationError({"start_at": "Must be earlier than or equal to end_at."})
        return attrs


class WeatherMlContextQuerySerializer(FarmQuerySerializer):
    start_at = serializers.DateTimeField()
    end_at = serializers.DateTimeField()
    as_of = serializers.DateTimeField(required=False)

    def validate(self, attrs):
        if attrs["start_at"] > attrs["end_at"]:
            raise serializers.ValidationError({"start_at": "Must be earlier than or equal to end_at."})
        return attrs


class WeatherSyncSerializer(serializers.Serializer):
    farm_id = serializers.IntegerField(min_value=1)
    data_type = serializers.ChoiceField(choices=WeatherObservation.DataType.choices)
