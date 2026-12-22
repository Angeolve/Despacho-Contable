# Sprint 4 · Etapa 4C: catálogo público dinámico

## Alcance implementado

La ruta pública `/` usa `LandingController` para consultar **una vez** las publicaciones activas de `services`, ordenadas por su identificador. La colección se separa en memoria en calculadora (`code = tax_calculator`), servicios individuales y paquetes. La landing ya no lee `config/landing.php` como fuente de servicios ni tiene un catálogo estático alternativo. El archivo de configuración conserva el contacto oficial: WhatsApp **999 239 3507** (`529992393507`).

Las tarjetas reutilizan componentes Blade para precio, condiciones y acción. Nombre, descripción, importe, unidad, nota fiscal, modalidad, duración y desglose proceden del registro administrado. La etiqueta visible de `cfdi` es «por factura (CFDI)»; el valor almacenado sigue siendo `cfdi`. Los importes provisionales se identifican como referencia, y no se calcula IVA ni un total de contratación. La declaración anual permanece como servicio independiente.

La calculadora se destaca visualmente con borgoña, dorado y verde petróleo. Su tarjeta describe la estimación preliminar, el desglose, la tabla de ISR, el PDF y la validación profesional opcional incluida. Indica expresamente que no prepara ni presenta la declaración anual ante el SAT. El botón «Contratar» de cada publicación de precio fijo está deshabilitado y acompañado por «Contratación disponible próximamente»; la calculadora sigue cerrada.

Los paquetes aparecen en dos columnas en escritorio y una en móvil. Su desglose muestra las etiquetas y frecuencias almacenadas. El paquete de cotización tiene un enlace funcional a WhatsApp con un mensaje que incluye el nombre vigente de la publicación; no se creó un sistema de cotizaciones. Se informa que los servicios profesionales se atenderán con el contador por WhatsApp después de confirmar el pago. El menú del cliente mantiene el enlace `/#servicios`, y la landing conserva «Mi panel» para volver según rol sin cerrar sesión.

## Discrepancias pendientes desde Sprint 1

| Código | Corrección en 4C |
| --- | --- |
| S4-01 | El aviso general de precios provisionales tiene contenido visible; las tarjetas también identifican cada importe provisional. |
| S4-02 | Hero e imagen arquitectónica muestran «Imagen ilustrativa provisional». Las imágenes no se sustituyeron. |
| S4-03 | Cuando no hay publicaciones activas se muestra un mensaje explicativo; no se usa ninguna entrada de `config/landing.php`. |

Las pruebas antiguas de `LandingPageTest` asumían ocho entradas estáticas y ausencia de consultas de base de datos. Se sustituyeron por pruebas de comportamiento dinámico en SQLite aislado. `PublicPanelNavigationTest` también crea la tabla `services` en su base de prueba. Los documentos históricos del Sprint 1 y del cierre del Sprint 3 permanecen como registro de las fallas conocidas en ese momento.

## Pruebas y evidencia

`LandingPageTest` comprueba una consulta al catálogo, once publicaciones activas organizadas, cambios administrativos visibles, exclusión de inactivos, ausencia de respaldo estático, desglose, cotización, contratación deshabilitada, estado vacío, contenido institucional y navegación de visitante, cliente y administrador. La prueba de sesión confirma el regreso a cada panel sin volver a iniciar sesión. `LandingVisualPreviewTest` genera HTML con SQLite en memoria.

Chrome verificó la landing a **320, 390, 768 y 1440 px**: sin desbordamiento horizontal, ocho tarjetas individuales, dos paquetes, cotización por el WhatsApp oficial, diez botones de contratación deshabilitados, paquetes en dos columnas en escritorio y una en móvil, y menú móvil presente. Evidencias privadas: [320 px](../storage/app/private/previews/landing/catalog-320.png), [390 px](../storage/app/private/previews/landing/catalog-390.png), [768 px](../storage/app/private/previews/landing/catalog-768.png) y [1440 px](../storage/app/private/previews/landing/catalog-1440.png).

