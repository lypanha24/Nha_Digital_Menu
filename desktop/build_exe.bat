@echo off
setlocal
cd /d "%~dp0"
echo === Building NhaDigitalMenu.exe (Python + pywebview) ===
python -m PyInstaller --noconfirm --clean --onefile --noconsole --name "NhaDigitalMenu" --icon "icon.ico" --add-data "config.json;." --add-data "icon.ico;." --add-data "logo.png;." app.py
if errorlevel 1 (
  echo Build failed! Make sure pywebview and pyinstaller are installed:
  echo   pip install pywebview pyinstaller
  pause
  exit /b 1
)
copy /Y config.json dist\config.json >nul
copy /Y icon.ico dist\icon.ico >nul
copy /Y logo.png dist\logo.png >nul
copy /Y install_local.bat dist\Install_NhaDigitalMenu.bat >nul
echo.
echo === EXE Build Success! ===
echo Portable EXE: %~dp0dist\NhaDigitalMenu.exe

set "ISCC="
if exist "%LOCALAPPDATA%\Programs\Inno Setup 6\ISCC.exe" set "ISCC=%LOCALAPPDATA%\Programs\Inno Setup 6\ISCC.exe"
if exist "C:\Program Files (x86)\Inno Setup 6\ISCC.exe" set "ISCC=C:\Program Files (x86)\Inno Setup 6\ISCC.exe"
if exist "C:\Program Files\Inno Setup 6\ISCC.exe" set "ISCC=C:\Program Files\Inno Setup 6\ISCC.exe"

if defined ISCC (
  echo.
  echo === Building Windows Installer (NhaDigitalMenu_Setup.exe) ===
  "%ISCC%" installer.iss
  if not errorlevel 1 (
    echo Installer Ready: %~dp0installer_output\NhaDigitalMenu_Setup.exe
  )
) else (
  echo.
  echo [Optional] Install Inno Setup 6 to build NhaDigitalMenu_Setup.exe from installer.iss
)
pause
