# WBalance — Sprint 2: informe para revisión de cierre formal

**Estado: preparado para revisión del usuario; Sprint 2 todavía no declarado cerrado.**

Este informe consolida las implementaciones y las evidencias existentes. Su elaboración es exclusivamente documental: no ejecuta pruebas de nuevo, no consulta ni modifica MySQL y no cambia código, migraciones o funcionalidades. El corte de resultados corresponde a la aplicación autorizada del 3 de noviembre de 2026, horario de Ciudad de México; los registros técnicos usan el 4 de noviembre en UTC.

## A. Objetivo del Sprint 2

Desarrollar el espacio privado del cliente y la captura manual de información fiscal por Sueldos y Salarios, con persistencia de borradores, validación, revisión y compatibilidad histórica; establecer su estructura en MySQL y una demostración local aislada. El producto de este Sprint es una captura organizada, no una estimación calculada ni una declaración fiscal.

El alcance final reemplaza el formulario nuevo de seis pasos por una pantalla de ingresos y deducciones seguida de una revisión breve. La aplicación normal mantiene cerrado el acceso a capturas reales; disponer de las tablas en MySQL no habilita la calculadora comercial.

## B. Funcionalidades desarrolladas

### Implementación original y versión final

| Componente | Implementación original del Sprint 2 | Estado final |
| --- | --- | --- |
| Panel del cliente | Inicio personalizado, navegación y secciones informativas. | Conservado: Inicio, Catálogo de servicios, Mis servicios, Calculadora fiscal, Mis resultados y Mi perfil. El catálogo enlaza al sitio público; las secciones futuras siguen informativas. |
| Perfil | Consulta de nombre, apellidos, teléfono y correo del usuario autenticado. | Solo lectura; no incluye edición ni cambio de contraseña desde el perfil. |
| Navegación | Menú lateral en escritorio y desplegable en móvil; menú de cuenta y cierre de sesión. | Encabezado móvil fijo; teclado, Escape, foco visible y devolución del foco; identidad y logotipo institucionales conservados. |
| Almacenamiento fiscal | Tres tablas, relaciones Eloquent, ejercicio del servidor y estados draft/ready. | Conservado y ampliado mediante una migración adicional; los datos anteriores mantienen su interpretación. |
| Formulario | Seis pasos: información general, situación laboral, ingresos, retenciones/subsidio, deducciones y revisión. | Versión 2: una pantalla de ingresos y deducciones más revisión breve. El formato anterior permanece como versión 1 para compatibilidad. |
| Ingresos | Importes gravados y exentos separados, referencia del patrón, preguntas laborales y estados de ISR/subsidio. | Exactamente cuatro importes por patrón, sin preguntas laborales ni datos condicionales adicionales. |
| Deducciones | Seis categorías con registros y algunos detalles particulares. | Ocho categorías, un importe anual por categoría; no se solicitan beneficiarios, niveles o facturas individuales. |
| Borradores y revisión | Guardado parcial, recuperación, correcciones y finalización. | Conservados con validación específica de la versión simplificada y confirmación de los datos revisados. |
| Demostración | Entorno local independiente para recorrer la captura sin usar datos reales. | SQLite aislado y persistente para la demostración manual; los comprobadores utilizan sus propias instancias QA. |

Archivos principales: [panel](../resources/views/client/home.blade.php), [perfil](../resources/views/client/profile.blade.php), [layout](../resources/views/components/layouts/client.blade.php), [navegación](../resources/views/components/client/navigation.blade.php), [JavaScript del panel](../resources/js/client.js), [formulario final](../resources/views/client/fiscal/simple-form.blade.php), [revisión](../resources/views/client/fiscal/simple-review.blade.php), [servicio](../app/Services/SimplifiedFiscalCaptureService.php) y [validador](../app/Services/SimplifiedFiscalCaptureValidator.php).

### Campos y comportamiento finales

| Etiqueta por patrón | Campo persistido | Interpretación |
| --- | --- | --- |
| Ingresos anuales | annual_gross_income | Total bruto anual, antes de impuestos y descuentos; incluye percepciones gravadas y exentas, aguinaldo y prima vacacional. |
| ISR retenido | isr_withheld | Retención anual del patrón, capturada manualmente. |
| Aguinaldo | annual_bonus | Componente bruto ya incluido en ingresos anuales. |
| Prima vacacional | vacation_premium | Componente bruto ya incluido en ingresos anuales. |

