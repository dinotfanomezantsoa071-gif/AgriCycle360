import os
from pathlib import Path

from dotenv import load_dotenv

BASE_DIR = Path(__file__).resolve().parent.parent
load_dotenv(BASE_DIR / '.env')

SECRET_KEY = os.getenv('DJANGO_SECRET_KEY', 'unsafe-development-only-key')
DEBUG = os.getenv('DJANGO_DEBUG', 'true').lower() == 'true'
ALLOWED_HOSTS = [host.strip() for host in os.getenv('DJANGO_ALLOWED_HOSTS', '127.0.0.1,localhost').split(',')]

INSTALLED_APPS = [
    'django.contrib.auth',
    'django.contrib.contenttypes',
    'rest_framework',
    'apps.integration',
    'apps.weather',
]

MIDDLEWARE = [
    'django.middleware.security.SecurityMiddleware',
]

ROOT_URLCONF = 'config.urls'
WSGI_APPLICATION = 'config.wsgi.application'
ASGI_APPLICATION = 'config.asgi.application'

DATABASES = {
    'default': {
        'ENGINE': 'django.db.backends.sqlite3',
        'NAME': BASE_DIR / 'db.sqlite3',
    }
}

LANGUAGE_CODE = 'fr-fr'
TIME_ZONE = 'UTC'
USE_I18N = True
USE_TZ = True
DEFAULT_AUTO_FIELD = 'django.db.models.BigAutoField'

REST_FRAMEWORK = {
    'DEFAULT_AUTHENTICATION_CLASSES': [],
    'DEFAULT_PERMISSION_CLASSES': [],
}

LARAVEL_API_BASE_URL = os.getenv('LARAVEL_API_BASE_URL', 'http://127.0.0.1:8000/api/v1')
LARAVEL_API_TOKEN = os.getenv('LARAVEL_API_TOKEN', '')
ML_DATA_SOURCE = os.getenv('ML_DATA_SOURCE', 'synthetic')
ML_ADMIN_TOKEN = os.getenv('ML_ADMIN_TOKEN', '')
ML_HMAC_SHARED_KEY = os.getenv('ML_HMAC_SHARED_KEY', '')
ML_REAL_RATIO = float(os.getenv('ML_REAL_RATIO', '0.30'))

OPENWEATHER_API_KEY = os.getenv('OPENWEATHER_API_KEY', '').strip()
OPENWEATHER_BASE_URL = os.getenv('OPENWEATHER_BASE_URL', 'https://api.openweathermap.org/data/2.5').rstrip('/')
OPENWEATHER_TIMEOUT = float(os.getenv('OPENWEATHER_TIMEOUT', '8'))
OPENWEATHER_CACHE_DURATION = int(os.getenv('OPENWEATHER_CACHE_DURATION', '1800'))
OPENWEATHER_ENABLED = os.getenv('OPENWEATHER_ENABLED', 'false').lower() == 'true'
