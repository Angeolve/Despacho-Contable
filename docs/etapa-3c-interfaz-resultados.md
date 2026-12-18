# W&A Balance — Etapa 3C: resultados y PDF de la estimación fiscal

**Estado:** entrega inicial, complementada por los [ajustes finales de 3C](etapa-3c-ajustes-finales.md), que describen la captura monetaria, la presentación vigente, los dos casos controlados y la política fiscal pendiente. Ejercicio fiscal inicial: 2025. El cálculo sigue siendo preliminar y condicionado a los supuestos de la [Etapa 3B](etapa-3b-motor-fiscal.md). La calculadora normal permanece cerrada para clientes reales; no se migró MySQL.

## 1. Funcionalidades implementadas

El recorrido ya permite capturar importes de uno a diez patrones, registrar las ocho categorías aprobadas, guardar borradores, revisar y finalizar la captura, generar una estimación desde el servidor, consultar el resultado histórico y descargar su PDF. Cada generación usa el `FiscalEstimateService` y el motor de 3B sobre los importes guardados en esa captura. No hay resultado fijo ni fórmulas fiscales en JavaScript.

La pantalla presenta una cifra numérica como posible favor, cargo o resultado sin diferencia; el color sigue el signo del escenario y, cuando `requires_review`, un texto breve explica la necesidad de revisión. Muestra ingresos, exenciones, deducciones registradas, consideradas, excluidas por topes y pendientes, ISR anual, retenciones y avisos simplificados. La tarifa anual proviene de `parameter_snapshot` y resalta la fila aplicada; base cero no resalta ninguna. El botón «Solicitar validación del contador» se ve deshabilitado y acompañado de «Próximamente», sin petición ni escritura.

## 2. Archivos creados y modificados en 3C

| Acción | Archivos | Motivo |
| --- | --- | --- |
| Crear | `app/Http/Controllers/Client/FiscalEstimateController.php`, `app/Support/FiscalEstimateDisplay.php` | Rutas de resultado, historial y PDF; formato monetario exacto para pantalla y documento. |
| Crear | `resources/views/client/fiscal/result.blade.php`, `results-index.blade.php`, `pdf.blade.php`, `resources/css/fiscal-results.css` | Pantalla responsiva, historial y plantilla carta privada. |
| Crear | `public/images/wa-balance-logo-pdf.png` | Versión raster del logotipo institucional existente, sobre borgoña, para incrustarlo de forma fiable en el PDF. |
| Modificar | `app/Services/FiscalEstimateService.php` | Añade el nombre del cliente a la instantánea de entrada para que el PDF histórico no dependa del perfil actual. No cambia fórmulas ni parámetros fiscales. |
| Modificar | `app/Http/Controllers/Client/SimplifiedFiscalCaptureController.php`, `resources/views/client/fiscal/simple-review.blade.php`, `index.blade.php` | Acción de generar tras finalizar y acceso a resultados guardados. |
| Modificar | `resources/views/client/fiscal/simple-form.blade.php`, `resources/css/fiscal-capture.css` | Guía nativa `<details>` contraída; toma cifras de `config/fiscal_years.php` sin añadir campos ni importes precargados. Los cambios de trabajo previos del formulario se conservaron. |
| Modificar | `resources/views/components/client/navigation.blade.php`, `layouts/client.blade.php`, `vite.config.js` | Estado de navegación exclusivo de rutas de demostración y nueva hoja de estilos compilada. |
| Modificar | `tools/fiscal-demo/routes.php`, `Runtime.php`, `Notice.php`, `check-estimate.php`, `check.mjs` | Rutas exclusivas del demo; migración aditiva y respaldo del SQLite verificado; verificación HTTP y Chrome; aviso local coherente con el cálculo. Se conservaron los cambios de trabajo previos en `Runtime.php`. |
| Modificar | `composer.json`, `composer.lock` | Dependencia PDF acotada y bloqueada. |
| Crear | `tests/Feature/FiscalEstimatePresentationTest.php`, `docs/etapa-3c-interfaz-resultados.md` | Integración y trazabilidad de la entrega. |

El motor, las fórmulas y los parámetros de 3B no se modificaron; únicamente se amplió su instantánea de entrada con el nombre del cliente para el PDF. `routes/web.php` y `app/Services/FiscalCaptureAccess.php` permanecen sin cambios.

## 3. Dependencia incorporada

