<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Firebase Credentials
    |--------------------------------------------------------------------------
    |
    | Path to your Firebase service account JSON file.
    | Download from: Firebase Console -> Project Settings -> Service Accounts
    |
    */

    'credentials' => [
        'file' => env('FIREBASE_CREDENTIALS_PATH', storage_path('app/firebase/firebase-credentials.json')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Firebase Database URL
    |--------------------------------------------------------------------------
    |
    | The URL of your Firebase Realtime Database.
    | Format: https://YOUR_PROJECT_ID.firebaseio.com
    |
    */

    'database_url' => env('FIREBASE_DATABASE_URL', ''),

    /*
    |--------------------------------------------------------------------------
    | Firebase Storage Bucket
    |--------------------------------------------------------------------------
    |
    | The name of your Firebase Storage bucket.
    | Format: YOUR_PROJECT_ID.appspot.com
    |
    */

    'storage_bucket' => env('FIREBASE_STORAGE_BUCKET', ''),

    /*
    |--------------------------------------------------------------------------
    | FCM Server Key (Legacy)
    |--------------------------------------------------------------------------
    |
    | Legacy server key for Firebase Cloud Messaging.
    | Note: Use service account JSON (above) for newer implementations.
    |
    */

    'fcm_server_key' => env('FCM_SERVER_KEY', ''),
];
