# Salud Cerca: acceso web con Firebase

La web administrativa consume la API Laravel con tokens Firebase. No hay entrada temporal ni acceso por ID de usuario. Todas las rutas de la API requieren un token válido.

## Preparar el proyecto
1. Ejecutar composer install en backend y frontend.
2. Configurar el acceso a MySQL en backend/.env. Si la base está vacía, crear servicios_medicos y ejecutar php artisan migrate --seed desde backend. Si ya tienen datos, conservarlos; no ejecutar migrate:fresh ni migraciones en frontend.
3. Ejecutar php artisan config:clear en ambas carpetas después de actualizar. Los .env incluidos ya contienen el proyecto Firebase y la clave pública de la web.
4. En backend ejecutar php artisan serve --port=8002. En frontend ejecutar php artisan serve --port=8001.
5. Abrir http://127.0.0.1:8001 e ingresar con correo y contraseña de Firebase.

## Crear la cuenta de cada compañero (sin usar el móvil)
Desde backend, después de configurar MySQL y ejecutar php artisan config:clear:

```powershell
php artisan usuarios:crear-admin
```

El comando pide correo, nombre y contraseña (oculta al escribir). Crea la cuenta Firebase y su perfil administrador en MySQL. Si el correo ya existe en Firebase, utilizar su contraseña actual: el comando inicia sesión y prepara el acceso en esta base. No es necesario compartir la cuenta de Alex ni tener el proyecto móvil.

Si falla MySQL después de crear la cuenta, corregir la conexión y repetir el comando con el mismo correo y contraseña. No hace falta registrar otro correo.

Después abrir http://127.0.0.1:8001 e ingresar con esas mismas credenciales. Cada compañero ejecuta el comando contra su base local; las cuentas Firebase se comparten, pero los datos MySQL de cada computadora no se sincronizan.

## Probar la API con Postman
1. Importar la colección actualizada backend/postman/ServiciosMedicos.postman_collection.json.
2. base_url ya viene configurada en http://127.0.0.1:8002/api. Si Postman tiene un entorno seleccionado con otra base_url, quitar esa variable para que no sobrescriba la colección.
3. Completar firebase_email y firebase_password con la cuenta creada. Mantener esos valores solo localmente, sin exportarlos.
4. En la carpeta Endpoints utilizados para proyecto web > Firebase Authentication, enviar Iniciar sesión y guardar token.
5. Si responde 200, el script guarda token y firebase_refresh_token automáticamente. No copiar el token a mano.
6. Enviar la consulta de perfil GET /auth/me y comprobar que data.rol sea administrador. Ya pueden probar médicos, centros, especialidades y reportes.
7. Cuando venza, enviar Renovar token de Firebase o volver a iniciar sesión. Si aparece 401, revisar sesión y token; un 403 indica falta de permisos administrativos.

Las peticiones usan Bearer heredado de la colección. No crear un token fijo ni otro encabezado de usuario. Si tienen un entorno Postman con una variable token antigua, retirarla para que no reemplace la que guarda la colección.

## Comprobar
- Credenciales correctas y rol administrador: abre el panel.
- Cuenta paciente: muestra que no tiene acceso administrativo.
- Peticiones sin token: la API responde 401.
- Salir: elimina la sesión web. El token se renueva mientras la sesión sigue activa.

Los controles administrativos de médicos, centros, asignaciones, citas y reportes están disponibles en el panel web cuando la cuenta tiene rol administrador. Firebase autentica el acceso, pero no sustituye los datos almacenados en MySQL.
