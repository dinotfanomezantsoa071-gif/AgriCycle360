from django.urls import include, path

urlpatterns = [path('internal/v1/', include('api.urls'))]
