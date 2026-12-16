import os
from pathlib import Path

from dotenv import load_dotenv

BASE_DIR = Path(__file__).resolve().parent.parent
load_dotenv(BASE_DIR / '.env')

SECRET_KEY = os.getenv('DJANGO_SECRET_KEY', 'unsafe-development-only-key')
DEBUG = os.getenv('DJANGO_DEBUG', 'false').lower() == 'true'
ALLOWED_HOSTS = [host.strip() for host in os.getenv('DJANGO_ALLOWED_HOSTS', '127.0.0.1,localhost').split(',')]

INSTALLED_APPS = [
    'django.contrib.auth',
    'django.contrib.contenttypes',
    'rest_framework',
    'api',
]

MIDDLEWARE = []
ROOT_URLCONF = 'crypto_service.urls'
WSGI_APPLICATION = 'crypto_service.wsgi.application'
ASGI_APPLICATION = 'crypto_service.asgi.application'
DATABASES = {'default': {'ENGINE': 'django.db.backends.sqlite3', 'NAME': BASE_DIR / 'crypto.sqlite3'}}
CACHES = {
    'default': {
        'BACKEND': os.getenv('DJANGO_CACHE_BACKEND', 'django.core.cache.backends.locmem.LocMemCache'),
        'LOCATION': 'agricycle360-crypto-replay-cache',
    },
}
USE_TZ = True
DEFAULT_AUTO_FIELD = 'django.db.models.BigAutoField'

REST_FRAMEWORK = {
    'DEFAULT_AUTHENTICATION_CLASSES': [],
    'DEFAULT_PERMISSION_CLASSES': [],
    'UNAUTHENTICATED_USER': None,
}

CRYPTO_MASTER_KEY = os.getenv('CRYPTO_MASTER_KEY', '')
HMAC_REQUEST_KEY = os.getenv('HMAC_REQUEST_KEY', '')
HMAC_REQUEST_TOLERANCE_SECONDS = int(os.getenv('HMAC_REQUEST_TOLERANCE_SECONDS', '300'))
RSA_PRIVATE_KEY_PATH = os.getenv('RSA_PRIVATE_KEY_PATH', '')
RSA_PUBLIC_KEY_PATH = os.getenv('RSA_PUBLIC_KEY_PATH', '')
