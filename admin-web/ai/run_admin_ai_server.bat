@echo off
setlocal
cd /d "%~dp0"

if exist ".venv\Scripts\python.exe" (
    echo Using admin-web\ai\.venv
    ".venv\Scripts\python.exe" -m uvicorn ai_server:app --host 127.0.0.1 --port 8001
) else (
    echo No .venv found; using system Python. Create venv with: python -m venv .venv
    python -m uvicorn ai_server:app --host 127.0.0.1 --port 8001
)

if errorlevel 1 pause
endlocal
