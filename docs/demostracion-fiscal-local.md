# Demostración local interactiva de captura fiscal — Sprint 2

La demostración ejecuta el formulario existente con solicitudes reales de Laravel y SQLite temporal en archivo. Es independiente de `wbalance.test`, de su sesión y de `wbalance_db`. No realiza cálculos de ISR ni simula contratación, pago o vigencia comercial.

## Iniciar desde VS Code

Abre una terminal PowerShell en el proyecto y ejecuta:

```powershell
Set-Location D:\laragon\www\wbalance
powershell -NoProfile -ExecutionPolicy Bypass -File .\tools\Start-FiscalDemo.ps1
```

`ExecutionPolicy Bypass` se limita a ese proceso; no cambia la política de Windows. El lanzador busca PHP >= 8.2 con `pdo_sqlite` dentro de Laragon y después en PATH. No necesita Node ni Chrome automatizado para utilizar la demostración.

En una terminal de Laragon con CMD:

```bat
cd /d D:\laragon\www\wbalance
powershell -NoProfile -ExecutionPolicy Bypass -File .\tools\Start-FiscalDemo.ps1
```

Abre en Chrome **http://127.0.0.1:8077**. Mantén la terminal del servidor abierta.

Si el puerto está ocupado, agrega `-Port 8078` al comando y abre `http://127.0.0.1:8078`. Usa exactamente `127.0.0.1`, no `localhost` ni `wbalance.test`: el servidor comprueba la dirección y el encabezado Host.

Para indicar PHP explícitamente:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\tools\Start-FiscalDemo.ps1 -Php D:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe
```

Si faltan los archivos compilados de Vite, el lanzador se detiene y pide ejecutar `npm.cmd run build`. No inicia Vite ni utiliza el archivo `public/hot` del sitio normal.

## Entrar y recorrer el formulario

1. Pulsa **Entrar con cliente ficticio**. No compartas ni introduzcas credenciales reales.
2. La cuenta **Cliente Demostración**, de rol Cliente y correo `cliente@demo.invalid`, solo existe en el SQLite de demostración. Su contraseña se genera aleatoriamente y no se muestra ni se utiliza para entrar. El botón establece una sesión Laravel independiente y regenera su identificador.
3. Pulsa **Nueva captura**. Las respuestas están vacías; únicamente el ejercicio fiscal proviene de la configuración del servidor, actualmente 2025.
4. Recorre los seis pasos con **Guardar y continuar** y **Anterior**. Los enlaces del avance permiten regresar a corregir una captura guardada.
5. **Guardar borrador** admite información incompleta. **Ver mis borradores** abre la lista para recuperar una captura. También puedes volver al listado desde Inicio o Calculadora fiscal dentro de esta demostración.
6. **Finalizar captura**, en el paso 6, valida la información completa. Si falta un dato indispensable o su importe es desconocido, muestra errores y conserva `draft`. Una captura completa pasa a `ready`, sin calcular impuestos.
7. Una captura lista permanece editable. Guardar correcciones vuelve a comprobar su información y permite finalizarla de nuevo.

Los importes conocidos admiten `0`; los desconocidos se guardan como `NULL`. El subsidio distingue además «No aplica». El servidor valida importes, límites, categorías y pertenencia de registros aunque se envíe una solicitud sin JavaScript. Para añadir filas dinámicas de deducciones desde la interfaz, utiliza JavaScript habilitado.

Puedes cerrar sesión desde el menú del cliente y volver a entrar mediante el botón ficticio. Los borradores permanecen disponibles. También sobreviven a detener y volver a iniciar el servidor, hasta limpiar expresamente la demostración.

## Detener y limpiar

Desde otra terminal abierta en el proyecto:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\tools\Start-FiscalDemo.ps1 -Stop
```

Esto detiene únicamente el servidor de la demostración y conserva sus datos. También puedes interrumpir la terminal del servidor con Ctrl+C; el lanzador incorpora cierre del proceso hijo. El comando `-Stop` proporciona una alternativa explícita.

Para eliminar después los datos ficticios, la cuenta aislada, las sesiones, la clave local, las vistas compiladas y los registros temporales:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\tools\Start-FiscalDemo.ps1 -Clean
```

La limpieza rechaza un servidor activo, valida el destino temporal y rechaza enlaces que salgan de él. No utiliza MySQL ni borra archivos del proyecto. Al iniciar nuevamente se obtiene una base vacía con el cliente ficticio y sin capturas fiscales precargadas.

El lanzador imprime el destino efectivo de `demo.sqlite`. En esta computadora, la ejecución manual utiliza `D:\tmp\wbalance-fiscal-demo-4c905c1da484\demo.sqlite`, fuera del proyecto y de Git. Las pruebas automáticas usan otro directorio exclusivo, que eliminan al terminar. No utilices datos reales en este entorno de desarrollo.

## Aislamiento

- Ningún archivo nuevo se carga desde `bootstrap/app.php`, los proveedores normales o `routes/web.php`. Los endpoints de demostración existen solo en el servidor iniciado explícitamente con el lanzador.
- El router exige PHP CLI-server, una solicitud desde `127.0.0.1`, el Host exacto y el identificador privado que recibe del proceso lanzador, nunca de la URL.
- El proceso usa su propio arranque Laravel y no lee `.env`. Sus caches, sesiones, vistas, clave y logs están en el directorio temporal. La única conexión registrada es SQLite; no existe una conexión MySQL disponible en ese contenedor.
- Conserva `auth`, `auth.session`, `verified`, `role:cliente`, CSRF y las políticas de propiedad existentes. El ingreso ficticio solo autentica la cuenta aislada definida por el servidor; no acepta identificadores ni permisos enviados por el navegador.
- El sustituto de acceso utilizado por las pruebas se registra únicamente en ese contenedor aislado. `FiscalCaptureAccess` en la aplicación normal sigue devolviendo `false`. No se crea un sistema comercial de permisos ni un desbloqueo por parámetro.
- `http://wbalance.test/cliente/calculadora` mantiene su pantalla informativa. Las rutas `/capturas` y `/capturas/nueva` no existen en la aplicación normal.

