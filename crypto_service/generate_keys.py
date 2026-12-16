import base64
import os
from pathlib import Path

from cryptography.hazmat.primitives import serialization
from cryptography.hazmat.primitives.asymmetric import rsa


def b64_32() -> str:
    return base64.urlsafe_b64encode(os.urandom(32)).decode('ascii').rstrip('=')


def main() -> None:
    output = Path(os.getenv('CRYPTO_KEY_OUTPUT', '.secrets'))
    output.mkdir(parents=True, exist_ok=True)

    (output / 'django_secret.txt').write_text(os.urandom(50).hex(), encoding='utf-8')
    (output / 'crypto_master_key.txt').write_text(b64_32(), encoding='utf-8')
    (output / 'hmac_request_key.txt').write_text(b64_32(), encoding='utf-8')

    private_key = rsa.generate_private_key(public_exponent=65537, key_size=3072)
    private_pem = private_key.private_bytes(
        serialization.Encoding.PEM,
        serialization.PrivateFormat.PKCS8,
        serialization.NoEncryption(),
    )
    public_pem = private_key.public_key().public_bytes(
        serialization.Encoding.PEM,
        serialization.PublicFormat.SubjectPublicKeyInfo,
    )

    (output / 'rsa_signing_private.pem').write_bytes(private_pem)
    (output / 'rsa_signing_public.pem').write_bytes(public_pem)

    private_pem_path = output / 'rsa_signing_private.pem'
    os.chmod(private_pem_path, 0o600)

    print(output.resolve())


if __name__ == '__main__':
    main()