Se comprobó en el [manifiesto oficial de `laravel-dompdf`](https://github.com/barryvdh/laravel-dompdf/blob/master/composer.json) que la rama 3.x admite PHP `^8.1` y Laravel 12. Se instaló `barryvdh/laravel-dompdf` **v3.1.2** con Composer y PHP 8.3 de Laragon. Composer añadió únicamente seis paquetes: el wrapper, `dompdf/dompdf` v3.1.6, `dompdf/php-font-lib` 1.0.2, `dompdf/php-svg-lib` 1.0.2, `masterminds/html5` 2.13.0 y `sabberworm/php-css-parser` v9.5.0; no actualizó ni eliminó paquetes anteriores. El lockfile existente requiere PHP 8.3 para `laravel/pint`, por lo que las verificaciones y la instalación se ejecutaron con el PHP 8.3 de Laragon.

## 4. Navegación y presentación

`/capturas/nueva` → `/capturas/{id}/revision` → **Finalizar captura** → **Generar estimación preliminar** (POST) → `/estimaciones/{id}` → **Descargar estimación en PDF** (`/estimaciones/{id}/pdf`). «Mis resultados» abre el historial en `/cliente/resultados`. Una captura modificada vuelve a borrador hasta que se revise y finalice de nuevo; un resultado anterior permanece disponible y no se recalcula al abrirlo.

La pantalla adapta los componentes del panel del cliente, con borgoña `#390304`, vino `#810F1F`, verde petróleo `#002E2D`, dorado `#D5AC58` y marfil `#F8F5F0`. Hay una tarjeta principal y cuatro secciones compactas de desglose; la tabla anual aparece debajo. En móvil, el desglose pasa a una columna y la tabla puede desplazarse horizontalmente dentro de su región etiquetada para teclado. No hay botón de ejemplo ni secciones extensas de metodología. La página de [SDV](https://sdv.com.mx/herramientas/simulador-declaracion-anual/) se usó solo como referencia de organización visual.

Capturas de prueba con datos ficticios: [resultado a 390 px](../storage/app/private/previews/fiscal-simple/result-390.png) y [resultado a 1440 px](../storage/app/private/previews/fiscal-simple/result-1440.png). Son archivos locales de revisión, fuera de `public/`.

## 5. Integración comprobada con el motor

La prueba HTTP de demostración capturó dos patrones con bruto conjunto de **$470,000.25**, retenciones de **$45,000.00**, prestaciones incluidas en ese bruto y deducciones registradas de **$19,000.50**. El motor guardó ingresos acumulables estimados de **$464,908.95**, base de **$445,908.45**, ISR anual de **$76,765.20** y posible cargo condicionado de **$31,765.20**. La vista mostró esos importes desde `result_snapshot` y resaltó el rango de $374,837.89 a $590,795.99 guardado en `parameter_snapshot`. Una segunda captura con bruto de $570,000.25 produjo otra estimación. Repetir la primera generación reutilizó la misma fila por su hash y versión.

El nombre del cliente se guarda en `input_snapshot` al generar. Las estimaciones que se hubieran creado antes de 3C carecen de ese nombre; al descargar una de ellas se indica explícitamente que no está disponible en su instantánea, sin sustituirlo por el perfil actual.

## 6. PDF y seguridad

El PDF se construye desde `input_snapshot`, `parameter_snapshot`, `result_snapshot`, `warnings`, el identificador y la fecha de la estimación persistida. El controlador no llama al motor al descargar. Las advertencias idénticas se presentan una sola vez, tanto en pantalla como en el PDF, sin alterar la instantánea guardada. El mismo formateador de cadenas decimales se usa en HTML y PDF; no convierte dinero a `float`. La plantilla usa UTF-8, DejaVu Sans, formato carta, márgenes y tablas, logotipo local incrustado como imagen, advertencias y aviso de documento informativo. El [PDF ficticio de prueba](../storage/app/private/previews/fiscal-simple/estimate.pdf) quedó en almacenamiento privado: inicia con `%PDF-` y contiene una página carta. Se renderizó con PDF.js para verificar visualmente el logotipo, los acentos, las cifras y el salto de página; [imagen de revisión](../storage/app/private/previews/pdf-qa/page-1.png). No se guarda ningún PDF fiscal en `public/`.

La descarga exige sesión, correo verificado, rol cliente y política de propiedad; otro cliente obtiene 404 en resultado y PDF. Responde con `Content-Disposition: attachment`, `Cache-Control: no-store, private` y `X-Content-Type-Options: nosniff`. La consulta histórica no depende del permiso futuro para generar. El botón de validación no crea solicitudes, pagos, avisos ni cambios de estado.

## 7. Pruebas de la entrega inicial

| Verificación | Resultado |
| --- | --- |
| Motor, persistencia y presentación (`FiscalEstimateCalculatorTest`, `FiscalEstimateServiceTest`, `FiscalEstimatePresentationTest`) | **26 pruebas, 236 aserciones, todas aprobadas** en SQLite. |
| Formulario simplificado (`SimplifiedFiscalCaptureTest`) | **24 pruebas, 387 aserciones, todas aprobadas** tras confirmar la guía para capturas históricas. |
| Actualización aislada (`tools/fiscal-demo/check-upgrade.php`) | Aprobada: respaldo, conservación histórica, idempotencia y claves foráneas. |
| HTTP real (`node tools/fiscal-demo/check.mjs`) | **9 grupos** aprobados: autenticación, CSRF, capturas, revisión, resultados variables, idempotencia y descarga PDF. |
| Chrome (`node tools/fiscal-demo/check.mjs --chrome`) | **13 grupos** aprobados. Formulario, revisión y resultado comprobados a 320, 375, 390, 430, 768 y 1440 px; sin desbordamiento horizontal, errores de recursos ni fallos JavaScript. |
| Vite (`npm.cmd run build`) | Aprobado; `fiscal-results.css` incluido en el manifiesto. |
| JavaScript (`node --test tests/JavaScript/*.test.js`) | **49 pruebas, todas aprobadas**. |
| Suite PHP completa (`vendor/bin/phpunit`) | **483 pruebas, 5857 aserciones, 3 fallas**; todas corresponden a `LandingPageTest` y ya estaban identificadas antes de 3C. |

Las tres fallas preexistentes son `test_public_landing_renders_the_complete_confirmed_catalog_without_database_queries`, `test_mission_vision_and_illustrative_content_are_identified_as_provisional` y `test_missing_official_information_is_not_replaced_with_fictitious_contact_data`. No se modificó esa portada.

## 8. Limitaciones y decisiones fiscales pendientes

Permanecen los supuestos de 3B: UMA aplicable a prestaciones sin fecha de pago; requisitos de exención y deducibilidad no verificados; discrepancia de $0.24 entre cinco UMA INEGI y la pregunta frecuente SAT; donativos y colegiaturas pendientes por falta de datos; excepción médica por incapacidad; orden provisional del tope general; subsidio y acreditamientos desconocidos. El resultado es orientativo y el PDF no constituye declaración oficial. La revisión visual final del PDF y de los textos corresponde a la revisión solicitada por el usuario antes de 3D.

## 9. Abrir la demostración local

Desde PowerShell en `D:\laragon\www\wbalance`:

```powershell
npm.cmd run build
powershell -NoProfile -ExecutionPolicy Bypass -File .\tools\Start-FiscalDemo.ps1 -Php D:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe -Port 8077
```

Abrir **http://127.0.0.1:8077**, entrar con **cliente ficticio** y seguir el recorrido de la sección 4. El servidor se reinició al terminar 3C y respondió con HTTP 200; se comprobó que el SQLite aislado contiene `fiscal_estimates` y un respaldo `before-estimates-*.sqlite`. El lanzador aplica esa tabla de forma aditiva **solo** al SQLite aislado. Si el servidor ya está en marcha y hay que reiniciarlo, detenerlo con `powershell -NoProfile -ExecutionPolicy Bypass -File .\tools\Start-FiscalDemo.ps1 -Stop` y volver a iniciarlo. No usar `-Clean` para actualizar, pues elimina los borradores ficticios.

Para repetir las comprobaciones:

```powershell
& 'D:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe' vendor/bin/phpunit tests/Unit/FiscalEstimateCalculatorTest.php tests/Feature/FiscalEstimateServiceTest.php tests/Feature/FiscalEstimatePresentationTest.php
node tools/fiscal-demo/check.mjs --chrome
& 'D:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe' vendor/bin/phpunit
```

## 10. Límites de esta entrega

No se ejecutó la migración en MySQL `wbalance_db`; solo en SQLite de pruebas y demostración. `routes/web.php` sigue sin rutas de generación o PDF y `FiscalCaptureAccess` sigue cerrado en la aplicación normal. No se implementaron contratación, pagos, vigencia de doce horas, una generación por compra, solicitudes reales de validación ni integración con el SAT. La Etapa 3D queda pendiente de la revisión visual y funcional de 3C.
