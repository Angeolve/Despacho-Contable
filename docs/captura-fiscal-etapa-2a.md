# Sprint 2, Etapa 2A: estructura de captura fiscal

Documento histórico del esquema original. La versión final amplía campos y categorías mediante una migración adicional ya aplicada a MySQL. Consultar [Cierre del Sprint 2 para revisión](cierre-sprint-2.md) para el esquema consolidado, once migraciones aplicadas y ninguna pendiente; las tablas y cifras siguientes describen esta etapa anterior.

## Alcance

Se agregan únicamente tres migraciones, tres modelos Eloquent, su relación con User, configuración del ejercicio y límites operativos, y pruebas de almacenamiento. Las migraciones anteriores permanecen intactas. Durante la entrega inicial no se aplicaron migraciones ni se abrió una conexión contra MySQL real; su aplicación posterior autorizada se documenta en [aplicación de migraciones fiscales](aplicacion-migraciones-fiscales.md).

No se agregan rutas, controladores, formulario, permisos comerciales, cálculos, pagos, documentos ni procesos de eliminación. `/cliente/calculadora` mantiene su pantalla informativa y los controles de acceso existentes. La Etapa 2B no está iniciada.

## Configuración

`config/fiscal.php` contiene `fiscal_year = 2025`, `max_employers = 10` y `max_deductions = 50`. El ejercicio se copia desde el servidor al crear cada captura mediante Eloquent. Las actualizaciones ordinarias no lo cambian, aunque después cambie la configuración. No existe una restricción única por cliente y ejercicio.

Los límites operativos todavía NO se aplican como validaciones. Una prueba demuestra expresamente que la base permite más de 10 patrones y 50 deducciones. Su aplicación, junto con la comprobación de integridad para pasar a `ready`, corresponde a la Etapa 2B.

## Tablas definitivas

### fiscal_captures

| Columna | Tipo MySQL | NULL / valor inicial |
| --- | --- | --- |
| id | BIGINT UNSIGNED, PK autoincremental | No |
| user_id | BIGINT UNSIGNED, FK a users.id | No |
| fiscal_year | SMALLINT UNSIGNED | No; Eloquent toma el valor de configuración al crear |
| institution_type | ENUM('public','private','both') | Sí; pública, privada o ambas |
| employer_count | SMALLINT UNSIGNED | Sí |
| scope_confirmed | BOOLEAN | Sí, sin respuesta preseleccionada |
| worked_full_year | BOOLEAN | Sí |
| simultaneous_employers | BOOLEAN | Sí |
| changed_employment | BOOLEAN | Sí |
| has_deductions | BOOLEAN | Sí |
| status | ENUM('draft','ready') | No; default 'draft' |
| created_at / updated_at | TIMESTAMP | Timestamps de Laravel |

Índice no único: `(user_id, fiscal_year, status)`.

### fiscal_employers

| Columna | Tipo MySQL | NULL / valor inicial |
| --- | --- | --- |
| id | BIGINT UNSIGNED, PK autoincremental | No |
| fiscal_capture_id | BIGINT UNSIGNED, FK a fiscal_captures.id | No |
| position | SMALLINT UNSIGNED | No; posición dentro de la captura |
| label | VARCHAR(150) | Sí; nombre o referencia opcional |
| taxable_income | DECIMAL(14,2) | Sí |
| exempt_income | DECIMAL(14,2) | Sí |
| isr_state | ENUM('known','unknown') | Sí |
| isr_withheld | DECIMAL(14,2) | Sí |
| subsidy_state | ENUM('known','not_applicable','unknown') | Sí |
| employment_subsidy | DECIMAL(14,2) | Sí |
| created_at / updated_at | TIMESTAMP | Timestamps de Laravel |

Índice único: `(fiscal_capture_id, position)`. Dos capturas distintas pueden usar la misma posición. La base no impone el límite de diez posiciones.

### fiscal_deductions

| Columna | Tipo MySQL | NULL / valor inicial |
| --- | --- | --- |
| id | BIGINT UNSIGNED, PK autoincremental | No |
| fiscal_capture_id | BIGINT UNSIGNED, FK a fiscal_captures.id | No |
| category | ENUM con las seis categorías indicadas abajo | No |
| amount | DECIMAL(14,2) | Sí |
| education_level | VARCHAR(30) | Sí |
| beneficiary_reference | VARCHAR(80) | Sí; referencia sencilla, sin identidad fiscal |
| created_at / updated_at | TIMESTAMP | Timestamps de Laravel |

Índice no único: `(fiscal_capture_id, category)`. Se permiten varios registros de la misma categoría y distintos niveles educativos de un mismo beneficiario. No existe tabla de beneficiarios.

