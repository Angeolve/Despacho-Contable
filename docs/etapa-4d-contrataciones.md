# Sprint 4 · Etapa 4D: contrataciones y comprobantes

## Estado de la migración MySQL (22 de diciembre de 2026)

Con autorización expresa del usuario, se confirmó la conexión efectiva `mysql/wbalance_db`: 13 migraciones aplicadas y únicamente `2026_12_21_000002_create_service_contracts_table.php` pendiente. Antes del cambio se creó el respaldo completo y privado `storage/app/private/backups/commerce-4d/20261222-032148-860d2d/wbalance_db.sql` (42 579 bytes; SHA-256 `f036f0ef43bc5ea832919d481bc0d15955eeaf9d7f2be62d28a2d03e1101a9a2`). La restauración aislada en `wbalance_contract_restore_20261222032148_bd5745` coincidió con el inventario anterior en datos, columnas, índices, cinco relaciones y objetos de base. El manifiesto privado está junto al respaldo.

Se ejecutó **únicamente** `php artisan migrate --path=database/migrations/2026_12_21_000002_create_service_contracts_table.php --force` y Laravel informó `DONE`. La primera verificación posterior se detuvo porque una consulta de `tools/commerce-deploy/verify.php` usaba `REFERENCED_TABLE_NAME` sin calificar en una unión de `information_schema`; MySQL respondió `1052 Column 'REFERENCED_TABLE_NAME' in field list is ambiguous`. Se informó la incidencia antes de cualquier operación adicional. El usuario autorizó reanudar solo la verificación; la consulta se corrigió con los alias `k` y `rc`. No se volvió a ejecutar la migración, ni se ejecutaron rollback, restauraciones o seeders. No se transfirieron datos de la demo SQLite.

La verificación reanudada fue exclusivamente de lectura sobre `wbalance_db`. `migrate:status` confirmó la migración como **Ran, lote 8**. La base pasó de 15 a 16 tablas; las 15 anteriores conservaron conteos, huellas SHA-256 de filas, columnas, índices y cinco relaciones preexistentes. `service_contracts` existe con **20 columnas** y los tipos esperados, tres restricciones únicas (clave primaria, referencia interna y pareja cliente/clave de confirmación), índices para historial y revisión, dos claves foráneas con borrado `RESTRICT` hacia `users` y `services`, y **cero registros**. El SHA-256 del respaldo se volvió a comprobar sin cambios. El resultado legible por máquina está en `storage/app/private/backups/commerce-4d/20261222-032148-860d2d/verification.json`. Las pruebas de contratación se ejecutaron únicamente con SQLite `:memory:`: **10 pruebas, 125 aserciones aprobadas**.

## Alcance implementado

Se preparó la contratación de **una publicación activa de precio fijo por operación**, sin carrito. El cliente verificado revisa nombre, descripción, modalidad, desglose, precio base, IVA del 16 % y total antes de confirmar. El servidor calcula los importes en centavos enteros y guarda una instantánea del servicio, del precio y de la configuración bancaria. Si cambian el precio o las condiciones entre el resumen y la confirmación, se solicita revisar el resumen actualizado. Un token de confirmación de un solo contexto, asociado al cliente y con clave única en la base, evita contratos duplicados por doble clic o reenvío. Las publicaciones inactivas y las de cotización personalizada no se pueden contratar por esta ruta.

La referencia `WB-` seguida de un ULID identifica la contratación pendiente; **no es el folio definitivo**. Los estados implementados son `pending_payment`, `pending_review` y `cancelled`. El cliente puede cancelar solo antes de adjuntar un comprobante. El envío de un comprobante cambia el estado a pendiente de revisión y nunca confirma el pago. La calculadora fiscal sigue cerrada; contratarla no habilita sus rutas.

El comprobante se valida en Laravel por extensión, MIME, tamaño máximo de 5 MiB y estructura básica del contenido (imagen legible o encabezado y cierre PDF). Se guarda en el disco privado `payment_receipts`, sin URL pública. La descarga requiere ser propietario o administrador autenticado, con correo verificado y rol correspondiente. El panel administrativo ofrece búsqueda por referencia, cliente o servicio y filtro por estado, detalle y descarga; no incluye aprobación ni rechazo.