Agregar o retirar patrones repite los mismos cuatro campos. Se conserva al menos uno y se permiten hasta diez. El ejercicio se obtiene del servidor, actualmente 2025, y se conserva el ejercicio original de cada captura. El régimen del formato es Sueldos y Salarios.

El sistema no vuelve a sumar las prestaciones al ingreso anual. La comprobación de que aguinaldo y prima conocidos no superen el bruto es una validación de consistencia, no un cálculo de exenciones o ISR.

| Categoría de deducción | Código |
| --- | --- |
| Gastos médicos, dentales y hospitalarios | medical |
| Gastos funerarios | funeral |
| Donativos | donations |
| Intereses reales de créditos hipotecarios | mortgage_interest |
| Aportaciones complementarias de retiro | retirement |
| Primas de seguros de gastos médicos | medical_insurance |
| Colegiaturas | tuition |
| Transporte escolar obligatorio | school_transport |

Todos los importes comienzan vacíos. Un dato vacío se conserva como NULL y no equivale a cero. Para finalizar se requieren los cuatro importes de cada patrón y una respuesta expresa en las ocho categorías; se escribe cero únicamente cuando se confirma que no hubo importe. Los borradores pueden quedar incompletos, pero los importes proporcionados deben ser válidos.

Guardar cambios devuelve una captura ready a draft. La revisión guarda y muestra lo capturado; la finalización comprueba los datos persistidos y el token de revisión. Las revisiones HMAC detectan conflictos entre pestañas. ready significa que está completo el formato de captura aprobado, no que se hayan validado fiscalmente las deducciones o calculado un resultado.

### Base de datos consolidada

La evidencia posterior a la migración confirma **11 migraciones aplicadas, ninguna pendiente y 13 tablas originales conservadas**. La comprobación es la registrada en `final-verification.json`; en esta tarea documental no se realizó una nueva conexión a MySQL.

```mermaid
erDiagram
    users ||--o{ fiscal_captures : posee
    fiscal_captures ||--o{ fiscal_employers : contiene
    fiscal_captures ||--o{ fiscal_deductions : contiene
```

Las tres claves foráneas fiscales usan ON DELETE RESTRICT; no hay eliminación en cascada. Los modelos declaran las relaciones HasMany y BelongsTo correspondientes.

| fiscal_captures: campo | Tipo y función |
| --- | --- |
| id / user_id | BIGINT UNSIGNED; clave primaria y propietario referido a users.id. |
| fiscal_year | SMALLINT UNSIGNED obligatorio; ejercicio asignado por el servidor. |
| form_version | TINYINT UNSIGNED obligatorio, DEFAULT 1; el servicio de nuevas capturas asigna 2. |
| status | ENUM draft/ready, DEFAULT draft. |
| employer_count | SMALLINT UNSIGNED NULL; cantidad derivada en el flujo simplificado, sin pregunta independiente. |
| institution_type, scope_confirmed, worked_full_year, simultaneous_employers, changed_employment, has_deductions | Columnas anteriores conservadas; no son preguntas del formulario nuevo. |
| created_at / updated_at | Marcas de tiempo. |

Índice no único: `(user_id, fiscal_year, status)`.

| fiscal_employers: campo | Tipo y función |
| --- | --- |
| id / fiscal_capture_id | BIGINT UNSIGNED; clave primaria y referencia a fiscal_captures.id. |
| position | SMALLINT UNSIGNED obligatorio; orden del patrón dentro de la captura. |
| annual_gross_income / annual_bonus / vacation_premium | DECIMAL(14,2) NULL; nuevos importes brutos. |
| isr_withheld | DECIMAL(14,2) NULL; importe reutilizado por ambos formatos. |
| label, taxable_income, exempt_income, isr_state, subsidy_state, employment_subsidy | Datos anteriores conservados. Los importes anteriores gravados/exentos y de subsidio son DECIMAL(14,2) NULL; no se reinterpretan como bruto. |
| created_at / updated_at | Marcas de tiempo. |

