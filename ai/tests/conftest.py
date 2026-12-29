import os

# Aktifkan mode unauthenticated secara eksplisit hanya untuk test fungsional lama
# yang tidak menguji auth; test_security.py menguji fail-closed (503) & 401/200.
os.environ.setdefault("AI_ALLOW_UNAUTHENTICATED", "true")
