import base64

from cryptography.exceptions import InvalidSignature
from django.conf import settings
from rest_framework.decorators import api_view, permission_classes
from rest_framework.response import Response

from .permissions import HmacInternalPermission

from .crypto import (
    decrypt_aes_gcm,
    encrypt_aes_gcm,
    sha256_hex,
    sign_pss_sha256,
    verify_pss_sha256,
)
from .serializers import DecryptSerializer, EncryptSerializer, HashSerializer


def master_key():
    if not settings.CRYPTO_MASTER_KEY:
        raise RuntimeError('CRYPTO_MASTER_KEY n\'est pas configurée.')
    return base64.urlsafe_b64decode(settings.CRYPTO_MASTER_KEY + '=' * (-len(settings.CRYPTO_MASTER_KEY) % 4))


@api_view(['POST'])
@permission_classes([HmacInternalPermission])
def encrypt(request):
    serializer = EncryptSerializer(data=request.data)
    serializer.is_valid(raise_exception=True)
    try:
        return Response(encrypt_aes_gcm(
            serializer.validated_data['plaintext'], master_key(),
            serializer.validated_data['key_version'], serializer.validated_data['aad'],
        ))
    except (RuntimeError, ValueError) as exc:
        return Response({'detail': str(exc)}, status=503)


@api_view(['POST'])
@permission_classes([HmacInternalPermission])
def decrypt(request):
    serializer = DecryptSerializer(data=request.data)
    serializer.is_valid(raise_exception=True)
    try:
        plaintext = decrypt_aes_gcm(serializer.validated_data, master_key())
        return Response({'plaintext': plaintext})
    except (RuntimeError, ValueError) as exc:
        return Response({'detail': str(exc)}, status=400)


@api_view(['POST'])
@permission_classes([HmacInternalPermission])
def hash_sha256(request):
    serializer = HashSerializer(data=request.data)
    serializer.is_valid(raise_exception=True)
    return Response({'algorithm': 'SHA-256', 'hex': sha256_hex(serializer.validated_data['data'].encode('utf-8'))})


@api_view(['POST'])
@permission_classes([HmacInternalPermission])
def sign_document(request):
    data = request.data.get('data', '')
    if not settings.RSA_PRIVATE_KEY_PATH:
        return Response({'detail': 'RSA_PRIVATE_KEY_PATH n\'est pas configuré.'}, status=503)

    try:
        with open(settings.RSA_PRIVATE_KEY_PATH, 'rb') as private_file:
            private_pem = private_file.read()
        signature = sign_pss_sha256(private_pem, data.encode('utf-8'))
    except (OSError, ValueError, TypeError) as exc:
        return Response({'detail': f'Impossible de signer le document: {exc}'}, status=503)

    return Response({'algorithm': 'RSA-PSS-SHA256', 'signature': base64.urlsafe_b64encode(signature).decode('ascii')})


@api_view(['POST'])
@permission_classes([HmacInternalPermission])
def verify_document(request):
    data = request.data.get('data', '')
    signature_b64 = request.data.get('signature', '')

    if not settings.RSA_PUBLIC_KEY_PATH:
        return Response({'detail': 'RSA_PUBLIC_KEY_PATH n\'est pas configuré.'}, status=503)

    try:
        with open(settings.RSA_PUBLIC_KEY_PATH, 'rb') as public_file:
            public_pem = public_file.read()
        signature = base64.urlsafe_b64decode(signature_b64)
        verify_pss_sha256(public_pem, data.encode('utf-8'), signature)
        return Response({'valid': True, 'algorithm': 'RSA-PSS-SHA256'})
    except (OSError, ValueError, TypeError, InvalidSignature):
        return Response({'valid': False, 'algorithm': 'RSA-PSS-SHA256'}, status=400)
