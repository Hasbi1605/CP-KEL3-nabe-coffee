import re
from dataclasses import dataclass
from datetime import date, datetime, timedelta
from zoneinfo import ZoneInfo

WIB_TZ = ZoneInfo("Asia/Jakarta")

BRANCH_PATTERNS: tuple[tuple[str, re.Pattern[str]], ...] = (
    ("kusumanegara", re.compile(r"\b(?:kusuma\s*negara|semaki|ksm)\b", re.IGNORECASE)),
    (
        "demangan",
        re.compile(r"\b(?:demangan(?:\s+baru)?|mrican|caturtunggal|sleman)\b", re.IGNORECASE),
    ),
    ("soragan", re.compile(r"\b(?:soragan|ngestiharjo|kasihan|bantul)\b", re.IGNORECASE)),
    ("batikan", re.compile(r"\b(?:batikan|the\s*padel|padel)\b", re.IGNORECASE)),
)

MONTH_MAP: dict[str, int] = {
    "januari": 1,
    "jan": 1,
    "februari": 2,
    "feb": 2,
    "maret": 3,
    "mar": 3,
    "april": 4,
    "apr": 4,
    "mei": 5,
    "juni": 6,
    "jun": 6,
    "juli": 7,
    "jul": 7,
    "agustus": 8,
    "agt": 8,
    "ags": 8,
    "september": 9,
    "sep": 9,
    "oktober": 10,
    "okt": 10,
    "november": 11,
    "nov": 11,
    "desember": 12,
    "des": 12,
}

WEEKDAY_MAP: dict[str, int] = {
    "senin": 0,
    "selasa": 1,
    "rabu": 2,
    "kamis": 3,
    "jumat": 4,
    "jum'at": 4,
    "sabtu": 5,
    "minggu": 6,
}

WORD_GUEST_MAP: dict[str, int] = {
    "sendiri": 1,
    "sendirian": 1,
    "berdua": 2,
    "bertiga": 3,
    "berempat": 4,
    "berlima": 5,
}

ISO_DATE_RE = re.compile(r"\b(\d{4})-(\d{1,2})-(\d{1,2})\b")
DMY_DATE_RE = re.compile(r"\b(\d{1,2})[/-](\d{1,2})(?:[/-](\d{2,4}))?\b")
PREFIXED_DOT_DATE_RE = re.compile(r"\b(?:tanggal|tgl)\s+(\d{1,2})\.(\d{1,2})(?:\.(\d{2,4}))?\b", re.IGNORECASE)
MONTH_NAME_RE = re.compile(
    r"\b(?:(?:tanggal|tgl)\s+)?(\d{1,2})\s+("
    + "|".join(MONTH_MAP.keys())
    + r")(?:\s+(\d{4}))?\b",
    re.IGNORECASE,
)
WEEKDAY_RE = re.compile(
    r"\b(?:hari\s+)?(" + "|".join(WEEKDAY_MAP.keys()) + r")(\s+depan)?\b",
    re.IGNORECASE,
)

HALF_HOUR_RE = re.compile(
    r"\bsetengah\s+(\d{1,2})(?:\s*(pagi|siang|sore|malam))?\b",
    re.IGNORECASE,
)
EXPLICIT_TIME_PREFIX_RE = re.compile(
    r"\b(?:jam|pukul|pkl)\s*(\d{1,2})(?:[:.](\d{2}))?(?:\s*(pagi|siang|sore|malam|wib))?\b",
    re.IGNORECASE,
)
COLON_DOT_TIME_RE = re.compile(
    r"(?<!\d)(\d{1,2})[:.](\d{2})(?!\d)(?:\s*(pagi|siang|sore|malam|wib))?",
    re.IGNORECASE,
)
PERIOD_TIME_RE = re.compile(
    r"\b(\d{1,2})\s*(pagi|siang|sore|malam)\b",
    re.IGNORECASE,
)

GUEST_COUNT_RE = re.compile(
    r"\b(\d{1,3})\s*(?:orang|org|pax|tamu|kursi|peserta)\b",
    re.IGNORECASE,
)
WORD_GUEST_RE = re.compile(r"\b(" + "|".join(WORD_GUEST_MAP.keys()) + r")\b", re.IGNORECASE)


@dataclass(frozen=True)
class ExtractedEntities:
    """Basic entities extracted from Indonesian customer text."""

    cabang: str | None
    tanggal: str | None
    jam: str | None
    jumlah_orang: int | None


def extract_branch(text: str) -> str | None:
    """Extract canonical Nabe Coffee branch slug from text."""
    for canonical, pattern in BRANCH_PATTERNS:
        if pattern.search(text):
            return canonical
    return None


def _safe_date(year: int, month: int, day: int) -> date | None:
    try:
        return date(year, month, day)
    except ValueError:
        return None


def _today_wib() -> date:
    return datetime.now(WIB_TZ).date()


