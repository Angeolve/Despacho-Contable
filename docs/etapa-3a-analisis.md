# W&A Balance — Sprint 3, Etapa 3A: análisis de la estimación fiscal preliminar

**Corte:** 14 de diciembre de 2026, Ciudad de México. **Estado:** propuesta para revisión del cliente y del contador. Este documento no aprueba reglas contables, no cierra formalmente el Sprint 2 y no autoriza las etapas 3B a 3D. No se modificaron código, dependencias ni bases de datos para prepararlo.

## 1. Estado actual del proyecto

- El proyecto usa **Laravel 12, PHP 8.2 o superior, Blade, Vite y MySQL**. La instalación PHP de lectura consultada es 8.2.12 y tiene `bcmath`, `dom` y `mbstring`; no mostró `gd`. `composer.json` y `package.json` no incluyen un generador de PDF. Esta comprobación local no demuestra las extensiones del servidor de despliegue.
- El [informe de cierre propuesto del Sprint 2](cierre-sprint-2.md) indica que su cierre formal sigue pendiente. Documenta 11 migraciones aplicadas y ninguna pendiente **en la comprobación histórica del 3 de noviembre de 2026**; no se consultó MySQL de nuevo para esta Etapa 3A.
- La captura nueva es `form_version = 2`: hasta **10 patrones**, cuatro importes por patrón (`annual_gross_income`, `isr_withheld`, `annual_bonus`, `vacation_premium`) y ocho importes anuales de deducción. El bruto ya incluye aguinaldo y prima vacacional. Una captura `ready` solo acredita que los campos están completos y revisados por el usuario; no acredita procedencia fiscal. Guardar una corrección la devuelve a `draft`. Las capturas históricas `form_version = 1` conservan otra estructura y no deben reinterpretarse automáticamente.
- Hay borradores, recuperación, validación del servidor, token de revisión y control de propiedad. Las tablas `users` y `roles` sustentan la autenticación; `fiscal_captures` pertenece a `users`, y `fiscal_employers` y `fiscal_deductions` pertenecen a la captura. Las tres relaciones fiscales usan borrado restringido.
- La aplicación normal mantiene `/cliente/calculadora` y `/cliente/resultados` como pantallas informativas. `FiscalCaptureAccess::allows()` devuelve `false`. Las rutas de captura existen en la [demostración local](demostracion-fiscal-local.md), con SQLite y cuenta ficticia, aislada de MySQL y de clientes reales. Debe mantenerse esta barrera durante Sprint 3.
- La evidencia histórica del Sprint 2 registra **103 pruebas fiscales PHP aprobadas**, **49 pruebas JavaScript aprobadas** y **tres fallas previas** en `LandingPageTest`. No se ejecutaron pruebas de nuevo en esta etapa. Hay dos cambios de trabajo preexistentes sin confirmar en `simple-form.blade.php` y `tools/fiscal-demo/Runtime.php`; no forman parte de este informe.

Los requisitos originales [RF-023 a RF-026 y RN-008](../requerimientos/WA_Balance_Listado_de_Requerimientos.docx) piden una estimación orientativa, saldo cuando corresponda, aviso visible y PDF histórico. Los requisitos comerciales y de PDF profesional quedan para etapas posteriores. El texto más reciente del Sprint 3 limita esta entrega a análisis y exige conservar el formulario simplificado.

## 2. Reglas fiscales verificadas para 2025

