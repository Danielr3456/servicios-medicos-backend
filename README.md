## Historial y ajustes de la aplicación móvil

El historial personal admite filtro id_estado y paginación page/per_page en GET /api/usuarios/{id}/citas. La app solicita diez citas por página. El detalle usa GET /api/citas/{id}; los ajustes usan GET y PUT /api/auth/me. Se conservan las rutas, la configuración Firebase y la colección Postman existentes.

No hay migraciones ni paquetes nuevos. Con MySQL y los catálogos ya instalados, desde backend se puede ejecutar:

```powershell
php artisan citas:semilla
php artisan citas:semilla correo-de-tu-cuenta
```

El primer comando crea perfiles locales ficticios de Omar, Enrique, Cristina y Helen con doce citas cada uno; no crea cuentas en Firebase. El segundo carga citas para una cuenta que ya inició sesión y tiene perfil en esa base. Son datos de desarrollo, las fechas son reproducibles y repetir la semilla no duplica sus citas ni elimina registros existentes. No usar migrate:fresh para probar estos cambios.

## Ejecutar la API para el equipo móvil

Después de instalar las dependencias y preparar MySQL según la guía, iniciar desde esta carpeta:

```powershell
php artisan serve
```

La API normalmente queda en `http://127.0.0.1:8000/api`. La colección `postman/ServiciosMedicos.postman_collection.json` de este repositorio ya trae ese valor en `base_url`.

Si el puerto 8000 está ocupado o se elige otro con `--port`, usar en Postman el puerto que muestre la terminal. Revisar también cualquier valor activo de `base_url` que un entorno de Postman pueda tener guardado.

El repositorio SERVICIOS-MEDICOS-WEB conserva su configuración de API en el puerto 8002 y frontend en 8001. Los endpoints son los mismos; cambia la dirección local utilizada para ejecutarlos.

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com/)**
- **[Tighten Co.](https://tighten.co)**
- **[WebReinvent](https://webreinvent.com/)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel/)**
- **[Cyber-Duck](https://cyber-duck.co.uk)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Jump24](https://jump24.co.uk)**
- **[Redberry](https://redberry.international/laravel/)**
- **[Active Logic](https://activelogic.com)**
- **[byte5](https://byte5.de)**
- **[OP.GG](https://op.gg)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Centros del médico desde el CRUD móvil

POST /api/admin/medicos y PUT /api/admin/medicos/{id} aceptan el campo opcional centros: un arreglo de IDs de centros existentes, sin duplicados. Se guarda junto al perfil dentro de una transacción. En edición, omitir centros conserva las asignaciones; enviar [] las retira. Las asignaciones conservadas mantienen su horario. Esto no elimina centros ni citas y no necesita tablas ni migraciones adicionales.

El móvil nuevo utiliza estos mismos endpoints y el token Firebase de una cuenta administradora. Actualizar este backend antes de probar la asignación de centros desde la app. El registro por roles de los avances previos sí requiere sus migraciones pendientes: ejecutar php artisan migrate, sin migrate:fresh.
