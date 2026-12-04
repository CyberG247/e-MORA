import re
from typing import Any

from fastapi import HTTPException

PROHIBITED_PATTERNS = [
    r"\bpredict\s+(individual\s+)?vot(e|er|ing)\b",
    r"\bprofile\s+voters?\b",
    r"\btarget\s+(political\s+)?opponents?\b",
    r"\bdeclare\s+(election\s+)?fraud\b",
    r"\bdetermine\s+(criminal\s+)?guilt\b",
    r"\bfabricate\s+evidence\b",
]

ADVISORY_DISCLAIMER = (
    "Machine-generated advisory assistance only. Requires human review. "
    "Does not establish truth, criminal responsibility, fraud, or election outcomes."
)


def assert_ethical_compliance(text: str) -> None:
    lowered = text.lower()
    for pattern in PROHIBITED_PATTERNS:
        if re.search(pattern, lowered):
            raise HTTPException(
                status_code=400,
                detail={
                    "error": "ethical_guardrail_violation",
                    "message": "Request violates E-Mora AI ethical boundaries (no voter profiling, targeting, fraud declaration, or guilt determination).",
                },
            )


def wrap_advisory(payload: dict[str, Any]) -> dict[str, Any]:
    return {
        **payload,
        "machine_generated_advisory": True,
        "requires_human_review": True,
        "advisory_disclaimer": ADVISORY_DISCLAIMER,
    }
