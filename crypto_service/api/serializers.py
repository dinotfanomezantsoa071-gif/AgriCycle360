from rest_framework import serializers


class EncryptSerializer(serializers.Serializer):
    plaintext = serializers.CharField(trim_whitespace=False)
    aad = serializers.CharField(max_length=1024)
    key_version = serializers.IntegerField(min_value=1, default=1)


class DecryptSerializer(serializers.Serializer):
    ciphertext = serializers.CharField()
    nonce = serializers.CharField()
    aad = serializers.CharField(max_length=1024)
    key_version = serializers.IntegerField(min_value=1)


class HashSerializer(serializers.Serializer):
    data = serializers.CharField(trim_whitespace=False)


class SignatureSerializer(serializers.Serializer):
    data = serializers.CharField(trim_whitespace=False)


class VerifySignatureSerializer(SignatureSerializer):
    signature = serializers.CharField()
