# Admin AI FastAPI proxy (PHP connects to http://127.0.0.1:8001/admin-ai/chat)
# Prerequisites: pip install -r requirements.txt ; Ollama on http://127.0.0.1:11434 (optional, for replies)
Set-Location $PSScriptRoot
$venvPy = Join-Path $PSScriptRoot '.venv\Scripts\python.exe'
if (Test-Path $venvPy) {
    Write-Host 'Using admin-web\ai\.venv'
    & $venvPy -m uvicorn ai_server:app --host 127.0.0.1 --port 8001
}
else {
    Write-Host 'No .venv; using python on PATH'
    python -m uvicorn ai_server:app --host 127.0.0.1 --port 8001
}
