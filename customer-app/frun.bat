@echo off
setlocal EnableExtensions EnableDelayedExpansion

REM Auto-run Flutter on Pixel 4 emulator (without opening Android Studio).

set "AVD_NAME=Pixel_4"

REM Prefer ANDROID_SDK_ROOT, fallback to default Windows SDK path.
if defined ANDROID_SDK_ROOT (
  set "SDK=%ANDROID_SDK_ROOT%"
) else (
  set "SDK=%LOCALAPPDATA%\Android\Sdk"
)

set "EMULATOR_EXE=%SDK%\emulator\emulator.exe"
set "ADB_EXE=%SDK%\platform-tools\adb.exe"

if not exist "%EMULATOR_EXE%" (
  echo [ERROR] emulator.exe not found at:
  echo         %EMULATOR_EXE%
  echo Set ANDROID_SDK_ROOT correctly, then run again.
  exit /b 1
)

if not exist "%ADB_EXE%" (
  echo [ERROR] adb.exe not found at:
  echo         %ADB_EXE%
  echo Install Android platform-tools, then run again.
  exit /b 1
)

where flutter >nul 2>&1
if errorlevel 1 (
  echo [ERROR] Flutter is not on PATH.
  echo Open a new terminal where Flutter works, then run frun.bat again.
  exit /b 1
)

echo [INFO] Checking emulator devices...
call "%ADB_EXE%" start-server >nul 2>&1
set "TARGET_ID="
for /f "skip=1 tokens=1,2" %%A in ('"%ADB_EXE%" devices') do (
  set "ID=%%A"
  set "STATE=%%B"
  if /I "!STATE!"=="device" (
    if /I "!ID:~0,9!"=="emulator-" (
      set "TARGET_ID=!ID!"
      goto :device_found
    )
  )
)

echo [INFO] No running emulator found. Starting %AVD_NAME%...
set "AVD_EXISTS="
for /f "delims=" %%A in ('"%EMULATOR_EXE%" -list-avds') do (
  if /I "%%A"=="%AVD_NAME%" set "AVD_EXISTS=1"
  if not defined FIRST_AVD set "FIRST_AVD=%%A"
)
if not defined AVD_EXISTS (
  if defined FIRST_AVD (
    echo [WARN] AVD "%AVD_NAME%" not found. Using "%FIRST_AVD%" instead.
    set "AVD_NAME=%FIRST_AVD%"
  ) else (
    echo [ERROR] No Android AVD found.
    echo Create one once in Android Studio Device Manager, then run this again.
    exit /b 1
  )
)
start "" "%EMULATOR_EXE%" -avd "%AVD_NAME%" >nul 2>&1

echo [INFO] Waiting for emulator to boot...
"%ADB_EXE%" -e wait-for-device >nul 2>&1
if errorlevel 1 (
  echo [ERROR] Emulator did not become ready.
  echo Keep emulator open and run this script again.
  exit /b 1
)
timeout /t 8 /nobreak >nul

for /f "skip=1 tokens=1,2" %%A in ('"%ADB_EXE%" devices') do (
  set "ID=%%A"
  set "STATE=%%B"
  if /I "!STATE!"=="device" (
    if /I "!ID:~0,9!"=="emulator-" (
      set "TARGET_ID=!ID!"
      goto :device_found
    )
  )
)

if not defined TARGET_ID (
  echo [ERROR] Emulator started but device id was not detected.
  exit /b 1
)

:device_found
echo [INFO] Using device: %TARGET_ID%
if /I "%~1"=="--check" (
  echo [INFO] Check mode complete. Device is ready.
  exit /b 0
)
echo [INFO] Running Flutter app...
call "%ADB_EXE%" start-server >nul 2>&1
set "TARGET_ID="
for /f "skip=1 tokens=1,2" %%A in ('"%ADB_EXE%" devices') do (
  set "ID=%%A"
  set "STATE=%%B"
  if /I "!STATE!"=="device" (
    if /I "!ID:~0,9!"=="emulator-" (
      set "TARGET_ID=!ID!"
      goto :run_app
    )
  )
)
if not defined TARGET_ID (
  echo [ERROR] No emulator device found for flutter run.
  exit /b 1
)

:run_app
set "RETRY_COUNT=0"
:flutter_launch
echo [INFO] Launching with device: %TARGET_ID%
flutter run -d %TARGET_ID%
if errorlevel 1 (
  if "%RETRY_COUNT%"=="0" (
    echo [WARN] Flutter launch failed. Re-detecting emulator and retrying once...
    set "RETRY_COUNT=1"
    call "%ADB_EXE%" start-server >nul 2>&1
    set "TARGET_ID="
    for /f "skip=1 tokens=1,2" %%A in ('"%ADB_EXE%" devices') do (
      set "ID=%%A"
      set "STATE=%%B"
      if /I "!STATE!"=="device" (
        if /I "!ID:~0,9!"=="emulator-" (
          set "TARGET_ID=!ID!"
          goto :flutter_launch
        )
      )
    )
    echo [ERROR] Retry failed: no emulator device detected.
    exit /b 1
  ) else (
    echo [ERROR] Flutter launch failed after retry.
    exit /b 1
  )
)

endlocal
