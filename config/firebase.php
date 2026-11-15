<?php

return [
    'web_api_key' => env('FIREBASE_WEB_API_KEY'),
    // ID del proyecto en Firebase Console (Configuracion del proyecto > General).
    'project_id' => env('FIREBASE_PROJECT_ID'),

    // Llaves publicas con las que Google firma los ID tokens de Firebase Auth.
    'certs_url' => 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com',
];
