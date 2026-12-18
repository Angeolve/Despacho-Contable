# W&A Balance — Etapa 3D: pruebas finales del Sprint 3

**Estado al 17 de diciembre de 2026:** revisión técnica ejecutada en SQLite aislado; integración de rutas de la aplicación principal preparada y apagada por defecto. La prueba manual con una cuenta registrada en wbalance.test y MySQL queda pendiente hasta que se autorice la migración. No se declara cerrado el Sprint 3.

**Actualización al 18 de diciembre de 2026:** el usuario autorizó la migración y la prueba desde la cuenta cliente ID 1. Se aplicó únicamente `2026_12_14_000001_create_fiscal_estimates_table.php` a `wbalance_db` después de respaldar y restaurar el respaldo en una base temporal. El acceso está activado solo en el `.env` local para esa cuenta; la revisión manual está en curso y su confirmación final sigue pendiente. El Sprint 3 sigue abierto.

**Cierre técnico posterior, 18 de diciembre de 2026:** el usuario confirmó que revisó personalmente el funcionamiento y diseño desde su cuenta y autorizó el cierre técnico. El acceso local temporal quedó desactivado y las capturas y estimaciones permanecen en MySQL. La validación de criterios fiscales por el contador y las tres fallas conocidas de la landing siguen abiertas. Véase [cierre-sprint-3.md](cierre-sprint-3.md).

### Respaldo, migración y acceso local comprobados

- Respaldo privado: `storage/app/private/backups/wbalance_db-before-fiscal-estimates-20261218-120055.sql` (19,037 bytes, SHA-256 `B1880ABA870087490FACDA996CF65FCC377EFCEFDB935B779C8E9A6B2C07D5CF`). El manifiesto está junto al archivo. Ambos están excluidos de Git. La restauración en una base temporal reprodujo 13 tablas, 3 usuarios, 2 roles, 0 capturas y 11 migraciones; la base temporal se eliminó al terminar la comprobación.
- Estado previo: 13 tablas y la migración fiscal pendiente. Estado inmediatamente posterior: 14 tablas, migración en lote 6 y `fiscal_estimates` vacía. Las tablas existentes `users`, `roles`, `fiscal_captures`, `fiscal_employers`, `fiscal_deductions`, `password_reset_tokens`, `jobs`, `job_batches` y `failed_jobs` conservaron recuentos, huellas SHA-256 de datos y huellas de estructura en esa comparación inmediata. La nueva tabla tiene FK a `fiscal_captures` con `RESTRICT`, índice `(fiscal_capture_id, generated_at)` y único `(fiscal_capture_id, input_hash, calculation_version)`.
- En una comprobación posterior ya aparecieron una captura `ready`, un patrón, ocho filas de deducciones y una estimación `2025.2-provisional`, todos asociados a la cuenta ID 1. Son registros nuevos generados durante la revisión local, no datos previos alterados. Usuarios y roles siguen con las mismas huellas de datos y estructura que antes de migrar. No se inspeccionaron importes ni se modificaron esos registros.
- Durante la prueba el `.env` local contenía `WBALANCE_FISCAL_LOCAL_TEST_ENABLED=true` y `WBALANCE_FISCAL_LOCAL_TEST_CLIENT_ID=1`. La comprobación de acceso permitió solo al cliente ID 1; denegó al administrador ID 2 y al cliente ID 3. `http://wbalance.test/login` respondió 200 con formulario y CSRF; las rutas de calculadora e historial enviaron al login sin sesión. Apache local apunta a PHP 8.3.33 de Laragon con GD. Las nueve rutas de captura estuvieron registradas solo con esta configuración local.
- El usuario inició sesión normalmente en `http://wbalance.test/login` con la cuenta cliente ID 1 y confirmó el funcionamiento y diseño. No se cambió la contraseña ni se creó otra cuenta.
- Tras la revisión se retiraron del `.env` local las dos líneas `WBALANCE_FISCAL_LOCAL_TEST_*` y se ejecutaron `config:clear` y `route:clear` con PHP de Laragon. La calculadora volvió a la pantalla informativa y las rutas de captura y PDF dejaron de registrarse. La configuración del repositorio permanece desactivada por defecto y exige entorno `local` e ID exacto.
- La comprobación final obtuvo HTTP 404 en `/capturas` y `/estimaciones/1/pdf`, y la página de login siguió respondiendo 200. Las pruebas dirigidas de acceso cerrado, panel e integración aprobaron **33 pruebas y 502 aserciones**. La auditoría MySQL antes y después de limpiar cachés conservó los recuentos y las huellas de datos de `users`, `roles`, `fiscal_captures`, `fiscal_employers`, `fiscal_deductions` y `fiscal_estimates`; permanecen una captura y una estimación. No se inspeccionaron importes ni se eliminaron registros.