Índice único: `(fiscal_capture_id, position)`.

| fiscal_deductions: campo | Tipo y función |
| --- | --- |
| id / fiscal_capture_id | BIGINT UNSIGNED; clave primaria y referencia a fiscal_captures.id. |
| category | ENUM obligatorio con los ocho códigos anteriores. La ampliación conserva el orden de las seis opciones originales y añade funeral y school_transport al final. |
| amount | DECIMAL(14,2) NULL. |
| education_level / beneficiary_reference | VARCHAR(30) NULL / VARCHAR(80) NULL; detalles históricos conservados y ausentes de la interfaz nueva. |
| created_at / updated_at | Marcas de tiempo. |

Índice no único: `(fiscal_capture_id, category)`. La base conserva la capacidad histórica de varios registros por categoría; el servicio simplificado guarda ocho registros, uno por categoría.

Las migraciones originales son `2026_10_30_000001_create_fiscal_captures_table`, `2026_10_30_000002_create_fiscal_employers_table` y `2026_10_30_000003_create_fiscal_deductions_table`, aplicadas en el lote 4. La migración adicional [2026_11_03_000001_add_simplified_fiscal_capture_fields.php](../database/migrations/2026_11_03_000001_add_simplified_fiscal_capture_fields.php) quedó aplicada en el lote 5, id 11, con salida 0. Añadió form_version, los tres importes nuevos y las dos categorías; no eliminó tablas o datos históricos ni modificó las migraciones originales.

| Inventario comprobado | Antes | Después |
| --- | ---: | ---: |
| Tablas | 13 | 13 |
| Usuarios | 3 | 3 |
| Roles | 2 | 2 |
| Capturas / patrones / deducciones | 0 / 0 / 0 | 0 / 0 / 0 |
| Migraciones aplicadas | 10 | 11 |
| Migraciones pendientes | 1 | 0 |

Las huellas de datos anteriores coincidieron, excepto por la nueva fila administrativa de migrations, cuyos diez registros anteriores se conservaron. Los índices y relaciones fiscales quedaron idénticos. No existían registros fiscales históricos reales en esta base; su preservación se ensayó con datos sintéticos en SQLite, no con inserciones ficticias en MySQL. Después de las pruebas se confirmó nuevamente que MySQL no había cambiado.

## C. Modificaciones solicitadas por el cliente y el contador

| Cambio comunicado | Resolución implementada |
| --- | --- |
| Reducir preguntas y utilizar la referencia visual aprobada. | Una pantalla con dos secciones y una revisión breve; el flujo de seis pasos queda como antecedente y compatibilidad, no como obligación para capturas nuevas. |
| Limitar el régimen. | Sueldos y Salarios; no se agregaron otras fuentes de ingresos. |
| Capturar prestaciones y retenciones por patrón. | Cuatro importes: ingreso anual bruto, ISR, aguinaldo y prima vacacional. |
| Evitar duplicar ingresos. | Las prestaciones son componentes incluidos en el bruto; no se suman otra vez. |
| Usar las ocho deducciones de referencia. | Se añadieron gastos funerarios y transporte escolar; cada categoría tiene un importe. |
| Retirar preguntas innecesarias. | Se retiraron de la interfaz institución, cantidad independiente de patrones, año completo, simultaneidad, cambio de empleo, detalles de beneficiarios y nivel educativo. No se añadió sueldo mensual ni captura por recibo. |
| No convertir la simplificación en otro cuestionario. | La última corrección excluyó también subsidio, otros exentos, impuesto local y preguntas condicionales que se habían considerado en propuestas intermedias. No quedaron como pendientes de interfaz del Sprint 2. |
| Conservar identidad institucional. | Tarjetas blancas, bordes redondeados, dos columnas desde 768 px y una en móvil; logotipo y navegación propios. |
| Incorporar encabezado elegante. | Fondo borgoña, título marfil «Conoce tu situación fiscal anual», destacado dorado, ejercicio dinámico y aviso informativo diferenciado. |
| Preservar información anterior. | Versión 1 para datos previos y versión 2 para el formato simplificado; migración adicional sin eliminar columnas históricas. |