| Código | Categoría |
| --- | --- |
| medical | Gastos médicos, dentales y hospitalarios |
| medical_insurance | Seguros de gastos médicos |
| tuition | Colegiaturas |
| mortgage_interest | Intereses reales hipotecarios |
| donations | Donativos |
| retirement | Aportaciones para el retiro |

Los catálogos de estados, instituciones y categorías se declaran en las migraciones con `enum` de Laravel: MySQL genera ENUM; SQLite genera restricciones CHECK equivalentes para esos valores. Los niveles educativos se conservan como texto; su validación condicional corresponde a la Etapa 2B, sin anticipar reglas fiscales del Sprint 3.

Todas las claves foráneas usan `ON DELETE RESTRICT`. No hay borrado en cascada de usuarios o capturas ni tareas automáticas de eliminación. Los campos fiscales incompletos admiten NULL, pero cada captura debe tener propietario, cada hijo debe tener captura y cada deducción debe tener categoría.

## Relaciones y protección de asignaciones

- `User::fiscalCaptures()` es HasMany; `FiscalCapture::user()` es BelongsTo.
- `FiscalCapture::employers()` es HasMany; `FiscalEmployer::fiscalCapture()` es BelongsTo.
- `FiscalCapture::deductions()` es HasMany; `FiscalDeduction::fiscalCapture()` es BelongsTo.
- Los importes usan casts `decimal:2`: se leen como cadenas con dos decimales, sin cálculos mediante float en el código del módulo.
- Las respuestas laborales usan casts booleanos y conservan NULL cuando todavía no se respondieron.
- `user_id`, `fiscal_year`, `status`, identificadores, timestamps y claves de captura de los hijos quedan fuera de `$fillable`. La propiedad se establece mediante relaciones desde un usuario o captura previamente autorizado.
- En actualizaciones de instancias Eloquent se rechaza cambiar propietario o ejercicio de una captura y mover un patrón o deducción a otra captura. Esto también protege frente a reasignaciones accidentales mediante `relationship()->save()`.
- Los mensajes de esas excepciones no incluyen importes, nombres ni identificadores personales. No se añadieron registros de información fiscal en logs.

Estas protecciones no sustituyen las Policies ni la validación de peticiones que se implementarán en la Etapa 2B. Las búsquedas deberán partir del usuario autenticado y, para los hijos, de su captura autorizada. No se agregan permisos al administrador. Las escrituras SQL directas y las actualizaciones masivas con Query Builder no ejecutan eventos de modelo y solo deben utilizarse desde código de servidor controlado; no se exponen endpoints en esta etapa.

`ready` puede almacenarse mediante una asignación explícita de servidor, sin que el modelo compruebe todavía completitud, pago, autorización o cálculo. No se permite seleccionarlo por asignación masiva. Un cambio de `status` por sí solo no concede acceso comercial.

## Cero, desconocido y no aplicable

| Caso | Estado | Importe |
| --- | --- | --- |
| No se respondió ISR | NULL | NULL |
| ISR conocido de cero | known | 0.00 |
| ISR desconocido | unknown | NULL |
| No se respondió subsidio | NULL | NULL |
| Subsidio conocido de cero | known | 0.00 |
| Subsidio desconocido | unknown | NULL |
| Subsidio no aplicable | not_applicable | NULL |

Las validaciones entre estado e importe, no negatividad, precisión de entrada, número declarado de patrones y campos condicionales de colegiaturas quedan para la Etapa 2B. En esta etapa la base ofrece los campos para representar cada caso; no se añaden validaciones de formulario ni reglas fiscales.

## Pruebas aisladas y límites de la verificación

El helper `UsesIsolatedDatabase` comprueba entorno de pruebas, driver SQLite, base `:memory:` y claves foráneas activas antes de ejecutar directamente `up()` de las migraciones. No utiliza comandos Artisan de migración. Las mismas tablas nuevas se incluyen en los tests de regresión del Sprint 1 y del panel.

`FiscalStorageTest` comprueba creación, relaciones, borradores incompletos, estados, año configurado e inmutable, varias capturas del mismo ejercicio, asignación masiva, reasignaciones, búsquedas por propietario y captura, catálogos, claves foráneas, restricciones de borrado, índices, colegiaturas y reversión/reaplicación de las tres migraciones sobre SQLite en memoria. También compara los atributos de usuarios de prueba, incluidas contraseñas y tokens, antes y después de operar con las capturas.

Se verifica lectura/escritura mediante casts de importes con centavos, cero y `999999999999.99`. SQLite no implementa el almacenamiento decimal fijo ni todos los límites de tipos de MySQL: estas pruebas NO certifican su comportamiento nativo de DECIMAL, unsigned o longitudes VARCHAR.

