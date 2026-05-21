$ErrorActionPreference = "Stop"

$sdkRoot = Join-Path $env:LOCALAPPDATA "Android\sdk"
$adb = Join-Path $sdkRoot "platform-tools\adb.exe"
$emulator = Join-Path $sdkRoot "emulator\emulator.exe"
$avdName = "Pixel_4"

if (!(Test-Path $adb)) {
    throw "adb.exe not found at $adb"
}

if (!(Test-Path $emulator)) {
    throw "emulator.exe not found at $emulator"
}

$adbOutput = & $adb devices
$runningEmulator = $adbOutput | Select-String "emulator-\d+\s+device" | Select-Object -First 1

if (!$runningEmulator) {
    Write-Host "Starting AVD '$avdName'..."
    Start-Process -FilePath $emulator -ArgumentList "-avd $avdName"
} else {
    Write-Host "An emulator is already running."
}

Write-Host "Waiting for emulator device..."
& $adb wait-for-device | Out-Null

$bootReady = $false
for ($i = 0; $i -lt 60; $i++) {
    $status = (& $adb shell getprop sys.boot_completed 2>$null).Trim()
    if ($status -eq "1") {
        $bootReady = $true
        break
    }
    Start-Sleep -Seconds 2
}

if (!$bootReady) {
    throw "Emulator did not finish booting in time."
}

$activeAvd = (& $adb emu avd name).Trim()
Write-Host "Emulator ready: $activeAvd"