## Alcance y entorno

El Sprint 3 entrega una estimación fiscal preliminar para docentes de secundaria con captura simplificada, borradores, revisión, motor 2025.2-provisional, resultados, historial y PDF. La estimación no es una declaración ni una devolución garantizada. Se probaron los componentes existentes sin modificar fórmulas, criterios fiscales, campos ni el diseño aprobado.

Las pruebas PHP usan DB_CONNECTION=sqlite y DB_DATABASE=:memory: según phpunit.xml. El recorrido HTTP/Chrome crea su propio SQLite desechable; la demo persistente conserva su SQLite separado. Se usó PHP 8.3.33 de Laragon, que incluye GD para DomPDF. El PHP de C:\xampp\php\php.exe carece de GD y devolvió HTTP 500 al intentar crear un PDF; repetir con Laragon produjo HTTP 200. Este error de entorno no requirió cambio del código fiscal. Las pruebas iniciales del 17 de diciembre no se conectaron a MySQL; la operación autorizada del 18 se documenta arriba.

## Integración preparada para la aplicación principal

El grupo de cliente de routes/web.php ya exige autenticación, sesión autenticada, correo verificado, rol cliente y cabeceras no-store/private. Cuando la aplicación corre en entorno local y están configurados explícitamente WBALANCE_FISCAL_LOCAL_TEST_ENABLED=true y WBALANCE_FISCAL_LOCAL_TEST_CLIENT_ID con un ID entero positivo, routes/fiscal-client.php registra las rutas de calculadora, capturas, revisión, estimación, resultados e historial/PDF. Un middleware comprueba el mismo ID en cada petición; FiscalCapturePolicy y FiscalEstimatePolicy conservan la autorización del propietario. El menú lateral muestra estas opciones como disponibles solo a la cuenta seleccionada. Sin la configuración, la aplicación principal mantiene las páginas informativas y ninguna ruta de captura.

Se reutilizan FiscalCaptureController, SimplifiedFiscalCaptureController, FiscalEstimateController, servicios, motor, vistas, CSS y JavaScript de la demostración. No hay un segundo motor ni interfaces nuevas. La prueba FiscalLocalIntegrationTest registró el grupo completo en SQLite en memoria y comprobó captura, borrador, revisión, estimación, historial, PDF, CSRF, idempotencia y denegación a otra cuenta. También confirmó el cierre en producción, con flag apagado, con ID inválido, sin correo verificado y con rol administrador. La inspección de route:list confirmó nueve rutas de captura y las rutas de menú solo en un proceso local con flag temporal; el proceso sin flag no registró /capturas. El 18 de diciembre se activó el flag en el `.env` local para el cliente ID 1, el usuario realizó su prueba manual y luego se desactivó el acceso.

La prueba manual solicitada en wbalance.test requiere primero autorización de la migración, selección de una cuenta de prueba ya registrada y verificada, respaldo, aplicación de la tabla y activación temporal en el .env local. Los dos valores de acceso no deben versionarse ni copiarse a producción. Si existe caché de configuración o rutas, se debe reconstruir después de activar o desactivar el flag. Tras la revisión se retiran los dos valores y se limpia/reconstruye el caché; las páginas informativas vuelven a ser las únicas disponibles.

