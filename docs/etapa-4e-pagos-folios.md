# Sprint 4 · Etapa 4E: revisión manual de pagos y folios

## Alcance implementado

El administrador dispone de `/administrador/pagos` con indicadores basados en contrataciones reales por revisar, confirmadas y rechazadas. El listado muestra cliente, servicio, referencia, precio base, IVA, total, fecha de envío y estado; permite buscar y filtrar. El detalle reutiliza la instantánea de la contratación, muestra concepto de pago, comprobante vigente, historial y botones para volver al listado. La vista previa y descarga leen el disco privado mediante rutas con autenticación, correo verificado y rol administrador. La ruta de Contrataciones conserva el seguimiento general; las decisiones se realizan en Pagos.

La confirmación requiere que el administrador marque explícitamente que verificó el abono bancario. Un modal presenta cliente, concepto, referencia e importe. El servidor exige el intento vigente, estado `pending_review` y comprobante pendiente. Una transacción bloquea la contratación y el intento antes de registrar el administrador y la fecha, marcar el intento como confirmado y generar un único folio `WB-P-AAAA-ULID` protegido por índice único. El modelo impide alterar las condiciones económicas y un folio ya asignado. No se confirma ningún pago automáticamente.

El rechazo requiere un motivo de 10 a 1000 caracteres, conserva el archivo privado y registra administrador y fecha. El cliente ve el motivo y puede adjuntar un nuevo comprobante; el intento anterior no se borra. El nuevo envío vuelve a `pending_review` y únicamente ese intento puede revisarse. Las acciones repetidas o con un intento anterior reciben conflicto HTTP 409.

El concepto se genera al contratar a partir del nombre y apellidos autenticados y el nombre breve de la instantánea del servicio. Se guarda en la contratación y se muestra con botón de copia junto a los datos bancarios; si el banco limita su longitud, se indica utilizar la referencia interna única. No se piden RFC ni otros datos fiscales. Para servicios profesionales confirmados, Mis servicios muestra folio, importe, fecha, el mensaje aprobado y el enlace al WhatsApp oficial `999 239 3507` con servicio y folio. Para el Paquete Básico se registran activación y vencimiento 30 días después, según la duración contratada, sin renovaciones automáticas. Confirmar la calculadora solo guarda la fecha; sus rutas siguen cerradas.

## Esquema preparado

La migración **pendiente de autorización para MySQL** `2026_12_22_000001_add_payment_reviews_to_service_contracts.php` añade a `service_contracts` el concepto de pago, folio único, administrador y fecha de confirmación, activación y vencimiento. Crea `payment_receipts` con número de intento único por contratación, ruta privada única, metadatos, fecha de envío, estado de revisión, administrador, fecha y motivo. Las relaciones restringen el borrado. Al migrar contratos existentes, genera el concepto a partir de su usuario y nombre contratado e incorpora el comprobante actual como intento 1 sin mover ni borrar el archivo. La migración rechaza una reversión que eliminaría historial o folios.

En `wbalance_db` **no se ejecutó esta migración**: `artisan migrate:status` la muestra como `Pending`, mientras `service_contracts` permanece en el lote 8. La pantalla Pagos informa que está pendiente si falta `payment_receipts`. Se comprobaron `WBALANCE_CONTRACTING_ENABLED=false`, `WBALANCE_PRICES_APPROVED=false`, `WBALANCE_BANK_VERIFIED=false` y `WBALANCE_COMMERCE_LOCAL_DEMO_ENABLED=false` en el `.env` local. La calculadora, temporizadores, consumo de cálculos, validación profesional y Etapa 4F siguen sin implementarse.

## Demostración aislada y evidencias

La demostración existente se inicia con `php tools/commerce-demo/console.php --port=8078`. Utiliza únicamente SQLite en un directorio temporal, dos cuentas verificadas ficticias, banco ficticio y almacenamiento privado aislado; no lee `.env` ni conecta a MySQL. En la versión actual aplica la nueva migración solo a ese SQLite, preservando contratos de demostración anteriores. El recorrido probado fue: contratar el Paquete Básico, adjuntar un PNG ficticio, rechazarlo con motivo, ver el motivo como cliente, enviar un segundo PNG, confirmar manualmente con casilla de abono verificado, consultar el folio e historial y abrir el enlace de WhatsApp. Los indicadores proceden de los registros de la demo, no de cifras inventadas.

