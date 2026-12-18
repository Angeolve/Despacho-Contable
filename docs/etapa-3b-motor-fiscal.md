# W&A Balance — Etapa 3B: motor fiscal preliminar

**Estado:** desarrollo técnico terminado para el ejercicio 2025 en entorno aislado. Los criterios fiscales señalados como provisionales requieren validación del contador. No se ha aplicado la migración en MySQL ni se ha abierto la calculadora a clientes reales.

## 1. Funcionalidad entregada

El motor recibe una captura `ready` de la versión 2, de uno a diez patrones, con los cuatro importes aprobados por patrón y las ocho categorías de deducción existentes. Consolida importes, calcula exenciones y topes conocidos, aplica la tarifa anual 2025 y devuelve una **diferencia numérica condicionada**: posible favor, cargo o cero. Separa el importe registrado, el considerado en el escenario y el pendiente de revisión. No cambia el formulario ni determina datos ausentes.

Los importes se procesan como centavos enteros y se guardan como cadenas decimales de dos posiciones. Las tasas se guardan como puntos base enteros. El resultado incluye el renglón de tarifa, excedente, impuesto marginal, cuota fija, ISR anual, retenciones, tasa efectiva y advertencias con códigos estables. La tasa efectiva usa `ISR anual / ingreso acumulable estimado`, distinto de la tasa marginal del renglón.

La generación y la consulta histórica son operaciones separadas. La generación exige la barrera actual de acceso a captura, una captura propia `ready` y la versión 2; por ello sigue cerrada en la aplicación normal. La consulta histórica comprueba propiedad y puede continuar cuando caduque la posibilidad de generar. No se agregó ruta pública ni interfaz de resultados. La misma entrada normalizada y versión reutilizan la estimación existente; una entrada o versión nueva produce otra instantánea. Si los parámetros cambian sin subir la versión, se rechaza la reutilización de un resultado antiguo. La unicidad es técnica y **no** representa la regla comercial futura de un cálculo por compra.

## 2. Archivos

| Acción | Archivos | Función |
| --- | --- | --- |
| Crear | `config/fiscal_years.php` | Parámetros 2025, versión, fuentes, tarifa, UMA, topes y orden provisional de aplicación del límite general. |
| Crear | `app/Fiscal/Money.php`, `AnnualTariff.php`, `EstimateCalculator.php` | Precisión monetaria, tarifa y cálculo independiente de HTTP. |
| Crear | `app/Services/FiscalEstimateService.php`, `app/Models/FiscalEstimate.php`, `app/Policies/FiscalEstimatePolicy.php` | Instantáneas, acceso por propietario e inmutabilidad a través de Eloquent. |
| Crear | `database/migrations/2026_12_14_000001_create_fiscal_estimates_table.php` | Tabla aditiva, clave foránea e índices. |
| Modificar | `app/Models/FiscalCapture.php` | Relación de una captura a varias estimaciones. |
| Crear | `tests/Unit/FiscalEstimateCalculatorTest.php`, `tests/Feature/FiscalEstimateServiceTest.php`, `tools/fiscal-demo/check-estimate.php` | Ejercicios independientes, pruebas en SQLite y comprobación en demostración desechable. |
| Crear | `docs/etapa-3b-motor-fiscal.md` | Registro de esta entrega. |

Los cambios de trabajo que ya existían en `resources/views/client/fiscal/simple-form.blade.php`, `tools/fiscal-demo/Runtime.php` y el informe `docs/etapa-3a-analisis.md` se conservaron. Ninguno de los dos archivos de implementación preexistentes fue editado durante 3B.

## 3. Fórmulas implementadas

