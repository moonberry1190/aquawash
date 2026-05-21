@echo off
setlocal EnableExtensions

REM =============================================================================
REM Starts WAMP Apache + Ollama + Admin AI (FastAPI on port 8001).
REM Repo default: PostgreSQL admin stack; PHP uses Apache from WAMP.
REM If net start fails, run this file once as Administrator, or start WAMP from tray.
REM Edit WAMP_ROOT below if your install is not C:\wamp64
REM
REM From PowerShell in this folder run:   .\start_wamp_and_llm.bat
REM (Plain "start_wamp_and_llm.bat" fails: PS does not run .\ commands by default.)
REM Or double-click this file / use start_wamp_and_llm.ps1
REM =============================================================================

set "WAMP_ROOT=C:\wamp64"
set "AIDIR=%~dp0admin-web\ai"

echo.
echo === Start WAMP + LLM (Ollama) + Admin AI server ===
echo.

REM --- 1) Apache (WAMP64 service) ---
set "APACHE_SVC=wampapache64"
sc query %APACHE_SVC% >nul 2>&1
if errorlevel 1 (
    echo [Apache] Service %APACHE_SVC% not found. Set WAMP_ROOT and service name in this .bat
    if exist "%WAMP_ROOT%\wampmanager.exe" start "" "%WAMP_ROOT%\wampmanager.exe"
) else (
    sc query %APACHE_SVC% | findstr /i "RUNNING" >nul 2>&1
    if errorlevel 1 (
        echo [Apache] Starting %APACHE_SVC% ...
        net start %APACHE_SVC% >nul 2>&1
        if errorlevel 1 (
            echo [Apache] net start failed ^(try Run as administrator^). Opening WAMP manager...
            if exist "%WAMP_ROOT%\wampmanager.exe" start "" "%WAMP_ROOT%\wampmanager.exe"
        ) else (
            echo [Apache] Started.
        )
    ) else (
        echo [Apache] Already running.
    )
)

timeout /t 2 /nobreak >nul

REM --- 2) Ollama (LLM API on 127.0.0.1:11434) ---
where ollama >nul 2>&1
if errorlevel 1 (
    echo [Ollama] Not on PATH. Install from https://ollama.com and ensure `ollama` works in a new CMD.
) else (
    echo [Ollama] Starting in new window ^(ollama serve^)...
    start "Ollama" cmd /k "title Ollama ^& ollama serve"
)

timeout /t 2 /nobreak >nul

REM --- 3) Admin AI FastAPI proxy (127.0.0.1:8001, talks to Ollama) ---
if not exist "%AIDIR%\run_admin_ai_server.bat" (
    echo [Admin AI] Missing: admin-web\ai\run_admin_ai_server.bat
    goto :done
)
echo [Admin AI] Starting FastAPI in new window ^(port 8001^)...
start "Admin AI (uvicorn 8001)" /D "%AIDIR%" cmd /k call run_admin_ai_server.bat

:done
echo.
echo Done. Your LLM stays on disk after the first pull; no need to pull again unless you switch models.
echo Admin AI proxy: http://127.0.0.1:8001/admin-ai/chat
echo.
pause
endlocal
