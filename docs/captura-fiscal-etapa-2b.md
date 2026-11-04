# Sprint 2, Etapa 2B: formulario de captura fiscal aislado

Documento histórico del formato de seis pasos, conservado como versión 1. Las nuevas capturas usan el formato simplificado aprobado de versión 2. Consultar [Cierre del Sprint 2 para revisión](cierre-sprint-2.md) para el alcance y resultados finales; los seis pasos y sus criterios anteriores no son requisitos pendientes de la interfaz nueva.

## Resultado y acceso cerrado

Se implementó el formulario guiado de seis pasos usando las tablas y modelos de la Etapa 2A. No se agregaron migraciones ni dependencias y no se abrió ninguna conexión con MySQL durante esta etapa. No se insertaron datos fiscales ficticios en `wbalance_db`.

`routes/web.php` permanece intacto. No contiene rutas nuevas de captura ni se incluyó otro archivo de rutas fiscales en la aplicación. `/cliente/calculadora` conserva su pantalla informativa y no muestra el formulario. Las rutas de los controladores solo se registran desde `tests/Concerns/RegistersFiscalCaptureRoutes.php`, después de comprobar entorno de pruebas y SQLite `:memory:`.

Además, `FiscalCaptureAccess::allows()` devuelve siempre false en la aplicación normal. La Policy exige cliente verificado, propiedad de la captura y acceso autorizado; no concede permisos al administrador. Solo las pruebas y el renderizador temporal de vistas sustituyen ese servicio en su contenedor aislado. No hay banderas de entorno, parámetros URL, cuentas reales especiales ni contratos ficticios que permitan desbloquear el módulo.

## Formulario

1. Información general: ejercicio automático de configuración, institución pública/privada/ambas, uno a diez patrones y confirmación del alcance. No se pide RFC. Si el caso está fuera del alcance se muestra orientación para atención profesional y no se permite continuar o finalizar como listo.
2. Situación laboral: tres preguntas Sí/No sin respuestas preseleccionadas. El cambio de empleo puede corresponder a un mismo pagador; patrones simultáneos exige al menos dos.
3. Ingresos: referencia opcional e ingresos gravados/exentos independientes por patrón.
4. Retenciones: ISR conocido/desconocido y subsidio conocido/no aplicable/desconocido, conservando cero y NULL como valores distintos.
5. Deducciones: Sí/No, seis categorías aprobadas, varios registros por categoría y un máximo total de cincuenta. Colegiaturas requiere nivel educativo para continuar y permite referencia sencilla de beneficiario; no pide nombres completos, RFC ni CURP.
6. Revisión: resumen de todas las secciones, enlaces para corregir y finalización sin cálculo. Se muestran también orientaciones sobre recibos, acumulados, constancias y facturas; no hay cargas de archivos ni conexión al SAT.

Se reutilizan el layout, cuenta, logotipo, colores y tipografía existentes. El menú identifica Calculadora fiscal como sección activa en las vistas aisladas. Los estilos y JavaScript nuevos son entradas separadas de Vite y solo se cargan en las vistas del módulo, sin afectar a la landing ni a las pantallas existentes.

Los controles incluyen Anterior, Guardar borrador y Guardar y continuar; el último paso ofrece Finalizar captura. Anterior guarda los valores proporcionados como borrador antes de navegar. Los enlaces del indicador permiten revisar otros pasos guardados; saltar directamente al paso seis no permite omitir la validación completa.

JavaScript controla selección de categorías, altas/bajas de registros, exclusión de importes desconocidos, contador de deducciones y foco en errores. Los límites y reglas siempre se verifican otra vez en el servidor. Para agregar o seleccionar deducciones se necesita JavaScript; se muestra un aviso cuando está desactivado.

## Guardado y validación

