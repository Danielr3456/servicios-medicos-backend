# Datos para la grabación móvil

Desde la carpeta backend:

    php artisan migrate
    php artisan db:seed --class=DemostracionMovilSeeder

La migración agrega las tablas pendientes del foro y notificaciones. No usar migrate:fresh.
La semilla agrega cinco citas, dos recetas con detalle y dos registros de historial por cuenta de prueba ya registrada en esta base. No crea cuentas Firebase ni cambia roles o contraseñas. Se puede repetir sin duplicar esos ejemplos. Los ejemplos incluyen consultas por cefalea y rinitis alérgica, con recetas de acetaminofén y loratadina. Son datos de prueba del proyecto académico.

Para una sola cuenta, en PowerShell:

    $env:DEMO_CORREO = 'correo_de_la_cuenta'
    php artisan db:seed --class=DemostracionMovilSeeder
    Remove-Item Env:DEMO_CORREO

Cada compañero debe ejecutarlo en SU backend si usa su propia base de datos. Tener Firebase compartido no comparte los datos locales de MySQL. La cuenta debe haber iniciado sesión al menos una vez en ese backend.

Para probar en teléfono, iniciar Laravel con:

    php artisan serve --host=0.0.0.0 --port=8000

En ServiciosMedicosMovil ejecutar:

    npx expo start --clear

Revisar .env.local del móvil: EXPO_PUBLIC_API_URL debe apuntar a la IPv4 de la PC y terminar en :8000/api. Para el emulador Android de esa misma PC se usa http://10.0.2.2:8000/api.

Comprobar antes del video: acceso, Mis citas, detalle, Historial, Recetas y Gráficas. Las notificaciones push requieren configuración y una compilación compatible; la compilación del código no garantiza la entrega de push en Expo Go. El chat tiene consulta periódica como respaldo al WebSocket.
