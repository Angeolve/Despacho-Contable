# Sprint 2: navegación entre el panel y la landing

Documento histórico del ajuste de navegación. La captura fiscal que aquí figuraba como pendiente se desarrolló y simplificó posteriormente. Consultar [Cierre del Sprint 2 para revisión](cierre-sprint-2.md) para el estado final; la decisión del catálogo centralizado del Sprint 4 se conserva.

## Ajuste entregado

El menú lateral y su equivalente móvil conservan un único acceso principal «Catálogo de servicios», con destino temporal `/#servicios`. Se elimina «Visitar sitio público», que estaba al pie del menú lateral y abría la misma landing sin el ancla. El cierre de sesión permanece disponible. Los enlaces contextuales «Explorar catálogo» del inicio y «Consultar catálogo público» de las pantallas informativas se conservan; no son apartados adicionales del menú.

La landing adapta únicamente el enlace de cuenta del encabezado, menú móvil y pie, con los mismos estilos existentes:

| Visitante | Texto | Destino |
| --- | --- | --- |
| Sin autenticar | Iniciar sesión | `/login` |
| Cliente verificado | Mi panel | `/cliente` |
| Administrador verificado | Mi panel | `/administrador` |
| Cuenta sin verificar | Verificar correo | `/email/verify` |

Los destinos reutilizan `App\Support\AuthenticatedHome::routeName()`. Se leen el usuario, rol y verificación existentes del servidor; los parámetros de URL no deciden el destino. La navegación utiliza enlaces GET normales en el mismo sitio y pestaña, sin cerrar, regenerar ni sustituir la sesión. La ruta pública `/` conserva sus middleware y las rutas privadas mantienen autenticación, verificación y autorización por rol. Un administrador sigue recibiendo 403 al solicitar `/cliente`.

No se modifican la autenticación, los roles, las rutas, el diseño general, la identidad visual, los ocho servicios o sus precios. El formulario fiscal continúa pendiente. Las tres fallas conocidas de la landing siguen reservadas para el Sprint 4.

## Decisión arquitectónica: catálogo centralizado del Sprint 4

En el Sprint 4 se desarrollará un catálogo dinámico de servicios administrado desde MySQL. El administrador gestionará los servicios desde su panel y los servicios publicados se mostrarán en la landing y en el panel del cliente mediante una misma fuente de datos centralizada. Las dos vistas deberán consumir esa fuente y respetar el estado de publicación, evitando mantener catálogos independientes.

Esta decisión solo queda documentada. Por ahora, el catálogo público sigue usando `config/landing.php` y el panel enlaza a su sección de servicios. No se crean tablas, migraciones, modelos de servicio, CRUD administrativo, contratación, pagos ni catálogo dinámico. Tampoco se cambian los precios ni los ocho servicios existentes. El esquema, los permisos de edición y los detalles de publicación se definirán durante el Sprint 4.

## Pruebas del ajuste

| Comprobación | Resultado |
| --- | --- |
| Nuevas pruebas de navegación pública/panel | 12 aprobadas, 258 aserciones |
| Suite PHP completa | 354 ejecutadas: 351 aprobadas y las mismas 3 fallidas conocidas de `LandingPageTest`; 4680 aserciones |
| Suite JavaScript completa | 39 aprobadas |
| Vite | Compilación aprobada, 65 módulos transformados |
| Sintaxis PHP de la nueva prueba y `git diff --check` | Aprobados |
| Chrome | 15 escenarios aprobados, sin errores JavaScript ni recursos HTTP fallidos |

Las pruebas PHP usan SQLite `:memory:` aislada. Incluyen login real, conservación de la cookie, identificador de sesión y token CSRF al navegar del panel a la landing y volver, recargando la autenticación desde la sesión en cada paso. También verifican los destinos según rol y verificación, la imposibilidad de modificarlos con parámetros de URL, la eliminación del enlace redundante en las cinco pantallas del cliente y el rechazo de administradores en `/cliente`. Las pruebas existentes de la landing no se modificaron.

En Chrome se comprobaron las vistas reales renderizadas con cuentas efímeras en SQLite en memoria, servidas por un servidor temporal de archivos locales. Se revisaron cliente, administrador y visitante a 320, 390, 768, 1024 y 1440 px, sin desbordamiento horizontal. Se recorrieron «Catálogo de servicios» → `/#servicios` → «Mi panel», los enlaces del encabezado, menú móvil y pie, y los controles públicos con Enter, Espacio y Escape. Se conservaron los ocho servicios. La sesión y los permisos reales se verificaron en Laravel mediante las pruebas PHP; la revisión visual utilizó vistas de prueba. El servidor temporal y Chrome se cerraron al terminar. No se consultó ni modificó MySQL.

## Verificación manual en Laragon

1. Con Apache y MySQL activos, abrir `http://wbalance.test/` sin sesión. El encabezado, el menú móvil y el pie deben ofrecer «Iniciar sesión»; la landing y sus ocho servicios siguen siendo públicos. Abrir `/cliente` debe redirigir al login.
2. Iniciar sesión con un cliente existente y verificado. En `/cliente`, comprobar las seis opciones del menú y la ausencia de «Visitar sitio público» o «Ver página pública». El cierre de sesión permanece al pie.
3. Seleccionar «Catálogo de servicios». Debe abrirse `http://wbalance.test/#servicios` en la misma pestaña. Seleccionar «Mi panel» en la landing: debe volver directamente a `/cliente` con el mismo usuario, sin pedir credenciales.
4. Repetir el recorrido con el menú móvil. Probar Tab, Enter, Espacio y Escape en los controles de navegación y confirmar que «Mi panel» aparece dentro del menú público.
5. Con una cuenta administrativa verificada, abrir la landing y seleccionar «Mi panel». Debe abrir `/administrador`; solicitar `/cliente` directamente debe seguir devolviendo 403.
6. Cerrar sesión y volver a la landing. Debe mostrarse nuevamente «Iniciar sesión» y `/cliente` debe continuar protegido.

La compilación de Vite está generada en `public/build`; no es necesario iniciar Vite para revisar el sitio en Laragon.
