<?php
return [
    'paths'=>['api/*','sanctum/csrf-cookie'],
    'allowed_methods'=>['*'],
    'allowed_origins'=>array_values(array_filter(explode(',',env('FRONTEND_URLS','http://localhost:5173,http://shinekatalog.local:5173')))),
    'allowed_origins_patterns'=>[],
    'allowed_headers'=>['Content-Type','X-Requested-With','Authorization','Accept'],
    'exposed_headers'=>[],
    'max_age'=>600,
    'supports_credentials'=>true,
];
