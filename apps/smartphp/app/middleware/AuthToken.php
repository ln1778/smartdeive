<?php
// app/middleware/AuthToken.php
namespace app\middleware;

use think\facade\Cache;
use think\facade\Config;
use think\Request;
use think\Response;

class AuthToken
{
    /**
     * 处理请求
     */
    public function handle(Request $request, \Closure $next): Response
    {
        // 配置
        $jwtConfig = Config::get('jwt', []);
        $except = Config::get('jwt.except', []);
        
        // 检查是否应该跳过验证（纯路径匹配）
        if ($this->shouldSkipByPath($request, $except)) {
            return $next($request);
        }
        
        // 获取 Token
        $token = $this->getToken($request);
        
        if (!$token) {
            return $this->jsonError('未提供访问令牌', 401);
        }
        
        // 验证 Token
        $result = $this->validateToken($token, $jwtConfig);
        
        if (!$result['success']) {
            return $this->jsonError($result['message'], $result['code']);
        }
        
        // 将用户信息注入到请求对象
        $request->userInfo = $result['data'];
        $request->userId = $result['data']['uid'] ?? 0;
        
        return $next($request);
    }
    
    /**
     * 通过路径检查是否应该跳过验证
     */
    private function shouldSkipByPath(Request $request, array $except): bool
    {
        // 1. OPTIONS 预检请求
        if ($request->method() === 'OPTIONS') {
            return true;
        }
        
        // 2. 获取当前请求路径
        $path = $this->normalizePath($request->pathinfo());
        
        // 3. 检查路径是否在排除列表中
        foreach ($except as $pattern) {
            if ($this->matchPathPattern($pattern, $path)) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * 匹配路径模式
     */
    private function matchPathPattern(string $pattern, string $path): bool
    {
        $pattern = trim($pattern);
        
        // 如果模式以 controller: 开头，需要解析控制器路径
        if (strpos($pattern, 'controller:') === 0) {
            $controllerPattern = substr($pattern, 11);
            
            // 尝试从路径推断控制器
            $inferredController = $this->inferControllerFromPath($path);
            
            if ($inferredController) {
                return $this->matchControllerPattern($inferredController, $controllerPattern);
            }
            
            return false;
        }
        
        // 普通路径匹配
        return $this->matchPattern($pattern, $path);
    }
    
    /**
     * 从路径推断控制器
     */
    private function inferControllerFromPath(string $path): ?string
    {
        // 移除查询参数
        $path = preg_replace('/\?.*$/', '', $path);
        
        // 分割路径
        $parts = explode('/', $path);
        
        if (count($parts) >= 2) {
            // 尝试识别应用
            $appDirs = ['api', 'admin', 'front', 'common', 'user'];
            
            if (in_array($parts[0], $appDirs)) {
                // 格式: api/login/login
                if (count($parts) >= 3) {
                    $app = $parts[0];
                    $controller = ucfirst($parts[1]); // 首字母大写
                    $action = $parts[2];
                    
                    return "$app/$controller.$action";
                } elseif (count($parts) >= 2) {
                    // 格式: api/login
                    $app = $parts[0];
                    $controller = ucfirst($parts[1]);
                    
                    return "$app/$controller.index";
                }
            } else {
                // 格式: login/login
                if (count($parts) >= 2) {
                    $controller = ucfirst($parts[0]);
                    $action = $parts[1];
                    
                    return "app/$controller.$action";
                }
            }
        }
        
        return null;
    }
    
    /**
     * 匹配控制器模式
     */
    private function matchControllerPattern(string $controllerAction, string $pattern): bool
    {
        // controllerAction 格式: api/Login.login
        // pattern 格式: api/Login.* 或 api/Login.login
        
        $parts = explode('.', $controllerAction);
        if (count($parts) !== 2) {
            return false;
        }
        
        $controller = $parts[0];
        $action = $parts[1];
        
        $patternParts = explode('.', $pattern);
        $controllerPattern = $patternParts[0];
        $actionPattern = $patternParts[1] ?? '*';
        
        // 匹配控制器
        if (!$this->matchString($controller, $controllerPattern)) {
            return false;
        }
        
        // 匹配方法
        return $this->matchString($action, $actionPattern);
    }
    
    /**
     * 获取 Token
     */
    private function getToken(Request $request): ?string
    {
        $token = $request->header('Authorization');
        
        if (!$token) $token = $request->param('token');
        if (!$token) $token = $request->header('X-Token');
        
        if ($token && stripos($token, 'Bearer ') === 0) {
            $token = substr($token, 7);
        }
        
        return $token ?: null;
    }
    
    /**
     * 验证 Token
     */
    private function validateToken(string $token, array $config): array
    {
        try {
            $decoded = \Firebase\JWT\JWT::decode(
                $token, 
                new \Firebase\JWT\Key($config['secret_key'], $config['algorithm'])
            );
            
            return [
                'success' => true,
                'data' => [
                    'uid' => $decoded->uid ?? 0,
                    'username' => $decoded->username ?? '',
                    'role' => $decoded->role ?? 'user'
                ]
            ];
            
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Token验证失败',
                'code' => 401
            ];
        }
    }
    
    /**
     * 返回 JSON 错误响应
     */
    private function jsonError(string $message, int $code = 400): Response
    {
        $data = [
            'code' => $code,
            'msg' => $message,
            'data' => null,
            'time' => time()
        ];
        
        return json($data)->code($code);
    }
    
    /**
     * 字符串匹配（支持通配符）
     */
    private function matchString(string $input, string $pattern): bool
    {
        if ($pattern === '*') {
            return true;
        }
        
        if (strpos($pattern, '*') === false) {
            return $input === $pattern;
        }
        
        $regex = '#^' . str_replace('\*', '.*', preg_quote($pattern, '#')) . '$#';
        return preg_match($regex, $input) === 1;
    }
    
    /**
     * 路径模式匹配
     */
    private function matchPattern(string $pattern, string $path): bool
    {
        if (strpos($pattern, '*') === false) {
            return $pattern === $path;
        }
        
        $regex = '#^' . str_replace('\*', '[^/]*', preg_quote($pattern, '#')) . '$#';
        return preg_match($regex, $path) === 1;
    }
    
    /**
     * 规范化路径
     */
    private function normalizePath(string $path): string
    {
        $path = trim($path, '/');
        $path = preg_replace('#/+#', '/', $path);
        return $path;
    }
}