from django.urls import path

from apps.weather import views

urlpatterns = [
    path("current/", views.current),
    path("forecast/", views.forecast),
    path("air-quality/", views.air_quality),
    path("history/", views.history),
    path("status/", views.status),
    path("summary/", views.summary),
    path("ml/context/", views.ml_context),
    path("locations/", views.location),
    path("sync/", views.sync),
]
