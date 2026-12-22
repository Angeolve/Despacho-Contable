# Sprint 4 · Etapa 4A: panel del administrador

## Alcance implementado

Se creó la estructura inicial del panel administrativo con la identidad visual de W&A Balance. Reutiliza la navegación, los iconos, el cierre de sesión, el logotipo, los estilos base y el comportamiento de menús del panel del cliente. En escritorio muestra una barra lateral y un encabezado fijo; en móvil muestra una barra superior fija con menú desplegable. La sección activa se identifica mediante un icono y el color dorado.

El inicio saluda al administrador y reserva espacio para indicadores y actividades futuras, sin presentar cifras ficticias. Las secciones operativas muestran su estado próximo. «Mi perfil» expone únicamente los datos de la cuenta autenticada, en modo de solo lectura. El encabezado presenta nombre, apellidos e inicial, y ofrece «Mi perfil» y «Cerrar sesión».

| Ruta | Nombre | Estado en 4A |
| --- | --- | --- |
| `/administrador` | `admin.home` | Inicio funcional |
| `/administrador/servicios` | `admin.services` | Estructura informativa |
| `/administrador/contrataciones` | `admin.contracts` | Estructura informativa |
| `/administrador/pagos` | `admin.payments` | Estructura informativa |
| `/administrador/clientes` | `admin.customers` | Estructura informativa |
| `/administrador/solicitudes-validacion` | `admin.validation-requests` | Estructura informativa |
| `/administrador/perfil` | `admin.profile` | Solo lectura |

Todas las rutas usan autenticación, sesión autenticada, correo verificado, rol `administrador` y respuesta privada sin caché. El cierre de sesión usa el endpoint POST existente con token CSRF. Ninguna sección operativa tiene rutas de escritura.

## Comprobaciones

- Pruebas de Laravel: acceso a las siete rutas por administrador verificado; redirección de invitados; rechazo de clientes; verificación obligatoria; navegación activa; perfil restringido; ausencia de acciones de escritura; inicio y cierre de sesión.
- JavaScript: menú móvil y desplegable de cuenta, incluida la etiqueta accesible de administrador.
- Vite: compilación de los recursos existentes y de `admin.css`.
- Chrome aislado con datos ficticios en SQLite: vista de 1440 px y de 390 px, sin desbordamiento horizontal; a 390 px la barra superior permanece fija y el menú abre con los siete apartados y cierre de sesión.

Resultado final: **116 pruebas PHP aprobadas (1,487 aserciones)** en las suites de administración, cliente, autenticación y vista aislada; **52 pruebas JavaScript aprobadas**; Vite y Pint aprobados; `git diff --check` sin errores. Las tres fallas preexistentes de `LandingPageTest` permanecen documentadas en [el cierre técnico del Sprint 3](cierre-sprint-3.md) y quedan fuera del alcance de esta etapa.

Capturas: [escritorio](../storage/app/private/previews/admin/desktop-cdp.png) y [móvil con menú abierto](../storage/app/private/previews/admin/mobile-cdp.png). El archivo HTML de la comprobación está en el mismo directorio privado y procede de una cuenta ficticia en SQLite; no contiene datos de MySQL.

## Acceso y límites

Iniciar sesión con una cuenta existente de rol administrador y correo verificado en `http://wbalance.test/login`. El flujo de autenticación redirige a `/administrador`. No se creó ninguna cuenta nueva.

La Etapa 4A no incorporó CRUD de servicios, contratación, pagos, solicitudes de validación ni estadísticas. MySQL, las migraciones, el motor fiscal, la landing page y las funcionalidades del cliente permanecieron sin cambios durante esa etapa. La gestión del catálogo desarrollada posteriormente se documenta en [Etapa 4B](etapa-4b-catalogo-servicios.md).
