# W&A Balance — cierre técnico del Sprint 3

**Estado al 18 de diciembre de 2026:** el usuario confirmó que comprobó personalmente el funcionamiento y diseño de la calculadora desde su cuenta de cliente en `wbalance.test` y **autorizó el cierre técnico del Sprint 3**. El acceso temporal local quedó desactivado. Este cierre técnico no aprueba definitivamente los criterios fiscales pendientes del contador ni inicia el Sprint 4. Detalle reproducible, matriz y evidencias: [Etapa 3D](etapa-3d-pruebas-finales.md).

## 1. Objetivo y requerimientos atendidos

El sprint construyó una estimación fiscal preliminar y aproximada del ISR anual 2025 para docentes de secundaria. Se atienden captura simplificada de hasta diez patrones, cuatro importes por patrón, ocho categorías de deducciones, borradores, revisión, normalización monetaria, validación doble JavaScript/Laravel, cálculo versionado, resultados comprensibles, tarifa anual con rango resaltado, historial y PDF descargable. La versión vigente es **2025.2-provisional**. El botón «Solicitar validación del contador» continúa visible y sin acción real.

El alcance final conserva el panel y menú lateral de W&A Balance. La integración temporal para **un solo cliente de prueba local** permitió la revisión en la aplicación principal y quedó desactivada al concluirla. La configuración permanece apagada por defecto, exige entorno local, autenticación, correo verificado, rol cliente e ID exacto; las políticas de propiedad siguen protegiendo las capturas y estimaciones. La calculadora para clientes continúa bloqueada hasta que se implemente la autorización comercial en Sprint 4.

## 2. Componentes desarrollados

| Área | Componentes principales |
| --- | --- |
| Captura y revisión | FiscalCaptureController, SimplifiedFiscalCaptureController, FiscalCaptureService, SimplifiedFiscalCaptureService, SimplifiedFiscalCaptureValidator, FiscalMoneyInput, vistas simple-form/simple-review y recursos fiscal-simple.js/fiscal-capture.css. |
| Motor y parámetros | EstimateCalculator, Money, config/fiscal_years.php; versión 2025.2-provisional con ocho deducciones, topes y advertencias. |
| Resultados | FiscalEstimateService, FiscalEstimateController, FiscalEstimate, FiscalEstimatePolicy, FiscalEstimateDisplay/Notice, vistas result/results-index/pdf y fiscal-results.css. |
| Integración 3D | FiscalCaptureAccess con flag local, EnsureFiscalLocalTestAccess, routes/fiscal-client.php y selección condicional en routes/web.php; menú lateral existente reutilizado. |
| Persistencia | Migración 2026_12_14_000001_create_fiscal_estimates_table.php, aplicada a MySQL en lote 6 tras respaldo y restauración de prueba. |
| Comprobación | Pruebas PHP/JS, recorrido HTTP/Chrome, verificación de DDL MySQL sin conexión, rasterización de PDF y registros de docs/evidencias/etapa-3d. |

## 3. Diseño de fiscal_estimates

La tabla propuesta añade una fila por instantánea: fiscal_capture_id con clave foránea RESTRICT, fiscal_year, calculation_version, input_hash, input_snapshot, parameter_snapshot, result_snapshot, warnings, calculation_status, generated_at y marcas de tiempo. El índice por captura/fecha permite historial; la restricción única por captura/hash/versión impide duplicar un cálculo idéntico y permite una nueva instantánea si cambian datos o versión. El modelo prohíbe actualizar o borrar una instantánea. Pantalla y PDF leen lo almacenado, sin recalcular. La prueba de migración validó relación, índices, columnas JSON y DDL MySQL/InnoDB mediante compilación aislada.

## 4. Resultados de pruebas

