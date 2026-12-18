# W&A Balance — Etapa 3C: incorporación técnica de colegiaturas y donativos

**Estado:** política simplificada autorizada por el usuario para comprobación técnica en la demostración local. Revisión fiscal definitiva del contador pendiente. No se inicia la Etapa 3D ni se cierra el Sprint 3.

Este informe continúa [los ajustes finales de 3C](etapa-3c-ajustes-finales.md). La versión nueva del motor para el ejercicio 2025 es **`2025.2-provisional`**. Los parámetros monetarios y la tarifa 2025 permanecen iguales a `2025.1-provisional`; cambia la asignación de dos deducciones y el orden versionado del límite general.

## Política implementada y sus efectos

| Categoría | Tratamiento de `2025.2-provisional` | Supuesto no comprobado |
| --- | --- | --- |
| Gastos médicos, dentales y hospitalarios | Participan en el límite general. | Requisitos, CFDI y posible excepción por incapacidad o discapacidad. |
| Gastos funerarios | Hasta una UMA anual y, después, dentro del límite general. | Beneficiario, fecha, comprobantes y pago. |
| Intereses reales hipotecarios | Participan en el límite general. | Que sean intereses reales deducibles de la constancia. |
| Primas de seguros médicos | Participan en el límite general. | Requisitos del seguro, beneficiario y comprobante. |
| Transporte escolar obligatorio | Participa en el límite general. | Obligatoriedad y comprobante. |
| Donativos | El importe declarado se somete al **remanente del límite general**, después de las cinco categorías anteriores. Su parte que exceda ese remanente aparece como no aplicada por límite comprobable. | El usuario ya respetó el 7% de ingresos acumulables del ejercicio anterior, el 4% para donativos al sector público, el 7% conjunto, la autorización del donatario y los demás requisitos. El formulario no conoce ingresos del año anterior ni tipo de donatario. |
| Aportaciones complementarias de retiro | Hasta 10% del ingreso acumulable estimado o cinco UMA anuales, lo menor, fuera del límite general. | Constancia y requisitos individuales. |
| Colegiaturas | **Se considera íntegro el importe declarado**, fuera del límite general. No se calcula un tope agregado. | El usuario sumó importes fiscalmente deducibles y respetó topes por alumno y nivel, CFDI, escuela y pago. El formulario no conoce alumnos ni niveles. |

El orden exacto de asignación del límite general queda en `config/fiscal_years.php`: **médicos → funerarios → intereses reales hipotecarios → seguros médicos → transporte escolar → donativos**. Esto preserva el orden anterior entre las cinco categorías ya aplicadas y deja donativos al final. Retiro y colegiaturas se calculan por separado. Todos los importes se procesan como cadenas decimales y centavos enteros. `pending_review_total` queda en cero para colegiaturas y donativos; las condiciones no comprobadas permanecen en códigos y textos de advertencia dentro de cada instantánea. «Considerado» expresa el escenario, nunca una verificación oficial.

La guía contraída muestra los topes individuales de colegiaturas ($14,200 preescolar, $12,900 primaria, $19,900 secundaria, $17,100 profesional técnico y $24,500 bachillerato), los límites de donativos y la aplicación del límite general. Las ayudas de ambos campos contienen exactamente el texto autorizado. No se añadieron campos ni pasos. Persisten borradores, revisión, validación monetaria doble, tabla ISR, PDF y el botón provisional de validación.

