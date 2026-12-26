<?php

declare(strict_types=1);

use App\Env;

/**
 * 应用配置。所有值来自环境变量 / .env，参考 .env.example
 */
return [
    'app' => [
        'debug' => Env::getBool('APP_DEBUG', false),
        'timezone' => Env::get('APP_TIMEZONE', 'Asia/Shanghai'),
        // TOTP 密钥等敏感数据的加密密钥（base64 的 32 字节），见 .env.example
        'app_key' => Env::get('APP_KEY', ''),
    ],

    'db' => [
        'dsn' => Env::get('DB_DSN', 'mysql:host=127.0.0.1;port=3306;dbname=notes;charset=utf8mb4'),
        'user' => Env::get('DB_USER', 'root'),
        'password' => Env::get('DB_PASSWORD', ''),
    ],

    'cors' => [
        // 允许跨域的前端来源白名单，逗号分隔
        'origins' => array_values(array_filter(array_map(
            'trim',
            explode(',', Env::get('CORS_ORIGINS', 'http://localhost:5173')),
        ))),
    ],

    'auth' => [
        // 登录 token 有效期（天）
        'token_ttl_days' => Env::getInt('TOKEN_TTL_DAYS', 30),
    ],

    'rate_limit' => [
        'login' => ['max' => Env::getInt('LOGIN_RATE_MAX', 10), 'window' => Env::getInt('LOGIN_RATE_WINDOW', 300)],
        'register' => ['max' => Env::getInt('REGISTER_RATE_MAX', 5), 'window' => Env::getInt('REGISTER_RATE_WINDOW', 3600)],
    ],

    'runtime_path' => Env::get('RUNTIME_PATH', dirname(__DIR__) . '/runtime'),
];
