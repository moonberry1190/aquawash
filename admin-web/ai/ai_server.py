from fastapi import FastAPI, HTTPException
from pydantic import BaseModel
import requests

app = FastAPI(title="AquaWash Admin AI")

OLLAMA_URL = "http://127.0.0.1:11434/api/generate"
DEFAULT_MODEL = "llama3:8b"


class ChatRequest(BaseModel):
    message: str
    context: str | None = None
    model: str | None = None


@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok"}


@app.post("/admin-ai/chat")
def admin_ai_chat(payload: ChatRequest) -> dict[str, str]:
    message = payload.message.strip()
    if not message:
        raise HTTPException(status_code=400, detail="message is required")

    system_prompt = (
        "You are an assistant for an ecommerce car wash admin team. "
        "Give concise, practical recommendations in bullet points when useful. "
        "If data is missing, clearly state assumptions."
    )

    final_prompt = (
        f"{system_prompt}\n\n"
        f"Context:\n{payload.context or 'N/A'}\n\n"
        f"User question:\n{message}"
    )

    try:
        response = requests.post(
            OLLAMA_URL,
            json={
                "model": payload.model or DEFAULT_MODEL,
                "prompt": final_prompt,
                "stream": False,
            },
            timeout=720,
        )
        response.raise_for_status()
        body = response.json()
    except requests.RequestException as exc:
        raise HTTPException(status_code=500, detail=f"Ollama request failed: {exc}") from exc

    reply = str(body.get("response", "")).strip()
    if not reply:
        raise HTTPException(status_code=502, detail="Model returned an empty response")

    return {"reply": reply}
