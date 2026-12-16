import base64
import hashlib
import hmac
import json
import time

import pytest
from django.core.cache import cache
from django.test import override_settings
from rest_framework.test import APIClient


MASTER_KEY = 'MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA='
HMAC_KEY_BYTES = b'H' * 32
HMAC_KEY = base64.urlsafe_b64encode(HMAC_KEY_BYTES).decode('ascii').rstrip('=')


@pytest.fixture
def client():
    cache.clear()
    return APIClient()


def signed_headers(payload):
    timestamp = str(int(time.time()))
    request_id = f'test-{time.time_ns()}'
    body = json.dumps(payload, separators=(',', ':'), ensure_ascii=False).encode('utf-8')
    canonical = timestamp.encode('ascii') + b'.' + request_id.encode('utf-8') + b'.' + body
    signature = hmac.new(HMAC_KEY_BYTES, canonical, hashlib.sha256).hexdigest()

    return {
        'HTTP_X_AGRICYCLE_TIMESTAMP': timestamp,
        'HTTP_X_AGRICYCLE_REQUEST_ID': request_id,
        'HTTP_X_AGRICYCLE_SIGNATURE': signature,
    }


@pytest.mark.django_db
def test_encrypt_and_decrypt_api(client):
    settings = {
        'DEBUG': False,
        'CRYPTO_MASTER_KEY': MASTER_KEY,
        'HMAC_REQUEST_KEY': HMAC_KEY,
        'HMAC_REQUEST_TOLERANCE_SECONDS': 300,
    }

    with override_settings(**settings):
        payload = {
            'plaintext': '75.500',
            'aad': 'compost_batch:10:produced_quantity',
            'key_version': 1,
        }
        encrypted = client.post('/internal/v1/encrypt', payload, format='json', **signed_headers(payload))

        assert encrypted.status_code == 200
        encrypted_payload = encrypted.json()
        decrypted = client.post(
            '/internal/v1/decrypt',
            encrypted_payload,
            format='json',
            **signed_headers(encrypted_payload),
        )

        assert decrypted.status_code == 200
        assert decrypted.json()['plaintext'] == '75.500'


@pytest.mark.django_db
def test_hash_api(client):
    with override_settings(DEBUG=False, HMAC_REQUEST_KEY=HMAC_KEY, HMAC_REQUEST_TOLERANCE_SECONDS=300):
        payload = {'data': 'AgriCycle360'}
        response = client.post('/internal/v1/hash/sha256', payload, format='json', **signed_headers(payload))

    assert response.status_code == 200
    assert response.json()['algorithm'] == 'SHA-256'
    assert len(response.json()['hex']) == 64


@pytest.mark.django_db
def test_rejects_replayed_request(client):
    payload = {'plaintext': 'secret', 'aad': 'field:1', 'key_version': 1}
    headers = signed_headers(payload)

    with override_settings(DEBUG=False, CRYPTO_MASTER_KEY=MASTER_KEY, HMAC_REQUEST_KEY=HMAC_KEY, HMAC_REQUEST_TOLERANCE_SECONDS=300):
        first = client.post('/internal/v1/encrypt', payload, format='json', **headers)
        replay = client.post('/internal/v1/encrypt', payload, format='json', **headers)

    assert first.status_code == 200
    assert replay.status_code == 403


@pytest.mark.django_db
def test_rejects_tampered_hmac(client):
    payload = {'data': 'AgriCycle360'}
    headers = signed_headers(payload)
    headers['HTTP_X_AGRICYCLE_SIGNATURE'] = '0' * 64

    with override_settings(DEBUG=False, HMAC_REQUEST_KEY=HMAC_KEY, HMAC_REQUEST_TOLERANCE_SECONDS=300):
        response = client.post('/internal/v1/hash/sha256', payload, format='json', **headers)

    assert response.status_code == 403


@pytest.mark.django_db
def test_encrypt_rejects_missing_plaintext(client):
    with override_settings(DEBUG=False, CRYPTO_MASTER_KEY=MASTER_KEY, HMAC_REQUEST_KEY=HMAC_KEY, HMAC_REQUEST_TOLERANCE_SECONDS=300):
        payload = {'aad': 'field:1'}
        response = client.post('/internal/v1/encrypt', payload, format='json', **signed_headers(payload))

        assert response.status_code == 400
