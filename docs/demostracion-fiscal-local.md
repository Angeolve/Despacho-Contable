# Demostración local — formulario simplificado del Sprint 2

> **Actualización de la Etapa 3C:** la demostración ya permite generar estimaciones, ver resultados y descargar un PDF. Los vacíos monetarios se usan como cero y los formatos con comas se normalizan; las reglas de colegiaturas y donativos siguen pendientes de aprobación. Este documento conserva el registro del Sprint 2; para el recorrido y los comandos actuales, consulta [los ajustes finales de 3C](etapa-3c-ajustes-finales.md).

El alcance final, los requisitos y el estado de MySQL están consolidados en el [informe para revisión de cierre del Sprint 2](cierre-sprint-2.md). La [guía de evidencias para residencia](evidencias-residencia-sprint-2.md) distingue imágenes actuales, antecedentes y capturas pendientes.

La versión actual utiliza una sola pantalla de Ingresos del ejercicio y Deducciones personales, seguida de una revisión breve. Las nuevas capturas tienen cuatro importes por patrón y ocho categorías de deducciones. No hay preguntas laborales ni datos condicionales adicionales.

Consulta la [definición de campos y compatibilidad histórica](formulario-fiscal-simplificado.md). Este documento sustituye las instrucciones anteriores de seis pasos para capturas nuevas; las capturas históricas conservan su formato original.

## Abrir o actualizar la demostración

Desde PowerShell, en el proyecto:

    Set-Location D:\laragon\www\wbalance
    npm.cmd run build
    powershell -NoProfile -ExecutionPolicy Bypass -File .\tools\Start-FiscalDemo.ps1 -Stop
    powershell -NoProfile -ExecutionPolicy Bypass -File .\tools\Start-FiscalDemo.ps1

Abrir **http://127.0.0.1:8077** y pulsar **Entrar con cliente ficticio**. Mantener abierta la terminal del servidor. Si ya estaba iniciado, detener y volver a iniciar permite actualizar exclusivamente su SQLite; no usar -Clean para actualizar.

El lanzador busca PHP >= 8.2 con pdo_sqlite. Puede indicarse explícitamente:

    powershell -NoProfile -ExecutionPolicy Bypass -File .\tools\Start-FiscalDemo.ps1 -Php D:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe

Si el puerto está ocupado por otro proceso, agregar -Port 8078 y abrir http://127.0.0.1:8078. Usar 127.0.0.1; el router exige ese Host y origen local.

No se requieren credenciales reales. La cuenta Cliente Demostración solo existe en el SQLite aislado y no concede acceso a la calculadora normal.

## Recorrido

1. Elegir Nueva captura. El ejercicio aparece automáticamente y todos los importes están vacíos.
2. Capturar Ingresos anuales, ISR retenido, Aguinaldo y Prima vacacional. Ingresos anuales es BRUTO e incluye las dos prestaciones.
3. Agregar otro patrón cuando corresponda. Cada tarjeta repite los mismos cuatro importes; se pueden retirar tarjetas conservando al menos una y hasta diez.
4. Capturar los ocho importes anuales de deducciones. Escribir cero solo si se confirma que no hubo importe; dejar pendiente lo desconocido.
5. Guardar borrador para conservar información incompleta. Ver mis borradores permite recuperar y editar.
6. Revisar captura guarda la información y muestra su resumen. Corregir captura permite regresar.
7. Finalizar captura exige todos los importes. Datos pendientes mantienen draft; información completa pasa a ready.
8. Guardar correcciones de una captura ready la devuelve a draft para revisarla nuevamente.

No hay cálculos de ISR, subsidio, exenciones, topes, resultados, pagos ni contratación. ready solo identifica la completitud del formato autorizado, no una validación fiscal profesional.

## Datos anteriores y respaldo

La demostración mantiene su SQLite fuera del proyecto, en la ruta que imprime el lanzador. En esta computadora: D:\tmp\wbalance-fiscal-demo-4c905c1da484\demo.sqlite.

Si el esquema es anterior, el arranque:

- Verifica que la única conexión efectiva sea el SQLite de demostración.
- Crea un respaldo consistente before-simplified-*.sqlite en el mismo directorio.
- Aplica la nueva migración en SQLite, sin cambiar los importes históricos.
- Identifica las capturas anteriores con form_version = 1. Su flujo original sigue disponible para consulta y corrección.
- No convierte ingresos gravados/exentos históricos a ingresos brutos ni rellena prestaciones con cero.
- No repite la migración al reiniciar.

Las nuevas capturas usan form_version = 2. No se actualiza wbalance_db ni se modifica ninguna cuenta real.

## Aislamiento y restricciones

El proceso no lee .env. Solo registra una conexión SQLite y usa sesiones, cachés, vistas y clave propios. El router acepta únicamente PHP CLI-server en loopback, Host exacto y un identificador privado del lanzador.

Se mantienen autenticación, verificación, rol cliente, CSRF, políticas de propiedad y respuestas sin caché. Los datos fiscales no se guardan en URLs, localStorage o _old_input ni se incluyen en mensajes SQL de error.

