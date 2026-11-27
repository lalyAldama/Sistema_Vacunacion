#define AppName "Sistema de Vacunacion"
#define AppVersion "1.0"

[Setup]
AppId={{BB22EAA0-7623-4575-8275-C737BCE9B031}
AppName={#AppName}
AppVersion={#AppVersion}
DefaultDirName={sd}\xampp\htdocs\SistemaVacunacion
DisableDirPage=yes
DisableProgramGroupPage=yes
PrivilegesRequired=admin
Uninstallable=no
InfoBeforeFile=LEEME.txt
OutputDir=..\dist
OutputBaseFilename=Instalador-Sistema-Vacunacion
Compression=lzma2
SolidCompression=yes

[Languages]
Name: "spanish"; MessagesFile: "compiler:Languages\Spanish.isl"

[Tasks]
Name: "desktopicon"; Description: "Crear acceso directo en el escritorio"; Flags: unchecked

[Files]
; Archivos raiz (PHP y Excel)
Source: "..\*.php"; DestDir: "{app}"; Flags: ignoreversion
Source: "..\*.xlsx"; DestDir: "{app}"; Flags: ignoreversion

; Carpeta biologicos
Source: "..\biologicos\*.php"; DestDir: "{app}\biologicos"; Flags: ignoreversion

; Carpeta bitacora
Source: "..\bitacora\*.php"; DestDir: "{app}\bitacora"; Flags: ignoreversion

; Carpeta censo (PHP, CSS, JS e imagenes)
Source: "..\censo\*.php"; DestDir: "{app}\censo"; Flags: ignoreversion
Source: "..\censo\css\*.css"; DestDir: "{app}\censo\css"; Flags: ignoreversion
Source: "..\censo\img\*.png"; DestDir: "{app}\censo\img"; Flags: ignoreversion
Source: "..\censo\js\*.js"; DestDir: "{app}\censo\js"; Flags: ignoreversion

; Carpeta config (excluyendo archivos de conexion locales)
Source: "..\config\*.php"; DestDir: "{app}\config"; Excludes: "conexion_unidad.php,conexion_bd_central.php"; Flags: ignoreversion

; Carpeta css
Source: "..\css\*.css"; DestDir: "{app}\css"; Flags: ignoreversion

; Carpeta exportar_importar
Source: "..\exportar_importar\*.php"; DestDir: "{app}\exportar_importar"; Flags: ignoreversion

; Carpeta iconos_menu
Source: "..\iconos_menu\*.png"; DestDir: "{app}\iconos_menu"; Flags: ignoreversion

; Carpeta Informes
Source: "..\Informes\*.php"; DestDir: "{app}\Informes"; Flags: ignoreversion

; Carpeta js (raiz)
Source: "..\js\*.js"; DestDir: "{app}\js"; Flags: ignoreversion

; Carpeta movimiento_biologicos
Source: "..\movimiento_biologicos\*.php"; DestDir: "{app}\movimiento_biologicos"; Flags: ignoreversion

; Inventario inicial
Source: "..\Inventario_inicial\*.php"; DestDir: "{app}\Inventario_inicial"; Flags: ignoreversion

; Carpeta paloteo
Source: "..\paloteo\*.php"; DestDir: "{app}\paloteo"; Flags: ignoreversion

; Carpeta unidades
Source: "..\unidades\*.php"; DestDir: "{app}\unidades"; Flags: ignoreversion

; Carpeta usuarios (PHP)
Source: "..\usuarios\*.php"; DestDir: "{app}\usuarios"; Flags: ignoreversion

; Carpeta vacunacion (PHP, CSS y JS)
Source: "..\vacunacion\*.php"; DestDir: "{app}\vacunacion"; Flags: ignoreversion
Source: "..\vacunacion\css\*.css"; DestDir: "{app}\vacunacion\css"; Flags: ignoreversion
Source: "..\vacunacion\js\*.js"; DestDir: "{app}\vacunacion\js"; Flags: ignoreversion

; Archivos del paquete instalador
Source: "paquete\config\*.php"; DestDir: "{app}\config"; Flags: ignoreversion
Source: "paquete\instalar.php"; DestDir: "{app}"; Flags: ignoreversion
Source: "paquete\preparacion_funciones.php"; DestDir: "{app}"; Flags: ignoreversion
Source: "paquete\activar_instalador.cmd"; DestDir: "{app}"; Flags: ignoreversion

; Datos SQL iniciales
Source: "datos\*.sql"; DestDir: "{app}\instalador_datos"; Flags: ignoreversion

; Archivo de informacion
Source: "LEEME.txt"; DestDir: "{app}"; Flags: ignoreversion

[Icons]
Name: "{userprograms}\Sistema de Vacunacion\Sistema de Vacunacion"; Filename: "http://localhost/SistemaVacunacion/login.php"; Tasks: desktopicon

[Run]
Filename: "{app}\activar_instalador.cmd"; Description: "Mostrar el codigo de activacion"; Flags: postinstall shellexec nowait skipifsilent
Filename: "http://localhost/SistemaVacunacion/instalar.php"; Description: "Abrir la configuracion inicial en el navegador"; Flags: postinstall shellexec nowait skipifsilent

[Code]
function InitializeSetup(): Boolean;
var
  Root: String;
  ErrorCode: Integer;
begin
  Root := ExpandConstant('{sd}\xampp');
  Result := FileExists(Root + '\php\php.exe')
    and FileExists(Root + '\apache\bin\httpd.exe')
    and FileExists(Root + '\mysql\bin\mysql.exe')
    and DirExists(Root + '\htdocs');
  if not Result then begin
    if MsgBox('Se necesita XAMPP en ' + Root + '. Instala XAMPP con PHP 8.1 o superior y vuelve a ejecutar este instalador. ¿Quieres abrir la pagina oficial de XAMPP?', mbError, MB_YESNO) = IDYES then
      ShellExec('open', 'https://www.apachefriends.org/es/index.html', '', '', SW_SHOWNORMAL, ewNoWait, ErrorCode);
  end;
end;

function PrepareToInstall(var NeedsRestart: Boolean): String;
begin
  Result := '';
  if DirExists(ExpandConstant('{app}')) or FileExists(ExpandConstant('{app}')) then
    Result := 'La carpeta de destino ya existe. No se sobrescribira. Revisa la instalacion existente.';
end;
