# Pruebas del paloteo general

## Antecedentes de vacunación

En el registro de vacunación, elige «Antecedente (solo registro)», la vacuna y
la dosis del esquema correspondiente. El lote queda como «Solo registro» y la
fecha debe estar entre el nacimiento y el día actual. Se pueden usar vacunas
de esquemas anteriores presentes en el catálogo. Se conserva la comprobación
de dosis duplicadas.

El antecedente aparece en el expediente y en el censo nominal; no consume lote,
no se contabiliza en paloteos, informes ni productividad y no interviene en la
clasificación de otras aplicaciones en los reportes. Se incluye en la
exportación a sede. Actualiza el sistema tanto en la unidad como en la sede
antes de importar estos registros. Al abrir el registro o la importación, el
sistema habilita los lotes vacíos en la tabla de aplicaciones; la cuenta de
base de datos debe tener permiso ALTER.

```powershell
node pruebas\vacunacion_varicela.js
& C:\xampp\php\php.exe pruebas\antecedentes.php
& C:\xampp\php\php.exe pruebas\paloteo_general.php
```

La prueba de antecedentes simula el registro en un proceso aislado; no se
conecta a MySQL ni sustituye una prueba de integración con las bases reales.

## Inicialización de sede o unidad

El inicializador **no crea las bases ni todas las tablas**. Antes de usarlo,
instala XAMPP, configura la conexión correspondiente e importa una base preparada
con la estructura y los catálogos del sistema, sin usuarios, unidades, identidad
de sincronización ni datos operativos. Este repositorio no incluye un SQL completo
para crear esas bases desde cero. Haz un respaldo antes de preparar cualquier
base; no vacíes bases de producción para instalar en otra computadora.

En PowerShell, desde la carpeta del proyecto:

```powershell
& C:\xampp\php\php.exe activar_inicializacion.php
```

En la misma computadora abre `http://localhost/Pagina_vacunacion/inicializar.php`,
elige sede o unidad e introduce el código generado y los datos del administrador.
El código vence a los 30 minutos, es de un solo uso y solo se acepta desde
localhost. La sede crea `Administrador` y la unidad crea `Administrador_unidad`,
cada uno en su base. Se crea la primera unidad con ID 1, requerido por el sistema.
El nombre de una unidad debe coincidir con el registrado posteriormente en sede.

La unidad recibe un UUID nuevo. No uses un respaldo de otra unidad que ya tenga
identidad de sincronización: el inicializador lo rechazará. El sistema también
rechaza bases con usuarios, unidades, datos operativos o un marcador previo de
instalación; no elimina ni reemplaza registros. El código temporal se guarda
fuera de la carpeta pública en `C:\xampp\tmp`, que debe tener permisos adecuados
para PHP CLI y Apache y estar protegida frente a otros usuarios del equipo.
En instalaciones separadas, el alta de usuarios comprueba duplicados en la base
localmente disponible y muestra un aviso si la otra base no está disponible.
Usa nombres de usuario diferentes entre sede y unidades, especialmente si
alguna vez se configuran ambas bases en una misma computadora.

```powershell
& C:\xampp\php\php.exe pruebas\inicializacion.php
```

La prueba requiere MySQL disponible y permisos para crear y eliminar bases de
prueba con nombres aleatorios. Usa datos ficticios y elimina solo las bases que
ella misma crea.

Desde la raíz del proyecto, ejecutar en PowerShell:

```powershell
& C:\xampp\php\php.exe pruebas\paloteo_general.php
```

La prueba requiere PHP CLI con `mbstring` y `proc_open` habilitados. Cada caso
ejecuta el paloteo de producción en un proceso PHP separado, con `-n` para
desactivar la configuración y extensiones predeterminadas; habilita únicamente
`mbstring` y sustituye `mysqli` por una implementación en memoria. Si `mysqli`
está disponible en el proceso aislado, la prueba se detiene antes de cargar el
paloteo. Las entradas son ficticias: no se conecta a MySQL ni modifica datos.