Las vistas reutilizan los paneles y la navegación existentes. Hay confirmaciones personalizadas, vista previa y opción de retirar el archivo antes de enviarlo, botones para copiar cuenta, CLABE, total exacto y referencia, y enlaces de regreso al catálogo e historial.

## Protección comercial y configuración bancaria

El acceso está **desactivado por defecto**. La operación comercial exige `WBALANCE_CONTRACTING_ENABLED=true`, `WBALANCE_PRICES_APPROVED=true`, `WBALANCE_BANK_VERIFIED=true` y una configuración bancaria completa con CLABE válida. Estas banderas no se han activado. La excepción de demostración exige entorno `local`, `WBALANCE_COMMERCE_LOCAL_DEMO_ENABLED=true` y el ID exacto del cliente de prueba. No depende de parámetros de URL. Las rutas mantienen `auth`, `auth.session`, `verified`, `role:cliente` o `role:administrador` y CSRF.

En `.env` local privado quedaron preparados `WBALANCE_BANK_NAME=Banorte` y el beneficiario confirmado. Los campos `WBALANCE_BANK_ACCOUNT` y `WBALANCE_BANK_CLABE` permanecen sin datos definitivos; las tres banderas comerciales y la bandera de demostración están en `false`. No se incorporaron datos bancarios reales al repositorio, pruebas ni archivos de ejemplo. El entorno de demostración inyecta exclusivamente banco, beneficiario, cuenta y CLABE ficticios.

## Tabla y migración autorizada

La migración `2026_12_21_000002_create_service_contracts_table.php` crea `service_contracts` con relaciones restrictivas a `users` y `services`, referencia única, clave de confirmación única por cliente, instantáneas JSON/cifradas, importes `DECIMAL(14,2)`, tasa `DECIMAL(5,4)`, estado, metadatos del comprobante y fechas. Incluye índices para historial y revisión administrativa. La reversión rechaza eliminar una tabla con contratos existentes.

La migración fue autorizada y se aplicó tras respaldo y restauración de prueba. La verificación posterior quedó completada tras la corrección documentada al inicio. La contratación permanece bloqueada hasta aprobar precios y cuenta bancaria. No ejecutar `migrate:fresh`, rollback ni el seeder.

## Archivos de la etapa

La lógica se encuentra en `app/Http/Controllers/Client/ServiceContractController.php`, `app/Http/Controllers/Admin/ServiceContractController.php`, `app/Models/ServiceContract.php`, `app/Services/{CommerceGate,ContractPricing}.php` y `app/Support/ContractIntendedRedirect.php`. La persistencia y configuración están en la migración indicada, `config/commerce.php` y `config/filesystems.php`. Las rutas se añadieron a `routes/web.php`. Las pantallas y el modal están en `resources/views/{client,admin}/contracts/` y `resources/views/components/contracts/`; el estilo y comportamiento están en `resources/css/contracts.css` y `resources/js/contracts.js`, compilados por `vite.config.js`. Se ajustaron solo los enlaces y mensajes necesarios en la landing y los paneles existentes. La demo vive en `tools/commerce-demo/`; las pruebas automatizadas en `tests/Feature/ServiceContractTest.php`.

## Demostración aislada

Con `npm run build` completado, iniciar desde la raíz del proyecto:

```powershell
php tools/commerce-demo/console.php --port=8078
```

El lanzador imprime una URL y credenciales **generadas para dos cuentas ficticias**. La demo solo acepta conexiones a `127.0.0.1`, usa un archivo SQLite en el directorio temporal, sustituye la lista de conexiones por una única conexión SQLite y no lee `.env`. Incluye un cliente y un administrador verificados, once publicaciones de prueba y un disco de comprobantes en el mismo directorio temporal. Su banner advierte que no se transfiera dinero. Se detiene con Ctrl+C. Los datos se conservan entre arranques para revisar el historial; se pueden eliminar manualmente después de detenerla.

Recorrido: iniciar sesión como cliente, abrir el catálogo, elegir Paquete Básico u otro precio fijo, confirmar el resumen, consultar la referencia y los botones de copia, adjuntar un archivo de prueba, revisar Mis servicios; después iniciar sesión como administrador para consultar el listado y descargar el comprobante. No utilizar comprobantes reales.

## Pruebas y evidencia