## Matriz de pruebas funcionales, seguridad e interfaz

«Aprobada» indica resultado observado en pruebas ejecutadas. Las filas HTTP/Chrome usaron un cliente ficticio. Los importes son MXN.

| ID | Funcionalidad | Entrada | Esperado | Obtenido | Estado |
| --- | --- | --- | --- | --- | --- |
| F01 | Un patrón | Bruto 100,000; retenido 10,000; prestaciones vacías | Captura y estimación | Resultado 2,925.18 a favor en ruta integrada SQLite | Aprobada |
| F02 | Múltiples patrones | 350,000.25 + 120,000; dos retenedores | Suma sin duplicar prestaciones | Bruto 470,000.25 y acumulable 464,908.95 | Aprobada |
| F03 | Máximo de patrones | Añadir nueve al formulario inicial | Diez visibles; undécimo bloqueado | Diez y botón deshabilitado en Chrome; Laravel impide más de diez | Aprobada |
| F04 | Vacíos | Cuatro importes y ocho deducciones sin escribir | Borrador 0.00; no estimación sin ingreso | Ceros persistidos; finalizar vacío devuelve 422 | Aprobada |
| F05 | Enteros y comas | 3400, 3,400 y 3,400.00 | Misma cifra y resultado | 3400.00 y resultado fiscal idéntico en tres variantes | Aprobada |
| F06 | Decimal, símbolo y pegado | Espacios + $ 3,400.50; .50 | 3400.50 y 0.50 | Borrador, revisión y cálculo conservaron los centavos | Aprobada |
| F07 | Formatos inválidos | 3,40; 3.400,50; 1e3; 1.001; letras/emojis | Error; sin convertir a cero | HTTP 422; filas guardadas intactas; pruebas PHP/JS pasan | Aprobada |
| F08 | Negativo y tope técnico | -1; más de doce dígitos enteros | Rechazo | Validador Laravel y pruebas unitarias rechazan | Aprobada |
| F09 | Coherencia | Aguinaldo + prima mayores que bruto | Error antes de guardar | HTTP 422; no cambió el patrón guardado | Aprobada |
| F10 | Borrador y recuperación | Dos patrones, ocho categorías; cerrar/iniciar sesión | Importes recuperados | Captura persistió y reapareció tras nuevo ingreso | Aprobada |
| F11 | Revisión y finalización | Captura válida + token de revisión | Estado lista; sin sumar dos veces prestaciones | Estado ready y bruto conservado; token obsoleto rechazado | Aprobada |
| F12 | Ocho deducciones | Ocho importes de 1,000.25 con bruto 8,120,000.99 | Ocho considerados según política vigente | Ocho partidas consideradas por 1,000.25; total 8,002.00 | Aprobada |
| F13 | Topes individuales | Funeral y retiro superiores a sus máximos | Separar considerado y exceso | Motor registró topes y exceso conocido; prueba FiscalEstimateCalculatorTest | Aprobada |
| F14 | Tope general y orden | Categorías generales + donativos; colegiaturas y retiro | Remanente general; excepciones separadas | Pruebas confirmaron orden configurado y cinco UMA una sola vez | Aprobada |
| F15 | Saldo a favor | Retenido 100,000 con bruto 470,000.25 | Favor numérico | 31,066.91 a favor, tarjeta verde petróleo | Aprobada |
| F16 | Saldo a cargo | Retenido 45,000 con bruto 470,000.25 | Cargo numérico | 23,697.78 a cargo, tarjeta vino | Aprobada |
| F17 | Sin diferencia | Bruto 100,000; retenido 7,074.82 | Cero neutro | 0.00 y clase visual neutral | Aprobada |
| F18 | Revisión profesional | Deducciones que cambian el signo del saldo | Cifra visible y advertencias breves | Estado requires_review, cifra visible en pantalla y PDF; botón profesional deshabilitado | Aprobada |
| F19 | Tarifa anual | Base 412,608.70 | Fila 7 de 11, una resaltada | Fila 7 resaltada; prueba unitaria recorrió cada rango y sus bordes | Aprobada |
| F20 | PDF e instantánea | Caso 2 2025 | Pantalla/PDF con 79,539; 425,989; 72,080.14; 10,179.86 | Los cuatro importes coinciden en instantánea, HTML y texto PDF | Aprobada |
| F21 | PDF de importe alto | Bruto 8,120,000.99; ocho deducciones positivas | Una página legible, sin cortes | PDF 200, una página rasterizada; logo, acentos, tablas y márgenes visibles | Aprobada |
| F22 | Historial | Cuatro resultados ficticios | Listado del propietario | Cuatro filas en Chrome; otra cuenta no accede | Aprobada |
| F23 | Versiones anteriores | Instantáneas 2025.1 y nueva 2025.2 | Valores antiguos inmutables | Pruebas de servicio y actualización SQLite conservaron hash, resultado e idempotencia | Aprobada |
| F24 | Cambio de captura | 350,000.25 a 450,000.25 en patrón 1 | Resultado nuevo; anterior intacto | Segunda instantánea; bruto nuevo 570,000.25; primera intacta | Aprobada |
| S01 | Autenticación y correo | Anónimo; cliente no verificado | Redirección a login/verificación | Redirecciones observadas en prueba integrada | Aprobada |
| S02 | Rol y cuenta designada | Otro cliente o administrador | Acceso denegado | HTTP 403 en rutas locales; políticas separan propietario | Aprobada |
| S03 | Capturas/resultados ajenos | ID de otro cliente | No ver ni descargar | Captura, resultado y PDF denegados; prueba de propietario responde 404 | Aprobada |
| S04 | Validación Laravel y CSRF | POST sin token; importe inválido | 419; 422 respectivamente | 419 y 422 observados; ninguna escritura parcial | Aprobada |
| S05 | PDF privado y duplicados | URL privada; doble envío mismo hash/versión | Sin acceso público; una fila | HTTP 403 para archivo privado; una estimación persistida | Aprobada |
| U01 | Seis resoluciones | 320, 375, 390, 430, 768 y 1440 px | Sin desbordamiento global y tabla desplazable | Formulario, revisión, resultado e historial sin desbordamiento; scroll horizontal móvil | Aprobada |
| U02 | Navegación/contraste | Menú móvil, foco, error de validación | Accesible y legible | Teclado Enter/Escape, foco bajo barra fija y contraste de error ≥ 4.5 | Aprobada |
| I01 | Cliente de prueba en wbalance.test | Cuenta ID 1 contra MySQL | Recorrido completo | El usuario confirmó el funcionamiento y diseño; se observaron captura y estimación nuevas; acceso temporal retirado | Aprobada por el usuario |

