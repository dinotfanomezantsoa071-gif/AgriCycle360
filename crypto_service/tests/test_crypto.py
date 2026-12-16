import base64

import pytest
from cryptography.exceptions import InvalidSignature

from api.crypto import (
    derive_key,
    decrypt_aes_gcm,
    encrypt_aes_gcm,
    generate_rsa_keypair,
    sha256_hex,
    sign_pss_sha256,
    verify_pss_sha256,
)


@pytest.fixture
def master_key():
    return b'0' * 32


def test_aes_gcm_round_trip(master_key):
    payload = encrypt_aes_gcm('Données financières sensibles', master_key, 1, 'financial_transaction:42:description')

    assert payload['algorithm'] == 'AES-128-GCM'
    assert payload['key_version'] == 1
    assert len(base64.urlsafe_b64decode(payload['nonce'])) == 12
    assert decrypt_aes_gcm(payload, master_key) == 'Données financières sensibles'


def test_aes_gcm_rejects_tampered_ciphertext(master_key):
    payload = encrypt_aes_gcm('Audit confidentiel', master_key, 1, 'audit_log:7:new_values')
    encrypted = bytearray(base64.urlsafe_b64decode(payload['ciphertext']))
    encrypted[0] ^= 1
    payload['ciphertext'] = base64.urlsafe_b64encode(encrypted).decode('ascii')

    with pytest.raises(ValueError, match='intégrité'):
        decrypt_aes_gcm(payload, master_key)


def test_aes_gcm_rejects_wrong_aad(master_key):
    payload = encrypt_aes_gcm('Montant', master_key, 1, 'transaction:10:amount')
    payload['aad'] = 'transaction:11:amount'

    with pytest.raises(ValueError, match='intégrité'):
        decrypt_aes_gcm(payload, master_key)


def test_nonces_are_unique(master_key):
    first = encrypt_aes_gcm('même texte', master_key, 1, 'field:1')
    second = encrypt_aes_gcm('même texte', master_key, 1, 'field:1')

    assert first['nonce'] != second['nonce']


def test_derive_key_separates_purposes(master_key):
    assert derive_key(master_key, 'aes-data', 1) != derive_key(master_key, 'hmac-request', 1)


def test_sha256_is_a_hash_not_encryption():
    digest = sha256_hex(b'agricycle360')

    assert len(digest) == 64
    assert digest == sha256_hex(b'agricycle360')


def test_rsa_pss_sha256_signs_and_verifies():
    private_pem, public_pem = generate_rsa_keypair(2048)
    data = b'Rapport de validation du lot compost'
    signature = sign_pss_sha256(private_pem, data)

    verify_pss_sha256(public_pem, data, signature)

    with pytest.raises(InvalidSignature):
        verify_pss_sha256(public_pem, data + b'!', signature)
