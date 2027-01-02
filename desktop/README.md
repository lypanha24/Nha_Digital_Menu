# Nha Digital Menu — Desktop App (Python + pywebview)

Native Windows Desktop wrapper (Edge WebView2) for the **Nha Digital Menu** staff workspace (`Service 3D`, `Kitchen`, `Cashier`, `Admin`).

## 1. Quick Start
1. Install dependency (once):
   ```powershell
   pip install -r requirements.txt
   ```
2. Double-click **`run.bat`** (or run `python app.py`).
3. Optional workspace shortcuts:
   - `run.bat --page service` — Service 3D Dashboard (default)
   - `run.bat --page kitchen` — Kitchen Display
   - `run.bat --page cashier` — Cashier POS
   - `run.bat --page admin` — Admin Panel
   - `run.bat --fullscreen` — Launch fullscreen

## 2. Connect a Second PC on Shop Wi-Fi (LAN)
Edit `config.json` and change `base_url` to your main shop PC's LAN IP:
```json
{
  "base_url": "http://192.168.1.50/Degital%20Menu",
  "auto_start_xampp": false
}
```

## 3. Build Standalone Windows `.exe`
Double-click **`build_exe.bat`** (requires `pyinstaller`).  
The finished app will be created at **`dist\NhaDigitalMenu.exe`**.
