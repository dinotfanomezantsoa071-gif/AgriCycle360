import base64
import hashlib
import hmac
import os
import time

from cryptography.exceptions import InvalidTag
from cryptography.hazmat.primitives import hashes
from cryptography.hazmat.primitives.asymmetric import padding, rsa
from cryptography.hazmat.primitives.ciphers.aead import AESGCM
from cryptography.hazmat.primitives.kdf.hkdf import HKDF


def decode_key(value: str) -> bytes:
    try:
        key = base64.b64decode(value + '=' * (-len(value) % 4), altchars=b'-_', validate=True)
    except Exception as exc:
        raise ValueError('Clé base64url invalide.') from exc
    if len(key) != 32:
        raise ValueError('Les clés maître doivent contenir exactement 32 octets encodés en base64url.')
    return key


def derive_key(master_key: bytes, purpose: str, key_version: int) -> bytes:
    info = f'agricycle360:{purpose}:v{key_version}'.encode('utf-8')
    return HKDF(algorithm=hashes.SHA256(), length=16, salt=None, info=info).derive(master_key)


def encrypt_aes_gcm(plaintext: str, master_key: bytes, key_version: int, aad: str) -> dict:
    key = derive_key(master_key, 'aes-data', key_version)
    nonce = os.urandom(12)
    ciphertext = AESGCM(key).encrypt(nonce, plaintext.encode('utf-8'), aad.encode('utf-8'))
    return {
        'ciphertext': base64.urlsafe_b64encode(ciphertext).decode('ascii'),
        'nonce': base64.urlsafe_b64encode(nonce).decode('ascii'),
        'key_version': key_version,
        'algorithm': 'AES-128-GCM',
        'aad': aad,
    }


def decrypt_aes_gcm(payload: dict, master_key: bytes) -> str:
    key_version = int(payload['key_version'])
    key = derive_key(master_key, 'aes-data', key_version)
    nonce = base64.urlsafe_b64decode(payload['nonce'])
    ciphertext = base64.urlsafe_b64decode(payload['ciphertext'])
    aad = payload['aad'].encode('utf-8')
    try:
        plaintext = AESGCM(key).decrypt(nonce, ciphertext, aad)
    except InvalidTag as exc:
        raise ValueError('Authenticité ou intégrité invalide.') from exc
    return plaintext.decode('utf-8')


def sha256_hex(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def request_signature(secret: bytes, timestamp: str, request_id: str, body: bytes) -> str:
    canonical = timestamp.encode('ascii') + b'.' + request_id.encode('utf-8') + b'.' + body
    return hmac.new(secret, canonical, hashlib.sha256).hexdigest()


def verify_request(secret: bytes, timestamp: str, request_id: str, body: bytes,
                   signature: str, tolerance_seconds: int) -> None:
    try:
        timestamp_value = int(timestamp)
    except (TypeError, ValueError) as exc:
        raise ValueError('Timestamp invalide.') from exc

    if abs(int(time.time()) - timestamp_value) > tolerance_seconds:
        raise ValueError('La requête a expiré.')

    expected = request_signature(secret, timestamp, request_id, body)
    if not hmac.compare_digest(expected, signature):
        raise ValueError('Signature HMAC invalide.')


def generate_rsa_keypair(key_size: int = 3072) -> tuple[bytes, bytes]:
    private_key = rsa.generate_private_key(public_exponent=65537, key_size=key_size)
    from cryptography.hazmat.primitives import serialization
    private_pem = private_key.private_bytes(
        serialization.Encoding.PEM,
        serialization.PrivateFormat.PKCS8,
        serialization.NoEncryption(),
    )
    public_pem = private_key.public_key().public_bytes(
        serialization.Encoding.PEM,
        serialization.PublicFormat.SubjectPublicKeyInfo,
    )
    return private_pem, public_pem


def sign_pss_sha256(private_key_pem: bytes, data: bytes) -> bytes:
    from cryptography.hazmat.primitives import serialization
    private_key = serialization.load_pem_private_key(private_key_pem, password=None)
    return private_key.sign(data, padding.PSS(mgf=padding.MGF1(hashes.SHA256()), salt_length=padding.PSS.MAX_LENGTH), hashes.SHA256())


def verify_pss_sha256(public_key_pem: bytes, data: bytes, signature: bytes) -> None:
    from cryptography.hazmat.primitives import serialization
    public_key = serialization.load_pem_public_key(public_key_pem)
    public_key.verify(signature, data, padding.PSS(mgf=padding.MGF1(hashes.SHA256()), salt_length=padding.PSS.MAX_LENGTH), hashes.SHA256())
