# W&A Balance — Ajustes finales de la Etapa 3C

**Estado de este informe:** registro histórico de los ajustes y de la propuesta de política antes de su autorización técnica. El usuario autorizó después incorporar colegiaturas y donativos al motor de demostración; la implementación y las pruebas de `2025.2-provisional` constan en [la continuación de 3C](etapa-3c-incorporacion-deducciones.md). La validación fiscal definitiva del contador sigue pendiente. No se inicia 3D ni se cierra Sprint 3.

La [referencia visual SDV](https://sdv.com.mx/herramientas/simulador-declaracion-anual/) se consultó para facilidad de captura y organización del resultado; se conservaron el diseño W&A Balance y las reglas fiscales verificadas por separado.

## 1. Cambios realizados

- Se conservan los cuatro campos por patrón, hasta diez patrones, las ocho categorías, borradores y revisión. Los importes vacíos se guardan como `0.00` y se muestran como `$0.00 MXN` en revisión; el formulario nuevo comienza visualmente vacío. Un cero usado para estimar no certifica que el concepto no exista. Se exige ingreso anual positivo de al menos un patrón para finalizar y se impide que aguinaldo más prima superen su bruto.
- JavaScript formatea al salir del campo y valida antes de enviar. Laravel normaliza y valida de nuevo obligatoriamente. Se aceptan enteros, uno o dos decimales, `.50`, comas de miles correctas, `$` y espacios exteriores. Se rechazan negativos, letras, emojis, notación científica, agrupaciones incorrectas (`3,40`), formatos ambiguos (`3.400,50`), más de dos decimales y más de doce dígitos enteros. El dinero se procesa con cadenas y centavos enteros.
- La guía desplegable permanece contraída y muestra los topes configurados de 2025. Las ayudas de colegiaturas y donativos explican qué importe anotar y que **actualmente permanece pendiente y no reduce el cálculo**.
- La tarjeta dice «Resultado de tu estimación preliminar»: verde petróleo para posible favor, vino para posible cargo y neutro para cero. Si el estado requiere revisión, conserva cifra y signo, e indica que es el escenario calculado. Se mantienen tasa efectiva, cuatro secciones, tarifa y rango resaltado. La etiqueta es «Deducciones consideradas en la estimación».
- Pantalla y PDF usan el aviso general solicitado y advertencias breves agrupadas. Los códigos, mensajes técnicos, parámetros provisionales y discrepancia UMA siguen completos en las instantáneas y la documentación. El PDF lee la estimación histórica sin recalcular; el botón de validación continúa deshabilitado.

Al editar un borrador guardado, los ceros normalizados se muestran como ceros: el esquema no distingue entre «campo dejado vacío» y «cero escrito». La interfaz aclara que esto no equivale a confirmar ausencia fiscal. No se eliminaron ni recalcularon capturas o estimaciones históricas.

## 2. Pruebas de importes y recorrido

`FiscalMoneyInputTest` confirma `3400`, `3,400` y `3,400.00` → `3400.00`, `.50` → `0.50`, ` $ 1,250,000.99 ` → `1250000.99`, blancos → `0.00`, precisión de centavos y rechazo de formatos inválidos. `FiscalManualCasesTest` confirma que las tres escrituras de `3400` producen el mismo resultado completo del motor. Una prueba HTTP recorre captura de ` $ 3,400.50 ` y `.50`, guardado y recuperación del borrador, revisión con campos vacíos en `$0.00`, finalización, estimación desde la instantánea normalizada y descarga PDF. JavaScript prueba formato al perder foco, ingresos positivos y coherencia de prestaciones; la validación del servidor no depende de él. La prueba HTTP real comprueba también datos variables, idempotencia, seguridad y PDF privado.

Chrome comprobó guía contraída/abierta, formulario, revisión y resultado a 320, 375, 390, 430, 768 y 1440 px. Las capturas están en `storage/app/private/previews/fiscal-simple/`. El [PDF ficticio](../storage/app/private/previews/fiscal-simple/estimate.pdf) se renderizó con PDF.js en una página carta; su [imagen de revisión](../storage/app/private/previews/pdf-qa/page-1.png) permite verificar logotipo, acentos, cifras y avisos. Los archivos permanecen fuera de `public/`.

## 3. Caso controlado 1: declaración 2024 sin deducciones

Entradas anonimizadas: bruto `311821.00 + 33796.00 = 345617.00`, retenido `45545.00 + 2196.00 = 47741.00`, aguinaldo `3257.00`, prima `1629.00`, deducciones cero. Las prestaciones se suministraron como **partes exentas de prueba**, aunque el formulario denomina brutos a sus campos; el segundo retenedor fue asimilado a salarios. Se ejecutó el **motor y la tarifa configurados para 2025**, por lo que esto es únicamente un contraste aritmético, no una estimación fiscal válida para 2024.

| Concepto | Cálculo controlado | Declaración aportada |
| --- | ---: | ---: |
| Bruto | $345,617.00 | — |
| Exención considerada | $4,886.00 | Partes exentas dadas como entrada |
| Acumulable y base | $340,731.00 | — |
| ISR anual | $52,764.16 | — |
| Retenido | $47,741.00 | — |
| Cargo | **$5,023.16** | **$5,023.00** |

La diferencia observada es **$0.16**. No se modificó ninguna fórmula para eliminarla. La coincidencia cercana no resuelve la diferencia de ejercicio, la clasificación de asimilados ni el redondeo oficial.

## 4. Caso controlado 2: declaración 2025 con deducciones

Entrada: bruto `$510,619.00`, retenido `$82,260.00`, aguinaldo `$3,394.00`, prima `$1,697.00`, gastos médicos `$17,963.00`, seguro médico `$28,776.00`, colegiaturas fiscalmente deducibles declaradas `$32,800.00`. Las demás deducciones son cero. Aguinaldo y prima son partes exentas usadas como entradas de control. La declaración identifica además PTU exenta `$1,697.00`, vales `$38,271.00` y otros salarios exentos `$8,405.00`: **$48,373.00** de exenciones que el formulario no identifica.

| Concepto | A. Motor vigente | B. Colegiaturas simuladas | C. Base oficial, solo tarifa | Declaración oficial |
| --- | ---: | ---: | ---: | ---: |
| Acumulable | $505,528.00 | $505,528.00 | $457,155.00 | $457,155.00 |
| Deducciones consideradas | $46,739.00 | $79,539.00 | $79,539.00 | $79,539.00 |
| Base | $458,789.00 | $425,989.00 | $377,616.00 | $377,616.00 |
| ISR anual | $79,794.70 | $72,080.14 | $60,702.81 | $60,703.00 |
| Favor | **$2,465.30** | **$10,179.86** | **$21,557.19** | **$21,557.00** |

A queda **$19,091.70** por debajo del favor oficial. B suma hipotéticamente colegiaturas y mejora el favor en **$7,714.56**, pero aún queda **$11,377.14** por debajo del oficial. La base B supera la oficial por los **$48,373.00** de exenciones no capturadas; la diferencia aritmética B→C en favor es **$11,377.33**. C queda a **$0.19** del oficial por redondeo y usa el acumulable oficial **solo para verificar la tarifa**: el formulario actual no puede obtener C. `FiscalManualCasesTest` reproduce A con el motor vigente y B/C como comprobaciones independientes; B no se aplica a estimaciones persistidas.

## 5. Política propuesta para aprobación del contador

**Colegiaturas.** Un campo con la suma que el usuario considera ya fiscalmente deducible por alumno y nivel. Topes anuales configurados: preescolar `$14,200`, primaria `$12,900`, secundaria `$19,900`, técnico `$17,100`, bachillerato `$24,500`; si un alumno cursó dos niveles, rige el mayor. Propuesta: considerar ese importe **fuera del límite general**, con aviso de que no se verificaron alumno, nivel, CFDI ni pago. No inventar alumnos ni un tope agregado. [SAT: colegiaturas](https://sat.gob.mx/minisitio/DeduccionesPersonales/colegiaturas.html) y [FAQ anual 2025](https://www.sat.gob.mx/minisitio/DeclaracionAnual/Personas/documentos/PreguntasFrecuentes_AnualPF2025.pdf).

**Donativos.** Un campo con el importe que el usuario considera fiscalmente deducible. El tope individual para personas físicas es **7% del ingreso acumulable del ejercicio anterior**, **4%** para donativos al sector público y **7% en conjunto**. Para 2025, el [SAT también los incluye en el límite general](https://www.sat.gob.mx/minisitio/DeclaracionAnual/Personas/documentos/PreguntasFrecuentes_AnualPF2025.pdf). Propuesta: incluir el importe bajo el supuesto explícito de que cumple el límite individual y los requisitos del donatario/CFDI, aplicando además el remanente del límite general. Mantener orden de aplicación explícito y versionado; con el orden actual, otros conceptos generales se asignan antes que donativos. No inferir ingresos de 2024 ni tipo de donatario. [SAT: artículo 151](https://wwwmatnp.sat.gob.mx/articulo/82615/articulo-151) y [orientación de donatarias](https://wwwmat.sat.gob.mx/consulta/70077/conoce-las-ventajas-de-ser-donataria-autorizada).

El contador debe aprobar o corregir estos supuestos, el orden de asignación y los textos. También siguen pendientes UMA, fechas y requisitos de exención, excepción médica, subsidio y acreditamientos de 3B. Si se aprueba un cambio, se requiere una **nueva `calculation_version`** y nuevas instantáneas para los resultados futuros; las históricas permanecen intactas. No se establece margen de error fijo.

## 6. Archivos, aislamiento y acceso

Modificados: `SimplifiedFiscalCaptureValidator.php`, `SimplifiedFiscalCaptureService.php`, `SimplifiedFiscalCaptureController.php`, `FiscalEstimateController.php`, `SimplifiedFiscalForm.php`, `resources/js/fiscal-simple.js`, `resources/views/components/client/fiscal-money.blade.php`, las vistas `simple-form`, `simple-review`, `result` y `pdf`, `resources/css/fiscal-results.css`, `tools/fiscal-demo/check.mjs` y pruebas de captura/presentación/JavaScript. Creados: `app/Support/FiscalMoneyInput.php`, `FiscalEstimateNotice.php`, `tests/Unit/FiscalMoneyInputTest.php`, `FiscalManualCasesTest.php` y este informe.

La aplicación normal no recibió rutas ni apertura comercial. **MySQL `wbalance_db` no se modificó**; pruebas y demostración usan SQLite aislado. No se almacenaron nombres, RFC, cuentas u otros identificadores procedentes de las declaraciones de prueba. No se implementaron pagos, temporizadores, SAT ni validación profesional real.

**Pruebas finales:** captura, motor, resultados y normalización pasaron **79 pruebas y 724 aserciones**; JavaScript pasó **51 pruebas**; HTTP y Chrome aprobaron **13 grupos**, y Vite compiló los recursos. La suite PHP completa ejecutó **512 pruebas y 5,958 aserciones**; sus únicas **3 fallas** son las preexistentes de `LandingPageTest`: `test_public_landing_renders_the_complete_confirmed_catalog_without_database_queries`, `test_mission_vision_and_illustrative_content_are_identified_as_provisional` y `test_missing_official_information_is_not_replaced_with_fictitious_contact_data`. La portada no se modificó.

Demostración: `http://127.0.0.1:8077` con cliente ficticio. Para reiniciar desde PowerShell en `D:\laragon\www\wbalance`:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\tools\Start-FiscalDemo.ps1 -Php D:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe -Stop
powershell -NoProfile -ExecutionPolicy Bypass -File .\tools\Start-FiscalDemo.ps1 -Php D:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe -Port 8077
```

No ejecutar `-Clean`: eliminaría los borradores ficticios. La revisión del usuario y la aprobación fiscal del contador siguen pendientes antes de 3D.