La aprobación del diseño y de los campos principales se documenta **conforme a la revisión y aprobación comunicadas por el usuario en esta conversación**, incluidas la corrección definitiva del formulario, la aprobación de diseño y funcionamiento y las autorizaciones de la migración. No se dispone aquí de acta firmada, firma del contador o documento de aceptación independiente; no se inventan. Esta aprobación no equivale a una certificación de exactitud de cálculos fiscales, que no se implementaron.

## D. Requerimientos implementados y ajustes de trazabilidad

Fuente original consultada en modo de lectura: [WA_Balance_Listado_de_Requerimientos.docx](../requerimientos/WA_Balance_Listado_de_Requerimientos.docx). Los identificadores siguientes proceden de ese documento; la corrección de alcance final procede de las instrucciones posteriores del usuario. El DOCX original no se modificó.

| Requisito original | Resultado del Sprint 2 | Actualización o límite que debe registrar la matriz de requisitos |
| --- | --- | --- |
| RF-007: acceso por roles | Reutilizado y verificado en panel y captura. | Conservar autenticación, verificación de correo, autorización y propiedad; no equiparar rol cliente con autorización comercial. |
| RF-011: calculadora para docentes de secundaria | Orientación del formulario y del encabezado a ese público. | Alcance de captura restringido a Sueldos y Salarios; no se implementó comprobación automática de profesión. |
| RF-021: registro guiado y manual | Implementado según el formato final de cuatro importes por patrón y ocho deducciones. | Mantener su redacción general y actualizar la especificación derivada: pantalla de captura más revisión en lugar de seis pasos. El DOCX no impone esos seis pasos. Reflejar campos retirados, régimen, bruto que incluye prestaciones y versión histórica. |
| RF-022: validaciones | Obligatoriedad al finalizar, formato monetario, ceros/NULL, hasta diez patrones, consistencia de prestaciones, ejercicio y transacciones. | Distinguir límites operativos de topes fiscales. El máximo de cincuenta deducciones pertenece al formato histórico; la nueva interfaz contiene ocho importes agregados. Validaciones laborales, periodos y detalles retirados ya no son criterios de aceptación de la versión 2. |
| RF-025 y RN-008: aviso preliminar | Aviso visible, sin margen porcentual de error inventado. | La revisión actual no muestra un resultado calculado; el aviso debe mantenerse en el resultado futuro. |
| RF-036: panel del cliente | Base del panel, navegación y perfil implementados. | El requisito global es parcial: compras, vigencia, PDF y seguimiento profesional siguen fuera de este Sprint. |
| RF-005: edición de nombre y teléfono | No implementada; el perfil entregado es de solo lectura. | Mantener pendiente del alcance global y planificar su etapa; no marcarlo cumplido ni añadir edición en este cierre. |
| RNF-001: seguridad y privacidad | Controles de acceso, propiedad, CSRF, validación del servidor y aislamiento comprobados. | La evidencia cubre este módulo; no certifica el diseño futuro de credenciales fiscales o archivos profesionales. |
| RNF-003: adaptación y accesibilidad | Evidencia de Chrome, vistas responsivas, etiquetas, foco y teclado. | Conservar revisión humana en Edge y dispositivos físicos como complementaria; no declararla realizada. |
| RNF-005: respaldo y recuperación | Respaldo privado persistente, tamaño, cobertura y SHA-256 verificados; procedimiento de recuperación documentado. | No presentar como ensayada una restauración real. Frecuencia y responsable posteriores a la residencia siguen por definir. |
| RNF-006: mantenimiento y cambios | Cambios del contador trazados a las instrucciones comunicadas y al formato implementado. | Actualizar la especificación funcional sin inventar firmas o actas. |
| RNF-007: pruebas | Validaciones, persistencia, seguridad y compatibilidad con datos ficticios aislados comprobadas. | Las operaciones fiscales manuales y las reglas del futuro motor no se consideran probadas. |
| RNF-004: desempeño | Sin prueba de carga aportada en este cierre. | No afirmar cumplimiento de diez concurrentes o respuestas de tres segundos a partir de pruebas funcionales. |
| RF-023 / RF-024 | Sin motor ni pantalla de resultado. | Sprint 3. |
| RF-012–RF-020 y RN-001 / RN-002 | Contratación, pagos, habilitación comercial, vigencia y consumo de cálculo no implementados aquí. | Mantenerlos fuera del cierre del Sprint 2; planificación comercial del Sprint 4 según los documentos previos. |

