# WBalance — Evidencias del Sprint 2 para el capítulo 3

Inventario documental basado en archivos existentes. No se generaron capturas nuevas, no se ejecutaron pruebas de nuevo y no se conectó a MySQL para preparar este documento. El [informe de cierre para revisión](cierre-sprint-2.md) contiene alcance, cambios del contador, tablas y requisitos.

## 1. Secuencia sugerida de figuras

Los números de figura son una propuesta para adaptar a la numeración real del capítulo; no identifican figuras ya incorporadas al documento de residencia.

| Figura sugerida | Contenido y propósito | Evidencia existente y vigencia | Acción documental pendiente |
| --- | --- | --- | --- |
| Panel del cliente | Inicio personalizado, menú, catálogo y acceso al perfil. | `D:\temp\wbalance-nav-58cd64dea97c449a9e648fd5e9cf5747\home-1440.png` y `home-390.png`; capturas de la etapa de navegación. | Conservarlas como evidencia de etapa; comprobar su correspondencia visual antes de rotularlas como pantalla final. |
| Menús y navegación | Cuenta, menú móvil, teclado y estado activo. | En la misma carpeta: `account-desktop.png`, `mobile-menu.png`, `results.json`; también las imágenes móviles históricas de fiscal-demo. | Si se requiere mostrar la barra fija final, obtener una captura actual con datos ficticios; no atribuir ese cambio a imágenes anteriores sin revisarlas. |
| Perfil | Nombre, apellidos, teléfono y correo, con indicación Solo lectura. | `D:\temp\wbalance-client-preview-TZQ7Cg\perfil-final-1440.png` y `perfil-final-320.png`. Son imágenes de la implementación original del perfil. | Revisar legibilidad y datos ficticios antes de anexarlas. |
| Formulario simplificado en escritorio | Encabezado, ingresos, deducciones y acciones en una pantalla. | [form-1440.png](../storage/app/private/previews/fiscal-simple/form-1440.png), correspondiente al formulario simplificado con encabezado. | Disponible. |
| Formulario simplificado en móvil | Columna única, encabezado y navegación institucional. | [form-390.png](../storage/app/private/previews/fiscal-simple/form-390.png). | Disponible. |
| Ingresos de varios patrones | Repetición de los cuatro importes, componentes del bruto y opción de agregar otro patrón. | Las dos imágenes form anteriores incluyen dos patrones y ayudas de importes. | Usar un encuadre de la imagen existente o preparar una figura específica posteriormente; no llamarlo un archivo de captura adicional ya existente. |
| Deducciones personales | Los ocho importes y sus descripciones breves. | Las dos imágenes form incluyen las ocho categorías. | Usar un encuadre o preparar una figura específica posteriormente. |
| Revisión breve | Resumen de importes antes de finalizar; diferencia entre revisión y resultado fiscal. | [review-1440.png](../storage/app/private/previews/fiscal-simple/review-1440.png) y [review-390.png](../storage/app/private/previews/fiscal-simple/review-390.png). | Disponible; no rotularla como pantalla de resultados de ISR. |
| Validaciones | Error por importe negativo/formato inválido o captura incompleta, resumen y foco. | Pruebas PHP, comprobador HTTP y registro Chrome lo respaldan; no se localizó una imagen dedicada del error en la interfaz simplificada. | Captura actual pendiente, solo en demostración aislada y con datos ficticios. |
| Guardado y recuperación | Confirmación de borrador, listado, reapertura y mismos valores. | `demo-output.txt`, JUnit y casos del formulario simplificado verifican la secuencia; no se localizó una secuencia PNG final dedicada al borrador. | Capturas de confirmación/listado/reapertura pendientes. No utilizar capturas reales de clientes ni crear registros ficticios en MySQL. |
| Tablas fiscales MySQL | Columnas, nulabilidad, ENUM e índices de las tres tablas; relaciones. | Migraciones, `post-verification.json`, `final-mysql-snapshot.json` y diagrama del informe. No se localizó captura de HeidiSQL posterior a la última migración. | Obtener posteriormente capturas de estructura y claves en modo de lectura; evitar pestañas con datos personales. El diagrama documental no sustituye una captura real de HeidiSQL. |
| Estado de migraciones | Once aplicadas; adicional en lote 5 y ninguna pendiente. | `migration-command.log`, `post-verification.json` y `final-verification.json`. | Puede mostrarse el resultado registrado; si se toma una imagen de HeidiSQL, usar solo metadata y distinguirla de una nueva ejecución de comandos. |
| Resultados automatizados | PHP completo con tres fallas conocidas, pruebas fiscales, JavaScript y HTTP. | `test-summary.json`, `phpunit.xml`, `phpunit-output.txt`, `javascript-output.txt`, `demo-output.txt`. | Captura de estos registros o tabla de resultados; no presentar el conjunto PHP como aprobado ni afirmar que se volvieron a ejecutar. |