| Regla | Criterio comprobado | Fuente oficial |
| --- | --- | --- |
| Tarifa anual del ISR | El Anexo 8 de la RMF 2025, sección C.II, da 11 rangos para el ejercicio 2025, conforme al artículo 152 de la LISR. Es la tarifa anual, no la mensual de retenciones. | [SAT, Anexo 8 RMF 2025, páginas finales](https://www.sat.gob.mx/minisitio/NormatividadRMFyRGCE/documentos2025/rmf/anexos/Anexo8_RMF2025-30122024.pdf) y [LISR, artículo 152](https://wwwmat.sat.gob.mx/articulo/36785/articulo-152). |
| UMA | Desde el **1 de febrero de 2025**: diaria **$113.14**, mensual **$3,439.46**, anual **$41,273.52**. Hasta enero seguía vigente la UMA 2024 de $108.57 diaria. | [INEGI, UMA 2025](https://www.inegi.org.mx/contenidos/saladeprensa/boletines/2025/uma/UMA2025.pdf) e [INEGI, UMA 2024](https://www.inegi.org.mx/contenidos/saladeprensa/boletines/2024/uma/UMA2024.pdf). |
| Aguinaldo y prima vacacional | El SAT indica exención de hasta **30 UMA diarias** para aguinaldo y **15 UMA diarias** para prima vacacional. Con la UMA vigente desde febrero de 2025 equivalen a **$3,394.20** y **$1,697.10**. El límite de aguinaldo es por contribuyente sobre el total recibido de varios patrones; no se repite por patrón. Se requiere verificar fecha y requisitos de cada pago. | [SAT, beneficios del régimen de salarios](https://wwwmat.sat.gob.mx/consulta/02330/conoce-los-beneficios-del-regimen-de-salarios) y [LISR, artículo 93](https://wwwmat.sat.gob.mx/articulo/15199/articulo-93). |
| Límite general de deducciones | Menor entre **15 % del ingreso total, incluidos exentos**, y **cinco UMA anuales**. Cinco veces la UMA anual publicada por INEGI es **$206,367.60**. La [guía de preguntas SAT para la anual 2025](https://www.sat.gob.mx/minisitio/DeclaracionAnual/Personas/documentos/PreguntasFrecuentes_AnualPF2025.pdf) escribe **$206,367.36**; hay una discrepancia de $0.24 que se debe resolver antes de fijar el parámetro. La guía confirma que **los donativos consumen el límite general desde 2022**. La LISR exceptúa las aportaciones de retiro de ese límite; gastos médicos por incapacidad o discapacidad tienen excepción propia. Colegiaturas son un estímulo separado. | [LISR, artículo 151](https://wwwmat.sat.gob.mx/articulo/82615/articulo-151), [SAT, preguntas de la anual 2025](https://www.sat.gob.mx/minisitio/DeclaracionAnual/Personas/documentos/PreguntasFrecuentes_AnualPF2025.pdf) e [INEGI, UMA 2025](https://www.inegi.org.mx/contenidos/saladeprensa/boletines/2025/uma/UMA2025.pdf). |
| Gastos funerarios | Hasta una UMA anual; servicios futuros, en el ejercicio en que se utilizan. El importe agregado no verifica beneficiario, fecha ni CFDI. | [SAT, gastos funerarios](https://www.sat.gob.mx/minisitio/DeduccionesPersonales/gastos_funerarios.html) y [Reglamento LISR, artículo 266](https://wwwmat.sat.gob.mx/articulo/67856/articulo-266). |
| Donativos | Tope de **7 % de ingresos acumulables del ejercicio anterior**; **4 %** para los otorgados al sector público dentro del límite conjunto. En 2025 también consumen el límite general. Faltan el ingreso anterior y tipo de donatario. | [LISR, artículo 151, fracción III](https://wwwmat.sat.gob.mx/articulo/82615/articulo-151), [SAT, donativos](https://sat.gob.mx/minisitio/DeduccionesPersonales/donaciones.html) y [SAT, anual 2025](https://www.sat.gob.mx/minisitio/DeclaracionAnual/Personas/documentos/PreguntasFrecuentes_AnualPF2025.pdf). |
| Retiro | Hasta el menor entre **10 % de ingresos acumulables del ejercicio** y **cinco UMA anuales**, sujeto a requisitos del producto y permanencia; separado del límite general. | [SAT, aportaciones complementarias](https://www.sat.gob.mx/minisitio/DeduccionesPersonales/aportaciones_complementarias.html) y [LISR, artículo 151, fracción V](https://wwwmat.sat.gob.mx/articulo/82615/articulo-151). |
| Colegiaturas | Estímulo por **alumno y nivel**: preescolar $14,200; primaria $12,900; secundaria $19,900; profesional técnico $17,100; bachillerato $24,500. No consume el límite general. Requiere datos de alumno, nivel, escuela, comprobante y pago. | [DOF, decreto de estímulo educativo](https://dof.gob.mx/nota_detalle_popup.php?codigo=5178131) y [SAT, colegiaturas](https://sat.gob.mx/minisitio/DeduccionesPersonales/colegiaturas.html). |
| Intereses, salud y transporte | Solo intereses **reales** acreditados en constancia de crédito de vivienda que cumpla el límite de 750,000 UDI. Salud y seguros tienen requisitos de beneficiario, comprobante y pago. Transporte escolar requiere obligatoriedad o inclusión para todos, importe separado en CFDI y medio de pago aceptado. Son conceptos sujetos al límite general, salvo la excepción médica por incapacidad o discapacidad documentada. | [LISR, artículo 151](https://wwwmat.sat.gob.mx/articulo/82615/articulo-151), [SAT, transporte escolar](https://www.sat.gob.mx/minisitio/DeduccionesPersonales/transporte_escolar.html) y [SAT, deducciones personales](https://sat.gob.mx/minisitio/DeduccionesPersonales/index.html). |
| Subsidio para el empleo | Para 2025 el decreto fija un umbral de **$10,171 mensuales** y hasta **13.8 % de la UMA mensual**; enero usa **14.39 % de la UMA mensual 2024**. Su procedencia y aplicación dependen de pagos y meses. La guía de la declaración anual 2025 muestra el subsidio como partida en la determinación. No se puede inferir de un bruto anual. | [DOF, decreto del 31 de diciembre de 2024 alojado por SAT](https://wwwmatnp.sat.gob.mx/cs/Satellite?blobcol=urldata&blobkey=id&blobtable=MungoBlobs&blobwhere=1705377546123&ssbinary=true) y [SAT, guía anual 2025 de salarios](https://www.sat.gob.mx/minisitio/DeclaracionAnual/Personas/documentos/GuiaLlenado_SueldosSalarios.pdf). |

La [página de SDV](https://sdv.com.mx/herramientas/simulador-declaracion-anual/) y la captura enviada se revisaron **solo como referencia de presentación**: tarjeta principal, desglose, tabla, guía y acciones. Sus cifras o decisiones de deducibilidad no se usarán como fuente fiscal.

### Tarifa anual oficial de 2025

| Límite inferior | Límite superior | Cuota fija | Tasa sobre excedente |
| ---: | ---: | ---: | ---: |
| $0.01 | $8,952.49 | $0.00 | 1.92 % |
| $8,952.50 | $75,984.55 | $171.88 | 6.40 % |
| $75,984.56 | $133,536.07 | $4,461.94 | 10.88 % |
| $133,536.08 | $155,229.80 | $10,723.55 | 16.00 % |
| $155,229.81 | $185,852.57 | $14,194.54 | 17.92 % |
| $185,852.58 | $374,837.88 | $19,682.13 | 21.36 % |
| $374,837.89 | $590,795.99 | $60,049.40 | 23.52 % |
| $590,796.00 | $1,127,926.84 | $110,842.74 | 30.00 % |
| $1,127,926.85 | $1,503,902.46 | $271,981.99 | 32.00 % |
| $1,503,902.47 | $4,511,707.37 | $392,294.17 | 34.00 % |
| $4,511,707.38 | En adelante | $1,414,947.85 | 35.00 % |

Fuente: [Anexo 8 de la RMF 2025, sección C.II](https://www.sat.gob.mx/minisitio/NormatividadRMFyRGCE/documentos2025/rmf/anexos/Anexo8_RMF2025-30122024.pdf).

## 3. Fórmulas propuestas y alcance de cada importe

Todas las sumas de patrones se hacen una sola vez; aguinaldo y prima vacacional **no se añaden al bruto**.

1. `ingreso_bruto = Σ annual_gross_income` e `ISR_retenido = Σ isr_withheld` de los patrones de una captura `ready`, versión 2, ejercicio 2025.
2. **Exención identificada de prestaciones**, si el contador confirma elegibilidad y parámetro temporal: `exento_aguinaldo = min(Σ annual_bonus, 30 × UMA_diaria_aplicable)`; `exento_prima = min(Σ vacation_premium, 15 × UMA_diaria_aplicable)`. Ambos topes se aplican **una vez al contribuyente**, no una vez por patrón. La fecha de pago, que falta, puede cambiar la UMA aplicable en enero.
3. `ingreso_acumulable_conocido = max(0, ingreso_bruto − exento_aguinaldo − exento_prima)`. Esta cifra **no es el ingreso acumulable definitivo** si existen otros conceptos exentos o ingresos no acumulables.
4. `deducciones_registradas = Σ importes de las ocho categorías`. Para cada categoría se determina el importe **potencialmente aplicable** solo si el dato y los requisitos que lo sustentan son suficientes. El límite general es `min(0.15 × ingreso_total_incluidos_exentos, 5 × UMA_anual)`. Dentro de él se incluyen donativos, una vez aplicado su límite individual del ejercicio anterior. Retiro y colegiaturas se calculan fuera de ese límite con sus topes propios. `no_aplicado_por_tope = registrado − aplicado` solo cuando se puede justificar el cálculo; lo no comprobado se etiqueta **pendiente de revisión**, no automáticamente como deducción improcedente.
5. `base_gravable = max(0, ingreso_acumulable − deducciones_aplicables)`. Se elige la fila anual donde `límite_inferior ≤ base ≤ límite_superior`; para base cero, ISR cero sin seleccionar una fila ficticia. `excedente = base − límite_inferior`; `impuesto_marginal = excedente × tasa`; `ISR_anual = cuota_fija + impuesto_marginal`.
6. Si **todos** los créditos o partidas que modifican el saldo se conocen, `diferencia = ISR_anual − ISR_retenido − otros_acreditamientos_aplicables`. Positiva: posible saldo a cargo; negativa: posible saldo a favor, por su valor absoluto; cero: sin saldo. Un subsidio desconocido **no equivale a cero**. Sin datos suficientes solo puede mostrarse `ISR_anual − ISR_retenido` como **diferencia parcial condicionada**, sin afirmar el saldo final.
7. Propuesta de tasa efectiva, **si es informativamente válida y el denominador es positivo**: `ISR_anual_estimado / ingreso_acumulable_estimado × 100`. Es distinta de la tasa marginal del rango. El denominador y la conveniencia de mostrarla requieren validación del contador.

Se propone representar dinero en **centavos enteros de 64 bits**, con límites comprobados y porcentajes como razones enteras, sin `float`. Los importes persistidos se convertirán desde cadenas `DECIMAL` y se guardarán como cadenas decimales con dos lugares; los productos se redondearán a centavo en un punto documentado y contrastado con ejemplos independientes del SAT. El redondeo exacto en límites y agregados necesita conformidad contable.

## 4. Limitaciones del formulario actual y política de incertidumbre

| Dato ausente o no verificable | Efecto | Tratamiento propuesto |
| --- | --- | --- |
| Otros exentos de nómina, PTU, previsión social, horas extras, pagos por separación y otros regímenes | El bruto anual no permite separar ingreso gravado, exento o no acumulable completo. | Mostrar solo exenciones de prestaciones identificadas y una advertencia de alcance; no afirmar ingreso acumulable definitivo. La [guía SAT 2025](https://www.sat.gob.mx/minisitio/DeclaracionAnual/Personas/documentos/GuiaLlenado_SueldosSalarios.pdf) separa estos conceptos. |
| Fecha de pago de prestaciones y condición de generalidad | Cambian la UMA aplicable o la procedencia de la exención. | Marcar exención como estimada y pedir al contador la regla para pagos de enero; no agregar campos sin autorización. |
| Subsidio para el empleo aplicado y pagos provisionales o acreditamientos adicionales | Pueden cambiar el signo o importe del saldo. | No calcularlos a partir del ingreso anual ni tratarlos como cero. Si resultan relevantes, mostrar “requiere revisión profesional” y una diferencia parcial, no un saldo certificado. |
| Beneficiarios, CFDI, medios de pago, reembolsos y supuestos de incapacidad o discapacidad | No se comprueba la procedencia de deducciones ni la excepción médica al límite general. | Etiquetar deducciones positivas como “registradas, sujetas a comprobación”. Mantener las advertencias en el resultado y PDF. |
| Ingreso acumulable 2024 y destino de donativos | No se obtiene el tope individual del 7 % y subtope del 4 %. | Mantener donativos positivos como pendientes; no inventar un ingreso anterior. |
| Nivel, número de alumnos y escuela en colegiaturas | No se aplica el tope por persona y nivel. | Mantener colegiaturas positivas como pendientes, sin imponer un único tope agregado. |
| Constancia de intereses reales, monto del crédito y obligatoriedad del transporte escolar | No se acredita elegibilidad. | Mostrar importes capturados y advertencias, sin darles aprobación fiscal automática. |
| Capturas versión 1 | Sus ingresos gravados/exentos y subsidio tienen significado diferente. | Excluirlas del motor nuevo hasta definir una política específica de compatibilidad. |

**Regla de presentación propuesta:** el cálculo puede mostrar un **escenario numérico con la información capturada**, indicando qué partidas están pendientes. Si faltan datos capaces de cambiar el signo del resultado, la tarjeta principal debe decir **“Resultado sujeto a revisión”** en color neutro y mostrar, en su caso, la diferencia parcial con esa etiqueta; no debe anunciar un saldo a favor, a cargo o cero como conclusión. Solo clasificar el saldo cuando los elementos que lo afectan estén suficientemente determinados según una política aprobada por el contador. Este criterio es una propuesta de producto, no una regla fiscal y puede limitar los casos que reciban una cifra final con el formulario actual.

## 5. Arquitectura propuesta para el motor

```mermaid
flowchart LR
    A[Captura ready, versión 2] --> B[Validación de alcance y normalización monetaria]
    B --> C[Parámetros 2025 versionados]
    C --> D[Calculador fiscal puro]
    D --> E[Resultado y advertencias]
    E --> F[Instantánea persistida]
    F --> G[Pantalla y PDF autorizado]
```

- Crear una configuración fiscal **por ejercicio y versión** con tarifa, UMA, topes, vigencias y enlaces oficiales; mantener `config/fiscal.php` para los límites operativos. Las reglas futuras cambian mediante nuevos parámetros y versión, sin alterar resultados guardados.
- Encapsular normalización de dinero, exenciones, deducciones, selección de tarifa y saldo en clases de dominio bajo `app/Fiscal/`. El calculador recibe datos inmutables de la captura y parámetros, y devuelve importes con códigos de advertencia y estado `estimable` o `requiere_revision`; no consulta HTTP ni escribe en la base.
- Un servicio de aplicación carga una captura `ready` de versión 2 **a través del usuario autenticado**, aplica la política, calcula y guarda una instantánea en una transacción. El controlador solo autoriza, coordina y responde. Resultado, PDF y prueba usan **la misma instantánea**, sin volver a calcular silenciosamente con otra tarifa.
- La autorización debe seguir la relación usuario → captura → estimación y devolver 404 para un recurso de otro cliente. Se separará el permiso de **generar** una estimación del permiso de **consultar su historial**, porque el PDF preliminar debe seguir disponible tras vencer el acceso de cálculo, conforme a RF-026 y RN-007. La calculadora normal continúa cerrada por `FiscalCaptureAccess`; el flujo de demostración mantiene rutas y SQLite propios hasta la etapa comercial.
- El motor devuelve `no_determinado` para datos que faltan. Las advertencias se identifican con códigos estables y mensajes visibles, para mantener coherencia entre pantalla y PDF.

## 6. Archivos previstos para etapas 3B y 3C

| Acción | Archivos o ubicación | Finalidad |
| --- | --- | --- |
| Crear | `config/fiscal_years.php` | Parámetros versionados de 2025 con fuente y vigencia. |
| Crear | `app/Fiscal/` (`Money`, `FiscalYearParameters`, `EstimateCalculator`, `EstimateResult` y políticas de deducción) | Cálculo y advertencias separados de Laravel HTTP. |
| Crear | `app/Services/FiscalEstimateService.php`, `app/Models/FiscalEstimate.php`, migración nueva | Coordinación, instantánea y relaciones. |
| Crear | `app/Http/Controllers/Client/FiscalEstimateController.php`, política para estimaciones, `resources/views/client/fiscal/result.blade.php`, `resources/views/client/fiscal/pdf.blade.php` | Resultados, acceso, tabla y documento. |
| Modificar | `app/Models/FiscalCapture.php`, rutas fiscales de `tools/fiscal-demo/routes.php` y arranque `tools/fiscal-demo/Runtime.php` | Relación, navegación y actualización **solo** del SQLite de demostración durante desarrollo. |
| Modificar | `resources/views/client/fiscal/simple-review.blade.php`, `resources/views/client/fiscal/simple-form.blade.php`, `resources/css/fiscal-capture.css`, `resources/js/fiscal-simple.js` | Acción tras revisión, guía de topes y “Ver ejemplo” sin nuevos campos ni sobrescribir borradores. |
| Crear | Pruebas unitarias y de integración de estimación, PDF y aislamiento en `tests/`; actualizar `docs/` | Verificación y trazabilidad. |

`routes/web.php` y la navegación normal solo se modificarán si el acceso queda protegido por el control comercial correspondiente; no se abrirá la calculadora real en Sprint 3. Las rutas de demostración seguirán aisladas. Las ediciones de trabajo preexistentes se conservarán al implementar etapas posteriores.

## 7. Cambios de base de datos propuestos, pendientes de autorización

**Sí se propone una tabla nueva `fiscal_estimates`.** Guardar solo el cálculo en la captura mutable impediría recuperar el resultado original tras editarla o cambiar parámetros. No se proponen columnas nuevas en el formulario ni tablas separadas de tarifas.

| Campo propuesto | Propósito |
| --- | --- |
| `id`, `fiscal_capture_id` con FK `RESTRICT`, `created_at` | Identidad, origen y orden histórico. Relación 1 captura → muchas instantáneas; propietario por `fiscal_captures.user_id`, sin duplicarlo. |
| `fiscal_year`, `calculation_version`, `input_hash` | Ejercicio, versión de regla e identificación de entradas normalizadas para evitar duplicados accidentales. |
| `input_snapshot` JSON privado | Cuatro importes por patrón y ocho categorías tal como se usaron; importes como cadenas decimales, nunca `float`. |
| `parameter_snapshot` JSON privado | Tarifa, UMA, límites, vigencias, identificadores y enlaces de fuente vigentes al calcular. |
| `result_snapshot` JSON privado | Desglose monetario, rango aplicado, resultado condicional o final, tasa efectiva si procede; importes en cadenas con dos decimales. |
| `warnings` JSON, `calculation_status`, `generated_at` | Códigos de advertencia, estado de determinación y fecha de generación en UTC. |

Índice propuesto `(fiscal_capture_id, generated_at)` y unicidad de `(fiscal_capture_id, input_hash, calculation_version)` para idempotencia técnica, **sin implementar la futura regla comercial de un cálculo por compra**. El nombre mostrado en el PDF puede incluirse en la instantánea si se requiere reproducir el documento tal como se generó; debe confirmarse la política de retención de datos. La migración se diseñará como aditiva, se probará primero en SQLite aislado y **solo se ejecutará en MySQL tras autorización expresa**.

## 8. Organización propuesta de la interfaz

1. Tras finalizar la captura, ofrecer “Generar estimación preliminar” solo en la demostración autorizada. No cambiar el formulario de cuatro importes y ocho categorías.
2. Encabezar el resultado con ejercicio, importe condicionado o mensaje de revisión y aviso informativo. Usar verde para posible favor, rojo para posible cargo y neutro para cero o datos insuficientes **solo cuando la clasificación esté sustentada**; nunca presentar devolución garantizada.
3. Mostrar en tarjetas breves **Ingresos**, **Deducciones**, **ISR anual** y **Resultado**. Separar “registrado”, “considerado por topes comprobables” y “pendiente de verificación”; los importes faltantes no aparecerán como $0.00. Incluir tasa efectiva solo si se puede definir correctamente.
4. Añadir tabla anual 2025 con cuatro columnas oficiales, fuente enlazada y fila utilizada resaltada; en móvil, desplazamiento horizontal accesible o tarjetas legibles. Mantener colores borgoña `#390304`, vino `#810F1F`, verde oscuro `#002E2D`, dorado `#D5AC58` y marfil `#F8F5F0` con el layout existente.
5. Integrar guía desplegable de topes y “Ver ejemplo” con datos ficticios **solo en memoria o vista separada**. El ejemplo no enviará el formulario ni modificará un borrador. No añadir una sección extensa de metodología ni copiar la identidad de SDV.
6. Mostrar “Descargar estimación en PDF” y “Solicitar validación del contador”. Este último tendrá estado visual “Próximamente”, sin solicitud, pago, notificación ni escritura de estado.

## 9. Plan del PDF

- Candidato: [`barryvdh/laravel-dompdf`](https://github.com/barryvdh/laravel-dompdf), versión 3.x. Su [manifiesto](https://github.com/barryvdh/laravel-dompdf/blob/master/composer.json) declara PHP `^8.1` y `illuminate/support` compatible con Laravel 12; convierte una vista Blade a PDF sin un navegador externo. La compatibilidad del **servidor real**, la representación del SVG institucional, acentos y saltos de página se probarán antes de adoptarlo. No se instaló en esta etapa.
- Plantilla propia, profesional y austera: logotipo local `public/images/wa-balance-logo.svg`, nombre del cliente, fecha, ejercicio, ingresos, deducciones consideradas y pendientes, tarifa aplicada, ISR, retenciones, resultado y advertencias. Aviso visible de que no es declaración oficial ni sustituye al contador. No utilizar recursos remotos ni HTML aportado por el usuario.
- Renderizar **desde la instantánea persistida**; no recalcular al descargar. Ruta con `auth`, sesión, correo verificado, rol cliente y política de propiedad. Cargar la estimación a través de la captura del usuario, responder 404 a otros clientes, enviar `Cache-Control: no-store` y descarga adjunta. El permiso de historial será distinto del permiso de generar un cálculo; en esta etapa solo existirá en la demostración aislada. No escribir PDFs fiscales en `public/`; si se decide guardar el binario, usar almacenamiento privado y política de retención.
- La vigencia de 14 horas y el acceso comercial se resolverán en su módulo futuro. Los requisitos originales distinguen el PDF preliminar histórico del PDF profesional; esta etapa no modifica temporizadores ni contrataciones.

## 10. Plan de pruebas de 3D

| Bloque | Casos mínimos |
| --- | --- |
| Motor | Un patrón, varios patrones sin duplicar prestaciones, exenciones globales, UMA vigente, ocho categorías y límite general, funeral, retiro, donativos y colegiaturas pendientes, base cero, favor/cargo/cero y ausencia de subsidio sin inventar cero. |
| Tarifa y precisión | Los 11 rangos, cada límite inferior y superior, transición de un centavo, importes grandes, redondeo de tasas, resultado reproducible con parámetro versionado. Comparar salidas con ejercicios independientes y [tarifa oficial](https://www.sat.gob.mx/minisitio/NormatividadRMFyRGCE/documentos2025/rmf/anexos/Anexo8_RMF2025-30122024.pdf). |
| Persistencia y seguridad | Solo capturas `ready` v2 propias; edición posterior mantiene el resultado anterior; idempotencia técnica; descargas y vistas de otro cliente 404; CSRF, autenticación, rol, correo y barrera comercial; MySQL no tocado por pruebas. |
| PDF e interfaz | PDF legible con todos los campos y advertencias, logotipo/acentos, nombres largos, importes grandes, descarga autorizada, guía y ejemplo sin sobrescritura; móvil 320, 390 y 768 px, teclado y contraste; regresión de borradores, revisión y formato histórico. |

El historial del Sprint 2 deja **tres fallas anteriores y separadas**, que no deben imputarse al Sprint 3: `LandingPageTest::test_public_landing_renders_the_complete_confirmed_catalog_without_database_queries` (aviso de precios provisionales); `test_mission_vision_and_illustrative_content_are_identified_as_provisional` (leyendas de contenido ilustrativo); y `test_missing_official_information_is_not_replaced_with_fictitious_contact_data` (mensaje de catálogo vacío). La suite completa histórica tuvo 454 aprobadas y estas tres fallidas; se volverá a comparar al cierre, sin afirmar que ya se ejecutó hoy.

## 11. Decisiones que requieren autorización del contador y del cliente

1. **Suficiencia del resultado:** aceptar o ajustar la política de escenario numérico condicionado y decidir cuándo se puede mostrar favor, cargo o cero. Con el formulario actual, otros exentos, subsidio y procedencia de deducciones pueden cambiar el signo. Si se exige una cifra final en todos los casos, hacen falta datos o verificación profesional; **no se agregarán campos sin autorización**.
2. **Exenciones:** confirmar tratamiento de pagos de enero, generalidad y aplicación global de aguinaldo y prima vacacional cuando hay varios patrones; definir cómo comunicar lo no conocido.
3. **Deducciones:** aprobar el tratamiento conservador de donativos, colegiaturas, excepción médica, comprobantes y distribución del exceso del límite general. Confirmar que donativos consumen el límite general de 2025 ante guías públicas del SAT que muestran redacciones históricas distintas.
4. **Parámetros monetarios:** resolver la discrepancia de $0.24 entre cinco UMA anuales de INEGI y una cifra impresa en las preguntas frecuentes SAT; aprobar regla de redondeo y contraste con el aplicativo oficial.
5. **Subsidio, acreditamientos y tasa efectiva:** decidir si la diferencia parcial se muestra cuando el subsidio es desconocido y validar el denominador de la tasa efectiva.
6. **Persistencia y privacidad:** autorizar la migración aditiva de `fiscal_estimates`, su contenido, historial y retención del nombre en la instantánea. **No ejecutar la migración de MySQL** hasta recibir esa autorización.
7. **PDF y ejemplo:** autorizar la dependencia de PDF tras la prueba de compatibilidad y la presentación de datos ficticios sin persistencia. Aprobar los textos de aviso y las advertencias del documento.

**Puerta de avance:** con el criterio fiscal y la propuesta de esquema aprobados, iniciar 3B en la demostración aislada; después presentar migración y efectos concretos para autorizar cualquier aplicación a MySQL. Mantener cerrada la calculadora normal y posponer contratación, pagos, control comercial, solicitudes profesionales e integraciones SAT conforme al alcance indicado.