| Prueba | Resultado |
| --- | --- |
| Sprint 1 | 347 aprobadas, 4,276 aserciones. |
| Sprint 2 | 79 aprobadas, 901 aserciones. |
| Sprint 3 | 87 aprobadas, 854 aserciones. |
| JavaScript | 51 aprobadas. |
| HTTP/Chrome | 15 grupos aprobados; 320, 375, 390, 430, 768 y 1440 px. |
| Vite | Compilación correcta. |
| PHP general | 517 aprobadas y **3 fallidas preexistentes de LandingPageTest**, 6,088 aserciones. |
| Acceso cerrado tras revisión | 33 aprobadas, 502 aserciones; `/capturas` y `/estimaciones/1/pdf` devolvieron 404 en `wbalance.test`. |

La matriz detallada de la [Etapa 3D](etapa-3d-pruebas-finales.md#matriz-de-pruebas-funcionales-seguridad-e-interfaz) incluye entradas, esperado, obtenido y estado. La regresión cubrió acceso, CSRF, borradores, diez patrones, ocho deducciones, topes, tres signos del saldo, tarifa, resultado histórico, PDF e importe elevado. El usuario confirmó la revisión manual del funcionamiento y diseño en `wbalance.test`. Las tres fallas preexistentes de la página pública siguen abiertas y no se modificó esa página:

1. `LandingPageTest::test_public_landing_renders_the_complete_confirmed_catalog_without_database_queries`.
2. `LandingPageTest::test_mission_vision_and_illustrative_content_are_identified_as_provisional`.
3. `LandingPageTest::test_missing_official_information_is_not_replaced_with_fictitious_contact_data`.

## 5. Comparación con las declaraciones anonimizadas

| Caso | Motor 2025.2-provisional | Oficial | Diferencia |
| --- | ---: | ---: | ---: |
| Declaración 2024 sin deducciones | 5,023.16 a cargo | 5,023.00 a cargo | 0.16 |
| Declaración 2025 con deducciones | 10,179.86 a favor | 21,557.00 a favor | 11,377.14 |

El caso 1 es **solo una prueba aritmética controlada**: se aplicó el motor/tarifa 2025 a un documento 2024, cuyo segundo retenedor era asimilado a salarios; las prestaciones fueron partes exentas suministradas como entradas de prueba. En el caso 2 faltan 48,373.00 de otras exenciones presentes en la declaración y ausentes del formulario. La comprobación independiente con base y deducciones oficiales produce 21,557.19 a favor, a 0.19 del oficial por redondeo; no es un resultado alcanzable con el formulario vigente. No se modificaron las fórmulas para ajustar saldos.

## 6. Evidencias visuales y PDF

[Formulario](evidencias/etapa-3d/form-1440.png), [guía](evidencias/etapa-3d/guide-1440.png), [revisión](evidencias/etapa-3d/review-1440.png), [favor](evidencias/etapa-3d/result-favor-1440.png), [cargo](evidencias/etapa-3d/result-1440.png), [tarifa](evidencias/etapa-3d/tariff-1440.png), [historial](evidencias/etapa-3d/history-1440.png), [página real del PDF de importe alto](evidencias/etapa-3d/pdf-high-stage3d.png) y [captura de salidas de prueba](evidencias/etapa-3d/pruebas-automatizadas.png). También se conservan capturas móviles de 390 px y [el PDF privado](../storage/app/private/previews/fiscal-simple/high-amount.pdf). Todos usan información ficticia.

El PDF probado fue una página carta con logotipo, ejercicio, fecha, acentos, importes y advertencias legibles; no mostró cortes ni desbordamiento en la rasterización. La prueba del caso 2 contrastó cuatro cifras entre instantánea, HTML y PDF. La descarga de un resultado ajeno fue denegada.

## 7. Limitaciones y decisiones fiscales pendientes

La exactitud depende de datos que el formulario no solicita: otras exenciones, fechas de prestaciones, subsidio, acreditamientos, requisitos de CFDI y condiciones individuales de deducción. El contador debe validar el criterio simplificado de colegiaturas y donativos, el orden provisional del límite general, la discrepancia de cinco UMA y los demás supuestos recogidos en [Etapa 3C](etapa-3c-incorporacion-deducciones.md). Ninguna partida se presenta como verificada por el SAT. Cambios futuros requieren otra calculation_version y deben preservar los resultados anteriores.

## 8. Migración a MySQL, revisión local y conservación de datos

El 18 de diciembre se respaldó `wbalance_db`, se comprobó una restauración temporal y se aplicó únicamente la migración autorizada. Las tablas de usuarios, roles y datos fiscales anteriores conservaron recuentos, contenido y estructura. El procedimiento y la huella del respaldo constan en [Etapa 3D](etapa-3d-pruebas-finales.md#respaldo-migración-y-acceso-local-comprobados). No se usó `migrate:fresh` ni se borraron instantáneas históricas.

La cuenta cliente ID 1 generó una captura con un patrón, ocho filas de deducciones y una estimación `2025.2-provisional`; el usuario confirmó el funcionamiento y diseño. Las variables `WBALANCE_FISCAL_LOCAL_TEST_ENABLED` y `WBALANCE_FISCAL_LOCAL_TEST_CLIENT_ID` ya no están en el `.env` local; se limpiaron las cachés de configuración y rutas. `route:list` no registra rutas de captura ni PDF y los accesos HTTP a `/capturas` y `/estimaciones/1/pdf` devuelven 404. `/cliente/calculadora` conserva la pantalla informativa. Una auditoría de MySQL antes y después de desactivar el acceso confirmó **las mismas filas y huellas de datos** en usuarios, roles, capturas, patrones, deducciones y estimaciones; permanecen 1 captura y 1 estimación. No se eliminaron registros ni se ejecutaron migraciones adicionales.

## 9. Trabajo posterior y decisión de cierre

Sprint 4 deberá abordar contratación, confirmación de pagos, vigencia de doce horas, límite de un cálculo por compra y solicitudes reales de validación. No se inició. Tampoco se implementaron temporizadores ni integración SAT, ni se abrió la calculadora a clientes reales.

**Decisión:** el usuario aprobó el cierre técnico del Sprint 3 el 18 de diciembre de 2026. Quedan abiertos para seguimiento los tres casos de `LandingPageTest` y la validación profesional de los criterios fiscales. No se habilita la calculadora a clientes ni se inicia Sprint 4 con esta decisión.

## 10. Resumen para documentación de residencia

| Requerimiento implementado | Evidencia disponible |
| --- | --- |
| Captura simplificada, hasta diez patrones, ocho deducciones, importes mexicanos y borradores | [Matriz de pruebas](etapa-3d-pruebas-finales.md#matriz-de-pruebas-funcionales-seguridad-e-interfaz), [formulario](evidencias/etapa-3d/form-1440.png), [vista móvil](evidencias/etapa-3d/form-390.png) y [revisión](evidencias/etapa-3d/review-1440.png). |
| Estimación preliminar versionada, topes, guía y tarifa anual ISR | [Guía](evidencias/etapa-3d/guide-1440.png), [saldo a favor](evidencias/etapa-3d/result-favor-1440.png), [saldo a cargo](evidencias/etapa-3d/result-1440.png), [rango ISR](evidencias/etapa-3d/tariff-1440.png) y [pruebas fiscales](etapa-3d-pruebas-finales.md#comparación-fiscal-controlada). |
| Resultados históricos y PDF desde instantánea privada | [Historial](evidencias/etapa-3d/history-1440.png), [página de PDF](evidencias/etapa-3d/pdf-high-stage3d.png) y [pruebas automatizadas](evidencias/etapa-3d/pruebas-automatizadas.png). |
| Seguridad e integración local con cuenta registrada | [Matriz de seguridad y HTTP/Chrome](etapa-3d-pruebas-finales.md#matriz-de-pruebas-funcionales-seguridad-e-interfaz), aprobación manual del usuario y comprobación del bloqueo tras retirar el acceso temporal. |
| Persistencia MySQL sin pérdida de registros | [Respaldo, migración y auditoría](etapa-3d-pruebas-finales.md#respaldo-migración-y-acceso-local-comprobados); recuentos y huellas antes/después del cierre técnico. |