Vistas móviles enfocadas: [encabezado a 320 px](../storage/app/private/previews/landing/catalog-top-320.png) y [paquetes a 390 px](../storage/app/private/previews/landing/catalog-packages-390.png). La suite general terminó con **569 pruebas PHP aprobadas y 6,755 aserciones**; las **56 pruebas JavaScript** aprobaron, así como Vite, Pint y la comprobación Chrome. Las tres fallas históricas de `LandingPageTest` quedaron resueltas dentro del comportamiento dinámico.

Las pruebas PHP usan exclusivamente SQLite en memoria. Durante la implementación inicial no se ejecutaron migraciones, seeders ni escrituras en `wbalance_db`; la actualización posterior autorizada de `tax_display` se documenta más abajo. No se implementaron contratos, pagos, validaciones profesionales, acceso a la calculadora ni la Etapa 4D.

## Archivos de la etapa

- `app/Http/Controllers/LandingController.php`, `routes/web.php`.
- `app/Models/Service.php` (solo texto visible de la unidad CFDI).
- `resources/views/welcome.blade.php`, componentes `resources/views/components/landing/{service-card,catalog-price,catalog-action,package-card}.blade.php` y `resources/css/landing.css`.
- `resources/views/admin/services/form.blade.php` (misma etiqueta visible CFDI).
- `tests/Feature/{LandingPageTest,LandingVisualPreviewTest,PublicPanelNavigationTest,AdminServiceCatalogTest,ExampleTest}.php`.
- `tools/landing-preview/check.mjs`, este informe y la referencia en `docs/landing-page.md`.

## Ajustes de presentación aprobados después de 4C

El contador confirmó que **todos los precios base fijos son más IVA**. La etiqueta visible del precio ahora termina en `+ IVA` para calculadora, ocho servicios contables y Paquete Básico, sin alterar el importe base ni calcular un total con impuesto. El Paquete Intermedio sigue mostrando «Cotización personalizada». Los nueve servicios individuales conservan su aviso de precio provisional. El formulario administrativo asigna `plus_iva` a futuras altas o ediciones de precio fijo y el seeder aislado usa ese valor inicial; **no se ejecutó el seeder sobre MySQL**.

Los ocho servicios contables individuales se presentan una sola vez en un carrusel manual con tres tarjetas visibles a partir de 1024 px, dos entre 640 y 1023 px y una hasta 639 px. Se puede navegar con flechas, indicadores, teclado y gesto horizontal. No hay reproducción automática. Si todos los servicios caben, se ocultan los controles. La calculadora y los paquetes permanecen fuera del carrusel; los paquetes conservan dos columnas en escritorio y una en móvil.

### Actualización autorizada de `tax_display` en MySQL (21 de diciembre de 2026)

La consulta previa confirmó la conexión efectiva a `mysql/wbalance_db` y los nueve pares ID/código, todos con `price_type = fixed` y `tax_display = pending`: `tax_calculator` (1), `annual_return` (2), `fiscal_advice` (3), `periodic_taxes` (4), `sat_procedures` (5), `electronic_invoicing` (6), `basic_payroll` (7), `basic_accounting` (8) y `financial_analysis` (9). El Paquete Básico (10) ya tenía `plus_iva`; el Paquete Intermedio (11) era cotización y conservaba `pending`.

Antes de escribir se creó un respaldo lógico **completo, privado y persistente** en `storage/app/private/backups/catalog-tax-4c/20261221-175450-a89f26/wbalance_db.sql` (41,365 bytes). SHA-256: `afffe2d3a38bd8f7e2ac03bf0a014a0a7c0775afa6d47d2e4978772aebf3de7d`, comprobado antes y después de la operación con `Get-FileHash`. El manifiesto privado está en el mismo directorio. El respaldo se produjo con `mysqldump --single-transaction`, incluyendo rutinas, disparadores y eventos; no contiene instrucciones para seleccionar o crear la base de origen.