1. `bruto = Σ ingreso_anual_bruto_por_patrón`; `retenido = Σ ISR_retenido_por_patrón`. Aguinaldo y prima vacacional **ya están incluidos** en el bruto y no se vuelven a sumar. El motor rechaza que ambas prestaciones juntas superen el bruto de un patrón.
2. `aguinaldo_exento = min(Σ aguinaldo, 30 × UMA diaria)`; `prima_exenta = min(Σ prima, 15 × UMA diaria)`. Cada tope se usa **una vez por contribuyente**, tras consolidar los patrones. Por falta de fecha de pago se supone la UMA diaria de $113.14 vigente desde febrero de 2025 para todas las prestaciones; este criterio es provisional.
3. `acumulable_escenario = max(0, bruto − aguinaldo_exento − prima_exenta)`. Otros conceptos exentos de nómina no están identificados en el formulario.
4. `tope_general = min(15 % × bruto, $206,367.60)`. Se considera el bruto, incluidos los conceptos exentos identificados. El orden técnico provisional para repartir el tope entre importes agregados es: médicos, funerarios, intereses hipotecarios reales, seguro médico y transporte escolar. Los funerarios tienen además el tope individual de una UMA anual ($41,273.52). La excepción médica por incapacidad o discapacidad no se presupone.
5. `tope_retiro = min(10 % × acumulable_escenario, $206,367.60)`, fuera del tope general. Los donativos quedan **pendientes**, porque faltan ingreso acumulable 2024 y tipo de donatario; sus límites de 7 % y 4 % permanecen configurados para una decisión posterior. Las colegiaturas quedan **pendientes**, porque faltan nivel y número de alumnos; los topes por nivel están configurados, sin inventar un alumno. Los importes considerados para otras categorías **presuponen** requisitos, CFDI, beneficiario y medios de pago válidos; no se presentan como comprobados.
6. `base = max(0, acumulable_escenario − deducciones_consideradas)`. Para la fila de la [tarifa anual 2025 del SAT](https://www.sat.gob.mx/minisitio/NormatividadRMFyRGCE/documentos2025/rmf/anexos/Anexo8_RMF2025-30122024.pdf) cuya cota contiene la base: `excedente = base − límite_inferior`; `marginal = redondeo_a_centavos(excedente × tasa_marginal)`; `ISR_anual = cuota_fija + marginal`. Base cero produce ISR cero y ninguna fila.
7. `diferencia_firmada = ISR_anual − retenido`. Positiva indica posible cargo; negativa, posible favor; cero, sin diferencia. El subsidio para el empleo y otros acreditamientos desconocidos **no se suman ni se sustituyen por cero**: se identifican como ausentes. El estado es `requires_review` si hay donativos o colegiaturas pendientes, si la diferencia es cero, si el importe podría ser sensible a un subsidio anual teórico, o si las deducciones consideradas cambian el signo frente al escenario sin ellas. En los demás casos es `conditional`. Ambos estados son preliminares; `requires_review` conserva el número calculado como diferencia parcial.

Los parámetros y supuestos se guardan con la versión `2025.1-provisional`. El valor de cinco UMA anuales autorizado, **$206,367.60**, surge de la [UMA anual 2025 de INEGI](https://www.inegi.org.mx/contenidos/saladeprensa/boletines/2025/uma/UMA2025.pdf). La [pregunta frecuente de la anual 2025 del SAT](https://www.sat.gob.mx/minisitio/DeclaracionAnual/Personas/documentos/PreguntasFrecuentes_AnualPF2025.pdf) publica **$206,367.36**; la diferencia de $0.24 está pendiente de validación. Cualquier corrección de parámetros exige cambiar la versión antes de generar nuevos resultados, para conservar el significado de las instantáneas anteriores.

## 4. Estructura de `fiscal_estimates`

| Campo | Tipo y propósito |
| --- | --- |
| `id` | Clave primaria. |
| `fiscal_capture_id` | FK a `fiscal_captures`, `RESTRICT` al borrar; propietario heredado de la captura. |
| `fiscal_year`, `calculation_version`, `input_hash` | Ejercicio, versión del motor y SHA-256 de la entrada normalizada. |
| `input_snapshot`, `parameter_snapshot`, `result_snapshot`, `warnings` | JSON privado de la captura usada, reglas, desglose calculado y avisos. |
| `calculation_status`, `generated_at` | Estado condicionado y fecha de generación. |
| `created_at`, `updated_at` | Tiempos de Eloquent; las instantáneas no se actualizan ni borran por el modelo. |

Índice `(fiscal_capture_id, generated_at)` y restricción única `(fiscal_capture_id, input_hash, calculation_version)`. La reversión de la migración se rechaza si ya hay estimaciones. La tabla aún **no existe en MySQL `wbalance_db`**.

## 5. Ejemplos numéricos independientes

| Caso ficticio | Operación comprobable | Resultado |
| --- | --- | --- |
| Dos patrones | Brutos $300,000 + $200,000; aguinaldos $20,000 y primas $6,000 incluidos en bruto; exenciones globales $3,394.20 y $1,697.10; retenido $80,000. | Acumulable $494,908.70; ISR $88,290.05; **posible cargo $8,290.05**, `conditional`. Este caso se ejecutó en el SQLite desechable de la demostración. |
| Un patrón, precisión de centavos | Bruto $100,000.01, retenido $0.01. Tarifa: $4,461.94 + ($100,000.01 − $75,984.56) × 10.88 %. | ISR $7,074.82; **posible cargo $7,074.81**. |
| Diez patrones y topes | Bruto total $2,000,000; médicos registrados $300,000; retiro registrado $300,000. Topes: $206,367.60 general y $200,000 retiro. | Deducciones consideradas $406,367.60; base $1,593,632.40; ISR $422,802.35. |
| Un patrón, signos | Bruto $100,000 sin prestaciones ni deducciones: ISR $7,074.82. | Retenido $0: posible cargo $7,074.82; retenido $10,000: posible favor $2,925.18; retenido $7,074.82: sin diferencia. El favor y el cero requieren revisión por sensibilidad a partidas ausentes. |

Estos resultados son escenarios aritméticos con supuestos; no equivalen a una declaración ni a un saldo aprobado por el SAT.

## 6. Pruebas ejecutadas

- `php vendor/bin/phpunit tests/Unit/FiscalEstimateCalculatorTest.php tests/Feature/FiscalEstimateServiceTest.php`: **22 pruebas, 132 aserciones, todas aprobadas**. Cubren los once renglones y transiciones por centavo, diez patrones, exenciones, topes, tres signos, redondeo, pendientes, instantáneas, idempotencia, cambio de parámetros sin nueva versión, borradores, capturas legadas y protección entre clientes. Se usó SQLite `:memory:` con claves foráneas.
- `php tools/fiscal-demo/check-estimate.php`: **aprobado**. Creó un SQLite temporal con identificador único, migró allí la tabla nueva, calculó el ejemplo de dos patrones, comprobó idempotencia y limpió esa instancia.
- `php vendor/bin/phpunit`: corrida completa final **479 pruebas, 5,753 aserciones, 3 fallas**. Las tres fallas son las mismas preexistentes de `LandingPageTest`: `test_public_landing_renders_the_complete_confirmed_catalog_without_database_queries`, `test_mission_vision_and_illustrative_content_are_identified_as_provisional` y `test_missing_official_information_is_not_replaced_with_fictitious_contact_data`. Corresponden a textos de la portada ajenos al motor; los otros **476 casos** pasaron.

## 7. Advertencias y límites fiscales

- Fecha de pago de aguinaldo y prima vacacional desconocida; UMA de febrero a diciembre de 2025 aplicada provisionalmente a todas las prestaciones. Elegibilidad de exenciones sin comprobar.
- El formulario no separa otros ingresos exentos o no acumulables, no registra ingresos ajenos a salarios ni permite verificar todos los datos de nómina. El acumulable y el ISR son escenarios.
- Subsidio para el empleo no determinable a partir del ingreso anual; otros acreditamientos tampoco se conocen. La diferencia calculada puede cambiar.
- Los importes de deducción considerados dependen de CFDI, pagos, beneficiarios y reglas particulares no verificados. Los donativos y colegiaturas se mantienen pendientes; la excepción médica por incapacidad o discapacidad tampoco se aplica automáticamente.
- El orden de distribución del tope general es provisional. La tasa efectiva tiene como denominador el ingreso acumulable estimado; no expresa la tasa marginal ni una carga fiscal definitiva.

## 8. Decisiones pendientes del contador

Validar la UMA aplicable a pagos de enero y los requisitos de exenciones con varios patrones; resolver la diferencia de $0.24 en cinco UMA anuales; aprobar el orden de distribución del tope general y la forma de tratar la excepción médica; confirmar requisitos y topes de retiro, donativos y colegiaturas cuando existan datos suficientes; decidir la presentación de subsidio, acreditamientos y signos sensibles; contrastar reglas de redondeo y resultados con el aplicativo oficial. Una decisión fiscal distinta requerirá nueva versión de parámetros y conservará intactas las estimaciones anteriores.

## 9. Revisión local

Desde la raíz del proyecto, con PHP 8.2 y `pdo_sqlite`:

```powershell
php vendor/bin/phpunit tests/Unit/FiscalEstimateCalculatorTest.php tests/Feature/FiscalEstimateServiceTest.php
php tools/fiscal-demo/check-estimate.php
php vendor/bin/phpunit
```

El segundo comando crea y elimina su propia instancia ficticia de SQLite. No hay botón de cálculo en la demostración visual durante 3B: la interfaz de resultados, tabla resaltada, guía de topes, «Ver ejemplo», PDF desde instantánea y botón provisional de validación pertenecen a 3C. La referencia visual del [simulador de SDV](https://sdv.com.mx/herramientas/simulador-declaracion-anual/) queda reservada para esa etapa.

## 10. Alcance de base de datos y acceso

No se ejecutó la migración en MySQL ni se modificó `wbalance_db`. La única migración efectiva de `fiscal_estimates` se ejecutó en SQLite de pruebas y en una instancia temporal y desechable de demostración. No se añadieron rutas de cálculo a la aplicación normal ni se habilitó a clientes reales. Se espera autorización expresa antes de migrar MySQL e iniciar la Etapa 3C.
