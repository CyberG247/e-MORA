import math
import re
from typing import Any

CATEGORY_KEYWORDS: dict[str, list[str]] = {
    "public-safety-concern": ["threat", "violence", "fighting", "weapon", "safety", "crowd", "panic", "injur"],
    "infrastructure-problem": ["road", "bridge", "flood", "tent", "shelter", "light", "building", "roof"],
    "accessibility-concern": ["wheelchair", "ramp", "elderly", "blind", "disability", "pregnant", "access"],
    "administrative-observation": ["late", "opening", "queue", "official", "materials", "ballot", "register", "orderly"],
    "communications-outage": ["network", "signal", "internet", "outage", "offline", "phone", "radio", "connectivity"],
    "equipment-failure": ["bvas", "device", "scanner", "battery", "machine", "printer", "malfunction", "power"],
    "suspected-procedural-irregularity": ["irregular", "discrepancy", "unsealed", "missing", "alleged", "improper", "protocol"],
    "other-authorised-observation": ["general", "note", "update", "status", "observer"],
}

GLOSSARIES: dict[str, dict[str, str]] = {
    "pidgin": {
        "no network": "no cellular network",
        "people plenty": "large crowd present",
        "light no dey": "electrical power outage",
        "dem never open": "station has not opened yet",
        "wahala": "disturbance",
        "abeg": "please",
    },
    "hausa": {
        "babu hanyar sadarwa": "no communications signal",
        "an bude rumfar zabe": "polling station has opened",
        "matsalar na'ura": "equipment issue",
        "cunkoson jama'a": "heavy crowd congestion",
        "gaggawa": "urgent",
    },
    "yoruba": {
        "ko si nẹtiwọọki": "no communications signal",
        "ẹrọ ko ṣiṣẹ": "equipment malfunction",
        "wọn ti ṣii": "station has opened",
        "ero po": "high voter turnout",
        "iranlowo": "assistance needed",
    },
    "igbo": {
        "enweghi netwok": "no communications signal",
        "igwe anaghi aru oru": "equipment malfunction",
        "ha emepeela": "station has opened",
        "igwe mmadu": "large crowd",
        "enyemaka": "assistance needed",
    },
}


def categorise_report(text: str, title: str | None = None) -> dict[str, Any]:
    combined = f"{title or ''} {text}".lower()
    scores: dict[str, int] = {}
    for slug, keywords in CATEGORY_KEYWORDS.items():
        scores[slug] = sum(1 for kw in keywords if kw in combined)

    best_slug = max(scores, key=lambda k: scores[k])
    best_score = scores[best_slug]
    if best_score == 0:
        best_slug = "other-authorised-observation"

    missing_fields: list[str] = []
    if len(text.strip()) < 25:
        missing_fields.append("detailed_description")
    if not re.search(r"\b(\d{1,2}:\d{2}|am|pm|wat|morning|afternoon)\b", combined):
        missing_fields.append("time_reference")
    if not re.search(r"\b(ward|lga|pu|unit|station|school)\b", combined):
        missing_fields.append("location_context")

    return {
        "suggested_category": best_slug,
        "confidence_hint": round(min(0.45 + best_score * 0.12, 0.92), 2),
        "completeness_missing_fields": missing_fields,
    }


def summarise_report(text: str, max_sentences: int = 2) -> dict[str, Any]:
    sentences = [s.strip() for s in re.split(r"(?<=[.!?])\s+", text.strip()) if s.strip()]
    if len(sentences) <= max_sentences:
        summary = " ".join(sentences)
    else:
        summary = " ".join(sentences[:max_sentences])

    return {
        "summary": summary,
        "original_sentence_count": len(sentences),
        "summary_sentence_count": min(len(sentences), max_sentences),
    }


def _trigrams(text: str) -> set[str]:
    clean = re.sub(r"[^a-z0-9 ]+", " ", text.lower())
    clean = re.sub(r"\s+", " ", clean).strip()
    if len(clean) < 3:
        return {clean} if clean else set()
    return {clean[i : i + 3] for i in range(len(clean) - 2)}


def detect_duplicates(
    candidate_text: str,
    existing_reports: list[dict[str, str]],
    threshold: float = 0.55,
) -> dict[str, Any]:
    cand_set = _trigrams(candidate_text)
    matches: list[dict[str, Any]] = []

    for item in existing_reports:
        item_set = _trigrams(item.get("text", ""))
        union = cand_set | item_set
        similarity = (len(cand_set & item_set) / len(union)) if union else 0.0
        if similarity >= threshold:
            matches.append({
                "id": item.get("id"),
                "similarity_score": round(similarity, 3),
            })

    matches.sort(key=lambda x: x["similarity_score"], reverse=True)
    return {
        "potential_duplicates": matches,
        "has_potential_duplicates": len(matches) > 0,
    }


def translate_nigerian_text(text: str, source_language: str) -> dict[str, Any]:
    lang = source_language.lower().strip()
    glossary = GLOSSARIES.get(lang)
    if glossary is None:
        return {
            "source_language": lang,
            "translated_text": text,
            "matched_phrases": 0,
            "requires_human_verification": True,
            "note": "Unsupported language for offline glossary; human translator required.",
        }

    translated = text
    matched = 0
    for src, dst in glossary.items():
        pattern = re.compile(re.escape(src), re.IGNORECASE)
        if pattern.search(translated):
            translated = pattern.sub(dst, translated)
            matched += 1

    return {
        "source_language": lang,
        "translated_text": translated,
        "matched_phrases": matched,
        "requires_human_verification": True,
    }


def detect_reporting_anomalies(lga_series: list[dict[str, Any]]) -> dict[str, Any]:
    counts = [float(item.get("report_count", 0)) for item in lga_series]
    if len(counts) < 2:
        return {"anomalies": [], "mean": counts[0] if counts else 0.0}

    mean = sum(counts) / len(counts)
    variance = sum((x - mean) ** 2 for x in counts) / len(counts)
    std = math.sqrt(variance)

    anomalies: list[dict[str, Any]] = []
    for item in lga_series:
        val = float(item.get("report_count", 0))
        z = ((val - mean) / std) if std > 0 else 0.0
        if abs(z) >= 1.5:
            anomalies.append({
                "lga_code": item.get("lga_code"),
                "report_count": int(val),
                "z_score": round(z, 2),
                "flag_reason": "Unusual reporting volume compared to baseline; requires human review.",
            })

    return {
        "mean": round(mean, 2),
        "std_dev": round(std, 2),
        "anomalies": anomalies,
    }
