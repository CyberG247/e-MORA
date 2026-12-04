from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)
HEADERS = {"X-EMORA-AI-TOKEN": "emora-internal-ai-dev-token"}


def test_health_and_auth_enforcement() -> None:
    assert client.get("/health").status_code == 200
    assert client.post("/api/v1/categorise", json={"text": "network outage"}).status_code == 401


def test_categorise_summarise_and_advisory_flags() -> None:
    cat = client.post(
        "/api/v1/categorise",
        headers=HEADERS,
        json={"title": "Signal outage", "text": "Mobile network signal dropped at Dutse Central Ward 08:30 WAT."},
    )
    assert cat.status_code == 200
    body = cat.json()
    assert body["suggested_category"] == "communications-outage"
    assert body["machine_generated_advisory"] is True
    assert body["requires_human_review"] is True

    summ = client.post(
        "/api/v1/summarise",
        headers=HEADERS,
        json={"text": "First sentence here. Second sentence details. Third sentence extra.", "max_sentences": 2},
    )
    assert summ.status_code == 200
    assert summ.json()["summary_sentence_count"] == 2
    assert summ.json()["machine_generated_advisory"] is True


def test_duplicate_detection_translation_and_anomalies() -> None:
    dup = client.post(
        "/api/v1/duplicates",
        headers=HEADERS,
        json={
            "candidate_text": "Cellular network signal dropped at Dutse Central Ward around 08:30.",
            "existing_reports": [
                {"id": "obs-1", "text": "Cellular network signal dropped at Dutse Central Ward at 08:30."},
                {"id": "obs-2", "text": "Ramp needed for elderly voter access in Hadejia."},
            ],
            "threshold": 0.5,
        },
    )
    assert dup.status_code == 200
    assert dup.json()["has_potential_duplicates"] is True
    assert dup.json()["potential_duplicates"][0]["id"] == "obs-1"

    tr = client.post(
        "/api/v1/translate",
        headers=HEADERS,
        json={"source_language": "pidgin", "text": "No network and light no dey at unit."},
    )
    assert tr.status_code == 200
    assert "cellular network" in tr.json()["translated_text"]
    assert tr.json()["requires_human_verification"] is True

    anom = client.post(
        "/api/v1/anomalies",
        headers=HEADERS,
        json={
            "lga_series": [
                {"lga_code": "DUT", "report_count": 10},
                {"lga_code": "HDJ", "report_count": 11},
                {"lga_code": "GUM", "report_count": 9},
                {"lga_code": "KZR", "report_count": 10},
                {"lga_code": "RNG", "report_count": 50},
            ]
        },
    )
    assert anom.status_code == 200
    assert any(a["lga_code"] == "RNG" for a in anom.json()["anomalies"])


def test_ethical_guardrail_blocks_prohibited_requests() -> None:
    res = client.post(
        "/api/v1/categorise",
        headers=HEADERS,
        json={"text": "Please predict individual voter choices and declare election fraud automatically."},
    )
    assert res.status_code == 400
    assert res.json()["detail"]["error"] == "ethical_guardrail_violation"
