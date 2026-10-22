# Firebase Authentication en Servicios Médicos

Proyecto: `servicios-medicos-6dc26`. Proveedor habilitado: correo electrónico y contraseña. Firebase comprueba credenciales; Laravel valida el ID token y mantiene usuarios, roles y datos en MySQL.

## Estado de integración
El backend local ya tiene FIREBASE_PROJECT_ID configurado. El frontend local ya tiene la clave pública de la app web para su login. El registro y el acceso real ya fueron probados desde el móvil y el acceso desde la web. Se mantiene FIREBASE_REQUIRE_AUTH=false por compatibilidad con clientes anteriores; las peticiones que envían Bearer sí validan su token. X-Usuario-Id solo permanece como acceso de desarrollo sin token. La validación admite hasta 30 segundos de diferencia en las fechas de emisión y autenticación, pero rechaza tokens vencidos.

## Probar en Postman
1. Importar la colección actualizada. En Backend-laravel, base_url es http://127.0.0.1:8000/api; si se usa otro puerto, modificar esa variable.
2. Abrir la carpeta móvil o web y luego Firebase Authentication. Guardar firebase_email y firebase_password solo de forma local en Postman.
3. Enviar Iniciar sesión y guardar token. El script guarda token y firebase_refresh_token automáticamente si el acceso fue correcto y los elimina si falló.
4. Enviar GET /auth/me. Laravel verifica el token, crea un paciente en el primer acceso o carga el usuario que tenga ese firebase_uid.
5. Para registro de pacientes, enviar Registrar paciente en Firebase y guardar token y después GET /auth/me. Esto sí crea una cuenta real. Reutilizar las cuentas de prueba en vez de crearlas repetidamente.
6. Renovar token de Firebase permite actualizarlo cuando vence. No exportar la colección con contraseñas o tokens cargados.

La clave pública firebase_api_key identifica la app y no concede permisos de administrador. Las cuentas nuevas solo adquieren rol paciente. Un correo coincidente solo se vincula automáticamente si Firebase lo marca como verificado y no está vinculado a otro UID. Las cuentas existentes de prueba pueden vincularse por UID desde el backend bajo control del administrador.

## Activar la exigencia de autenticación
Después de probar un acceso real, configurar FIREBASE_REQUIRE_AUTH=true en backend/.env y ejecutar php artisan config:clear. Sin un token válido, los endpoints deben devolver 401; X-Usuario-Id ya no permite entrar. Cada integrante controla su propio .env local. Para el panel web, deshabilitar ADMIN_DEV_LOGIN cuando se use el acceso real.

## Seguridad que cubre esta base
Firma RS256 y clave de Google; proyecto y emisor; fechas de emisión, vencimiento y autenticación; UID válido; vinculación segura por correo y autorización con los roles de MySQL. La verificación criptográfica local no consulta revocaciones ni usuarios deshabilitados en Firebase; incorporar esa comprobación en línea si se requiere bloqueo inmediato de sesiones.

No se añadieron tablas. Las pruebas automatizadas usan tokens y respuestas simuladas con SQLite en memoria y no consumen autenticaciones reales de Firebase.

Referencias: https://firebase.google.com/docs/auth/admin/verify-id-tokens y https://firebase.google.com/docs/reference/rest/auth
