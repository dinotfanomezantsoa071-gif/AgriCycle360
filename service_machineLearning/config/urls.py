from django.urls import include, path

from apps.integration.views import (
    health, import_real, models, predict_agriculture, predict_clustering,
    predict_compost, predict_farm, predict_inventory, predict_maturation,
    predict_waste, predict_yield, status, sync_from_laravel, train,
    train_model,
)

urlpatterns = [
    path("api/health/", health),
    path("api/models/", models),
    path("api/models/status/", status),
    path("api/status/", status),
    path("api/model/status/", status),
    path("api/training/status/", status),
    path("api/train/", train),
    path("api/training/start/", train),
    path("api/training/train/", train),
    path("api/training/<str:model_name>/", train_model),
    path("api/models/train/", train),

    path("api/predictions/compost/quality/", predict_compost),
    path("api/predictions/compost/maturation/", predict_maturation),
    path("api/predictions/inventory/", predict_inventory),
    path("api/predictions/agriculture/yield/", predict_yield),
    path("api/predictions/waste/classification/", predict_waste),
    path("api/predictions/waste/clustering/", predict_clustering),
    path("api/predictions/farms/segmentation/", predict_farm),
    path("api/predict/compost-quality/", predict_compost),
    path("api/predict/compost-quality", predict_compost),
    path("api/predict/maturation/", predict_maturation),
    path("api/predict/inventory/", predict_inventory),
    path("api/predict/agriculture/", predict_agriculture),
    path("api/predict/yield/", predict_yield),
    path("api/predict/waste-classification/", predict_waste),
    path("api/predict/waste/", predict_waste),
    path("api/predict/clustering/", predict_clustering),
    path("api/predict/farm-segmentation/", predict_farm),

    path("api/integration/import-real/<str:resource>/", import_real),
    path("api/integration/import-real/", import_real),
    path("api/integration/status/", status),
    path("api/integration/sync/<str:resource>/", sync_from_laravel),
    path("api/integration/sync/", sync_from_laravel),

    path("api/weather/", include("apps.weather.urls")),
]
