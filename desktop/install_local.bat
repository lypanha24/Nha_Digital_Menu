@echo off
setlocal
cd /d "%~dp0"
set "SRC=%~dp0"
if exist "%~dp0dist\NhaDigitalMenu.exe" set "SRC=%~dp0dist\"
if not exist "%SRC%NhaDigitalMenu.exe" (
  echo NhaDigitalMenu.exe not found! Please run build_exe.bat first.
  pause
  exit /b 1
)
set "DEST=%LOCALAPPDATA%\Programs\Nha Digital Menu"
mkdir "%DEST%" 2>nul
copy /Y "%SRC%NhaDigitalMenu.exe" "%DEST%\NhaDigitalMenu.exe" >nul
copy /Y "%SRC%icon.ico" "%DEST%\icon.ico" >nul
if not exist "%DEST%\config.json" copy /Y "%SRC%config.json" "%DEST%\config.json" >nul

powershell -NoProfile -ExecutionPolicy Bypass -Command ^
  "$ws = New-Object -ComObject WScript.Shell; " ^
  "$desk = [Environment]::GetFolderPath('Desktop'); " ^
  "$start = Join-Path ([Environment]::GetFolderPath('Programs')) 'Nha Digital Menu'; " ^
  "New-Item -ItemType Directory -Force -Path $start | Out-Null; " ^
  "function mk($lnk, $args) { $s = $ws.CreateShortcut($lnk); $s.TargetPath = '%DEST%\NhaDigitalMenu.exe'; $s.WorkingDirectory = '%DEST%'; $s.IconLocation = '%DEST%\icon.ico,0'; if ($args) { $s.Arguments = $args }; $s.Save() }; " ^
  "mk (Join-Path $desk 'Nha Digital Menu.lnk') ''; " ^
  "mk (Join-Path $start 'Nha Digital Menu (Service 3D).lnk') ''; " ^
  "mk (Join-Path $start 'Nha Digital Menu (Cashier POS).lnk') '--page cashier'; " ^
  "mk (Join-Path $start 'Nha Digital Menu (Kitchen Display).lnk') '--page kitchen';"

echo.
echo === Installed Successfully! ===
echo Location: %DEST%
echo Desktop & Start Menu shortcuts created!
pause