Las capturas del formulario contienen importes ficticios de QA, no valores iniciales ni resultados o cifras fiscales oficiales. El formulario vacío no tiene importes precargados. Las imágenes guardadas pueden mostrar una captura ya completada y controles con foco.

## 2. Archivos visuales y registros de navegador

### Interfaz final de captura

Directorio: `storage/app/private/previews/fiscal-simple/`.

| Archivo | Contenido |
| --- | --- |
| form-1440.png / form-390.png | Ingresos y deducciones en escritorio/móvil, con encabezado final. |
| review-1440.png / review-390.png | Revisión breve en escritorio/móvil. |
| checks.json | Once grupos de una ejecución HTTP/Chrome anterior al ensayo HTTP final; incluye seis anchos de formulario y revisión, teclado, foco, barra fija y almacenamiento del navegador vacío. |

El registro Chrome cubre 320, 375, 390, 430, 768 y 1440 px; las imágenes conservadas son las de 390 y 1440 px. No afirmar que existe una imagen por cada ancho comprobado.

### Antecedentes de seis pasos

`storage/app/private/previews/fiscal-capture/`: `step-1-1440.png` a `step-6-1440.png` y sus equivalentes `390`.

`storage/app/private/previews/fiscal-demo/`: doce imágenes `step-*`, `mobile-375-scrolled.png`, `mobile-430-menu.png`, `checks.json` y `php-visual-results.txt`.

Se conservan como evidencia de la evolución del sistema. Sus seis pasos, preguntas y resultados de pruebas anteriores no describen la versión final ni sustituyen los registros de las 457 pruebas. La figura comparativa puede titularse «Evolución del formulario original al formato simplificado».

### Panel y perfil anteriores

