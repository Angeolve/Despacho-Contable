# Sprint 4 · Etapa 4B: catálogo administrativo

## Alcance implementado

El apartado `/administrador/servicios` permite listar, buscar por nombre, filtrar por tipo y estado, ver el detalle, crear, editar, activar y desactivar publicaciones. Se usa una sola tabla `services` para servicios individuales y paquetes. No existe una ruta de eliminación permanente. Los formularios muestran los campos de precio fijo y desglose de paquete solo cuando corresponden; Laravel valida de nuevo todos los datos. Las rutas conservan autenticación, sesión, correo verificado, rol administrador y CSRF.

La migración y la carga inicial se aplicaron a `wbalance_db` tras la autorización expresa del usuario. La ejecución, el respaldo restaurado y las verificaciones se registran en [el informe de despliegue](etapa-4b-verificacion-mysql.md). La vista «Instalación pendiente» permanece como protección para otros entornos sin la tabla.

### Diseño de la tabla

`services`: `id`, `code` único e inmutable, `name`, `name_key` único para duplicados sin diferencias de mayúsculas, espacios o acentos, `description`, `publication_type`, `attention_mode`, `price_type`, `base_price` decimal nullable, `price_unit`, `tax_display`, `price_provisional`, `included_services` JSON nullable, `duration_days` nullable, `is_active`, `created_at`, `updated_at`. Índice adicional por tipo y estado. El código de la calculadora es `tax_calculator`; su nombre y precio pueden editarse sin cambiarlo. Solo ese código puede usar la modalidad automatizada.

Los paquetes guardan en JSON una lista ordenada de `{code, label, cadence}`. El administrador puede seleccionar servicios individuales y editar su nombre visible y frecuencia. El servidor comprueba que las referencias sean válidas y evita convertir en paquete un servicio utilizado en otro paquete. Para futuras contrataciones se deberá guardar una instantánea separada de código, nombre, descripción, precio base, unidad, impuestos aplicables y desglose aceptados; la consulta histórica no deberá depender de la versión actual de `services`. Esta instantánea **no se implementó en 4B**.

### Carga inicial

`CatalogSeeder` incorpora los **nueve servicios individuales y dos paquetes acordados**. Los precios individuales son provisionales y editables. La calculadora inicia en $500 MXN por servicio y es la única publicación automatizada. La declaración anual inicia en $900 MXN por servicio y es independiente. Facturación inicia en $150 MXN por CFDI. El Paquete Básico inicia en $1,000 MXN mensual más IVA, con duración propuesta de 30 días y cinco componentes. El Paquete Intermedio inicia como cotización personalizada, sin precio base ni duración, con siete componentes. No se calcula aquí el IVA ni el importe final de una contratación.

La carga es explícita y transaccional. Si el código ya existe, **no actualiza** ese registro; por ello, ejecutarla de nuevo no duplica publicaciones ni sobrescribe cambios del administrador. Si un nombre inicial pertenece ya a otro código, se detiene y revierte la operación para que se resuelva la colisión.

### Diferencias con la landing

`config/landing.php` sigue estático e intacto. Contiene ocho entradas con precios provisionales de $500. La Etapa 4B agrega la declaración anual y define el análisis financiero como servicio individual; también precisa nombres, alcances y precios de asesoría, impuestos periódicos, trámites, facturación, nómina y contabilidad. Las descripciones del catálogo conservan el sentido de los textos aprobados y añaden los detalles autorizados para 4B. La landing no consulta `services`.

## Pruebas y evidencias

### Ajustes visuales aprobados después de la carga inicial

La vista de detalle ahora presenta «Volver al catálogo» junto a «Editar publicación», con flecha hacia la izquierda y borde borgoña. Se alinearon iconos, textos y acciones del listado con medidas uniformes. Activar y desactivar usan un modal compartido entre listado y detalle, con estilo borgoña o verde petróleo según la acción. El modal devuelve el foco al origen al cancelar, permite cerrar con Escape, mantiene la navegación Tab dentro de sus botones y solo envía el formulario después de Confirmar. Las rutas, CSRF y reglas de negocio no cambiaron.

