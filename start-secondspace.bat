@echo off
setlocal
cd /d "%~dp0"

set "APP_URL=http://localhost/SecondSpace"

REM Daftarkan shortcut agar server otomatis berjalan setiap Windows login.
if not "%~1"=="--startup" (
    REM Shortcut Desktop untuk membuka aplikasi dengan sekali klik.
    powershell -NoProfile -Command "$ws=New-Object -ComObject WScript.Shell; $desktop=$ws.CreateShortcut([Environment]::GetFolderPath('Desktop')+'\SecondSpace.lnk'); $desktop.TargetPath='%~f0'; $desktop.WorkingDirectory='%~dp0'; $desktop.IconLocation='%SystemRoot%\System32\shell32.dll,220'; $desktop.Save(); $startup=$ws.CreateShortcut($env:APPDATA+'\Microsoft\Windows\Start Menu\Programs\Startup\SecondSpace.lnk'); $startup.TargetPath='%~f0'; $startup.Arguments='--startup'; $startup.WorkingDirectory='%~dp0'; $startup.WindowStyle=7; $startup.IconLocation='%SystemRoot%\System32\shell32.dll,220'; $startup.Save()" >nul 2>&1
)

REM Pastikan Apache dan aplikasi SecondSpace tersedia sebelum browser dibuka.
powershell -NoProfile -Command "$ok=$false; for($i=0;$i-lt20;$i++){ try { $r=Invoke-WebRequest -Uri '%APP_URL%/api.php?resource=health' -UseBasicParsing -TimeoutSec 1; if($r.StatusCode -eq 200 -and $r.Content -match '\"status\"\s*:\s*\"ok\"'){$ok=$true;break} } catch {}; Start-Sleep -Milliseconds 250 }; if(-not $ok){exit 1}" >nul 2>&1
if errorlevel 1 (
    echo Aplikasi SecondSpace tidak tersedia. Pastikan Apache XAMPP aktif dan folder proyek ada di C:\xampp\htdocs\SecondSpace.
    if not "%~1"=="--startup" pause
    exit /b 1
)

if not "%~1"=="--startup" (
    start "" "%APP_URL%/login.php"
)

if "%~1"=="--startup" exit /b 0

exit /b 0
