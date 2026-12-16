import base64

from django.conf import settings
from django.core.cache import cache
from rest_framework.exceptions import PermissionDenied
from rest_framework.permissions import BasePermission

from .crypto import decode_key, verify_request


class HmacInternalPermission(BasePermission):
    def has_permission(self, request, view) -> bool:
        timestamp = request.headers.get('X-AgriCycle-Timestamp')
        request_id = request.headers.get('X-AgriCycle-Request-ID')
        signature = request.headers.get('X-AgriCycle-Signature')
        secret_value = settings.HMAC_REQUEST_KEY

        if not all((timestamp, request_id, signature, secret_value)):
            raise PermissionDenied('Authentification interne absente.')

        secret = decode_key(secret_value)
        try:
            verify_request(
                secret,
                timestamp,
                request_id,
                request.body,
                signature,
                settings.HMAC_REQUEST_TOLERANCE_SECONDS,
            )
        except ValueError as exc:
            raise PermissionDenied(str(exc)) from exc

        replay_key = f'agricycle360:request:{request_id}'
        if not cache.add(replay_key, timestamp, settings.HMAC_REQUEST_TOLERANCE_SECONDS):
            raise PermissionDenied('Requête déjà utilisée.')

        return True
