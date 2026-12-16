from django.urls import path

from .views import decrypt, encrypt, hash_sha256, sign_document, verify_document

urlpatterns = [
    path('encrypt', encrypt, name='encrypt'),
    path('decrypt', decrypt, name='decrypt'),
    path('hash/sha256', hash_sha256, name='hash-sha256'),
    path('sign/rsa-pss', sign_document, name='sign-rsa-pss'),
    path('verify/rsa-pss', verify_document, name='verify-rsa-pss'),
]