Se localizaron también `cliente-final-1440.png`, `cliente-final-390.png`, `mobile-menu.png` y `qa-results.json` en `D:\temp\wbalance-client-preview-TZQ7Cg\`. La carpeta de navegación más reciente citada en la tabla contiene `results.json`. Son archivos temporales existentes: la residencia debe conservar una copia de los anexos seleccionados en su ubicación documental privada y verificar su vigencia visual. No se copiaron ni modificaron imágenes en esta tarea.

## 3. Evidencias persistentes de migración y pruebas

Directorio privado verificado:

```text
D:\WBalance-Backups\wbalance_db-sprint2-20261104T050753Z-d38b302c\aplicacion-20261104T051150Z\
```

| Archivo | Qué respalda |
| --- | --- |
| informe-aplicacion.md | Informe de aplicación autorizada, sin cierre formal del Sprint. |
| persistent-backup-verified.json | Accesibilidad, tamaño, SHA-256, trece estructuras y treinta y tres registros originales del respaldo. |
| preconditions.json | Destino, trece tablas, tres usuarios, dos roles, diez migraciones previas y única pendiente autorizada; sin diferencias previas. |
| preflight-audit.json / preflight-after.json | Inventarios y huellas anteriores/posteriores, sin valores personales de las cuentas. |
| migration-command.log / migration-exit.json | Ejecución única, DONE y código de salida 0. |
| post-verification.json | Cuatro columnas nuevas, DECIMAL NULL, ocho categorías, registro de lote 5 y conservación de datos, índices y relaciones. |
| test-summary.json | Desglose de 103 pruebas fiscales, suite PHP completa, tres nombres de fallas conocidas y totales JavaScript/HTTP. |
| phpunit.xml | Resultado JUnit de esa ejecución; no confundir con el archivo de configuración phpunit.xml de la raíz del proyecto. |
| phpunit-output.txt / phpunit-exit.json | Salida completa y código 1 por las tres fallas conocidas. |
| javascript-output.txt | Cuarenta y nueve pruebas aprobadas. |
| demo-output.txt | Siete grupos HTTP aprobados en SQLite aislado. |
| final-verification.json / final-mysql-snapshot.json | Once migraciones aplicadas, cero pendientes, trece tablas, sin cambios inesperados después de las pruebas. |

Los registros UTC del 4 de noviembre corresponden al 3 de noviembre de 2026 en Ciudad de México. Son evidencias de ejecuciones anteriores, no de pruebas ejecutadas al redactar el informe documental.

El respaldo SQL está en la carpeta superior, `wbalance_db-full.sql`. Contiene información privada; no debe incluirse en el capítulo, copiarse a rutas públicas ni añadirse a Git. Para documentar respaldo e integridad bastan ubicación, tamaño, hash y manifestaciones técnicas sin filas personales. Las imágenes y registros bajo `storage/app/private` son privados y no se asume que estén versionados o incluidos en un clon del repositorio.

## 4. Relación con archivos fuente

| Evidencia | Archivos principales |
| --- | --- |
| Panel, perfil y navegación | `resources/views/client/home.blade.php`, `profile.blade.php`, `resources/views/components/layouts/client.blade.php`, `components/client/navigation.blade.php`, `resources/css/client.css`, `resources/js/client.js`. |
| Captura, importes y categorías | `resources/views/client/fiscal/simple-form.blade.php`, `simple-employer.blade.php`, `resources/views/components/client/fiscal-money.blade.php`, `app/Support/SimplifiedFiscalForm.php`, `resources/css/fiscal-capture.css`, `resources/js/fiscal-simple.js`. |
| Borradores, revisión y persistencia | `app/Http/Controllers/Client/SimplifiedFiscalCaptureController.php`, `app/Services/SimplifiedFiscalCaptureService.php`, `resources/views/client/fiscal/index.blade.php`, `simple-review.blade.php`. |
| Validación y errores | `app/Services/SimplifiedFiscalCaptureValidator.php`, `resources/views/client/fiscal/simple-errors.blade.php`, `tests/Feature/SimplifiedFiscalCaptureTest.php`. |
| Tablas y relaciones | Las tres migraciones `2026_10_30_00000*`, la adicional `2026_11_03_000001_add_simplified_fiscal_capture_fields.php`, `app/Models/FiscalCapture.php`, `FiscalEmployer.php`, `FiscalDeduction.php` y relación de User. |
| Seguridad y separación | `app/Policies/FiscalCapturePolicy.php`, `app/Services/FiscalCaptureAccess.php`, `tests/Feature/FiscalCaptureClosedTest.php`, `ClientDashboardTest.php`, `tools/fiscal-demo/Runtime.php`, `routes.php`, `router.php` y `check.mjs`. |
| Pruebas | Los cuatro archivos fiscales Feature, `tests/JavaScript/*.test.js` y `tools/fiscal-demo/check.mjs`; sus totales constan en los registros privados anteriores. |

## 5. Aprobación y límites de las evidencias

La aprobación del diseño y campos procede de la revisión comunicada por el usuario y de las instrucciones del contador transmitidas en la conversación. Se pueden incorporar extractos pertinentes de esa comunicación si la residencia lo requiere, indicando su procedencia. No existe en estos archivos un acta firmada o firma de aceptación y no debe redactarse como si existiera.

Para completar el capítulo faltan las imágenes específicas de validación, secuencia de borrador, estructura MySQL y, si se requieren, las imágenes de resultados de pruebas. Existen los registros técnicos que las respaldan, pero una tabla de resultados o un registro no equivale a una captura que todavía no se ha tomado. No quedan por ello nuevas funcionalidades autorizadas en esta tarea.

El cierre formal del Sprint 2 y el inicio del Sprint 3 requieren decisiones posteriores del usuario; este inventario no las sustituye.