## Verificación y evidencias

El mecanismo anterior de Chrome servía HTML prerenderizado y capturaba los POST sin guardarlos. Se reutilizaron sus herramientas de Chrome/CDP y las vistas existentes, sustituyendo el servidor estático por un servidor PHP con SQLite persistente entre peticiones.

Comprobaciones realizadas:

| Verificación | Resultado |
| --- | --- |
| Flujo HTTP real, sin ejecutar JavaScript | Borradores, recuperación, validaciones, dos patrones, deducciones y finalización aprobados |
| Sesión, CSRF, Host y archivos privados | Acceso anónimo redirigido, POST sin token rechazado con 419, Host ajeno y archivos privados rechazados |
| Cero, desconocido y no aplicable | Confirmados en los registros SQLite; desconocidos conservados como NULL |
| Captura nueva | Sin respuestas Sí/No preseleccionadas en información general, situación laboral, retenciones o deducciones |
| Captura incompleta y cambios posteriores | No pasa a ready incompleta; permite corregir, guardar y finalizar de nuevo |
| Chrome | Guardado y recuperación reales; seis pasos a 320, 375, 390, 430, 768 y 1440 px, barra fija, menús con teclado y sin desbordamiento |
| Evidencias | Doce capturas de pasos actualizadas y dos evidencias de navegación móvil |
| PHP completo | 433 casos: 430 aprobados y las tres fallas conocidas de LandingPageTest pendientes del Sprint 4; 5235 aserciones |
| Formulario y bloqueo | 34 pruebas aprobadas, 567 aserciones, incluida la presentación de pasos completos sin modificar datos |
| Cierre normal ampliado | Prueba de aplicación normal aprobada, incluidas las dos nuevas URLs de demostración inexistentes |
| JavaScript | 44 pruebas aprobadas |
| Pint y diff | Aprobados |
| Operación del lanzador | Inicio PowerShell, parada explícita y limpieza verificados |

Las pruebas PHP existentes cubren también acceso entre clientes, rechazo de administradores y visitantes, validaciones monetarias y rollback. No se eliminaron ni alteraron las tres pruebas pendientes de landing. No se ejecutaron migraciones en MySQL.

Para repetir las comprobaciones desde la raíz del proyecto:

```powershell
php artisan test --compact
node --test tests/JavaScript/*.test.js
node tools/fiscal-demo/check.mjs
node tools/fiscal-demo/check.mjs --chrome
php vendor/bin/pint tools/fiscal-demo tests/Feature/FiscalCaptureClosedTest.php --test
```

El comprobador utiliza el PHP de Laragon señalado arriba. Si cambia su ubicación, define `FISCAL_DEMO_PHP` únicamente para esa terminal; para Chrome puede utilizarse `FISCAL_DEMO_CHROME`. No son opciones de desbloqueo en la aplicación. La prueba con Chrome utiliza un perfil descartable y no toca tu perfil personal. Las pruebas HTTP y de navegador son trece grupos de comprobación; el grupo responsivo incluye 36 combinaciones de paso y ancho, además del perfil del cliente. Comprueba barra fija al desplazarse, foco visible, apertura con Enter, cierre con Escape y selección de enlaces, límites del menú, jerarquía de capas y contraste de texto de al menos 4.5:1 en confirmaciones, avisos, errores e indicadores. Las lecturas y la navegación se comparan con una instantánea de SQLite para confirmar que no cambian los registros guardados.

Las imágenes se guardan en `storage/app/private/previews/fiscal-demo`, fuera del directorio público y excluidas de Git. La limpieza de SQLite no elimina estas evidencias.