La comprobación adicional incluyó pruebas JavaScript de cancelación, confirmación, Escape y Tab; la prueba PHP del catálogo; compilación Vite y Chrome a 1440 y 390 px. Las capturas de [detalle móvil](../storage/app/private/previews/admin/catalog-package-390.png), [modal móvil](../storage/app/private/previews/admin/catalog-package-modal-390.png) y [listado de escritorio](../storage/app/private/previews/admin/catalog-list-1440.png) se conservaron en almacenamiento privado. Estas pruebas se ejecutaron con SQLite aislado y no escribieron en MySQL.

Una comparación de solo lectura contra la huella registrada al cargar el catálogo detectó cambios posteriores en las sesiones y en dos publicaciones (`basic_payroll` y `fiscal_advice`); ambas conservan su fecha original de creación y tienen una fecha posterior de actualización. Las otras tablas previas, las cinco relaciones y el total de 11 servicios permanecen iguales. No se revirtió ni sobrescribió ninguno de esos cambios, ni se atribuye su origen a estas pruebas visuales.

Pruebas con SQLite aislado: migración, carga inicial, segunda carga sin duplicados ni sobrescrituras, búsqueda, filtros, detalle, creación, edición, precio con símbolo y centavos, rechazo de duplicados e importes inválidos, desglose de paquetes, duración, activación idempotente, código inmutable, límites de modalidad, autenticación, verificación, rol y CSRF. La regresión de cliente y autenticación se ejecutó sin MySQL. JavaScript comprobó campos condicionales y confirmación del cambio de estado. Vite y Pint verificaron los recursos y PHP.

Chrome con HTML generado desde SQLite ficticio: listado, detalle del Paquete Básico y edición a 1440 y 390 px, sin desbordamiento horizontal; la barra móvil permanece fija. Capturas privadas: [listado escritorio](../storage/app/private/previews/admin/catalog-list-1440.png), [listado móvil](../storage/app/private/previews/admin/catalog-list-390.png), [paquete móvil](../storage/app/private/previews/admin/catalog-package-390.png) y [formulario móvil](../storage/app/private/previews/admin/catalog-form-390.png). Los datos de estas capturas son ficticios o del catálogo aprobado; no proceden de MySQL.

Resultado final: **130 pruebas PHP aprobadas (1,696 aserciones)** en catálogo, panel administrativo, panel del cliente, autenticación y vista aislada; **55 pruebas JavaScript aprobadas**. Vite y Pint aprobaron sus comprobaciones. Las tres fallas preexistentes de `LandingPageTest` siguen documentadas en [el cierre del Sprint 3](cierre-sprint-3.md); no se modificó esa página.

## Procedimiento aplicado a `wbalance_db`

Este procedimiento se ejecutó después de la autorización expresa del usuario. Se confirmó la conexión efectiva, se registraron conteos y huellas, se generó un respaldo completo privado y se comprobó su restauración en una base aislada antes de la migración. El detalle verificable está en [el informe de despliegue](etapa-4b-verificacion-mysql.md).

Tras validar ese respaldo, ejecutar **solo**:

```powershell
& 'D:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe' artisan migrate --path=database/migrations/2026_12_21_000001_create_services_table.php
& 'D:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe' artisan db:seed --class=CatalogSeeder
```

Se comprobó después la existencia de `services`, los 11 códigos únicos (9 individuales y 2 paquetes), el único automatizado (`tax_calculator`), precios y desglose de ambos paquetes, y las huellas de los registros previos. Se ejecutó nuevamente solo `CatalogSeeder` para verificar idempotencia: la huella de `services` no cambió. No se ejecutaron `migrate:fresh`, `rollback` ni borrados.

## Funcionalidades posteriores

Quedan pendientes contrataciones individuales y mensual del Paquete Básico, cotización externa del Intermedio por WhatsApp, un pago/comprobante/folio por contratación, confirmación manual del pago, autorización comercial, consulta de clientes que contrataron, documentos de validación y la instantánea histórica de las condiciones aceptadas. La atención profesional se hará externamente por WhatsApp. No se implementan renovaciones automáticas, integración con SAT ni almacenamiento de credenciales fiscales.

La calculadora permanece cerrada para clientes. Sus reglas futuras son 12 horas desde confirmación del pago, un cálculo por contratación, aviso una hora antes del vencimiento, validación opcional incluida sin segundo pago, propuesta de 24 horas para solicitarla, atención profesional en 48 horas y conservación del PDF preliminar tras el vencimiento. Los criterios fiscales y la presentación de declaraciones siguen sujetos a revisión y trabajo externo del contador. No se inicia la Etapa 4C.