El procedimiento `tools/catalog-deploy/update-tax-display.php` revalidó el catálogo tras el respaldo y ejecutó **una sola sentencia UPDATE dentro de una transacción**, condicionada por los nueve pares ID/código, tipo fijo y valor previo `pending`. Afectó exactamente **nueve filas**. Antes del `COMMIT`, la comparación de las once filas completas confirmó que solo cambió `tax_display`; el inventario de las otras tablas conservó sus conteos y huellas. La lectura posterior confirmó **diez publicaciones fijas con `plus_iva`**, Paquete Básico intacto e Intermedio como cotización con `pending`. Los precios base, descripciones, estados, demás atributos y otras tablas permanecieron sin cambios. No se ejecutaron `CatalogSeeder`, migraciones ni cálculos de IVA.

Las pruebas aisladas posteriores verificaron diez etiquetas `+ IVA` en el catálogo público y diez en el listado administrativo: **17 pruebas PHP aprobadas, 294 aserciones**. Pint aprobó y la huella del respaldo volvió a coincidir. La auditoría de solo lectura `tools/landing-preview/audit-tax-display.php` confirmó los valores finales en MySQL. Los únicos archivos modificados para esta operación fueron `tools/catalog-deploy/update-tax-display.php`, `tests/Feature/LandingPageTest.php`, `tests/Feature/AdminServiceCatalogTest.php` y este documento; el respaldo y el manifiesto son archivos privados. La Etapa 4D sigue pendiente de aprobación.

### Evidencia de comprobación

La prueba Chrome aislada usa datos de SQLite y verificó en **320, 390, 768 y 1440 px**: ocho tarjetas disponibles, 1/1/2/3 tarjetas visibles respectivamente, 10 precios fijos con `+ IVA`, dos paquetes, cotización por WhatsApp, ausencia de desbordamiento horizontal, flechas, indicadores, navegación por teclado y avance mediante gesto táctil a 390 px. Con dos servicios activos, los controles desaparecen en escritorio y permanecen en móvil; con uno, desaparecen en móvil. Los botones de contratación continúan deshabilitados.

Capturas privadas del carrusel: [320 px](../storage/app/private/previews/landing/catalog-carousel-320.png), [390 px](../storage/app/private/previews/landing/catalog-carousel-390.png), [768 px](../storage/app/private/previews/landing/catalog-carousel-768.png) y [1440 px](../storage/app/private/previews/landing/catalog-carousel-1440.png). Las capturas completas `catalog-{320,390,768,1440}.png` del mismo directorio muestran la calculadora destacada y los paquetes fuera del carrusel.

La suite de PHP se ejecutó con el PHP 8.3 de Laragon, que incluye GD para las pruebas PDF: **569 pruebas aprobadas y 6,766 aserciones**. Las **56 pruebas JavaScript** aprobaron; también aprobaron Vite, Pint y Chrome. El PHP 8.2 de XAMPP no tiene GD y produjo cinco fallas de entorno en pruebas PDF en una ejecución preliminar; no se alteró el generador ni el motor fiscal. La segunda consulta de solo lectura a `wbalance_db`, realizada antes de la actualización autorizada, confirmó que los once registros e importes base seguían iguales al terminar los ajustes visuales.

Archivos de este ajuste: `app/Models/Service.php`, `app/Http/Requests/Admin/ServiceCatalogRequest.php`, `database/seeders/CatalogSeeder.php`, `resources/views/{welcome.blade.php,components/landing/catalog-price.blade.php,admin/services/show.blade.php}`, `resources/css/landing.css`, `resources/js/landing.js`, `tests/Feature/{AdminServiceCatalogTest,LandingPageTest,LandingVisualPreviewTest}.php`, `tools/landing-preview/{check.mjs,audit-tax-display.php}` y este documento.
