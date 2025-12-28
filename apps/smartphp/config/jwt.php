<?php
// config/jwt.php
return [
    // JWT 密钥（生产环境请使用 .env 文件存储）
    'secret_key' => env('JWT_SECRET_KEY', 'your-secret-key-change-me-please'),
    
    // 算法
    'algorithm' => 'HS256',
    
    // 签发者
    'issuer' => env('APP_NAME', 'your-app'),
    
    // 接收者
    'audience' => env('APP_URL', 'your-client'),
    
    // Access Token 过期时间（秒）
    'access_expire' => env('JWT_ACCESS_EXPIRE', 7200),
    
    // Refresh Token 过期时间（秒）
    'refresh_expire' => env('JWT_REFRESH_EXPIRE', 604800), // 7天
     'blacklist_ttl' => 86400, 
    
    // Token 前缀
    'token_prefix' => 'Bearer',
    'cache_prefix' => 'jwt:',
    // 排除的路由
    'except' => [
        'admin/login',
        'admin/register',
        'api/login/*',
        'api/register/*',
        'api/captcha/*' 
    ], 
    
   // 需要排除Token验证的控制器配置
    'excluded_controllers' => [
        // 格式1：完整控制器路径 => [排除的方法]
        'api/Login' => ['login'], // 排除 api/Login 的所有方法
        'admin/Login' => ['login', 'logout', 'captcha'], // 只排除指定方法
        'front/Home' => ['index', 'about'], // 排除首页和关于页
        
        // 格式2：使用通配符
        'api/*' => ['public'], // 所有api控制器下的public方法
        '*/Public' => [], // 所有名为Public的控制器
        
        // 格式3：多级目录
        'api/v1/Auth' => [], // api/v1/Auth 控制器
        'admin/system/Config' => ['get', 'set'], // admin/system/Config 控制器
    ],
];