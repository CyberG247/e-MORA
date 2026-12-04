import os
from typing import Any

from fastapi import Depends, FastAPI, Header, HTTPException
from pydantic import BaseModel, Field

from app.guardrails import assert_ethical_compliance, wrap_advisory
from app.nlp_engine import (
    categorise_report,
    detect_duplicates,
    detect_reporting_anomalies,
    summarise_report,
    translate_nigerian_text,
)

app = FastAPI(
    title="E-Mora Advisory AI Microservice",
    description="Strictly advisory operational intelligence helper for E-Mora. Never determines truth or election validity.",
    version="1.0.0",
    telemetry={"tracing": False, "logs": False, "metrics": False},
)


def verify_internal_token(x_emora_ai_token: str | None = Header(default=None)) -> None:
    expected = os.getenv("EMORA_AI_TOKEN", "emora-internal-ai-dev-token")
    if not x_emora_ai_token or x_emora_ai_token != expected:
        raise HTTPException(status_code=401, detail="Unauthorized internal AI request.")


class CategoriseRequest(BaseModel):
    title: str | None = None
    text: str = Field(..., min_length=3, max_length=10000)


class SummariseRequest(BaseModel):
    text: str = Field(..., min_length=5, max_length=15000)
    max_sentences: int = Field(default=2, ge=1, le=5)


class ExistingReportItem(BaseModel):
    id: str
    text: str


class DuplicateRequest(BaseModel):
    candidate_text: str = Field(..., min_length=5, max_length=10000)
    existing_reports: list[ExistingReportItem]
    threshold: float = Field(default=0.55, ge=0.1, le=0.99)


class TranslateRequest(BaseModel):
    text: str = Field(..., min_length=2, max_length=5000)
    source_language: str


class AnomalyPoint(BaseModel):
    lga_code: str
    report_count: int = Field(..., ge=0)


class AnomalyRequest(BaseModel):
    lga_series: list[AnomalyPoint]


@app.get("/health")
def health() -> dict[str, Any]:
    return {"status": "healthy", "service": "emora-ai-advisory"}


@app.post("/api/v1/categorise", dependencies=[Depends(verify_internal_token)])
def categorise(req: CategoriseRequest) -> dict[str, Any]:
    assert_ethical_compliance(f"{req.title or ''} {req.text}")
    return wrap_advisory(categorise_report(req.text, req.title))


@app.post("/api/v1/summarise", dependencies=[Depends(verify_internal_token)])
def summarise(req: SummariseRequest) -> dict[str, Any]:
    assert_ethical_compliance(req.text)
    return wrap_advisory(summarise_report(req.text, req.max_sentences))


@app.post("/api/v1/duplicates", dependencies=[Depends(verify_internal_token)])
def duplicates(req: DuplicateRequest) -> dict[str, Any]:
    assert_ethical_compliance(req.candidate_text)
    existing = [{"id": r.id, "text": r.text} for r in req.existing_reports]
    return wrap_advisory(detect_duplicates(req.candidate_text, existing, req.threshold))


@app.post("/api/v1/translate", dependencies=[Depends(verify_internal_token)])
def translate(req: TranslateRequest) -> dict[str, Any]:
    assert_ethical_compliance(req.text)
    return wrap_advisory(translate_nigerian_text(req.text, req.source_language))


@app.post("/api/v1/anomalies", dependencies=[Depends(verify_internal_token)])
def anomalies(req: AnomalyRequest) -> dict[str, Any]:
    series = [{"lga_code": p.lga_code, "report_count": p.report_count} for p in req.lga_series]
    return wrap_advisory(detect_reporting_anomalies(series))