- `FiscalCaptureService` guarda todo el paso en una transacción de la conexión del usuario. Bloquea la fila de captura durante la actualización y usa una revisión HMAC del contenido para detectar cambios desde otra pestaña.
- El propietario se toma del usuario autenticado y las búsquedas parten de `user->fiscalCaptures()`. Los patrones se actualizan por posición dentro de esa captura. No se admiten identificadores de hijos ni claves de propietario enviados por el cliente.
- Información general crea o ajusta los registros de patrones. Reducir su cantidad requiere confirmación explícita y solo retira las últimas posiciones, conservando las anteriores.
- Ingresos y retenciones actualizan campos separados de los mismos patrones. Cambiar a desconocido o subsidio no aplicable limpia el importe a NULL, nunca a cero.
- Deducciones sustituye los registros del paso dentro de la misma transacción. Si alguna operación falla, se recuperan todos los datos anteriores, incluidos los registros retirados.
- Se permiten borradores parciales. Los importes proporcionados deben ser no negativos, con hasta doce dígitos enteros y dos decimales separados por punto. Se rechazan separadores de miles, notación científica, estructuras inválidas, más de diez patrones y más de cincuenta deducciones.
- Finalizar vuelve a validar las cinco secciones completas: alcance aceptado, respuestas laborales, número de patrones coherente, ingresos, ISR conocido, subsidio conocido o no aplicable y deducciones completas cuando correspondan. Los importes desconocidos necesarios impiden pasar a ready.
- Guardar cambios en una captura ready la devuelve a draft; se puede revisar y finalizar otra vez. Guardar o finalizar no realiza ni consume un cálculo.
- Los ejercicios anteriores se conservan pero no se pueden editar para reutilizarlos como ejercicio actual.
- Los errores se muestran en la misma respuesta, con etiquetas, resumen accesible y foco; no se vuelcan importes a `_old_input` ni a localStorage. La sesión solo recibe mensajes genéricos de guardado.
- Los fallos de persistencia devuelven un mensaje genérico y no se reporta la excepción SQL con sus parámetros fiscales. No se agregaron logs de importes ni cuerpos completos de peticiones.

## Archivos de esta etapa

### Nuevos

- `app/Http/Controllers/Client/FiscalCaptureController.php`.
- `app/Policies/FiscalCapturePolicy.php`.
- `app/Services/FiscalCaptureAccess.php`.
- `app/Services/FiscalCaptureService.php`.
- `app/Services/FiscalCaptureValidator.php`.
- `app/Support/FiscalCaptureForm.php`.
- `resources/views/client/fiscal/index.blade.php`.
- `resources/views/client/fiscal/form.blade.php`.
- `resources/views/client/fiscal/unavailable.blade.php`.
- `resources/views/client/fiscal/deduction-row.blade.php`.
- `resources/views/client/fiscal/steps/1.blade.php`.
- `resources/views/client/fiscal/steps/2.blade.php`.
- `resources/views/client/fiscal/steps/3.blade.php`.
- `resources/views/client/fiscal/steps/4.blade.php`.
- `resources/views/client/fiscal/steps/5.blade.php`.
- `resources/views/client/fiscal/steps/6.blade.php`.
- `resources/views/components/client/fiscal-input.blade.php`.
- `resources/views/components/client/fiscal-choice.blade.php`.
- `resources/css/fiscal-capture.css`.
- `resources/js/fiscal-capture.js`.
- `tests/Concerns/RegistersFiscalCaptureRoutes.php`.
- `tests/Feature/FiscalCaptureFormTest.php`.
- `tests/Feature/FiscalCaptureClosedTest.php`.
- `tests/JavaScript/fiscal-capture.test.js`.
- Este documento.

### Modificados

- `resources/views/components/layouts/client.blade.php`: icono de sección para las vistas aisladas.
- `resources/views/components/client/navigation.blade.php`: estado activo de Calculadora fiscal al renderizar el módulo.
- `vite.config.js`: dos entradas nuevas y separadas del módulo fiscal.
- `config/fiscal.php`: actualización del comentario de los límites, sin cambiar sus valores.

Los modelos, migraciones, rutas, autenticación, landing y panel administrativo no se modificaron en esta etapa. Los cambios de etapas anteriores que ya estaban en el directorio se conservaron.

## Pruebas y resultados