Capturas privadas: [listado de pagos 1440 px](../storage/app/private/previews/commerce/payments-desktop-1440.png), [revisión de pago 1440 px](../storage/app/private/previews/commerce/payment-review-desktop-1440.png), [modal de rechazo](../storage/app/private/previews/commerce/payment-reject-modal.png), [motivo para el cliente](../storage/app/private/previews/commerce/client-rejected.png), [segundo comprobante](../storage/app/private/previews/commerce/client-resubmitted.png), [modal de confirmación](../storage/app/private/previews/commerce/payment-confirm-modal.png), [pago confirmado](../storage/app/private/previews/commerce/payment-confirmed.png) y [cliente con folio](../storage/app/private/previews/commerce/client-payment-confirmed.png). El PNG de prueba contiene la leyenda «COMPROBANTE DEMO · NO REALIZAR PAGOS».

## Pruebas

`ServiceContractTest` cubre roles, correo verificado, CSRF, validaciones, precio e instantánea, concepto, rechazo, reenvío, historial, autorización de archivos, intento vigente, confirmación única, rechazo de importes y folios falsificados, Paquete Básico, vista previa de PDF y bloqueo de la calculadora. `PaymentMigrationTest` aplica 4D y 4E exclusivamente en SQLite `:memory:` y comprueba que un comprobante anterior se incorpora al historial con archivo y metadatos preservados. Las pruebas específicas terminaron con **15 pruebas y 241 aserciones aprobadas**. La suite general de PHP 8.3 de Laragon terminó con **584 pruebas y 7 029 aserciones aprobadas**; la última ampliación de aserciones de PDF se volvió a comprobar en la ejecución específica posterior. Chrome recorrió la demo a 320, 375, 768 y 1440 px sin desbordamiento horizontal en resumen y Pagos. La compilación Vite completó sin errores. La sintaxis PHP y JavaScript de los archivos nuevos también pasó.

Durante la primera ejecución general se detectó que una prueba de migración cargaba el modelo antes de añadir columnas nuevas y Laravel conservaba la lista de columnas asignables en memoria. Los modelos de contratación y comprobante ahora declaran los campos permitidos explícitamente. Se repitieron juntas las pruebas afectadas y luego la suite general completa; ambas aprobaron.

## Procedimiento pendiente para MySQL

1. Obtener autorización expresa para aplicar **solo** `2026_12_22_000001_add_payment_reviews_to_service_contracts.php` a `wbalance_db`.
2. Confirmar la conexión efectiva y que la migración está pendiente; comprobar la estructura y los conteos actuales, incluidos contratos y comprobantes previos.
3. Crear respaldo lógico completo, privado y persistente; verificar SHA-256 y restaurarlo en una base temporal aislada. Registrar conteos y huellas de datos y estructura antes del cambio.
4. Aplicar únicamente `php artisan migrate --path=database/migrations/2026_12_22_000001_add_payment_reviews_to_service_contracts.php --force`. No ejecutar `migrate:fresh`, rollback ni seeders.
5. Verificar columnas, índices únicos, claves foráneas y que cada contrato con comprobante anterior tenga exactamente su intento histórico correspondiente. Comparar las filas y relaciones previas; confirmar que no se perdió ni movió ningún archivo.
6. Mantener desactivadas las banderas de pagos reales y el acceso a la calculadora. Ante cualquier discrepancia, detener el procedimiento y comunicarla antes de cambios adicionales.

## Archivos principales

`app/Http/Controllers/Admin/PaymentController.php`, `app/Http/Controllers/Client/ServiceContractController.php`, `app/Models/{ServiceContract,PaymentReceipt}.php`, `app/Services/PaymentConcept.php`, la migración indicada, `routes/web.php`, `resources/views/admin/payments/`, `resources/views/client/contracts/`, `resources/css/contracts.css`, `resources/js/payments.js`, `tools/commerce-demo/{Runtime.php,check.mjs}` y `tests/Feature/{ServiceContractTest,PaymentMigrationTest}.php`.
