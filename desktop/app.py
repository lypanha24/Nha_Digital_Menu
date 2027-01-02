"""
Nha Digital Menu — Pro Windows Desktop App (Python + pywebview / Edge WebView2)
Features:
  1. Branded Splash Screen with Shop Logo + Auto-start XAMPP (Apache & MySQL)
  2. Native Window Menu Bar + Fast Keyboard Shortcuts (F11, F5, Alt+1..5, Ctrl +/-/0) + Remember Window Size/Pos
  3. System Tray Icon (Close-to-Tray so Order Sound Alerts never stop accidentally)
  4. Fast Print (Ctrl+P) + Default Windows Thermal Printer Selector (58mm/80mm)
"""
from __future__ import annotations

import argparse
import base64
import ctypes
import json
import os
import socket
import subprocess
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

import webview
from webview.menu import Menu, MenuAction, MenuSeparator

APP_DIR = Path(sys.executable).resolve().parent if getattr(sys, "frozen", False) else Path(__file__).resolve().parent
BUNDLE_DIR = Path(getattr(sys, "_MEIPASS", APP_DIR))
USER_DATA_DIR = Path(os.environ.get("LOCALAPPDATA") or str(Path.home())) / "NhaDigitalMenuDesktop"
BUNDLED_CONFIG_PATH = APP_DIR / "config.json"
USER_CONFIG_PATH = USER_DATA_DIR / "config.json"

DEFAULT_CONFIG: dict = {
    "app_title": "Nha Digital Menu — Desktop",
    "base_url": "http://localhost/Degital%20Menu",
    "start_page": "/service/dashboard",
    "auto_start_xampp": True,
    "xampp_dir": r"C:\xampp",
    "close_to_tray": True,
    "default_printer": "",
    "zoom_percent": 100,
    "width": 1380,
    "height": 860,
    "x": None,
    "y": None,
    "fullscreen": False,
}

PAGE_ALIASES = {
    "service": "/service/dashboard",
    "kitchen": "/service/kitchen",
    "cashier": "/cashier/dashboard",
    "sales": "/admin/sales",
    "admin": "/admin/dashboard",
    "menu": "/menu",
}


def load_config() -> dict:
    cfg = dict(DEFAULT_CONFIG)
    for path in (BUNDLED_CONFIG_PATH, USER_CONFIG_PATH):
        if path.exists():
            try:
                loaded = json.loads(path.read_text(encoding="utf-8"))
                if isinstance(loaded, dict):
                    cfg.update(loaded)
            except Exception:
                pass
    return cfg