| Comprobación | Resultado |
| --- | --- |
| Nuevas pruebas PHP de formulario y cierre | 33 aprobadas, 540 aserciones |
| Suite PHP completa | 432 ejecutadas: 429 aprobadas y las tres fallas conocidas de landing; 5208 aserciones |
| Suite JavaScript completa | 44 aprobadas, incluidas cinco nuevas del formulario |
| Chrome | 28 comprobaciones aprobadas; cero errores JavaScript y cero recursos HTTP fallidos |
| Vite | Aprobado; 67 módulos transformados |
| Pint | Aprobado en modo --test |
| git diff --check | Aprobado |

Las pruebas PHP utilizan exclusivamente SQLite en memoria e incluyen flujo completo de seis pasos, borradores, recuperación, finalización, corrección de ready, importes inválidos, cero/desconocido/no aplicable, límites de 10/50, categorías, colegiaturas, reducción confirmada de patrones, conflicto entre pestañas, rollback ante fallo, XSS, asignaciones manipuladas, acceso entre clientes, visitantes, administradores y clientes sin verificar. También se prueba que el servicio deniega acceso por defecto y que la aplicación normal no registra los endpoints, aunque se envíen parámetros de supuesto pago o autorización.

La suite completa cubre Sprint 1 y el panel del cliente. Las tres fallas conocidas de `LandingPageTest` siguen intactas, pendientes del Sprint 4, por lo que la suite completa termina con código de salida 1. No se presentan como aprobadas.

Chrome revisó cada paso a 320, 390, 768 y 1440 px, sin desbordamiento horizontal. Comprobó selección de categorías, creación con teclado y retirada de filas, identificadores únicos de campos, máximo de cincuenta registros, nombres contiguos al enviar, exclusión de deducciones al elegir No y de importes desconocidos, y orientación de alcance. El navegador usó vistas reales renderizadas por Laravel con datos efímeros y SQLite en memoria, servidas como archivos por un servidor temporal. Las transacciones, permisos y respuestas HTTP se verificaron con las pruebas Laravel; la revisión visual no simula una contratación real. El servidor y Chrome se cerraron al terminar.

## Capturas para revisión

Las doce capturas de los seis pasos se guardaron fuera del directorio público y de Git en `storage/app/private/previews/fiscal-capture`. Son datos ficticios de la prueba aislada; no se guardaron en MySQL.

| Paso | Escritorio, 1440 px | Móvil, 390 px |
| --- | --- | --- |
| 1. Información general | [Captura](../storage/app/private/previews/fiscal-capture/step-1-1440.png) | [Captura](../storage/app/private/previews/fiscal-capture/step-1-390.png) |
| 2. Situación laboral | [Captura](../storage/app/private/previews/fiscal-capture/step-2-1440.png) | [Captura](../storage/app/private/previews/fiscal-capture/step-2-390.png) |
| 3. Ingresos | [Captura](../storage/app/private/previews/fiscal-capture/step-3-1440.png) | [Captura](../storage/app/private/previews/fiscal-capture/step-3-390.png) |
| 4. Retenciones | [Captura](../storage/app/private/previews/fiscal-capture/step-4-1440.png) | [Captura](../storage/app/private/previews/fiscal-capture/step-4-390.png) |
| 5. Deducciones | [Captura](../storage/app/private/previews/fiscal-capture/step-5-1440.png) | [Captura](../storage/app/private/previews/fiscal-capture/step-5-390.png) |
| 6. Revisión | [Captura](../storage/app/private/previews/fiscal-capture/step-6-1440.png) | [Captura](../storage/app/private/previews/fiscal-capture/step-6-390.png) |

Para repetir las pruebas: `php artisan test --filter=FiscalCapture`, `node --test tests/JavaScript/*.test.js` y `npm run build`. Ninguno de estos comandos habilita el formulario en la aplicación normal.

## Pendiente

- Sprint 3: parámetros y reglas fiscales confirmados por el contador, límites de deducciones, tratamiento del subsidio, motor y resultado preliminar.
- Sprint 4: contratación, comprobantes, confirmación de pago y autorización real por compra, vigencia y un solo cálculo. Solo entonces se podrá integrar el acceso comercial y las rutas correspondientes.
- Sprint 5: validación profesional y documentos del contador.
- Política de conservación y aviso de privacidad: sin plazos definitivos ni eliminación automática implementada.

No se inició Sprint 3 ni se habilitó la calculadora. Esta entrega queda para revisión de formulario y pruebas.
