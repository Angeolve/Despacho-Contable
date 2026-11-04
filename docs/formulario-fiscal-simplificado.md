# Formulario fiscal simplificado — Sprint 2

## Alcance definitivo

La interfaz nueva tiene una sola pantalla: Ingresos del ejercicio y Deducciones personales, seguida de una revisión breve. Mantiene logotipo, navegación, encabezado móvil fijo y colores de WBalance. Tarjetas blancas, dos columnas desde 768 px y una columna por debajo de ese ancho.

No se incorporan preguntas laborales, tipo de institución, sueldo mensual, subsidio, otros exentos, impuesto local, beneficiarios, parentescos, niveles educativos, condiciones fiscales, recibos individuales ni archivos. Tampoco se calculan ISR, exenciones, tarifas, topes o resultados.

## Importes y significado de ingresos anuales

Cada patrón tiene exactamente cuatro campos:

| Etiqueta | Campo persistido | Interpretación |
| --- | --- | --- |
| Ingresos anuales | annual_gross_income | Total BRUTO anual de percepciones salariales del patrón, gravadas y exentas, antes de ISR y otros descuentos. Incluye aguinaldo y prima vacacional. No es el neto depositado ni el ingreso ya gravado. |
| ISR retenido | isr_withheld | Retención anual documentada del patrón, considerando los ajustes del acumulado. |
| Aguinaldo | annual_bonus | Componente bruto del ingreso anual, ya incluido en annual_gross_income. |
| Prima vacacional | vacation_premium | Componente bruto del ingreso anual, ya incluido en annual_gross_income. |

El sistema NO suma aguinaldo o prima a los ingresos anuales. Únicamente comprueba consistencia: la suma de ambos componentes conocidos no puede superar el bruto declarado. Esta comprobación utiliza centavos enteros, no float, y no constituye un cálculo fiscal.

El ejercicio proviene del servidor (config/fiscal.php, actualmente 2025). El régimen es fijo: Sueldos y Salarios. Agregar/retirar patrones modifica las tarjetas; la cantidad se obtiene de sus registros. Se conserva el límite operativo de diez patrones.

Todos los importes comienzan vacíos. Vacío significa NULL/pendiente; 0 solo se conserva como 0.00 cuando se envía expresamente. Las ocho deducciones también necesitan una respuesta expresa para finalizar: cero si no hubo importe, o el importe anual correspondiente. No se precargan ceros.

## Deducciones autorizadas

Cada categoría tiene únicamente un importe anual:

- medical: Gastos médicos, dentales y hospitalarios.
- funeral: Gastos funerarios.
- donations: Donativos.
- mortgage_interest: Intereses reales de créditos hipotecarios.
- retirement: Aportaciones complementarias de retiro.
- medical_insurance: Primas de seguros de gastos médicos.
- tuition: Colegiaturas.
- school_transport: Transporte escolar obligatorio.

No se solicitan registros individuales de comprobantes ni información condicional adicional.

## Borradores, revisión y ready

Guardar borrador admite información incompleta, pero rechaza importes proporcionados inválidos: negativos, más de dos decimales, separadores de miles, notación científica, arreglos y valores que no caben en DECIMAL(14,2).

Revisar captura guarda los datos como draft y presenta su resumen, sin totales derivados ni resultado. Finalizar exige los cuatro importes de cada patrón y las ocho deducciones. La confirmación valida exclusivamente los datos persistidos revisados; no acepta cambios de importes en el POST de finalización. Una revisión HMAC detecta cambios de otra pestaña y un token de revisión exige pasar por el resumen. Guardar correcciones devuelve ready a draft.

ready significa que está completo el formato aprobado para este Sprint. No certifica procedencia de deducciones, exactitud fiscal ni suficiencia para todos los casos que pueda atender un motor futuro. Antes de definir la lógica del Sprint 3 se debe resolver el tratamiento de casos que requieren información no solicitada en esta versión. No se suponen inexistentes subsidios u otros conceptos por no existir un campo para ellos.

Las escrituras de cabecera, patrones y deducciones son transaccionales. Los errores no guardan importes en _old_input ni en almacenamiento del navegador, ni reportan parámetros fiscales de excepciones SQL.

## Compatibilidad histórica

form_version identifica la interpretación:

- 1: captura anterior. Conserva sus importes gravados/exentos, respuestas laborales, estados de subsidio y detalles de deducciones. Se identifica como «Captura anterior» y mantiene su flujo original de consulta/corrección.
- 2: captura nueva simplificada. Usa ingresos brutos y el formato autorizado.

No se convierten importes antiguos a brutos ni se deduce aguinaldo de totales históricos. Las rutas y servicios de cada versión rechazan escrituras de la otra versión. Las consultas siguen partiendo del cliente autenticado.

## Migración adicional y MySQL pendiente

Archivo: database/migrations/2026_11_03_000001_add_simplified_fiscal_capture_fields.php.

Su up():

1. Añade form_version, default 1, a fiscal_captures.
2. Añade annual_gross_income, annual_bonus y vacation_premium como DECIMAL(14,2) NULL a fiscal_employers.
3. Amplía el catálogo de fiscal_deductions.category con funeral y school_transport.

No crea tablas nuevas, elimina columnas históricas ni actualiza sus importes. Las tres migraciones originales permanecen intactas. El down() rechaza revertir si existen capturas simplificadas o las categorías nuevas.