Fuentes fiscales consultadas: [SAT, colegiaturas](https://sat.gob.mx/minisitio/DeduccionesPersonales/colegiaturas.html), [SAT, donativos](https://www.sat.gob.mx/minisitio/DeduccionesPersonales/donaciones.html), [SAT, artículo 151](https://wwwmatnp.sat.gob.mx/articulo/82615/articulo-151) y [SAT, preguntas frecuentes de la anual 2025](https://www.sat.gob.mx/minisitio/DeclaracionAnual/Personas/documentos/PreguntasFrecuentes_AnualPF2025.pdf). Esta última señala la excepción de colegiaturas al límite general y mantiene la diferencia provisional de cinco UMA: $206,367.36 en su guía frente a $206,367.60 calculados desde la UMA anual publicada por INEGI. La versión actual conserva el parámetro anterior hasta la decisión del contador.

## Declaraciones anonimizadas y comprobación aritmética

Las cifras se usaron exclusivamente como entradas de prueba; no se guardaron datos personales de las declaraciones. Aguinaldo y prima vacacional representan **partes exentas de control** introducidas en campos que el formulario llama brutos.

| Caso | Saldo del motor nuevo | Saldo oficial | Diferencia y explicación |
| --- | ---: | ---: | --- |
| 1. Declaración 2024 sin deducciones | **$5,023.16 a cargo** | $5,023.00 a cargo | $0.16. Es solo prueba aritmética con parámetros **2025**; el segundo retenedor era asimilado. No valida una declaración 2024 ni se ajustó el redondeo. |
| 2. Declaración 2025 con deducciones | **$10,179.86 a favor** | $21,557.00 a favor | $11,377.14 menos favor en el escenario. El formulario no identifica $48,373.00 de otras exenciones de PTU, vales y salarios. |

En el caso 2, el motor nuevo obtiene ingreso acumulable **$505,528.00**, deducciones consideradas **$79,539.00** (médicos $17,963.00, seguro $28,776.00, colegiaturas $32,800.00), base **$425,989.00**, ISR anual **$72,080.14** y retenciones **$82,260.00**. La versión anterior dejaba colegiaturas pendientes y arrojaba **$2,465.30 a favor**; el cambio de política aumenta el favor estimado **$7,714.56**. La comprobación independiente con acumulable oficial $457,155.00 y deducciones oficiales $79,539.00 produce base $377,616.00, ISR $60,702.81 y favor $21,557.19. Los **$0.19** respecto del saldo oficial corresponden al redondeo; ese escenario independiente no es obtenible directamente con el formulario. No se forzó la coincidencia.

El caso 2 también se capturó y finalizó a través del HTTP de la demo persistente con el cliente ficticio: [resultado #4](http://127.0.0.1:8077/estimaciones/4) y [PDF privado descargado](../storage/app/private/previews/fiscal-simple/case-2025-version-2.pdf). La instantánea #4 tiene exactamente los cinco importes esperados del escenario nuevo. Se descomprimió el flujo de texto del PDF descargado y se encontraron `$79,539.00`, `$425,989.00`, `$72,080.14` y `$10,179.86`. Para abrir el resultado en el navegador, primero se entra en la demo con el cliente ficticio.

## Versionado, historial y PDF

`FiscalEstimateService` busca una estimación por hash de entradas **y** `calculation_version`. Una misma captura bajo `2025.2-provisional` crea una nueva fila; no edita la de `2025.1-provisional`. El modelo impide actualizar o eliminar instantáneas. La pantalla y el PDF consultan `input_snapshot`, `parameter_snapshot`, `result_snapshot` y `warnings`; el controlador de descarga no vuelve a ejecutar el motor. La advertencia general y las específicas continúan visibles sin presentar un saldo como garantizado.

En el SQLite persistente de la demostración se comprobaron **dos estimaciones históricas `2025.1-provisional`**, vinculadas a capturas ficticias listas. Se generó una tercera estimación `2025.2-provisional` desde una de esas capturas. Los SHA-256 de los dos `result_snapshot` anteriores eran, antes y después, `6f799f8d0c9f1ac56b17f9e30b16ccea73d7104da6630ae614fae3c33eecdee8` y `a1e1d41628dbc31ed49502563c643eea170de648877eeff7501d482704f4340a`. Las tres pantallas y los tres PDF respondieron HTTP 200 después del reinicio. El acceso al historial y al PDF histórico sigue sujeto al propietario.

La primera descarga PDF en la instancia persistente reveló un caché aislado `packages.php`/`services.php` anterior a la instalación de DomPDF, que omitía su proveedor y devolvía HTTP 500. `Runtime::prepare()` regenera esos **dos manifiestos del entorno de demostración** al arrancar; no elimina SQLite, borradores ni estimaciones. Tras detener y reiniciar el servidor sin `-Clean`, los PDF históricos y nuevo funcionaron. Las pruebas HTTP/Chrome normales usan otra instancia SQLite desechable.

## Pruebas y evidencia

| Verificación | Resultado |
| --- | --- |
| Motor, casos manuales, servicio e interfaz dirigidos | **32 pruebas, 324 aserciones**. Incluyen ocho categorías, tope general, excedentes, centavos, favor/cargo, versión, historial y los importes del PDF del caso 2025. |
| Recorrido HTTP del caso 2025 | Pantalla y `result_snapshot` mostraron $79,539.00, $425,989.00, $72,080.14 y $10,179.86. La prueba descomprimió los operadores de texto del PDF binario descargado y comprobó **los mismos cuatro importes**. |
| JavaScript | 51 pruebas aprobadas. |
| HTTP + Chrome en SQLite desechable | 13 grupos aprobados; captura, borrador, revisión, donativos $1,500.25, colegiaturas $32,800.00, resultado y descarga PDF; seis anchos entre 320 y 1440 px, sin fallos JS ni de recursos. [Capturas privadas](../storage/app/private/previews/fiscal-simple/) y [PDF privado](../storage/app/private/previews/fiscal-simple/estimate.pdf). |
| Actualización de la demo SQLite | `check-upgrade.php` aprobó respaldo, conservación histórica, idempotencia y claves foráneas; también comprobó que el arranque elimina manifiestos de proveedores obsoletos solo en su instancia aislada. |
| Vite | Compilación correcta. |
| Suite PHP general | **511 aprobadas, 3 fallidas, 5,994 aserciones**. Únicamente fallan las tres pruebas preexistentes de `LandingPageTest`: catálogo completo, contenido provisional y datos de contacto faltantes. La portada no se editó. |
| Demo persistente | `http://127.0.0.1:8077/` respondió HTTP 200; estimaciones #1 y #2 históricas y #3 y #4 nuevas abrieron pantalla y PDF con HTTP 200. [PDF de la versión nueva](../storage/app/private/previews/fiscal-simple/live-estimate-3.pdf) y [PDF del caso 2025](../storage/app/private/previews/fiscal-simple/case-2025-version-2.pdf). |

Los PDF de prueba permanecen en almacenamiento privado. La verificación HTTP comprobó descarga, firma y los cuatro importes del caso 2025 en el contenido de texto comprimido del PDF; el controlador usa la instantánea sin recalcular. La extracción valida las cifras del documento generado, aunque no sustituye una inspección visual de su página impresa.

## Archivos y decisiones pendientes

Archivos modificados en esta continuación: `app/Fiscal/EstimateCalculator.php`, `config/fiscal_years.php`, `app/Support/SimplifiedFiscalForm.php`, `app/Support/FiscalEstimateNotice.php`, `resources/views/client/fiscal/simple-form.blade.php`, `tests/Unit/FiscalEstimateCalculatorTest.php`, `tests/Unit/FiscalManualCasesTest.php`, `tests/Feature/FiscalEstimateServiceTest.php`, `tests/Feature/FiscalEstimatePresentationTest.php`, `tools/fiscal-demo/check.mjs`, `tools/fiscal-demo/Runtime.php`, `tools/fiscal-demo/check-upgrade.php` y documentación de 3C. No hubo migraciones ni cambios de esquema.

El contador aún debe validar la aceptación de importes declarados de colegiaturas y donativos, requisitos individuales, orden provisional, discrepancia de cinco UMA, fechas de prestaciones, subsidio, acreditamientos y otras exenciones no capturadas. Cualquier ajuste posterior exige **otra versión del motor** y nuevas estimaciones, manteniendo intactas las anteriores.

**Aislamiento:** no se ejecutó ninguna operación contra MySQL; las pruebas de Laravel usan SQLite en memoria y la demostración usa SQLite local separado. La calculadora comercial sigue cerrada. No se implementaron pagos, contratación, SAT, solicitudes profesionales ni temporizadores.