Los criterios finales de aceptación de la captura son: borrador incompleto recuperable; modificación persistente; múltiples patrones dentro del límite; ocho categorías; importes inválidos rechazados; finalización solo tras revisión y datos completos; conservación de cero y NULL; ausencia de doble suma; separación entre usuarios y formatos; preservación del ejercicio y de los datos anteriores.

## E. Pruebas y resultados reales

Se reutilizan las evidencias de la ejecución posterior a la migración. **La suite PHP completa no está aprobada.**

| Conjunto | Resultado registrado |
| --- | --- |
| FiscalCaptureClosedTest | 1 aprobada, 69 aserciones. |
| FiscalCaptureFormTest, compatibilidad anterior | 33 aprobadas, 497 aserciones. |
| FiscalStorageTest | 45 aprobadas, 335 aserciones. |
| SimplifiedFiscalCaptureTest | 24 aprobadas, 387 aserciones. |
| Total fiscal | **103 aprobadas, 1288 aserciones, 0 fallidas.** Son parte de la suite completa, no pruebas adicionales a las 457. |
| JavaScript completo | **49 aprobadas, 0 fallidas.** |
| HTTP de demostración aislada | **7 grupos aprobados.** |
| PHP completo | **457 pruebas: 454 aprobadas, 3 fallidas conocidas; 5621 aserciones, 0 errores; salida 1.** |
| Integridad posterior a las pruebas | Sin cambios de esquema ni de datos en MySQL respecto al estado posterior a la migración. |

Las tres fallas conocidas pertenecen a `Tests\Feature\LandingPageTest` y siguen trasladadas al Sprint 4:

1. `test_public_landing_renders_the_complete_confirmed_catalog_without_database_queries`: aviso general de precios provisionales.
2. `test_mission_vision_and_illustrative_content_are_identified_as_provisional`: identificación de contenido e imágenes provisionales.
3. `test_missing_official_information_is_not_replaced_with_fictitious_contact_data`: mensaje del catálogo pendiente/vacío.

No se modificaron la landing ni esas pruebas. No aparecieron fallas nuevas en la ejecución registrada.

### Seguridad, acceso e aislamiento

| Comprobación | Evidencia técnica |
| --- | --- |
| Autenticación, sesión, correo y rol | [ClientDashboardTest](../tests/Feature/ClientDashboardTest.php), [SimplifiedFiscalCaptureTest](../tests/Feature/SimplifiedFiscalCaptureTest.php) y rutas de demostración protegidas. |
| Información de otro cliente e identificadores manipulados | Policy de propiedad; prueba `test_cross_client_access_and_forged_identifiers_are_rejected`. |
| POST sin CSRF | Primer grupo del comprobador HTTP; rechazos 419 registrados. |
| Calculadora normal bloqueada y sin rutas públicas de captura | [FiscalCaptureClosedTest](../tests/Feature/FiscalCaptureClosedTest.php), [FiscalCaptureAccess](../app/Services/FiscalCaptureAccess.php) y prueba del panel contra parámetros de URL manipulados. |
| Fallo transaccional sin registros parciales | Prueba `test_query_failure_rolls_back_replaced_rows_and_does_not_expose_sql`. |
| Datos fiscales fuera de URL, almacenamiento del navegador y mensajes SQL | Flujo POST, respuestas sin caché, pruebas de errores y comprobación de navegador con almacenamiento vacío. Los identificadores de captura en rutas no contienen importes. |
| MySQL separado de la demostración | Runtime verifica SQLite aislado; comprobador HTTP protege archivos de configuración y acceso normales; comparación final de MySQL tras las pruebas. |
| Históricos y versiones | Pruebas de preservación de atributos anteriores y rechazo de escritura desde el flujo equivocado. |

