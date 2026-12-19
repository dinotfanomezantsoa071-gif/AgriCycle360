import hmac

from django.conf import settings
from rest_framework.permissions import BasePermission


class IsWeatherServiceRequest(BasePermission):
    message = "A valid ML service token is required."

    def has_permission(self, request, view):
        expected = getattr(settings, "ML_ADMIN_TOKEN", "")
        if not expected:
            return False

        supplied = request.headers.get("X-ML-Admin-Token", "")
        authorization = request.headers.get("Authorization", "")
        if authorization.startswith("Bearer "):
            supplied = authorization[7:].strip()

        return hmac.compare_digest(supplied, expected)