**NO se ha aplicado a wbalance_db.** Requiere autorización posterior expresa. La aplicación normal continúa bloqueada y no necesita las nuevas columnas mientras no se habiliten capturas reales.

Comando preparado exclusivamente para una aplicación posteriormente autorizada; NO ejecutado:

```powershell
& 'D:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe' artisan migrate --database=mysql --path=database/migrations/2026_11_03_000001_add_simplified_fiscal_capture_fields.php --no-interaction
```

Antes de una eventual aplicación deben confirmarse destino efectivo y respaldo vigente. Las pruebas de esta entrega usan únicamente SQLite aislado y no certifican la ejecución nativa de este ALTER en MySQL.

## Demostración y verificaciones

Consulta [Demostración local](demostracion-fiscal-local.md).

En el arranque de la demostración se verifica driver y ruta del SQLite aislado. Si su esquema es anterior, se crea un respaldo consistente before-simplified-*.sqlite mediante VACUUM INTO y se aplica exclusivamente la nueva migración en una transacción. No se eliminan borradores, cuentas ficticias ni capturas anteriores. Reiniciar no repite la migración ni crea otro respaldo.

check-upgrade.php comprueba este camino real de actualización con una cuenta y captura antiguas ficticias: conservación exacta de los atributos originales, nuevas columnas vacías, respaldo, segunda inicialización e integridad referencial. Su directorio usa un identificador qa aleatorio y se limpia sin tocar la demostración manual.

Los archivos de las pruebas PHP, JavaScript y del comprobador HTTP/Chrome documentan las validaciones y regresiones de esta entrega.

## Archivos de esta entrega

- [app/Http/Controllers/Client/FiscalCaptureController.php](../app/Http/Controllers/Client/FiscalCaptureController.php)
- [app/Http/Controllers/Client/SimplifiedFiscalCaptureController.php](../app/Http/Controllers/Client/SimplifiedFiscalCaptureController.php)
- [app/Models/FiscalCapture.php](../app/Models/FiscalCapture.php)
- [app/Models/FiscalDeduction.php](../app/Models/FiscalDeduction.php)
- [app/Models/FiscalEmployer.php](../app/Models/FiscalEmployer.php)
- [app/Services/FiscalCaptureService.php](../app/Services/FiscalCaptureService.php)
- [app/Services/SimplifiedFiscalCaptureService.php](../app/Services/SimplifiedFiscalCaptureService.php)
- [app/Services/SimplifiedFiscalCaptureValidator.php](../app/Services/SimplifiedFiscalCaptureValidator.php)
- [app/Support/SimplifiedFiscalForm.php](../app/Support/SimplifiedFiscalForm.php)
- [database/migrations/2026_11_03_000001_add_simplified_fiscal_capture_fields.php](../database/migrations/2026_11_03_000001_add_simplified_fiscal_capture_fields.php)
- [docs/demostracion-fiscal-local.md](../docs/demostracion-fiscal-local.md)
- [docs/formulario-fiscal-simplificado.md](../docs/formulario-fiscal-simplificado.md)
- [resources/css/fiscal-capture.css](../resources/css/fiscal-capture.css)
- [resources/js/fiscal-simple.js](../resources/js/fiscal-simple.js)
- [resources/views/client/fiscal/form.blade.php](../resources/views/client/fiscal/form.blade.php)
- [resources/views/client/fiscal/index.blade.php](../resources/views/client/fiscal/index.blade.php)
- [resources/views/client/fiscal/simple-employer.blade.php](../resources/views/client/fiscal/simple-employer.blade.php)
- [resources/views/client/fiscal/simple-errors.blade.php](../resources/views/client/fiscal/simple-errors.blade.php)
- [resources/views/client/fiscal/simple-form.blade.php](../resources/views/client/fiscal/simple-form.blade.php)
- [resources/views/client/fiscal/simple-review.blade.php](../resources/views/client/fiscal/simple-review.blade.php)
- [resources/views/components/client/fiscal-money.blade.php](../resources/views/components/client/fiscal-money.blade.php)
- [resources/views/components/layouts/client.blade.php](../resources/views/components/layouts/client.blade.php)
- [tests/Concerns/RegistersFiscalCaptureRoutes.php](../tests/Concerns/RegistersFiscalCaptureRoutes.php)
- [tests/Concerns/UsesIsolatedDatabase.php](../tests/Concerns/UsesIsolatedDatabase.php)
- [tests/Feature/FiscalCaptureFormTest.php](../tests/Feature/FiscalCaptureFormTest.php)
- [tests/Feature/SimplifiedFiscalCaptureTest.php](../tests/Feature/SimplifiedFiscalCaptureTest.php)
- [tests/JavaScript/fiscal-simple.test.js](../tests/JavaScript/fiscal-simple.test.js)
- [tools/fiscal-demo/Runtime.php](../tools/fiscal-demo/Runtime.php)
- [tools/fiscal-demo/check-upgrade.php](../tools/fiscal-demo/check-upgrade.php)
- [tools/fiscal-demo/check.mjs](../tools/fiscal-demo/check.mjs)
- [tools/fiscal-demo/routes.php](../tools/fiscal-demo/routes.php)
- [vite.config.js](../vite.config.js)
