# Verificación MySQL de las migraciones fiscales

Documento histórico de la verificación previa del 30 de octubre. Posteriormente se aplicaron las tres migraciones originales y la adicional del formulario simplificado. El estado final registrado es once migraciones aplicadas y ninguna pendiente, documentado en [Cierre del Sprint 2 para revisión](cierre-sprint-2.md). Las afirmaciones de tablas todavía ausentes corresponden únicamente al momento de esta verificación inicial.

Fecha: 30 de octubre de 2026, zona America/Mexico_City.

## Resultado

Las tres migraciones funcionan en el MySQL 8.4.3 de Laragon: 102 comprobaciones aprobadas y cero fallidas en la ejecución final. No se modificaron migraciones, modelos, rutas, vistas, paneles, configuración ni datos del proyecto durante esta verificación.

Se revisó que los métodos `up()` solo crean `fiscal_captures`, `fiscal_employers` y `fiscal_deductions`, con sus índices y claves foráneas. No alteran, reemplazan ni eliminan tablas existentes. Los métodos `down()` eliminan únicamente las tablas fiscales correspondientes y solo se probaron en la base temporal.

## Destino efectivo, sin credenciales

| Parámetro | Valor comprobado |
| --- | --- |
| Conexión predeterminada de Laravel | mysql |
| Conexión revisada | mysql |
| Servidor | 127.0.0.1 |
| Puerto | 3306 |
| Base configurada y confirmada con SELECT DATABASE() | wbalance_db |
| MySQL | 8.4.3 |
| Motor de las tablas existentes y de las nuevas en pruebas | InnoDB |
| Configuración cacheada | No |
| Modo estricto | STRICT_TRANS_TABLES activo |

No se publicaron usuarios, contraseñas ni contenido de cuentas. Las tres tablas fiscales siguen ausentes en `wbalance_db` después de las comprobaciones.

## Prueba aislada

La ejecución final se realizó en `wbalance_fiscal_qa_52757712f82cdac0`, creada con un nombre aleatorio separado del proyecto. Se copiaron únicamente las definiciones de `roles` y `users` para probar la compatibilidad real de la clave foránea; sus filas no se copiaron. Se insertaron exclusivamente dos usuarios ficticios y datos fiscales sintéticos.

Las migraciones se ejecutaron mediante sus métodos `up()` sobre una conexión dedicada. No se ejecutaron comandos Artisan `migrate`, `migrate:fresh`, `migrate:refresh` ni `db:*`. La conexión de administración no tenía ninguna base de proyecto seleccionada y la conexión del proyecto se protegió contra escrituras durante la ejecución final.

La primera ejecución del script temporal conservaba por error el nombre interno de la conexión original al copiar su configuración. La primera creación fiscal mediante Eloquent intentó usar esa conexión y falló por ausencia de la tabla fiscal en el proyecto; no se insertaron datos allí. Se corrigió el nombre de la conexión, se añadieron comprobaciones explícitas de destino de Eloquent y un bloqueo de escrituras de la conexión del proyecto, y se repitió la prueba completa satisfactoriamente. No fue un problema de las migraciones ni requirió modificar código del producto.

Ambas bases temporales creadas por la verificación se eliminaron al terminar, incluyendo la de la ejecución inicial. Solo contenían estructura de prueba y registros ficticios. Los informes sin credenciales y scripts temporales quedaron en `D:/temp/wbalance-mysql-verify-9ca7ea9ddba442d6bd123b0fcf02c83d`.

## Comprobaciones aprobadas

- Creación, reversión y reaplicación de las tres tablas fiscales, conservando los usuarios ficticios.
- InnoDB, claves foráneas y restricciones `ON DELETE RESTRICT`.
- Índice de cliente/ejercicio/estado, posición única por captura e índice de captura/categoría.
- Las cinco columnas monetarias son `DECIMAL(14,2) NULL` en information_schema.
- Lectura exacta de cero, centavos, cantidades ordinarias y `999999999999.99` en las cinco columnas, sin pérdida del importe.
- Rechazo de desbordamiento, valores negativos en columnas unsigned probadas y exceso de longitud VARCHAR.
- Campos fiscales incompletos con NULL; estados draft y ready; catálogos de instituciones y seis deducciones.
- Distinción entre cero, desconocido, no aplicable y campos sin responder.
- Rechazo de propietarios y capturas inexistentes, propietario NULL, posiciones duplicadas y valores fuera de los catálogos.
- Relaciones Eloquent, búsquedas por propietario y captura, protección de asignación masiva y rechazo de reasignación de un patrón persistido.
- Varias capturas por cliente y ejercicio, conservación del ejercicio original al cambiar la configuración y conservación de los datos de usuarios de prueba.
- Esquema del proyecto idéntico antes y después de la ejecución final.

