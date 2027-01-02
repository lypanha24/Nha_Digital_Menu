; Inno Setup 6 Script for Nha Digital Menu Desktop App
; Produces: installer_output\NhaDigitalMenu_Setup.exe

#define MyAppName "Nha Digital Menu"
#define MyAppVersion "1.2.0"
#define MyAppPublisher "Nha Digital Menu"
#define MyAppExeName "NhaDigitalMenu.exe"

[Setup]
AppId={{8D6B2A4E-9C14-4F18-B7E2-519C73A4E801}
AppName={#MyAppName}
AppVersion={#MyAppVersion}
AppPublisher={#MyAppPublisher}
DefaultDirName={localappdata}\Programs\{#MyAppName}
DefaultGroupName={#MyAppName}
AllowNoIcons=yes
PrivilegesRequired=lowest
OutputDir=installer_output
OutputBaseFilename=NhaDigitalMenu_Setup
SetupIconFile=icon.ico
UninstallDisplayIcon={app}\{#MyAppExeName}
Compression=lzma2/max
SolidCompression=yes
WizardStyle=modern
DisableWelcomePage=no
DisableDirPage=no
DisableProgramGroupPage=yes

[Languages]
Name: "english"; MessagesFile: "compiler:Default.isl"

[Tasks]
Name: "desktopicon"; Description: "{cm:CreateDesktopIcon}"; GroupDescription: "{cm:AdditionalIcons}"

[Files]
Source: "dist\{#MyAppExeName}"; DestDir: "{app}"; Flags: ignoreversion
Source: "config.json"; DestDir: "{app}"; Flags: ignoreversion onlyifdoesntexist
Source: "icon.ico"; DestDir: "{app}"; Flags: ignoreversion
Source: "logo.png"; DestDir: "{app}"; Flags: ignoreversion

[Icons]
Name: "{group}\{#MyAppName} (Service 3D)"; Filename: "{app}\{#MyAppExeName}"; IconFilename: "{app}\icon.ico"
Name: "{group}\{#MyAppName} (Cashier POS)"; Filename: "{app}\{#MyAppExeName}"; Parameters: "--page cashier"; IconFilename: "{app}\icon.ico"
Name: "{group}\{#MyAppName} (Kitchen Display)"; Filename: "{app}\{#MyAppExeName}"; Parameters: "--page kitchen"; IconFilename: "{app}\icon.ico"
Name: "{group}\Uninstall {#MyAppName}"; Filename: "{uninstallexe}"
Name: "{autodesktop}\{#MyAppName}"; Filename: "{app}\{#MyAppExeName}"; IconFilename: "{app}\icon.ico"; Tasks: desktopicon

[Run]
Filename: "{app}\{#MyAppExeName}"; Description: "{cm:LaunchProgram,{#StringChange(MyAppName, '&', '&&')}}"; Flags: nowait postinstall skipifsilent

[Code]
var
  ServerPage: TInputQueryWizardPage;

procedure InitializeWizard;
begin
  ServerPage := CreateInputQueryPage(
    wpSelectDir,
    'Server Connection',
    'Where is your Nha Digital Menu server running?',
    'Leave default for this PC (XAMPP localhost), or enter your shop LAN IP / domain (e.g. http://192.168.1.50/Degital%20Menu):'
  );
  ServerPage.Add('Server Base URL:', False);
  ServerPage.Values[0] := 'http://localhost/Degital%20Menu';
end;

function JsonEscape(const S: String): String;
begin
  Result := S;
  StringChangeEx(Result, '\', '\\', True);
  StringChangeEx(Result, '"', '\"', True);
end;

procedure CurStepChanged(CurStep: TSetupStep);
var
  BaseUrl, AutoStart, JsonContent, ConfigFile: String;
begin
  if CurStep = ssPostInstall then
  begin
    BaseUrl := Trim(ServerPage.Values[0]);
    if BaseUrl = '' then
      BaseUrl := 'http://localhost/Degital%20Menu';
    if (Pos('localhost', Lowercase(BaseUrl)) > 0) or (Pos('127.0.0.1', BaseUrl) > 0) then
      AutoStart := 'true'
    else
      AutoStart := 'false';

    JsonContent :=
      '{' + #13#10 +
      '  "app_title": "Nha Digital Menu — Desktop",' + #13#10 +
      '  "base_url": "' + JsonEscape(BaseUrl) + '",' + #13#10 +
      '  "start_page": "/service/dashboard",' + #13#10 +
      '  "auto_start_xampp": ' + AutoStart + ',' + #13#10 +
      '  "xampp_dir": "C:\\xampp",' + #13#10 +
      '  "width": 1380,' + #13#10 +
      '  "height": 860,' + #13#10 +
      '  "fullscreen": false' + #13#10 +
      '}' + #13#10;

    ConfigFile := ExpandConstant('{app}\config.json');
    SaveStringToFile(ConfigFile, JsonContent, False);
  end;
end;