| Paso | Escritorio | Móvil |
| --- | --- | --- |
| 1. Información general | [1440 px](../storage/app/private/previews/fiscal-demo/step-1-1440.png) | [390 px](../storage/app/private/previews/fiscal-demo/step-1-390.png) |
| 2. Situación laboral | [1440 px](../storage/app/private/previews/fiscal-demo/step-2-1440.png) | [390 px](../storage/app/private/previews/fiscal-demo/step-2-390.png) |
| 3. Ingresos | [1440 px](../storage/app/private/previews/fiscal-demo/step-3-1440.png) | [390 px](../storage/app/private/previews/fiscal-demo/step-3-390.png) |
| 4. Retenciones | [1440 px](../storage/app/private/previews/fiscal-demo/step-4-1440.png) | [390 px](../storage/app/private/previews/fiscal-demo/step-4-390.png) |
| 5. Deducciones personales | [1440 px](../storage/app/private/previews/fiscal-demo/step-5-1440.png) | [390 px](../storage/app/private/previews/fiscal-demo/step-5-390.png) |
| 6. Revisión | [1440 px](../storage/app/private/previews/fiscal-demo/step-6-1440.png) | [390 px](../storage/app/private/previews/fiscal-demo/step-6-390.png) |

Las evidencias muestran una captura ficticia guardada: las respuestas visibles fueron introducidas por las pruebas, no son valores iniciales del formulario. Para capturas propias, inicia la demostración, introduce datos ficticios y utiliza la captura de pantalla de Chrome o Windows.

## Ajustes visuales finales del Sprint 2

La barra móvil del logotipo y botón de menú permanece fija desde 320 px hasta el punto de cambio de navegación de 1100 px. Conserva una altura de 78 px más el área segura superior del dispositivo. El encabezado reserva ese espacio y la página dispone de margen de desplazamiento para que campos, errores y enlaces enfocados no queden detrás de la barra. La fila de sección y cuenta sigue desplazándose con la página. En escritorio se mantiene la barra lateral.

La barra móvil usa z-index 40; su menú se despliega debajo, con altura limitada al espacio visible y desplazamiento propio. El enlace para saltar al contenido conserva z-index 100. El menú permanece cerrado por defecto y conserva los manejadores de teclado y cierre existentes, sin cambios a su JavaScript.

El verde institucional `#002E2D` se utiliza en la parte llena del progreso, los indicadores con marca de verificación de secciones guardadas completas, los iconos de las tarjetas fiscales y de orientación, y los mensajes de guardado o captura lista. Los fondos y bordes suaves se derivan del mismo verde mezclado con marfil mediante variables compartidas. También se aplica discretamente a la ayuda y nota de perfil del panel. Los avisos conservan su tono dorado; los errores, rojo vino. Los botones principales y el indicador del paso actual conservan sus colores anteriores.

Los pasos completos se presentan reutilizando las validaciones existentes en modo de lectura: visitar un paso o dejar un importe desconocido no lo convierte en completado. No se modifican campos, reglas fiscales, estados, guardado ni autorización. La prueba PHP nueva comprueba que este indicador no cambia los datos de la captura.

Evidencias específicas:

- [Barra visible después de desplazarse, 375 px](../storage/app/private/previews/fiscal-demo/mobile-375-scrolled.png).
- [Menú abierto sobre el formulario desplazado, 430 px](../storage/app/private/previews/fiscal-demo/mobile-430-menu.png).

Para revisar estos cambios, si el servidor ya está iniciado en `http://127.0.0.1:8077`, recarga con **Ctrl+F5**. Si está detenido, utiliza el mismo comando de inicio de este documento. No ejecutes `-Clean` si quieres conservar tus borradores. Cambia el ancho de Chrome a 320, 375, 390 o 430 px, desplázate al final del formulario y prueba el menú con clic, Enter y Escape.

Archivos modificados en este ajuste visual:

- `resources/css/client.css`.
- `resources/css/fiscal-capture.css`.
- `resources/views/client/fiscal/form.blade.php`.
- `app/Support/FiscalCaptureForm.php`: presentación de indicadores sin escritura.
- `tests/Feature/FiscalCaptureFormTest.php`.
- `tools/fiscal-demo/check.mjs`.
- Este documento.

No se modifican el JavaScript de navegación, modelos, migraciones, MySQL, `.env`, autenticación, roles, landing, administrador o rutas. La calculadora habitual continúa bloqueada. No se inició el Sprint 3 ni la auditoría final del Sprint 2.

## Archivos de esta entrega

Creado:

- `tools/Start-FiscalDemo.ps1`.
- `tools/fiscal-demo/Runtime.php`.
- `tools/fiscal-demo/console.php`.
- `tools/fiscal-demo/router.php`.
- `tools/fiscal-demo/routes.php`.
- `tools/fiscal-demo/Notice.php`.
- `tools/fiscal-demo/views/login.blade.php`.
- `tools/fiscal-demo/check.mjs`.
- Este documento.

Modificado:

- `tests/Feature/FiscalCaptureClosedTest.php`: agrega comprobaciones de que `/capturas` y `/capturas/nueva` permanecen inaccesibles en el sitio normal.

La demostración reutiliza las vistas y la lógica fiscal de la aplicación, sin duplicarlas. Los ajustes visuales compartidos se detallan arriba; los controladores, servicios de guardado, validadores, modelos y migraciones fiscales permanecen sin cambios. Tampoco se modifican la landing, el administrador, autenticación, roles, `.env` ni la base real. La demostración queda preparada para revisión del Sprint 2; no se inició el Sprint 3.