Las pruebas de JS también verificaron formato al perder foco sin entorpecer escritura, y las HTTP rechazaron cantidades ambiguas y negativas. Los resultados de F12–F14 prueban la política implementada, no los requisitos documentales que solo un contador puede validar.

## Comparación fiscal controlada

| Caso | Escenario del motor 2025.2-provisional | Declaración aportada | Diferencia |
| --- | ---: | ---: | ---: |
| 1: declaración 2024, sin deducciones | 5,023.16 a cargo | 5,023.00 a cargo | 0.16 |
| 2: declaración 2025, con deducciones | 10,179.86 a favor | 21,557.00 a favor | 11,377.14 |

En el caso 1 se ingresaron dos retenedores, el segundo clasificado en la declaración como asimilados; aguinaldo 3,257 y prima 1,629 son partes exentas usadas como entrada de control. Se aplicó la tarifa configurada de **2025 a una declaración 2024**, por lo que la cercanía de 0.16 es solo contraste aritmético entre ejercicios. No se forzó un redondeo.

En el caso 2, el motor obtiene acumulable 505,528.00, deducciones 79,539.00, base 425,989.00, ISR 72,080.14 y favor 10,179.86. La declaración incluye 48,373.00 de exenciones adicionales que el formulario no identifica (PTU, vales y otros salarios exentos). Con el acumulable y deducciones oficiales, la prueba independiente de la tarifa obtiene ISR 60,702.81 y favor 21,557.19, a 0.19 del saldo oficial por redondeo. Ese cálculo independiente no es una salida disponible directamente desde los cuatro campos por patrón. No se cambiaron fórmulas ni ingresos para buscar coincidencia.