La prueba nueva `ServiceContractTest` usa SQLite en memoria y datos bancarios ficticios. Cubre autorización por rol/correo, puerta comercial, precio y condiciones cambiantes, instantánea, idempotencia, precio con centavos, publicación inactiva/cotización, carga privada, lectura por propietario/administrador, cancelación, CSRF, redirección de login limitada, filtros y la permanencia del bloqueo de la calculadora. **10 pruebas, 125 aserciones: aprobadas** en la última ejecución específica.

Chrome recorrió el flujo real de la demo a 320, 375, 768 y 1440 px. El resumen mostró $1,000.00 base, $160.00 de IVA y $1,160.00 total para el Paquete Básico, sin desbordamiento horizontal. También se comprobó el cierre del modal con Escape sin contratar, la confirmación posterior, el historial, la selección, retirada y nueva selección de PNG, el envío, el cambio a pendiente de revisión y el listado administrativo. Capturas privadas: [resumen 320 px](../storage/app/private/previews/commerce/summary-320.png), [resumen 1440 px](../storage/app/private/previews/commerce/summary-1440.png), [modal](../storage/app/private/previews/commerce/confirm-modal.png), [detalle móvil](../storage/app/private/previews/commerce/contract-mobile-320.png), [pendiente de pago](../storage/app/private/previews/commerce/contract-pending-payment.png), [vista previa del archivo](../storage/app/private/previews/commerce/receipt-preview.png), [pendiente de revisión](../storage/app/private/previews/commerce/contract-pending-review.png), [Mis servicios](../storage/app/private/previews/commerce/my-services.png) y [administración](../storage/app/private/previews/commerce/admin-contracts.png).

La compilación Vite y la comprobación de estilo de los archivos nuevos aprobaron. Las **56 pruebas JavaScript** existentes aprobaron. La suite general con PHP 8.3 de Laragon, GD y SQLite terminó con **578 pruebas y 6,899 aserciones aprobadas**, sin fallas. Después se añadió la prueba específica del bloqueo de la calculadora y se ejecutó la clase completa con el resultado indicado arriba. Una primera ejecución con el PHP 8.2 de XAMPP produjo cinco fallas de pruebas de PDF fiscal porque ese ejecutable no tiene GD; no se reprodujeron con el PHP 8.3 configurado para el proyecto. Salidas privadas: `storage/app/private/commerce-php-tests.txt` y `storage/app/private/commerce-php83-tests.txt`.

## Ajuste visual de la carga del comprobante

Tras la revisión funcional de la Etapa 4D, se sustituyó la presentación del selector nativo por un área visible con borde discontinuo dorado, icono centrado y botón borgoña **Adjuntar archivo**. En escritorio admite arrastrar y soltar; en celular abre el selector habitual. La selección muestra nombre, tamaño y vista previa para JPG/PNG, o una indicación de documento PDF. Se puede cambiar o retirar antes de confirmar el envío. Los errores de formato y tamaño se muestran junto al área de carga; la validación obligatoria de Laravel (`extensions`, `mimetypes` y máximo de 5 MB) permanece intacta.

La comprobación en la demo local aislada aprobó selección, arrastre de PDF, rechazo de TXT y de un PNG superior a 5 MB, cambio, retirada, nueva selección y envío con estado **Pendiente de revisión**. Chrome comprobó ausencia de desbordamiento a 320 px y el flujo a 320, 375, 768 y 1440 px. Capturas privadas: [carga en escritorio](../storage/app/private/previews/commerce/receipt-upload-desktop.png), [carga en celular](../storage/app/private/previews/commerce/receipt-upload-mobile.png) y [archivo seleccionado](../storage/app/private/previews/commerce/receipt-preview.png). La compilación Vite aprobó y `ServiceContractTest` terminó con **10 pruebas y 125 aserciones aprobadas**. No se modificaron reglas de contratación, MySQL, migraciones ni el motor fiscal. La Etapa 4E sigue pendiente de autorización.

## Pendientes

- Confirmar la cuenta y CLABE con el contador, aprobar los precios comerciales y habilitar las banderas solo entonces.
- Implementar en una etapa posterior la revisión administrativa del pago, folio definitivo, autorización comercial y eventual acceso a la calculadora.
- No se implementaron cotizaciones internas, pasarela de pago, validación profesional ni Etapa 4E.