La salida muestra cada discrepancia, el número de casos y los renglones con y
sin caso aprobado. El código de salida es `0` si todos los casos y renglones
pasan, `1` si hay discrepancias o faltan casos, y `2` si falla el entorno. Las
pruebas pueden fallar mientras existan discrepancias en el código de producción.

Las expectativas toman como referencia los nombres y rangos del formato
actual, no certifican criterios médicos. Se prueban las categorías del
paloteo general, incluidas influenza, COVID y VPH confidencial; no los reportes
separados de influenza o COVID. Se incluyen límites seleccionados, reemplazos,
migración, población indígena/afromexicana y conteos mensual y anual.

La simulación no comprueba consultas SQL, catálogo real de la base de datos,
filtros por unidad o periodo, ni ajustes guardados. Las etiquetas neumocócicas
con espacios se tomaron de los alias del módulo de movimientos, no se verificó
que existan en una base específica. Algunas categorías dependen de datos no
disponibles en el reporte, como la fecha de la dosis previa de neumococo 23:
su intervalo no puede verificarse con estas pruebas.

## Envío de esquemas nuevos

```powershell
& C:\xampp\php\php.exe pruebas\esquemas.php
```

La prueba usa la conexión configurada de la unidad y crea únicamente tablas
temporales con datos ficticios; desaparecen al cerrar la conexión. Comprueba
exportación cifrada, contraseña incorrecta, importación, reimportación,
asignación por unidad, equivalencia de dosis y reversión ante conflictos.

En la sede, el administrador crea el esquema en «Esquemas y censos» y usa
«Enviar un esquema a las unidades» para descargarlo con contraseña. El personal
de la unidad lo recibe por un medio confiable y usa «Importar esquema nuevo»
en el menú; la contraseña debe enviarse por un canal separado. La importación
incluye todos los biológicos y presentaciones de la sede, incluso los que no
pertenecen al esquema seleccionado. Los que falten se agregan también al
reimportar un esquema ya existente. La importación no modifica esquemas
existentes: si hay una diferencia de identificadores o reglas, se detiene
sin guardar cambios. Si una regla nueva coincide con otra de igual prioridad,
también se detiene y debe corregirse antes de importarla.

Una dosis del mismo biológico y tipo ya registrada se muestra como aplicada
en el esquema nuevo. Las aplicaciones que no formen parte del esquema aparecen
en las observaciones del censo. La contraseña compartida protege el archivo,
pero no garantiza por sí sola quién lo envió.

Para neumococo se comprueba la separación por valencia, las dosis de rescate
y sus límites de edad, así como ejemplos de conteo anual. Cuando el nombre
indica vacuna polisacárida sin especificar valencia, el paloteo usa el renglón
de 23 valencias del formato actual.

## Registro de unidades centrales

```powershell
& C:\xampp\php\php.exe pruebas\unidades.php
```

La prueba usa un simulador de MySQL en un proceso aislado, sin conectar con
ninguna base de datos. Comprueba permisos, validación, duplicados, errores y
alta simulada; no sustituye una prueba de integración con MySQL.

## Identificación de unidades al importar

```powershell
& C:\xampp\php\php.exe pruebas\importacion_unidades.php
```

La prueba usa un simulador de MySQL sin acceder a bases reales. Comprueba la
identificación por nombre, IDs locales iguales con UUID distintos, reimportación
y rechazo de nombres inexistentes o ambiguos y de destinos anteriores distintos.
No sustituye una prueba de integración con MySQL.

Al importar un paquete de unidad en la sede, se busca su nombre en el catálogo
central, independientemente de la unidad seleccionada en el menú. El nombre debe
coincidir con una sola unidad central; si no existe o hay varias coincidencias,
la importación se detiene. La comparación usa la intercalación de la base de
datos. Si ya hay registros de ese origen importados en otra unidad central,
también se detiene para evitar duplicados; la situación debe revisarse antes de
continuar.