Las evidencias visuales anteriores al último ensayo HTTP incluyen **11 grupos HTTP/Chrome**, formulario y revisión a 320, 375, 390, 430, 768 y 1440 px, sin desbordamiento; columna única en móvil, barra fija, Enter/Escape y foco. Son otra ejecución documentada, no se suman como pruebas PHP o como nuevos grupos del ensayo HTTP final. Se conservaron además los resultados previos de Vite, Pint y del ajuste del encabezado; no se volvieron a ejecutar en esta tarea documental.

## F. Evidencias disponibles y capítulo 3

El [inventario de evidencias para residencia](evidencias-residencia-sprint-2.md) identifica cada archivo, su vigencia, el contenido sugerido de las figuras y los pendientes de captura. Incluye:

- Cuatro imágenes del formulario y revisión finales en `storage/app/private/previews/fiscal-simple/`.
- Imágenes anteriores del panel, navegación y perfil en directorios identificados de `D:\temp`.
- Evidencias históricas de seis pasos en `storage/app/private/previews/fiscal-capture/` y `fiscal-demo/`; no representan la interfaz final.
- Informes, JUnit, salidas de pruebas e inventarios MySQL persistentes en `D:\WBalance-Backups\wbalance_db-sprint2-20261104T050753Z-d38b302c\aplicacion-20261104T051150Z\`.

El respaldo SQL permanece en la carpeta privada superior: `wbalance_db-full.sql`, 21 545 bytes, SHA-256 `d36494c839288d6d462a30630d36339996282d44c0dfad222507e81ccf1c1ede`. No debe incorporarse su contenido ni datos personales al capítulo o al repositorio. Los anexos deben usar capturas con datos ficticios o metadatos, y conservar la distinción entre prueba automatizada, captura histórica y aprobación comunicada.

## G. Pendientes trasladados y límites

| Destino | Pendiente documentado |
| --- | --- |
| Sprint 3 | Parámetros y tarifas oficiales del ejercicio; cálculo de ISR y resultado preliminar; desglose automático gravado/exento; exenciones de prestaciones; tratamiento del subsidio y topes de deducciones. |
| Sprint 3 | Guía desplegable de topes, botón «Ver ejemplo», tabla ISR anual y desglose detallado del resultado. |
| Sprint 3 | Confirmar con el contador la suficiencia de los datos del formato para los casos admitidos. La ausencia de campos de subsidio u otros conceptos no demuestra importe cero. La propuesta de usar salario mínimo como referencia del subsidio necesita fundamento oficial por ejercicio; no constituye una condición binaria aprobada. No se investigaron ni implementaron reglas fiscales en esta tarea documental. |
| Sprint 4 | Las tres fallas conocidas de landing, catálogo centralizado y administración de servicios/precios; contratación, comprobantes, confirmación de pago y acceso comercial con vigencia de doce horas, conforme a la planificación anterior. |
| Alcance global por programar | Edición del perfil, PDF e historial de estimaciones, intervención profesional y diseño seguro de credenciales fiscales. No se presentan como funcionalidades terminadas ni se les inventa una nueva asignación de Sprint. |
| Preparación documental del cierre | Completar las figuras actuales de validación, borradores y estructura MySQL y conservar los anexos temporales; revisión del usuario y confirmación explícita de cierre. |

No se integró API del SAT, descarga automática de CFDI, carga de recibos individuales, pagos ni contratación durante este Sprint. No se habilitó la calculadora comercial tras migrar MySQL.

## H. Conclusión sobre la preparación para cierre formal

La entrega técnica del alcance final comunicado está implementada y respaldada por pruebas fiscales, JavaScript, demostración aislada e integridad de MySQL. La simplificación es una modificación aprobada del alcance de captura, no una falta de implementación de los seis pasos para usuarios nuevos.

El Sprint 2 queda **preparado para revisión de cierre formal**, con los límites globales y los pendientes de otros Sprints identificados. La suite PHP completa conserva tres fallas conocidas y no se declara aprobada. La restauración real de respaldos, las pruebas de carga y la revisión física/Edge no se afirman realizadas. Las figuras aún no disponibles son pendientes de documentación, no funcionalidades por implementar aquí.

**El cierre formal requiere la confirmación explícita del usuario. Este informe no declara cerrado el Sprint 2 ni autoriza iniciar el Sprint 3.**