def save_config(cfg: dict) -> None:
    USER_DATA_DIR.mkdir(parents=True, exist_ok=True)
    USER_CONFIG_PATH.write_text(json.dumps(cfg, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    try:
        BUNDLED_CONFIG_PATH.write_text(json.dumps(cfg, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    except Exception:
        pass


def asset_path(filename: str) -> Path | None:
    for candidate in (APP_DIR / filename, BUNDLE_DIR / filename):
        if candidate.exists():
            return candidate
    return None


def logo_data_uri() -> str:
    p = asset_path("logo.png")
    if not p:
        return ""
    try:
        raw = base64.b64encode(p.read_bytes()).decode("ascii")
        return f"data:image/png;base64,{raw}"
    except Exception:
        return ""


def normalize_url(base_url: str, page: str) -> str:
    base = (base_url or DEFAULT_CONFIG["base_url"]).strip().rstrip("/")
    path = (page or "/service/dashboard").strip()
    if not path.startswith("/"):
        path = "/" + path
    return base + path


def is_local_url(url: str) -> bool:
    host = (urllib.parse.urlparse(url).hostname or "").lower()
    return host in ("localhost", "127.0.0.1", "::1")


def check_port(host: str, port: int, timeout: float = 0.8) -> bool:
    try:
        with socket.create_connection((host, port), timeout=timeout):
            return True
    except OSError:
        return False


def check_http_server(url: str, timeout: float = 1.8) -> tuple[bool, str]:
    try:
        req = urllib.request.Request(url, method="GET", headers={"User-Agent": "NhaDigitalMenuDesktop/2.0"})
        with urllib.request.urlopen(req, timeout=timeout) as resp:
            return True, f"HTTP {resp.status}"
    except urllib.error.HTTPError as err:
        if err.code in (301, 302, 303, 307, 308, 401, 403):
            return True, f"HTTP {err.code}"
        return False, f"HTTP {err.code}"
    except Exception as err:
        return False, str(err)


def try_start_xampp(xampp_dir: str) -> None:
    root = Path(xampp_dir or r"C:\xampp")
    if not root.exists():
        return
    flags = subprocess.CREATE_NO_WINDOW if os.name == "nt" else 0
    if not check_port("127.0.0.1", 80):
        apache_exe = root / "apache" / "bin" / "httpd.exe"
        if apache_exe.exists():
            try:
                subprocess.Popen([str(apache_exe)], cwd=str(root / "apache" / "bin"), creationflags=flags)
            except Exception:
                pass
    if not check_port("127.0.0.1", 3306):
        mysql_exe = root / "mysql" / "bin" / "mysqld.exe"
        mysql_ini = root / "mysql" / "bin" / "my.ini"
        if mysql_exe.exists():
            args = [str(mysql_exe)]
            if mysql_ini.exists():
                args.append(f"--defaults-file={mysql_ini}")
            args.append("--standalone")
            try:
                subprocess.Popen(args, cwd=str(root / "mysql" / "bin"), creationflags=flags)
            except Exception:
                pass


def storage_dir() -> str:
    path = USER_DATA_DIR / "webview_data"
    path.mkdir(parents=True, exist_ok=True)
    return str(path)


def get_windows_printers() -> tuple[list[str], str]:
    printers: list[str] = []
    default_name = ""
    if os.name != "nt":
        return printers, default_name
    try:
        import clr  # type: ignore
        clr.AddReference("System.Drawing")
        from System.Drawing.Printing import PrinterSettings  # type: ignore

        for name in PrinterSettings.InstalledPrinters:
            printers.append(str(name))
        ps = PrinterSettings()
        default_name = str(ps.PrinterName or "")
    except Exception:
        pass
    return printers, default_name


def set_windows_default_printer(printer_name: str) -> tuple[bool, str]:
    if os.name != "nt":
        return False, "Windows only"
    if not printer_name:
        return False, "Empty printer name"
    try:
        ok = ctypes.windll.winspool.SetDefaultPrinterW(str(printer_name))
        if ok:
            return True, "OK"
        return False, "Windows rejected default printer change"
    except Exception as err:
        return False, str(err)


def esc(text: str) -> str:
    return (
        str(text)
        .replace("&", "&amp;")
        .replace("<", "&lt;")
        .replace(">", "&gt;")
        .replace('"', "&quot;")
    )


def splash_html(cfg: dict, target_url: str, status_text: str, is_connecting: bool = True) -> str:
    logo = logo_data_uri()
    logo_el = f'<img class="brand-logo" src="{logo}" alt="Logo">' if logo else '<div class="brand-fallback">☕</div>'
    safe_base = esc(cfg.get("base_url", DEFAULT_CONFIG["base_url"]))
    safe_url = esc(target_url)
    safe_status = esc(status_text)
    title = "Nha Digital Menu" if is_connecting else "មិនអាចភ្ជាប់ទៅ Server បានទេ"
    subtitle = (
        "កំពុងភ្ជាប់ទៅប្រព័ន្ធគ្រប់គ្រងហាង 3D..."
        if is_connecting
        else "សូមពិនិត្យថា Apache និង MySQL ក្នុង XAMPP កំពុងដំណើរការ ឬកែ Server URL ខាងក្រោម។"
    )
    loader_block = (
        '<div class="loader-wrap"><div class="loader-bar"><i></i></div><small>' + safe_status + "</small></div>"
        if is_connecting
        else f"""
        <div class="meta">
          <div><strong>URL:</strong> {safe_url}</div>
          <div><strong>Status:</strong> {safe_status}</div>
        </div>
        <div class="field">
          <label for="baseUrlInput">Server Base URL (localhost ឬ LAN IP)</label>
          <input id="baseUrlInput" type="text" value="{safe_base}" placeholder="http://localhost/Degital%20Menu">
        </div>
        <div class="actions">
          <button class="primary" onclick="retryConnect()">↻ សាកភ្ជាប់ម្ដងទៀត</button>
          <button onclick="openXampp()">⚙ បើក XAMPP</button>
        </div>"""
    )
    return f"""<!doctype html>
<html lang="km">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{esc(cfg.get("app_title", DEFAULT_CONFIG["app_title"]))}</title>
  <style>
    * {{ box-sizing: border-box; }}
    body {{
      margin: 0; min-height: 100vh; display: grid; place-items: center; overflow: hidden;
      font-family: "Kantumruy Pro", "Segoe UI", system-ui, sans-serif;
      background:
        radial-gradient(circle at 22% 20%, rgba(139, 92, 246, 0.25), transparent 48%),
        radial-gradient(circle at 80% 82%, rgba(244, 114, 182, 0.18), transparent 48%),
        #0f172a;
      color: #f8fafc; padding: 24px;
    }}
    .card {{
      width: min(100%, 480px); padding: 34px 30px; border-radius: 26px;
      background: rgba(24, 34, 53, 0.88); border: 1px solid rgba(148, 163, 184, 0.24);
      box-shadow: 0 28px 70px rgba(0,0,0,0.52); backdrop-filter: blur(18px);
      text-align: center; animation: popIn .38s cubic-bezier(.22,1,.36,1);
    }}
    @keyframes popIn {{ from {{ opacity: 0; transform: translateY(10px) scale(.97); }} to {{ opacity: 1; transform: none; }} }}
    .logo-ring {{
      width: 96px; height: 96px; margin: 0 auto 16px; padding: 4px; border-radius: 50%;
      background: linear-gradient(135deg, #f59e0b, #a855f7, #38bdf8);
      box-shadow: 0 0 32px rgba(168, 85, 247, 0.38);
      display: grid; place-items: center;
    }}
    .brand-logo {{
      width: 100%; height: 100%; border-radius: 50%; object-fit: cover; background: #0f172a;
    }}
    .brand-fallback {{ font-size: 42px; }}
    h1 {{ margin: 0 0 6px; font-size: 24px; font-weight: 850; letter-spacing: -.02em; }}
    p {{ margin: 0 0 18px; color: #cbd5e1; font-size: 13.5px; line-height: 1.6; }}
    .loader-wrap {{ display: grid; gap: 10px; margin-top: 6px; }}
    .loader-bar {{
      height: 6px; border-radius: 999px; background: rgba(148,163,184,0.2); overflow: hidden;
    }}
    .loader-bar i {{
      display: block; height: 100%; width: 42%; border-radius: 999px;
      background: linear-gradient(90deg, #6366f1, #a855f7, #38bdf8);
      animation: slide 1.15s ease-in-out infinite;
    }}
    @keyframes slide {{ 0% {{ transform: translateX(-110%); }} 100% {{ transform: translateX(260%); }} }}
    .loader-wrap small {{ color: #94a3b8; font-size: 12px; font-weight: 600; }}
    .meta {{
      font-size: 12px; color: #94a3b8; background: #0f172a;
      border: 1px solid #263449; border-radius: 12px; padding: 10px 12px;
      margin-bottom: 16px; word-break: break-all; text-align: left;
    }}
    .field {{ text-align: left; margin-bottom: 14px; }}
    .field label {{ display: block; font-size: 12px; color: #94a3b8; margin-bottom: 6px; font-weight: 700; }}
    .field input {{
      width: 100%; padding: 10px 12px; border-radius: 11px;
      border: 1px solid #334155; background: #0f172a; color: #f8fafc; font-size: 13.5px;
    }}
    .actions {{ display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; }}
    button {{
      flex: 1 1 140px; padding: 10px 14px; border-radius: 11px; border: 1px solid #334155;
      background: #1e293b; color: #f8fafc; font-weight: 700; font-size: 13.5px; cursor: pointer;
    }}
    button.primary {{ background: linear-gradient(135deg, #6366f1, #a855f7); border-color: transparent; }}
    button:hover {{ filter: brightness(1.08); }}
  </style>
</head>
<body>
  <div class="card">
    <div class="logo-ring">{logo_el}</div>
    <h1>{title}</h1>
    <p>{subtitle}</p>
    {loader_block}
  </div>
  <script>
    async function retryConnect() {{
      const val = document.getElementById('baseUrlInput')?.value?.trim() || '';
      if (window.pywebview?.api) await window.pywebview.api.save_and_retry(val);
    }}
    async function openXampp() {{
      if (window.pywebview?.api) await window.pywebview.api.open_xampp();
    }}
  </script>
</body>
</html>"""


def settings_html(cfg: dict, printers: list[str], active_default: str) -> str:
    safe_base = esc(cfg.get("base_url", DEFAULT_CONFIG["base_url"]))
    checked_tray = "checked" if cfg.get("close_to_tray", True) else ""
    options_html = "".join(
        f'<option value="{esc(p)}" {"selected" if p == active_default else ""}>{esc(p)}'
        f'{" (Default)" if p == active_default else ""}</option>'
        for p in printers
    ) or '<option value="">(មិនឃើញម៉ាស៊ីនព្រីនក្នុង Windows ទេ)</option>'
    return f"""<!doctype html>
<html lang="km">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Desktop Settings — Nha Digital Menu</title>
  <style>
    * {{ box-sizing: border-box; }}
    body {{
      margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px;
      font-family: "Kantumruy Pro", "Segoe UI", system-ui, sans-serif;
      background: radial-gradient(circle at 20% 20%, #1e2a45, #0f172a 70%);
      color: #f8fafc;
    }}
    .panel {{
      width: min(100%, 560px); padding: 26px; border-radius: 22px;
      background: #182235; border: 1px solid #334155; box-shadow: 0 24px 56px rgba(0,0,0,0.45);
      display: grid; gap: 18px;
    }}
    .head {{ display: flex; align-items: center; justify-content: space-between; gap: 10px; }}
    .head h1 {{ margin: 0; font-size: 20px; }}
    .section {{
      background: #0f172a; border: 1px solid #263449; border-radius: 14px;
      padding: 16px; display: grid; gap: 10px;
    }}
    .section h2 {{ margin: 0; font-size: 14.5px; color: #e2e8f0; }}
    .section small {{ color: #94a3b8; font-size: 12px; line-height: 1.5; }}
    select, input[type="text"] {{
      width: 100%; padding: 10px 12px; border-radius: 10px;
      border: 1px solid #334155; background: #182235; color: #f8fafc; font-size: 13.5px;
    }}
    label.toggle {{
      display: flex; align-items: center; gap: 10px; font-size: 13.5px; cursor: pointer;
    }}
    .row {{ display: flex; flex-wrap: wrap; gap: 8px; }}
    button {{
      padding: 10px 15px; border-radius: 10px; border: 1px solid #334155;
      background: #1e293b; color: #f8fafc; font-weight: 700; font-size: 13px; cursor: pointer;
    }}
    button.primary {{ background: linear-gradient(135deg, #6366f1, #a855f7); border-color: transparent; }}
    button:hover {{ filter: brightness(1.08); }}
    .msg {{ font-size: 12.5px; color: #34d399; min-height: 18px; font-weight: 700; }}
    .shortcuts {{
      display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;
      font-size: 12px; color: #cbd5e1;
    }}
    kbd {{
      background: #1e293b; border: 1px solid #475569; border-radius: 6px;
      padding: 2px 6px; font-size: 11px; font-weight: 800; color: #f8fafc;
    }}
  </style>
</head>
<body>
  <div class="panel">
    <div class="head">
      <h1>⚙ ការកំណត់ Desktop App</h1>
      <button onclick="goBack()">← ត្រឡប់ទៅ Dashboard</button>
    </div>

    <div class="section">
      <h2>🖨️ ម៉ាស៊ីនព្រីនវិក្កយបត្រលំនាំដើម (Thermal 58mm / 80mm)</h2>
      <small>ជ្រើសម៉ាស៊ីនព្រីនលំនាំដើមក្នុង Windows ដើម្បីឱ្យការចុច Print (Ctrl+P) បាញ់ទៅម៉ាស៊ីនព្រីនហាងភ្លាមៗ។</small>
      <select id="printerSelect">{options_html}</select>
      <div class="row">
        <button class="primary" onclick="savePrinter()">✓ កំណត់ជាម៉ាស៊ីនព្រីន Default</button>
      </div>
    </div>

    <div class="section">
      <h2>🔔 ប្រព័ន្ធ Tray & Server URL</h2>
      <label class="toggle">
        <input type="checkbox" id="closeToTray" {checked_tray} onchange="toggleTray(this.checked)">
        <span>ពេលចុច ✕ ឱ្យបង្រួមចូល System Tray (កុំឱ្យដាច់សំឡេងជូនដំណឹង Order)</span>
      </label>
      <input id="baseUrlInput" type="text" value="{safe_base}" placeholder="http://localhost/Degital%20Menu">
      <div class="row">
        <button class="primary" onclick="saveServer()">✓ រក្សាទុក Server URL & ភ្ជាប់</button>
        <button onclick="testNotify()">🔔 សាកល្បង Popup ជូនដំណឹង</button>
        <button onclick="openXampp()">⚙ បើក XAMPP</button>
      </div>
    </div>

    <div class="section">
      <h2>⌨️ Keyboard Shortcuts</h2>
      <div class="shortcuts">
        <div><kbd>F11</kbd> Fullscreen (Kiosk)</div>
        <div><kbd>F5</kbd> Refresh ទំព័រ</div>
        <div><kbd>Alt+1</kbd> សេវាកម្ម 3D</div>
        <div><kbd>Alt+2</kbd> ផ្ទះបាយ (Kitchen)</div>
        <div><kbd>Alt+3</kbd> គិតលុយ (Cashier)</div>
        <div><kbd>Alt+4</kbd> ការលក់ (Sales)</div>
        <div><kbd>Alt+5</kbd> អ្នកគ្រប់គ្រង (Admin)</div>
        <div><kbd>Ctrl+P</kbd> បោះពុម្ព (Print)</div>
      </div>
    </div>

    <div class="msg" id="statusMsg"></div>
  </div>
  <script>
    function showMsg(txt, err) {{
      const el = document.getElementById('statusMsg');
      el.style.color = err ? '#fb7185' : '#34d399';
      el.textContent = txt;
    }}
    async function savePrinter() {{
      const p = document.getElementById('printerSelect').value;
      if (!p) return;
      const res = await window.pywebview.api.set_default_printer(p);
      showMsg(res.ok ? '✓ បានកំណត់ម៉ាស៊ីនព្រីន Default: ' + p : ('✕ ' + res.error), !res.ok);
    }}
    async function toggleTray(val) {{
      await window.pywebview.api.set_close_to_tray(Boolean(val));
      showMsg(val ? '✓ បើក Close-to-Tray រួចរាល់' : '✓ បិទ Close-to-Tray (ចុច ✕ នឹងបិទ App តែម្ដង)', false);
    }}
    async function saveServer() {{
      const u = document.getElementById('baseUrlInput').value.trim();
      if (u) await window.pywebview.api.save_and_retry(u);
    }}
    async function testNotify() {{
      const res = await window.pywebview.api.notify_desktop(
        '🔔 សាកល្បងការជូនដំណឹង · តុ T01',
        'មាន Order ថ្មីចូល! ចុចលើផ្ទាំងនេះដើម្បីបើកកម្មវិធីភ្លាមៗ។',
        true
      );
      showMsg(res.ok ? '✓ បានផ្ញើ Windows Popup រួចរាល់ (មើលខាងក្រោមស្ដាំអេក្រង់)' : ('✕ ' + res.error), !res.ok);
    }}
    async function openXampp() {{
      await window.pywebview.api.open_xampp();
    }}
    async function goBack() {{
      await window.pywebview.api.return_to_app();
    }}
  </script>
</body>
</html>"""


SHORTCUTS_JS = r"""
(() => {
  if (window.__nhaDesktopBound) return;
  window.__nhaDesktopBound = true;
  document.addEventListener('keydown', (e) => {
    const api = window.pywebview && window.pywebview.api;
    if (!api) return;
    if (e.key === 'F11') {
      e.preventDefault();
      api.toggle_fullscreen();
    } else if (e.key === 'F5') {
      e.preventDefault();
      location.reload();
    } else if (e.altKey && !e.ctrlKey && !e.metaKey) {
      const map = {'1': 'service', '2': 'kitchen', '3': 'cashier', '4': 'sales', '5': 'admin'};
      if (map[e.key]) {
        e.preventDefault();
        api.navigate_page(map[e.key]);
      }
    } else if ((e.ctrlKey || e.metaKey) && !e.altKey) {
      if (e.key === '+' || e.key === '=') {
        e.preventDefault();
        api.adjust_zoom(10);
      } else if (e.key === '-') {
        e.preventDefault();
        api.adjust_zoom(-10);
      } else if (e.key === '0') {
        e.preventDefault();
        api.adjust_zoom(0);
      }
    }
  });
})();
"""


class DesktopBridge:
    """
    Only simple JSON-safe public methods are exposed to window.pywebview.api.
    ALL internal references (Window, Tray, Config) are prefixed with '_' so pywebview
    never walks WinForms/.NET COM objects during page navigation.
    """

    def __init__(self, cfg: dict, start_page: str) -> None:
        self._cfg = cfg
        self._start_page = start_page
        self._window: webview.Window | None = None
        self._last_app_url: str = normalize_url(cfg.get("base_url", DEFAULT_CONFIG["base_url"]), start_page)
        self._force_quit = False
        self._tray_notified = False
        self._tray_icon = None
        self._zoom = int(cfg.get("zoom_percent", 100) or 100)

    def _set_window(self, win: webview.Window) -> None:
        self._window = win

    def _target_url(self, page: str | None = None) -> str:
        return normalize_url(self._cfg.get("base_url", DEFAULT_CONFIG["base_url"]), page or self._start_page)

    def _apply_zoom(self) -> None:
        win = self._window
        if not win:
            return
        pct = max(70, min(150, int(self._zoom)))
        self._zoom = pct
        try:
            win.evaluate_js(f"document.documentElement.style.zoom = '{pct}%';")
        except Exception:
            pass

    def _on_page_loaded(self) -> None:
        win = self._window
        if not win:
            return
        try:
            cur = win.get_current_url() or ""
            if cur.startswith("http://") or cur.startswith("https://"):
                self._last_app_url = cur
            win.evaluate_js(SHORTCUTS_JS)
            if self._zoom != 100:
                self._apply_zoom()
        except Exception:
            pass

    def _save_geometry(self) -> None:
        win = self._window
        if not win:
            return
        try:
            w, h = int(win.width), int(win.height)
            x, y = int(win.x), int(win.y)
            if 600 <= w <= 5000 and 450 <= h <= 3500:
                self._cfg["width"] = w
                self._cfg["height"] = h
            if -50 <= x <= 4000 and -50 <= y <= 2500:
                self._cfg["x"] = x
                self._cfg["y"] = y
            self._cfg["zoom_percent"] = self._zoom
            save_config(self._cfg)
        except Exception:
            pass

    def _setup_windows_tray(self) -> None:
        if os.name != "nt" or not self._window:
            return
        try:
            import webview.platforms.winforms as wf  # type: ignore
            from System import Action, EventHandler  # type: ignore
            from System.Drawing import Icon  # type: ignore
            from System.Windows.Forms import (  # type: ignore
                ContextMenuStrip,
                NotifyIcon,
                ToolStripMenuItem,
                ToolStripSeparator,
                ToolTipIcon,
            )

            form = wf.BrowserView.instances.get(self._window.uid)
            if not form:
                return

            def create_tray() -> None:
                tray = NotifyIcon()
                ico_p = asset_path("icon.ico")
                if ico_p:
                    tray.Icon = Icon(str(ico_p))
                else:
                    tray.Icon = form.Icon
                tray.Text = "Nha Digital Menu"
                tray.Visible = True

                menu = ContextMenuStrip()

                def add_item(label: str, fn) -> None:
                    item = ToolStripMenuItem(label)
                    item.Click += EventHandler(lambda s, e: threading.Thread(target=fn, daemon=True).start())
                    menu.Items.Add(item)

                add_item("Open Nha Digital Menu", self._show_window)
                menu.Items.Add(ToolStripSeparator())
                add_item("Service 3D", lambda: (self._show_window(), self.navigate_page("service")))
                add_item("Kitchen Display", lambda: (self._show_window(), self.navigate_page("kitchen")))
                add_item("Cashier POS", lambda: (self._show_window(), self.navigate_page("cashier")))
                menu.Items.Add(ToolStripSeparator())
                add_item("Print Current Page", lambda: (self._show_window(), self.print_page()))
                add_item("Settings & Printer", lambda: (self._show_window(), self._open_settings()))
                menu.Items.Add(ToolStripSeparator())
                add_item("Quit Completely", self._quit_app)

                tray.ContextMenuStrip = menu
                tray.DoubleClick += EventHandler(
                    lambda s, e: threading.Thread(target=self._show_window, daemon=True).start()
                )
                tray.BalloonTipClicked += EventHandler(
                    lambda s, e: threading.Thread(target=self._show_window, daemon=True).start()
                )
                self._tray_icon = (tray, form, ToolTipIcon)

            form.Invoke(Action(create_tray))
        except Exception:
            self._tray_icon = None

    def _dispose_tray(self) -> None:
        if not self._tray_icon:
            return
        try:
            from System import Action  # type: ignore

            tray, form, _ = self._tray_icon
            self._tray_icon = None

            def cleanup() -> None:
                try:
                    tray.Visible = False
                    tray.Dispose()
                except Exception:
                    pass

            if form and not form.IsDisposed:
                form.Invoke(Action(cleanup))
        except Exception:
            pass

    def _show_window(self) -> None:
        if not self._window:
            return
        try:
            self._window.show()
            self._window.restore()
            if self._tray_icon:
                from System import Action  # type: ignore

                _, form, _ = self._tray_icon

                def bring_front() -> None:
                    try:
                        form.TopMost = True
                        form.Activate()
                        form.BringToFront()
                        form.TopMost = False
                    except Exception:
                        pass

                if form and not form.IsDisposed:
                    form.BeginInvoke(Action(bring_front))
        except Exception:
            pass

    def _hide_to_tray(self) -> None:
        if not self._window:
            return
        try:
            self._window.hide()
            if self._tray_icon and not self._tray_notified:
                self._tray_notified = True
                from System import Action  # type: ignore

                tray, form, ToolTipIcon = self._tray_icon

                def balloon() -> None:
                    try:
                        tray.ShowBalloonTip(
                            3000,
                            "Nha Digital Menu",
                            "App is running in System Tray for live order alerts. Double-click icon to reopen.",
                            ToolTipIcon.Info,
                        )
                    except Exception:
                        pass

                form.Invoke(Action(balloon))
        except Exception:
            pass

    def _on_closing(self) -> bool:
        if self._force_quit or not self._cfg.get("close_to_tray", True) or not self._tray_icon:
            threading.Thread(target=self._save_geometry, daemon=True).start()
            self._dispose_tray()
            return True
        # Cancel close and smoothly minimize to tray without blocking WinForms FormClosing event!
        threading.Timer(0.04, self._hide_to_tray).start()
        return False

    def _quit_app(self) -> None:
        self._force_quit = True
        self._save_geometry()
        self._dispose_tray()
        if self._window:
            try:
                self._window.destroy()
            except Exception:
                pass

    def _open_settings(self) -> None:
        if not self._window:
            return
        printers, active_default = get_windows_printers()
        self._window.load_html(settings_html(self._cfg, printers, active_default))

    def _connect_flow(self) -> None:
        win = self._window
        if not win:
            return
        url = self._target_url()
        win.load_html(splash_html(self._cfg, url, "កំពុងពិនិត្យ Server...", is_connecting=True))

        ok, reason = check_http_server(url, timeout=1.6)
        if not ok and self._cfg.get("auto_start_xampp", True) and is_local_url(url):
            win.load_html(splash_html(self._cfg, url, "កំពុងបើក Apache និង MySQL ស្វ័យប្រវត្តិ...", is_connecting=True))
            try_start_xampp(self._cfg.get("xampp_dir", r"C:\xampp"))
            for _ in range(12):
                time.sleep(0.8)
                ok, reason = check_http_server(url, timeout=1.5)
                if ok:
                    break

        if ok:
            self._last_app_url = url
            time.sleep(0.25)
            win.load_url(url)
        else:
            win.load_html(splash_html(self._cfg, url, reason, is_connecting=False))

    # ---- Public JS-exposed API methods (simple primitives only!) ----
    def open_xampp(self) -> dict:
        xampp_ctrl = Path(self._cfg.get("xampp_dir", r"C:\xampp")) / "xampp-control.exe"
        if xampp_ctrl.exists():
            try:
                subprocess.Popen([str(xampp_ctrl)], cwd=str(xampp_ctrl.parent))
                return {"ok": True}
            except Exception as err:
                return {"ok": False, "error": str(err)}
        return {"ok": False, "error": "xampp-control.exe not found"}

    def save_and_retry(self, new_base_url: str) -> dict:
        if new_base_url:
            self._cfg["base_url"] = new_base_url.strip().rstrip("/")
            try:
                save_config(self._cfg)
            except Exception:
                pass
        threading.Thread(target=self._connect_flow, daemon=True).start()
        return {"ok": True}

    def list_printers(self) -> dict:
        printers, default_name = get_windows_printers()
        return {"printers": printers, "default": default_name}

    def set_default_printer(self, printer_name: str) -> dict:
        ok, err = set_windows_default_printer(printer_name)
        if ok:
            self._cfg["default_printer"] = printer_name
            try:
                save_config(self._cfg)
            except Exception:
                pass
            return {"ok": True}
        return {"ok": False, "error": err}

    def set_close_to_tray(self, enabled: bool) -> dict:
        self._cfg["close_to_tray"] = bool(enabled)
        try:
            save_config(self._cfg)
        except Exception:
            pass
        return {"ok": True}

    def return_to_app(self) -> dict:
        if self._window:
            self._window.load_url(self._last_app_url or self._target_url())
        return {"ok": True}

    def navigate_page(self, page_key: str) -> dict:
        path = PAGE_ALIASES.get(str(page_key), "/service/dashboard")
        url = self._target_url(path)
        self._last_app_url = url
        if self._window:
            self._window.load_url(url)
        return {"ok": True}

    def toggle_fullscreen(self) -> dict:
        if self._window:
            self._window.toggle_fullscreen()
        return {"ok": True}

    def adjust_zoom(self, delta: int) -> dict:
        self._zoom = 100 if int(delta) == 0 else max(70, min(150, self._zoom + int(delta)))
        self._apply_zoom()
        return {"ok": True, "zoom": self._zoom}

    def print_page(self) -> dict:
        if self._window:
            try:
                self._window.evaluate_js("window.print();")
            except Exception:
                pass
        return {"ok": True}

    def notify_desktop(self, title: str, message: str, is_alert: bool = False) -> dict:
        safe_title = str(title or "Nha Digital Menu")[:63]
        safe_msg = str(message or "New order notification")[:250]
        if os.name == "nt":
            try:
                import winsound

                winsound.MessageBeep(winsound.MB_ICONEXCLAMATION if is_alert else winsound.MB_ICONASTERISK)
            except Exception:
                pass
        if self._tray_icon:
            try:
                from System import Action  # type: ignore

                tray, form, ToolTipIcon = self._tray_icon

                def show_tip() -> None:
                    try:
                        icon_type = ToolTipIcon.Warning if is_alert else ToolTipIcon.Info
                        tray.ShowBalloonTip(6000, safe_title, safe_msg, icon_type)
                    except Exception:
                        pass

                if form and not form.IsDisposed:
                    form.BeginInvoke(Action(show_tip))
                return {"ok": True}
            except Exception as err:
                return {"ok": False, "error": str(err)}
        return {"ok": False, "error": "Tray unavailable"}


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(description="Nha Digital Menu Desktop App")
    parser.add_argument("--page", choices=sorted(PAGE_ALIASES.keys()), help="Workspace page to open")
    parser.add_argument("--url", help="Override server base URL")
    parser.add_argument("--fullscreen", action="store_true", help="Start in fullscreen mode")
    return parser.parse_args()


def main() -> None:
    args = parse_args()
    cfg = load_config()
    if args.url:
        cfg["base_url"] = args.url.strip().rstrip("/")
    start_page = PAGE_ALIASES[args.page] if args.page else cfg.get("start_page", "/service/dashboard")
    bridge = DesktopBridge(cfg, start_page)

    # Apply configured Windows default thermal printer on startup if set
    saved_printer = str(cfg.get("default_printer") or "").strip()
    if saved_printer:
        set_windows_default_printer(saved_printer)

    url = bridge._target_url()
    window_kwargs: dict = {
        "title": cfg.get("app_title", DEFAULT_CONFIG["app_title"]),
        "html": splash_html(cfg, url, "កំពុងចាប់ផ្ដើមកម្មវិធី...", is_connecting=True),
        "width": max(920, int(cfg.get("width", 1380) or 1380)),
        "height": max(620, int(cfg.get("height", 860) or 860)),
        "min_size": (920, 620),
        "resizable": True,
        "fullscreen": bool(args.fullscreen or cfg.get("fullscreen", False)),
        "background_color": "#0f172a",
        "text_select": True,
        "js_api": bridge,
    }
    if isinstance(cfg.get("x"), int) and isinstance(cfg.get("y"), int):
        if -50 <= cfg["x"] <= 3500 and -50 <= cfg["y"] <= 2000:
            window_kwargs["x"] = cfg["x"]
            window_kwargs["y"] = cfg["y"]

    win = webview.create_window(**window_kwargs)
    bridge._set_window(win)
    win.events.loaded += bridge._on_page_loaded
    win.events.closing += bridge._on_closing

    app_menu = [
        Menu(
            "Workspace",
            [
                MenuAction("Service 3D (Alt+1)", lambda: bridge.navigate_page("service")),
                MenuAction("Kitchen Display (Alt+2)", lambda: bridge.navigate_page("kitchen")),
                MenuAction("Cashier POS (Alt+3)", lambda: bridge.navigate_page("cashier")),
                MenuAction("Sales Report (Alt+4)", lambda: bridge.navigate_page("sales")),
                MenuAction("Admin Panel (Alt+5)", lambda: bridge.navigate_page("admin")),
                MenuSeparator(),
                MenuAction("Refresh Page (F5)", lambda: win.evaluate_js("location.reload()")),
                MenuSeparator(),
                MenuAction("Quit Completely", bridge._quit_app),
            ],
        ),
        Menu(
            "View",
            [
                MenuAction("Toggle Fullscreen (F11)", bridge.toggle_fullscreen),
                MenuSeparator(),
                MenuAction("Zoom In (Ctrl +)", lambda: bridge.adjust_zoom(10)),
                MenuAction("Zoom Out (Ctrl -)", lambda: bridge.adjust_zoom(-10)),
                MenuAction("Reset Zoom (Ctrl 0)", lambda: bridge.adjust_zoom(0)),
                MenuSeparator(),
                MenuAction("Hide to System Tray", bridge._hide_to_tray),
            ],
        ),
        Menu(
            "Print & Settings",
            [
                MenuAction("Print Current Page (Ctrl+P)", bridge.print_page),
                MenuAction("Printer & Desktop Settings...", bridge._open_settings),
                MenuSeparator(),
                MenuAction("Open XAMPP Control Panel", bridge.open_xampp),
            ],
        ),
    ]

    def on_startup() -> None:
        bridge._setup_windows_tray()
        threading.Thread(target=bridge._connect_flow, daemon=True).start()

    ico = asset_path("icon.ico")
    webview.start(
        func=on_startup,
        gui="edgechromium",
        private_mode=False,
        storage_path=storage_dir(),
        menu=app_menu,
        icon=str(ico) if ico else None,
    )


if __name__ == "__main__":
    main()