También se repitió `FiscalStorageTest`: 45 aprobadas, 335 aserciones, sobre SQLite en memoria.

## Comportamiento a tener en cuenta

MySQL redondea importes con más de dos decimales: por ejemplo, `0.005` se almacena como `0.01`. No es una falla de la migración. La validación de la Etapa 2B deberá rechazar entradas con más de dos decimales antes de persistirlas, junto con importes negativos y las demás reglas de captura.

La verificación se hizo en MySQL 8.4.3; no se ejecutó en otras versiones menores. Los límites de diez patrones, cincuenta deducciones y completitud para ready siguen pendientes de validación del servidor en la Etapa 2B. Esta revisión no habilita acceso a la calculadora.

## Respaldo preparado

Archivo privado e ignorado por Git:

`storage/app/private/backups/wbalance_db_before_fiscal_20261030_102934_79ba04.sql`

- Creado el 30 de octubre de 2026 a las 10:29:34, hora de Ciudad de México.
- 14,929 bytes; contiene las diez tablas actuales del proyecto.
- Cliente mysqldump 8.4.3, salida 0 y marca de finalización correcta.
- Snapshot consistente mediante single-transaction, sin solicitar bloqueos de tablas ni incluir GTID_PURGED.
- Contraseña transmitida solo al entorno del subproceso; no escrita en archivos de configuración ni argumentos ni mostrada en la salida.
- SHA-256: `66c065e141ad8cac8c481f384fa05f73769fcc9946e324889da9a6ba4325b8d1`.
- Archivo de checksum adyacente con extensión `.sql.sha256`.
- Inventario de tablas y huella interna de los registros de usuarios sin cambios antes y después del respaldo.
- No se restauró el respaldo: hacerlo en la base de pruebas habría introducido datos reales en una comprobación que se pidió realizar únicamente con datos ficticios.

El respaldo contiene información confidencial y permanece fuera del directorio público y del control de versiones. Si se producen nuevos cambios en el proyecto antes de aplicar las migraciones, deberá generarse un respaldo actualizado.

## Aplicación pendiente de autorización

Las comprobaciones no identificaron un impedimento técnico para continuar en el servidor revisado. Se puede proceder después de la autorización expresa del usuario y de confirmar que la configuración, archivos revisados y respaldo siguen vigentes.

Hashes SHA-256 de los archivos probados:

| Archivo | SHA-256 |
| --- | --- |
| 2026_10_30_000001_create_fiscal_captures_table.php | e068e06d4b947d8b57abae530cd79becb5a3053076aa0da20a4717b06e016ef9 |
| 2026_10_30_000002_create_fiscal_employers_table.php | cef249e9a1eefc3da353bd6aa28d5a06159cd1bd56771a44ea45b3940ce99750 |
| 2026_10_30_000003_create_fiscal_deductions_table.php | f7db73febc180fe1fa0e60071c4bbb4896c7ffdbf24d925e45de2b8f000e9386 |

Comando exacto, solo documentado y no ejecutado:

```powershell
& 'D:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe' artisan migrate --database=mysql --path=database/migrations/2026_10_30_000001_create_fiscal_captures_table.php --path=database/migrations/2026_10_30_000002_create_fiscal_employers_table.php --path=database/migrations/2026_10_30_000003_create_fiscal_deductions_table.php
```

`--database=mysql` selecciona la conexión y depende de su destino efectivo. En esta revisión apunta a `127.0.0.1:3306/wbalance_db`. El comando omite otras migraciones pendientes y no usa opciones destructivas ni `--force`.

Al concluir esta verificación previa, la aplicación real y la Etapa 2B no se habían iniciado. Posteriormente, el usuario autorizó aplicar exclusivamente las tres migraciones a `wbalance_db`; la ejecución y sus 81 comprobaciones posteriores se documentan en [aplicación autorizada de migraciones fiscales](aplicacion-migraciones-fiscales.md). La Etapa 2B y las pruebas conocidas de landing pendientes del Sprint 4 permanecen intactas.
