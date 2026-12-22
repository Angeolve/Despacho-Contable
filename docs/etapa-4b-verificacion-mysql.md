# Etapa 4B · Verificación de catálogo en MySQL

## Autorización y alcance

El usuario autorizó aplicar exclusivamente `2026_12_21_000001_create_services_table.php` y `CatalogSeeder` a `wbalance_db`, después de respaldo y restauración de prueba. La conexión efectiva de Laravel fue `mysql/wbalance_db`; antes de la operación había 12 migraciones aplicadas y la migración objetivo estaba pendiente. La tabla `services` no existía.

## Respaldo y restauración aislada

- Respaldo lógico completo y privado: `storage/app/private/backups/catalog-4b/wbalance_db-20261221-034243.sql` (33,084 bytes). Se generó con `mysqldump` usando transacción consistente, rutinas, disparadores y eventos. No contiene una instrucción para seleccionar o crear `wbalance_db`.
- SHA-256: `38bff59b68d67e82ff8532e74d8fa81700e5c25a4a5aabe95a6a155626198587`. Se confirmó antes y después de la restauración y al concluir.
- Restauración de prueba: `wbalance_restore_check_20261221034243_c02749`, base separada de `wbalance_db`. Se conservó como evidencia; no se ejecutó borrado alguno.
- El inventario restaurado coincidió exactamente en conteos y huellas SHA-256 por tabla, cinco relaciones foráneas y huellas de vistas, disparadores, rutinas y eventos. El inventario completo está en `storage/app/private/backups/catalog-4b/manifest.json`.

| Tabla existente | Registros antes | Registros después | Huella de datos |
| --- | ---: | ---: | --- |
| `users` | 3 | 3 | Igual |
| `roles` | 2 | 2 | Igual |
| `fiscal_captures` | 1 | 1 | Igual |
| `fiscal_employers` | 1 | 1 | Igual |
| `fiscal_deductions` | 8 | 8 | Igual |
| `fiscal_estimates` | 1 | 1 | Igual |
| `cache` | 14 | 14 | Igual |
| `cache_locks`, `failed_jobs`, `job_batches`, `jobs`, `password_reset_tokens` | 0 | 0 | Igual |
| `sessions` | 10 | 10 | Igual |
| `migrations` | 12 | 13 | Las 12 filas previas iguales; una fila nueva esperada |

## Migración y carga

Se ejecutó únicamente `php artisan migrate --path=database/migrations/2026_12_21_000001_create_services_table.php --force`; terminó correctamente en el lote 7. Después se ejecutó únicamente `php artisan db:seed --class=CatalogSeeder --force`. Una segunda ejecución del mismo seeder dejó idénticos el conteo y la huella del catálogo, sin duplicados ni sobrescrituras. La prueba automatizada aislada también modifica una publicación administrativamente y confirma que el seeder la conserva.

La tabla `services` contiene **11 registros**: nueve servicios individuales y dos paquetes. `tax_calculator` es el único servicio automatizado; `annual_return` es individual e independiente. Los nueve precios individuales están marcados provisionales. El Paquete Básico tiene base de **$1,000.00 MXN más IVA**, unidad mensual, duración propuesta de 30 días y cinco componentes. El Paquete Intermedio utiliza **cotización personalizada**, precio base nulo y siete componentes. La huella SHA-256 de las filas de `services` fue `022235a25a0b441f5ea93589a7a9652e5d09bffb7f3f1cecf154f9e6cd1a7049` antes y después de la segunda carga.

La verificación posterior confirmó que todas las tablas y filas anteriores siguen presentes, que las cinco relaciones foráneas conservan su huella y que la huella del respaldo permanece válida. El resumen legible por máquina está en `storage/app/private/backups/catalog-4b/verification.json` y el verificador en `tools/catalog-deploy/verify.php`. Los archivos bajo `storage/app/private` no se publican ni se incluyen en Git.

## Pruebas y acceso

`AdminServiceCatalogTest`: **12 pruebas aprobadas, 199 aserciones**, ejecutadas en SQLite aislado. Cubren carga, segunda carga sin sobrescribir cambios administrativos, búsqueda, filtros, detalle, edición, duplicados, precios, paquetes, estado, autenticación, verificación de correo, rol y CSRF. La comprobación real de MySQL confirmó además el estado `Ran` de la migración y la integridad de los datos anteriores.

Para revisar el catálogo, iniciar sesión con una cuenta de administrador verificada en `http://wbalance.test/login` y elegir **Servicios** en el menú lateral, o abrir `http://wbalance.test/administrador/servicios`. Las rutas siguen protegidas para clientes y visitantes. La landing, las contrataciones, los pagos y la Etapa 4C permanecen sin cambios; la calculadora del cliente continúa cerrada.
