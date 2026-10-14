<?php

return [
    // ID del proyecto en Firebase Console (Configuracion del proyecto > General).
    'project_id' => env('FIREBASE_PROJECT_ID'),

    // false = modo desarrollo: la API queda abierta (usa el header X-Usuario-Id). true = exige ID token de Firebase.
    'require_auth' => env('FIREBASE_REQUIRE_AUTH', false),

    // Llaves publicas con las que Google firma los ID tokens de Firebase Auth.
    'certs_url' => 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com',
];