## Administración de enfermeros

```powershell
& C:\xampp\php\php.exe pruebas\enfermeros.php
```

La prueba usa la conexión configurada de unidad con tablas temporales y cuentas
ficticias. Comprueba edición, cambio de contraseña, duplicados, desactivación,
reactivación y restricciones de unidad. La comprobación de duplicados consulta
la base central sin modificarla. También simula el inicio de sesión y el bloqueo
de sesiones activas, sin conectarse a MySQL en esos casos.

Solo Administrador_unidad administra las cuentas de personal de su unidad.
El administrador y el supervisor de sede no pueden gestionarlas. Al desactivar una
cuenta se bloquea su acceso y se conservan sus aplicaciones y movimientos; puede
reactivarse desde la misma pantalla. El rol Administrador_unidad también puede
usar las funciones operativas de su unidad.

## Conexiones de inicio de sesión

```powershell
& C:\xampp\php\php.exe pruebas\login_conexiones.php
```

La prueba simula las conexiones sin acceder a bases reales. Comprueba el acceso
de Administrador y Supervisor sin base local y el de personal y administrador
de unidad sin base central, así como el rechazo de contraseñas incorrectas,
cuentas desactivadas y fallos de conexión.

## Respaldo manual de la base de datos

Desde el menú de administración, Administrador descarga la base central y
Administrador_unidad descarga la base local. El respaldo es manual: se recomienda
generarlo mensualmente. No está cifrado y contiene datos sensibles; debe guardarse
fuera de la carpeta pública, con acceso restringido y una copia externa segura.
Durante la generación se usa un archivo temporal sin cifrar en el servidor que
se elimina al finalizar; protege el acceso a la carpeta temporal del sistema.
La herramienta requiere `proc_open` y un `mysqldump.exe` compatible con el
servidor: para MariaDB, el incluido en `mysql\bin` de XAMPP; para MySQL,
el de `Program Files\MySQL\MySQL Server <versión>\bin`. Se necesitan permisos
para leer tablas, vistas, rutinas y eventos. Las tablas deben
ser InnoDB y no debe modificarse su estructura durante el respaldo.

Para restaurarlo, crea una base vacía del tipo correspondiente e importa el SQL
desde phpMyAdmin; verifica la copia antes de depender de ella. Restaurar sobre
una base existente puede sobrescribir sus datos. Si el archivo supera el límite
de carga de phpMyAdmin, hay que ajustar ese límite o usar el cliente MySQL.
El respaldo incluye la identidad
UUID de sincronización: no clones esa identidad para instalaciones de unidades
diferentes.

```powershell
& C:\xampp\php\php.exe pruebas\respaldo.php
```

La prueba requiere MySQL disponible y permisos para crear y eliminar bases de
prueba temporales con nombres aleatorios. Genera datos ficticios, prueba la
restauración y elimina únicamente las bases de prueba creadas por ella.

## Informe mensual general

```powershell
& C:\xampp\php\php.exe pruebas\informe_mensual.php
```

La prueba ejecuta el informe con la plantilla real y datos ficticios. Comprueba
cada correspondencia con valores distintos para los 12 meses, tanto en la
vista como en las celdas que se escriben en Excel. También prueba aplicaciones
de hepatitis B y una categoría sin correspondencia. Requiere `mbstring`, `zip`,
DOM y `proc_open`; no se conecta a MySQL.

El informe utiliza claves explícitas de la plantilla. Los dos renglones del
paloteo de neumococo 13 para personas de 60 años y más se suman en el único
renglón correspondiente de la plantilla. Los renglones de reemplazo que no
tienen correspondencia directa quedan pendientes y bloquean la descarga si
contienen aplicaciones. Influenza y neumococo 23 siguen fuera del informe
mensual general, como antes.