## PDF y evidencias visuales

La descarga lee la fila de fiscal_estimates por propietario y presenta input_snapshot, parameter_snapshot, result_snapshot y warnings. No llama al motor. El nombre del archivo contiene el ID histórico; la respuesta usa application/pdf, no-store/private y nosniff. Los PDF de QA están en storage/app/private/previews, fuera de public. El documento muestra ejercicio 2025, fecha de generación, logotipo, avisos y cifras. La rasterización local del PDF de importe alto confirmó **una página carta completa**, con acentos legibles y sin cortes de tablas ni contenido fuera de márgenes. Las capturas y PDF contienen solo datos ficticios.

| Evidencia | Archivo |
| --- | --- |
| Formulario | [escritorio](evidencias/etapa-3d/form-1440.png), [móvil](evidencias/etapa-3d/form-390.png) |
| Guía de topes abierta | [guía](evidencias/etapa-3d/guide-1440.png) |
| Revisión | [escritorio](evidencias/etapa-3d/review-1440.png), [móvil](evidencias/etapa-3d/review-390.png) |
| Posible cargo | [resultado](evidencias/etapa-3d/result-1440.png) |
| Posible favor | [resultado](evidencias/etapa-3d/result-favor-1440.png) |
| Tarifa ISR y fila aplicada | [tabla](evidencias/etapa-3d/tariff-1440.png) |
| Historial | [listado](evidencias/etapa-3d/history-1440.png) |
| PDF de importe alto | [captura de página](evidencias/etapa-3d/pdf-high-stage3d.png), [PDF privado](../storage/app/private/previews/fiscal-simple/high-amount.pdf) |
| Pruebas automatizadas | [captura de extracto real](evidencias/etapa-3d/pruebas-automatizadas.png), [HTTP/Chrome](evidencias/etapa-3d/http-chrome.log) |

La captura de pruebas se generó desde un extracto de los registros reales, conservados completos en docs/evidencias/etapa-3d. La captura del PDF proviene del propio high-amount.pdf mediante el renderizador PDF de Windows, no de una recreación HTML.

## Regresión y fallas conocidas

| Ejecución | Resultado | Registro |
| --- | --- | --- |
| Sprint 1 | 347 aprobadas, 4,276 aserciones | [sprint1.log](evidencias/etapa-3d/sprint1.log) |
| Sprint 2 | 79 aprobadas, 901 aserciones | [sprint2.log](evidencias/etapa-3d/sprint2.log) |
| Sprint 3 | 87 aprobadas, 854 aserciones | [sprint3.log](evidencias/etapa-3d/sprint3.log) |
| JavaScript | 51 aprobadas, 0 fallidas | [javascript.log](evidencias/etapa-3d/javascript.log) |
| HTTP y Chrome | 15 grupos aprobados | [http-chrome.log](evidencias/etapa-3d/http-chrome.log) |
| Vite | Compilación correcta en 3.30 s | [vite.log](evidencias/etapa-3d/vite.log) |
| Suite PHP general | **517 aprobadas, 3 fallidas, 6,088 aserciones** | [php-general.log](evidencias/etapa-3d/php-general.log) |

Comprobación final tras retomar la ejecución: 61 pruebas PHP dirigidas y 689 aserciones aprobadas; 51 pruebas JavaScript aprobadas; `node --check tools/fiscal-demo/check.mjs` y `git diff --check` sin errores. La primera invocación de `php` resolvió a XAMPP, que carece de GD, por lo que fallaron cinco pruebas de PDF; se repitieron con PHP 8.3.33 de Laragon y todas aprobaron. `npm run test:js` no existe en `package.json`; se ejecutó el comando correcto `node --test tests/JavaScript/*.test.js`. Estos errores de selección de herramientas no son fallas del producto.

