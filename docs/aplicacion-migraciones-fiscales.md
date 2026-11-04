# Aplicación autorizada de migraciones fiscales en MySQL

Documento histórico de la aplicación de las tres migraciones originales del 30 de octubre. La migración adicional del formulario simplificado se aplicó después, en el lote 5. El [informe para revisión de cierre del Sprint 2](cierre-sprint-2.md) consolida once migraciones aplicadas, ninguna pendiente y el formulario final; los pendientes de Etapa 2B siguientes describen aquel momento anterior.

Las tres migraciones de la Etapa 2A del Sprint 2 se aplicaron el 30 de octubre de 2026, tras autorización expresa del usuario. No se inició la Etapa 2B ni se modificaron formularios, paneles, landing, autenticación o cuentas.

## Comprobaciones anteriores a la aplicación

- Destino efectivo confirmado de nuevo mediante configuración de Laravel y `SELECT DATABASE()`: conexión `mysql`, servidor `127.0.0.1`, puerto `3306`, base `wbalance_db`.
- Respaldo original disponible y con SHA-256 correcto: `storage/app/private/backups/wbalance_db_before_fiscal_20261030_102934_79ba04.sql`.
- Los tres archivos coincidían exactamente con los hashes verificados en la prueba previa sobre MySQL 8.4.3.
- Las tres tablas fiscales y sus entradas de migración aún no existían.
- Se guardaron huellas SHA-256 de estructura y contenido de las diez tablas existentes, ordenando sus registros por clave primaria. No se imprimieron datos personales ni contraseñas.
- Se creó un respaldo actualizado inmediatamente antes de migrar, además de conservar el original.

## Respaldo actualizado

| Dato | Resultado |
| --- | --- |
| Archivo | `storage/app/private/backups/wbalance_db_before_fiscal_20261030_103455_0fc977.sql` |
| Fecha | 30 de octubre de 2026, 10:34:56, America/Mexico_City |
| Tamaño | 14,929 bytes |
| Cobertura | Las diez tablas anteriores a la aplicación |
| SHA-256 | `91049b221886ae2174d96b0d11ec05c2a066206b8ada0aa38dbfccbac8d2e443` |
| Resultado mysqldump | Salida 0, marca de finalización y cobertura de tablas verificadas |
| Consistencia | single-transaction, sin solicitar bloqueos de tablas |

El archivo y su `.sha256` permanecen en almacenamiento privado, fuera del directorio público e ignorados por Git. No se añadieron al índice ni al repositorio. No se restauró ningún respaldo ni se cargaron datos ficticios en la base real.

## Comando ejecutado

Desde `D:/laragon/www/wbalance`, con PHP 8.3.33 de Laragon:

```powershell
& 'D:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe' artisan migrate --database=mysql --path=database/migrations/2026_10_30_000001_create_fiscal_captures_table.php --path=database/migrations/2026_10_30_000002_create_fiscal_employers_table.php --path=database/migrations/2026_10_30_000003_create_fiscal_deductions_table.php --no-interaction
```

Salida 0. Las tres migraciones finalizaron en DONE. No se ejecutaron otras migraciones, seeders, `migrate:fresh`, `migrate:refresh`, restauraciones ni comandos destructivos.

## Tablas creadas y registro de ejecución

| Tabla | Migración registrada | Lote | Filas después de migrar |
| --- | --- | --- | --- |
| fiscal_captures | 2026_10_30_000001_create_fiscal_captures_table | 4 | 0 |
| fiscal_employers | 2026_10_30_000002_create_fiscal_employers_table | 4 | 0 |
| fiscal_deductions | 2026_10_30_000003_create_fiscal_deductions_table | 4 | 0 |

La base pasó de diez a trece tablas. Los registros anteriores de `migrations` se conservaron; se agregaron exactamente esas tres entradas en el siguiente lote.

## Resultado de la verificación posterior

81 comprobaciones aprobadas, cero fallidas. Todas las verificaciones posteriores fueron de lectura; no se insertaron registros para probar restricciones en la base real. El comportamiento de rechazo de datos inválidos ya había sido probado en la base MySQL temporal de la [verificación previa](verificacion-mysql-fiscal.md).

Se comprobó:

- Columnas exactas, campos obligatorios y campos que admiten NULL en las tres tablas.
- Motor InnoDB e identificadores BIGINT UNSIGNED autoincrementales.
- Las cinco columnas monetarias como DECIMAL(14,2).
- Los estados draft/ready, default draft y catálogos aprobados de instituciones, ISR, subsidio y las seis deducciones.
- `fiscal_captures.user_id` → `users.id`.
- `fiscal_employers.fiscal_capture_id` → `fiscal_captures.id`.
- `fiscal_deductions.fiscal_capture_id` → `fiscal_captures.id`.
- ON DELETE RESTRICT en las tres claves foráneas.
- Índice no único de capturas `(user_id, fiscal_year, status)`.
- Índice único de patrones `(fiscal_capture_id, position)`.
- Índice no único de deducciones `(fiscal_capture_id, category)`.
- Relaciones Eloquent e inversas, inspeccionadas sin crear registros fiscales.
- Las tres migraciones registradas exclusivamente en el lote 4 y los archivos originales sin cambios.

La comparación anterior/posterior confirmó que las diez tablas previas conservaron su estructura y sus registros originales, incluidas `users` y `roles`. Se compararon todos los atributos de las cuentas mediante huellas, incluyendo contraseñas, tokens y marcas de tiempo, sin mostrar sus valores. En `migrations` se verificaron por separado sus registros originales y las tres nuevas entradas; el avance de su contador autoincremental es el esperado.

No se alteró ninguna cuenta de cliente o administrador. No hay capturas, patrones ni deducciones ficticias en la base real.

## Revisión en HeidiSQL

1. Conectar al servidor de Laragon `127.0.0.1:3306` y seleccionar `wbalance_db`.
2. Actualizar el árbol de tablas y abrir `fiscal_captures`, `fiscal_employers` y `fiscal_deductions`.
3. Revisar columnas, índices y claves foráneas. La pestaña de datos de cada tabla debe mostrar cero filas.
4. Consultar `migrations`: las tres entradas `2026_10_30_00000*` deben mostrar lote 4.

Los informes de auditoría sin contenidos de cuentas se encuentran en `D:/temp/wbalance-fiscal-apply-500e986c5f534670af381018f9c569a7/before.json` y `after.json`.

La Etapa 2A quedó aplicada. La calculadora permanece informativa y bloqueada; el formulario visual y la Etapa 2B esperan una autorización posterior. Los pendientes conocidos del Sprint 4 permanecen intactos.