Las rutas fiscales existen exclusivamente en este arranque y en las pruebas. La aplicación normal mantiene FiscalCaptureAccess cerrado, no expone rutas de demostración y /cliente/calculadora sigue siendo informativa. No hay parámetros de desbloqueo.

## Detener conservando borradores

    powershell -NoProfile -ExecutionPolicy Bypass -File .\tools\Start-FiscalDemo.ps1 -Stop

También se puede interrumpir la terminal del servidor con Ctrl+C. Detener no elimina capturas, sesiones ni respaldos.

La opción -Clean elimina la demostración ficticia y sus archivos temporales. No se necesita para actualizar el formulario y no debe utilizarse si se quieren conservar borradores.

## Verificaciones de esta entrega

| Verificación | Resultado |
| --- | --- |
| Suite PHP completa | 457 pruebas: 454 aprobadas y las tres fallas conocidas de landing; 5621 aserciones, 0 errores y 0 omitidas. Salida 1. |
| Formulario simplificado | 24 pruebas aprobadas; 387 aserciones. |
| Compatibilidad del formulario anterior | 33 pruebas aprobadas; 497 aserciones. |
| Almacenamiento fiscal | 45 pruebas aprobadas; 335 aserciones. |
| JavaScript completo | 49 pruebas aprobadas. |
| Vite | Compilación aprobada; 68 módulos transformados. |
| Pint y git diff --check | Aprobados. |
| HTTP real sin JavaScript | 7 grupos aprobados: acceso, CSRF, borradores, validación, varios patrones, ocho categorías, revisión, correcciones y recuperación. |
| HTTP y Chrome | 11 grupos aprobados: formulario y revisión a 320, 375, 390, 430, 768 y 1440 px; doce combinaciones sin desbordamiento horizontal. |
| Interacción de navegador | Agregar/retirar patrones, límite de diez, identificadores únicos, cero preservado, foco de errores, barra fija, Enter/Escape y retorno del foco aprobados. |
| Integridad durante la navegación | SQLite sin cambios al consultar vistas; almacenamiento del navegador vacío; sin errores JavaScript ni recursos inesperadamente fallidos. |
| Actualización SQLite anterior | Respaldo, conservación exacta de cuentas y capturas ficticias anteriores, idempotencia y claves foráneas comprobados mediante check-upgrade.php. |

Las tres fallas de LandingPageTest siguen identificadas: aviso general de precios provisionales, leyendas de imágenes ilustrativas y mensaje del catálogo vacío. No se modificaron landing ni sus pruebas.

Para repetir desde una terminal con PHP 8.3 de Laragon:

    php vendor/bin/phpunit --do-not-cache-result
    node --test tests/JavaScript/*.test.js
    php vendor/bin/pint --test
    npm.cmd run build
    git diff --check
    php tools/fiscal-demo/check-upgrade.php
    node tools/fiscal-demo/check.mjs
    node tools/fiscal-demo/check.mjs --chrome

El comprobador HTTP usa FISCAL_DEMO_PHP si se necesita otra ruta. Chrome usa FISCAL_DEMO_CHROME si se necesita otro ejecutable. El navegador y los datos QA son descartables y distintos de la demostración manual. En el ejecutor restringido de esta entrega se añadieron parámetros de proceso de Chrome mediante un módulo temporal externo; no se desactiva el sandbox del navegador personal ni se cambia la aplicación.

## Evidencias nuevas

Las capturas utilizan importes ficticios introducidos por las pruebas; no representan valores iniciales.

| Vista | Escritorio | Móvil |
| --- | --- | --- |
| Ingresos y deducciones | [1440 px](../storage/app/private/previews/fiscal-simple/form-1440.png) | [390 px](../storage/app/private/previews/fiscal-simple/form-390.png) |
| Revisión breve | [1440 px](../storage/app/private/previews/fiscal-simple/review-1440.png) | [390 px](../storage/app/private/previews/fiscal-simple/review-390.png) |

[Registro de comprobaciones](../storage/app/private/previews/fiscal-simple/checks.json).

Las evidencias anteriores de seis pasos permanecen en sus directorios; no se borraron. La revisión humana en Edge y dispositivos físicos puede complementar estas comprobaciones de Chrome.

## Estado de MySQL e independencia de la demostración

La migración 2026_11_03_000001_add_simplified_fiscal_capture_fields.php **se aplicó con autorización expresa a wbalance_db** el 3 de noviembre de 2026, horario de Ciudad de México: id 11, lote 5. La evidencia final confirma once migraciones aplicadas, cero pendientes y conservación de las trece tablas, tres usuarios y dos roles. Las tablas fiscales permanecieron vacías y las pruebas no introdujeron registros allí.

Esto no cambia el aislamiento de esta demostración: su arranque y los comprobadores siguen utilizando exclusivamente sus propios archivos SQLite y no ejecutan operaciones en MySQL. Tampoco habilita la calculadora normal. El comando ya ejecutado y los campos están documentados en [Formulario simplificado](formulario-fiscal-simplificado.md); la verificación y los registros privados se identifican en el [informe de cierre para revisión](cierre-sprint-2.md). El Sprint 2 no queda formalmente cerrado por esta actualización documental.
