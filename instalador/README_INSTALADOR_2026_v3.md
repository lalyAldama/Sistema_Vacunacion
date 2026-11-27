# 📦 Sistema de Vacunación - Instalador Completo

## ✅ Estado: LISTO PARA DISTRIBUCIÓN

**Fecha de Compilación:** 24 de Noviembre de 2026  
**Versión:** 3.0 (Revisión Completa)  
**Compilador:** Inno Setup 5.5.9  

---

## 🎯 Archivo Principal

```
Instalador-Sistema-Vacunacion.exe
Ubicación: dist/
Tamaño: 2.78 MB
Formato: Comprimido LZMA2
```

---

## ✨ ¿Qué hay de nuevo en esta versión?

### 🔧 Cambios Principales

1. **Ajuste de rango para pedir tutor** Anteriormente solo pedía tutores en el rango de edad de 0-9 años, actualmente hasta los 19 años te pide los datos del tutor.
---


## Cómo Usar el Instalador

### Requisitos Previos
1. **XAMPP** instalado en `C:\xampp` con:
   - PHP 8.1 o superior
   - MySQL
   - Apache HTTP Server

### Pasos de Instalación
1. Ejecuta `Instalador-Sistema-Vacunacion.exe`
2. Acepta los términos de instalación
3. El instalador:
   - Verifica la instalación de XAMPP
   - Copia todos los archivos a `C:\xampp\htdocs\SistemaVacunacion`
   - Genera archivos de configuración
   - Abre el navegador con la página de setup inicial
4. Sigue el asistente de configuración en el navegador

### Después de la Instalación
- Accede a: `http://localhost/SistemaVacunacion/login.php`
- Completa la configuración inicial
- Crea tu cuenta de administrador
- ¡Sistema listo para usar!

---

## 📊 Validación del Instalador

### Verificación de Compilación
```
✓ Sin errores de compilación
✓ Tiempo de compilación: 7.375 segundos
✓ Tamaño final: 2.78 MB
✓ Compresión: Exitosa
```


---

## 🔍 Detalles Técnicos

### Archivo de Configuración
Localización: `instalador/instalador.iss`

Cambio clave implementado (línea 79):
```inno
Source: "..\vacunacion\js\*.js"; DestDir: "{app}\vacunacion\js"; Flags: ignoreversion
```

Esta línea garantiza que todos los archivos JavaScript de la carpeta vacunacion se incluyan en el instalador.

### Opciones de Compilación
- **Compresión:** LZMA2 (máxima)
- **Validación:** SolidCompression habilitada
- **Lenguaje:** Español
- **Icono:** Estándar del sistema
- **Atajo de escritorio:** Opcional (desmarcado por defecto)

---

## 📁 Estructura de Directorios Post-Instalación

Después de instalar, la estructura será:
```
C:\xampp\htdocs\SistemaVacunacion\
├── index.php
├── login.php
├── menu.php
├── biologicos/
├── censo/
│   ├── css/
│   ├── img/
│   └── js/
├── config/
├── css/
├── vacunacion/
│   ├── css/
│   └── js/  ← Incluye vacunacion.js ✓
├── usuarios/
├── ... (más módulos)
└── instalador_datos/
    ├── central.sql
    └── unidad.sql
```

---

## Guía de Mantenimiento

### Para Futuras Actualizaciones

Si se ocupa actualizar el instalador en un futuro

1. **Modificar archivos del proyecto según sea necesario**

2. **Actualizar `instalador.iss`** con cualquier archivo nuevo:
   ```inno
   Source: "..\nueva_carpeta\*.php"; DestDir: "{app}\nueva_carpeta"; Flags: ignoreversion
   ```

3. **Para carpetas con JavaScript:**
   ```inno
   Source: "..\nueva_carpeta\js\*.js"; DestDir: "{app}\nueva_carpeta\js"; Flags: ignoreversion
   ```

4. **Recompila el instalador:**
   ```
   Buscar archivo recompilar.bat dentro de la ruta siguiente: "C:\xampp\htdocs\Pagina_vacunacion\instalador" y presionar para recompilar.
   Despues de esto el instalador se debe haber generado nuevamente
   ```

5. **Verifica que el archivo .exe se creó:**
   ```
   dir ..\dist\*.exe
   ```
6. **Si solo se hacen cambios en archivos existentes dentro del codigo basta con recompilar el instalador**

---

## 📞 Soporte y Problemas

### Si el instalador no funciona:

1. **Verifica XAMPP:**
   - Debe estar en `C:\xampp`
   - PHP 8.1 o superior
   - Acceso de administrador

2. **Verifica el archivo .exe:**
   - Tamaño debe ser ~2.78 MB
   - Fecha debe ser reciente (25/11/2026 o posterior)
   - Debe ejecutarse sin errores





## 📝 Notas Importantes

1. **No distribuir versiones antiguas** 
2. **Verificar instalación** - Después de instalar, verifica que todos los archivos estén presentes
3. **Mantener respaldo** - Guarda una copia de seguridad del instalador
4. **Documentación del usuario** - Adjunta el archivo LEEME.txt con el instalador

---

**Generado:** 25 de Noviembre de 2026  
**Versión de Documento:** 3.0  