Tras activar el flag local para la revisión del 18 de diciembre, se repitieron 61 pruebas PHP dirigidas: **61 aprobadas, 690 aserciones**. La prueba de acceso se hizo independiente del valor del `.env` al fijar explícitamente el flag apagado en su escenario de denegación y se comprobó que `?client_id=1` no abre el acceso a otro cliente. La suite general con el flag activo, ejecutada antes de esa aserción adicional, terminó con **517 aprobadas, las mismas tres fallas conocidas de LandingPageTest y 6,088 aserciones**; no aparecieron fallas nuevas. Las 51 pruebas JavaScript y la compilación Vite aprobaron. `tools/fiscal-demo/audit-mysql.php` pasó la comprobación de sintaxis PHP y `git diff --check` no reportó errores.
| Actualización SQLite de demo | Respaldo, historia, idempotencia y FK correctos | [sqlite-upgrade.log](evidencias/etapa-3d/sqlite-upgrade.log) |

Las tres fallas de la suite general son preexistentes y se mantienen sin corrección por instrucción:

1. LandingPageTest::test_public_landing_renders_the_complete_confirmed_catalog_without_database_queries: falta la composición de catálogo y aviso de precios provisionales esperada por la prueba.
2. LandingPageTest::test_mission_vision_and_illustrative_content_are_identified_as_provisional: faltan leyendas esperadas de contenido institucional e imágenes provisionales.
3. LandingPageTest::test_missing_official_information_is_not_replaced_with_fictitious_contact_data: falta el mensaje esperado cuando el catálogo oficial está vacío.

No hubo fallas nuevas en las pruebas dirigidas de Sprint 3. La página pública y esas tres pruebas no se modificaron.

## Migración fiscal_estimates: revisión y procedimiento futuro

La migración database/migrations/2026_12_14_000001_create_fiscal_estimates_table.php crea una tabla nueva con ID, clave foránea fiscal_capture_id a fiscal_captures con RESTRICT al eliminar, ejercicio, versión de hasta 40 caracteres, hash de entrada de 64, cuatro columnas JSON para instantáneas/advertencias, estado, fecha y marcas de tiempo. Tiene índice (fiscal_capture_id, generated_at) y restricción única (fiscal_capture_id, input_hash, calculation_version), que evita duplicados accidentales del mismo escenario y permite nuevas versiones. Su reversión se niega si existen estimaciones. FiscalEstimateMigrationTest verificó columnas, FK e índices en SQLite y compiló el DDL InnoDB/JSON para MySQL sin abrir conexión. La verificación posterior del 18 de diciembre confirmó esas restricciones en `wbalance_db`.

Procedimiento propuesto, **solo después de autorización expresa**:

1. Confirmar ventana de mantenimiento local, versión de código, PHP con GD, conexión de destino wbalance_db y que las migraciones de capturas/patrones/deducciones estén aplicadas. Consultar migrate:status y SHOW CREATE TABLE de tablas padre. Anotar recuentos de users, roles, fiscal_captures, fiscal_employers y fiscal_deductions.
2. Hacer respaldo consistente con mysqldump usando credenciales protegidas (archivo de opciones fuera del repositorio o login path), opción --single-transaction, --routines, --triggers, --events, --default-character-set=utf8mb4 y --result-file dirigido a una carpeta privada. Verificar tamaño, cabecera y restauración en una base de prueba separada.
3. Ejecutar la vista previa de Laravel: php artisan migrate --database=mysql --path=database/migrations/2026_12_14_000001_create_fiscal_estimates_table.php --pretend. Revisar que solo cree fiscal_estimates, su FK y sus índices; no users ni tablas fiscales anteriores.
4. Con la autorización vigente, ejecutar exactamente esa migración sin migrate:fresh ni rollback global. Registrar salida, lote y hora.
5. Comprobar SHOW CREATE TABLE fiscal_estimates, FK RESTRICT, índices y restricción única; confirmar fila de migrations y que los recuentos previos de las demás tablas no cambiaron. Probar inserción/consulta solo con una cuenta ficticia seleccionada y controlar acceso de otro cliente. Si falla una comprobación, detener la habilitación y restaurar desde el respaldo según un plan revisado; no eliminar una tabla con resultados históricos.
6. Elegir el ID de una cuenta cliente de prueba ya registrada y verificada. Definir WBALANCE_FISCAL_LOCAL_TEST_ENABLED=true y WBALANCE_FISCAL_LOCAL_TEST_CLIENT_ID=ID **solo en el .env local**; limpiar/reconstruir caché de config y rutas. Revisar el flujo completo en wbalance.test y luego retirar ambos valores y regenerar caché. Confirmar que /capturas desaparece y las páginas informativas vuelven.

