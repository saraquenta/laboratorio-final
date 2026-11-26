"""Proxy hacia Ollama (LLM open-source) corriendo dentro del mismo Pod de RunPod.

Ollama escucha solo en 127.0.0.1:11434; el único puerto público es el 8000 de FastAPI,
protegido con X-API-Token. Laravel (Render) llama a POST {INFERENCE_URL}/llm/chat.
"""
from __future__ import annotations

import time

import httpx

from . import config


def estado(timeout: float = 2.5) -> dict:
    try:
        r = httpx.get(config.OLLAMA_URL + "/api/tags", timeout=timeout)
        r.raise_for_status()
        modelos = [m.get("name", "") for m in r.json().get("models", [])]
        base = config.OLLAMA_MODEL.split(":")[0]
        cargado = any(m == config.OLLAMA_MODEL or m.split(":")[0] == base for m in modelos)
        return {"ollama_disponible": True, "ollama_modelo": config.OLLAMA_MODEL,
                "ollama_modelo_descargado": cargado, "ollama_modelos": modelos}
    except Exception as e:
        return {"ollama_disponible": False, "ollama_modelo": config.OLLAMA_MODEL,
                "ollama_modelo_descargado": False, "ollama_error": f"{type(e).__name__}: {e}"}


def chat(mensajes: list[dict], modelo: str | None = None, opciones: dict | None = None,
         formato: str | dict | None = None) -> dict:
    payload = {
        "model": modelo or config.OLLAMA_MODEL,
        "messages": mensajes,
        "stream": False,
        "options": {"temperature": 0.2, "num_ctx": 4096} | (opciones or {}),
        "keep_alive": "30m",
    }
    if formato:
        payload["format"] = formato
    t0 = time.perf_counter()
    r = httpx.post(config.OLLAMA_URL + "/api/chat", json=payload, timeout=config.OLLAMA_TIMEOUT)
    r.raise_for_status()
    datos = r.json()
    return {
        "modelo": datos.get("model", payload["model"]),
        "contenido": (datos.get("message") or {}).get("content", ""),
        "latencia_ms": round((time.perf_counter() - t0) * 1000, 1),
        "tokens_generados": datos.get("eval_count"),
    }