def extract_date(text: str, today: date | None = None) -> str | None:
    """Extract date expression and normalize to YYYY-MM-DD (WIB default)."""
    ref = today or _today_wib()
    lowered = text.lower()

    if re.search(r"\b(?:hari\s+ini|sekarang|malam\s+ini|nanti\s+malam|sore\s+ini|siang\s+ini|pagi\s+ini)\b", lowered):
        return ref.isoformat()
    if re.search(r"\blusa\b", lowered):
        return (ref + timedelta(days=2)).isoformat()
    if re.search(r"\bbesok\b", lowered):
        return (ref + timedelta(days=1)).isoformat()

    iso_match = ISO_DATE_RE.search(lowered)
    if iso_match:
        parsed = _safe_date(int(iso_match.group(1)), int(iso_match.group(2)), int(iso_match.group(3)))
        if parsed:
            return parsed.isoformat()

    month_match = MONTH_NAME_RE.search(lowered)
    if month_match:
        day = int(month_match.group(1))
        month = MONTH_MAP[month_match.group(2).lower()]
        explicit_year = month_match.group(3)
        year = int(explicit_year) if explicit_year else ref.year
        parsed = _safe_date(year, month, day)
        # Lintas tahun (mis. akhir Desember menyebut "5 Januari") -> tahun berikutnya.
        if parsed and not explicit_year and parsed < ref - timedelta(days=1):
            parsed = _safe_date(year + 1, month, day)
        if parsed:
            return parsed.isoformat()

    dot_date_match = PREFIXED_DOT_DATE_RE.search(lowered)
    if dot_date_match:
        day = int(dot_date_match.group(1))
        month = int(dot_date_match.group(2))
        year_raw = dot_date_match.group(3)
        year = (int(year_raw) if len(year_raw) == 4 else 2000 + int(year_raw)) if year_raw else ref.year
        parsed = _safe_date(year, month, day)
        if parsed and not year_raw and parsed < ref - timedelta(days=1):
            parsed = _safe_date(year + 1, month, day)
        if parsed:
            return parsed.isoformat()

    dmy_match = DMY_DATE_RE.search(lowered)
    if dmy_match:
        day = int(dmy_match.group(1))
        month = int(dmy_match.group(2))
        year_raw = dmy_match.group(3)
        if year_raw:
            year = int(year_raw) if len(year_raw) == 4 else 2000 + int(year_raw)
        else:
            year = ref.year
        parsed = _safe_date(year, month, day)
        if parsed and not year_raw and parsed < ref - timedelta(days=1):
            parsed = _safe_date(year + 1, month, day)
        if parsed:
            return parsed.isoformat()

    weekday_match = WEEKDAY_RE.search(lowered)
    if weekday_match:
        target_weekday = WEEKDAY_MAP[weekday_match.group(1).lower()]
        if weekday_match.group(2):
            # "X depan" selalu merujuk ke hari X di minggu kalender berikutnya.
            days_ahead = (7 - ref.weekday()) + target_weekday
        else:
            days_ahead = (target_weekday - ref.weekday()) % 7
        return (ref + timedelta(days=days_ahead)).isoformat()

    return None


def _adjust_hour_by_period(hour: int, period: str | None) -> int:
    if not period:
        return hour
    p = period.lower()
    if p == "pagi":
        return 0 if hour == 12 else hour
    if p == "siang":
        return hour + 12 if 1 <= hour <= 4 else hour
    if p == "sore":
        return hour + 12 if 1 <= hour <= 7 else hour
    if p == "malam":
        if hour == 12:
            return 0
        return hour + 12 if 1 <= hour <= 11 else hour
    return hour


def extract_time(text: str) -> str | None:
    """Extract time expression and normalize to 24-hour HH:MM format."""
    # Hapus ekspresi tanggal "tanggal/tgl 15.12" agar tidak terbaca sebagai jam 15:12.
    cleaned = PREFIXED_DOT_DATE_RE.sub(" ", text)

    half_match = HALF_HOUR_RE.search(cleaned)
    if half_match:
        raw_hour = int(half_match.group(1))
        hour = (raw_hour - 1) if raw_hour > 1 else 12
        hour = _adjust_hour_by_period(hour, half_match.group(2))
        if 0 <= hour <= 23:
            return f"{hour:02d}:30"

    prefix_match = EXPLICIT_TIME_PREFIX_RE.search(cleaned)
    if prefix_match:
        hour = _adjust_hour_by_period(int(prefix_match.group(1)), prefix_match.group(3))
        minute = int(prefix_match.group(2)) if prefix_match.group(2) else 0
        if 0 <= hour <= 23 and 0 <= minute <= 59:
            return f"{hour:02d}:{minute:02d}"

    colon_match = COLON_DOT_TIME_RE.search(cleaned)
    if colon_match:
        hour = _adjust_hour_by_period(int(colon_match.group(1)), colon_match.group(3))
        minute = int(colon_match.group(2))
        if 0 <= hour <= 23 and 0 <= minute <= 59:
            return f"{hour:02d}:{minute:02d}"

    period_match = PERIOD_TIME_RE.search(cleaned)
    if period_match:
        hour = _adjust_hour_by_period(int(period_match.group(1)), period_match.group(2))
        if 0 <= hour <= 23:
            return f"{hour:02d}:00"

    return None


def extract_guest_count(text: str) -> int | None:
    """Extract guest count as an integer if present."""
    num_match = GUEST_COUNT_RE.search(text)
    if num_match:
        count = int(num_match.group(1))
        if 1 <= count <= 500:
            return count

    word_match = WORD_GUEST_RE.search(text)
    if word_match:
        return WORD_GUEST_MAP[word_match.group(1).lower()]

    return None


def extract_entities(text: str, today: date | None = None) -> ExtractedEntities:
    """Extract all 4 basic chatbot entities from Indonesian customer text."""
    return ExtractedEntities(
        cabang=extract_branch(text),
        tanggal=extract_date(text, today=today),
        jam=extract_time(text),
        jumlah_orang=extract_guest_count(text),
    )