Ejemplo de comandos para preparar la operación futura en PowerShell; las rutas de respaldo y credenciales son marcadores que se sustituyen en el equipo local:

~~~powershell
$backupFile = 'D:\respaldo_privado\wbalance_db_antes_fiscal_estimates.sql'
mysqldump --defaults-extra-file='D:\credenciales_privadas\mysql-backup.cnf' --single-transaction --routines --triggers --events --default-character-set=utf8mb4 --result-file=$backupFile wbalance_db
if ((Get-Item -LiteralPath $backupFile).Length -le 0) { throw 'Respaldo vacío' }
php artisan migrate:status --database=mysql
php artisan migrate --database=mysql --path=database/migrations/2026_12_14_000001_create_fiscal_estimates_table.php --pretend
# Solo después de la autorización expresa y del respaldo/restauración comprobados:
php artisan migrate --database=mysql --path=database/migrations/2026_12_14_000001_create_fiscal_estimates_table.php
~~~

El respaldo y la comprobación de restauración fueron condiciones para ejecutar el paso 4. La autorización posterior del usuario permitió realizarlo el 18 de diciembre; el resultado y las comprobaciones están al inicio de este informe. Estos comandos se conservan como procedimiento reproducible, sin autorizar migraciones adicionales.

## Limitaciones, decisiones y trabajo aplazado

El contador aún debe validar la política simplificada de colegiaturas y donativos, requisitos y límites individuales, orden provisional del límite general, discrepancia de cinco UMA (206,367.60 configurados frente a 206,367.36 en la guía SAT), fechas de prestaciones, otras exenciones, subsidio y acreditamientos. La calculadora no verifica CFDI, alumnos, ingresos del ejercicio anterior, tipo de donatario ni datos del SAT. Los avisos reflejan estas limitaciones; las instantáneas guardan códigos técnicos y parámetros. Cualquier cambio fiscal posterior exige otra calculation_version y deja intactas las estimaciones anteriores.

Quedan para Sprint 4 la contratación, pago, vigencia de doce horas, un cálculo por compra y solicitudes reales de validación; no se implementaron ahora. El usuario confirmó la prueba manual integrada con MySQL y cuenta registrada y autorizó el cierre técnico del Sprint 3. El acceso local temporal se retiró y no se habilitó la herramienta a los demás clientes.

Archivos introducidos o modificados en 3D: config/fiscal.php, app/Services/FiscalCaptureAccess.php, app/Http/Middleware/EnsureFiscalLocalTestAccess.php, routes/web.php, routes/fiscal-client.php, resources/views/components/client/navigation.blade.php, tests/Feature/FiscalLocalIntegrationTest.php, tests/Feature/FiscalEstimateMigrationTest.php, tools/fiscal-demo/check.mjs, tools/fiscal-demo/render-pdf-preview.ps1, tools/fiscal-demo/audit-mysql.php, este informe, docs/cierre-sprint-3.md y los archivos de docs/evidencias/etapa-3d. El `.env` local recibió exclusivamente las dos variables temporales de acceso y está excluido de Git. Los componentes fiscales de 3A–3C permanecen según [el informe anterior](etapa-3c-incorporacion-deducciones.md).