Una prueba adicional compila el SQL de las tres migraciones con la gramática MySQL de Laravel en modo `pretend`, con una conexión desconectada cuyo proveedor PDO lanza una excepción si se intenta abrir. Confirma `DECIMAL(14,2)`, las tres claves foráneas restrictivas y el motor InnoDB en ese SQL. Esto no es ejecutar `artisan migrate --pretend` ni conectarse al servidor MySQL.

### Verificación pendiente en MySQL aislado

Antes de aplicar a datos reales:

1. Preparar una base desechable, por ejemplo `wbalance_fiscal_test`, con un usuario MySQL que solo tenga permisos sobre esa base. No reutilizar cuentas ni datos personales de producción.
2. Usar una configuración de pruebas explícita, sin DB_URL ni configuración cacheada que pueda cambiar el destino. Confirmar `SELECT DATABASE()` antes de crear tablas. La suite actual fuerza SQLite: cambiar únicamente las variables MySQL no la convierte en una prueba MySQL.
3. Aplicar las migraciones existentes y las nuevas exclusivamente en esa base vacía, cuando se autorice dicha comprobación.
4. Revisar `SHOW CREATE TABLE` e `information_schema.columns`: precisión 14, escala 2, campos nullable y tipos unsigned. Confirmar InnoDB, índices y modo SQL estricto.
5. Con usuarios sintéticos, comprobar las cinco columnas monetarias: cero, centavos, máximo de DECIMAL(14,2), desbordamiento y tratamiento de más de dos decimales. MySQL puede redondear valores con más decimales; el formulario deberá rechazarlos antes de persistir.
6. Verificar claves foráneas, eliminación restrictiva, posición duplicada por captura, catálogos inválidos y límites de longitud. Las validaciones de no negatividad y coherencia seguirán siendo responsabilidad de la Etapa 2B.

Esta comprobación estaba pendiente al entregar la Etapa 2A. Posteriormente se completó sobre MySQL 8.4.3 en una base temporal separada: véase [verificación MySQL y respaldo previo](verificacion-mysql-fiscal.md). Tras autorización expresa se aplicaron las tres migraciones en `wbalance_db`, con el resultado descrito en el informe de aplicación.

### Resultados de esta entrega

| Comprobación | Resultado |
| --- | --- |
| FiscalStorageTest | 45 aprobadas, 335 aserciones |
| Suite PHP completa | 399 ejecutadas: 396 aprobadas y las 3 fallas conocidas de landing; 4668 aserciones |
| Suite JavaScript completa | 39 aprobadas |
| Laravel Pint | Aprobado en modo `--test` sobre todo el proyecto |
| `git diff --check` | Aprobado |

La suite completa incluye los módulos del Sprint 1, el panel del cliente y la navegación entre panel y landing. No aparecieron fallas nuevas. Las tres fallas de `LandingPageTest` permanecen intactas y pendientes del Sprint 4; la suite completa conserva por ello código de salida 1.

Los comandos ejecutados fueron las pruebas PHP, pruebas JavaScript, Pint y comprobaciones de Git. No se ejecutó ningún comando Artisan `migrate`, `migrate:fresh`, `migrate:refresh` ni `db:*`. La preparación de las tablas ocurrió únicamente mediante `up()` en SQLite `:memory:`. Los ejemplos posteriores no forman parte de los comandos ejecutados.

## Aplicación posterior, únicamente tras autorización

Confirmar respaldo, base de destino, modo estricto y motor InnoDB. Revisar primero el SQL y aplicar únicamente estos tres archivos, evitando ejecutar otras migraciones pendientes por accidente. Los comandos siguientes se DOCUMENTAN, no se ejecutaron:

```powershell
php artisan migrate --database=mysql --pretend --path=database/migrations/2026_10_30_000001_create_fiscal_captures_table.php --path=database/migrations/2026_10_30_000002_create_fiscal_employers_table.php --path=database/migrations/2026_10_30_000003_create_fiscal_deductions_table.php
```

Después de revisar y autorizar el destino y SQL:

```powershell
php artisan migrate --database=mysql --path=database/migrations/2026_10_30_000001_create_fiscal_captures_table.php --path=database/migrations/2026_10_30_000002_create_fiscal_employers_table.php --path=database/migrations/2026_10_30_000003_create_fiscal_deductions_table.php
```

`--database=mysql` selecciona la conexión, no fija por sí solo el nombre de la base. Hay que confirmar que su configuración efectiva apunta al destino aprobado. No usar `migrate:fresh`, `migrate:refresh`, `db:wipe` ni opciones de fuerza para esta entrega. Ninguno de esos comandos se utilizó durante el trabajo.
