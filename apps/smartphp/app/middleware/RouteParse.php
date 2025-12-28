<?php
// app/middleware/RouteParse.php
namespace app\middleware;

use think\Request;
use think\facade\Route;

class RouteParse
{
    /**
     * 解析路由，确保控制器信息可用
     */
    public function handle(Request $request, \Closure $next)
    {
        // 如果控制器信息为空，尝试解析路由
        if (empty($request->controller()) && !empty($request->pathinfo())) {
            $this->parseRouteFromPath($request);
        }
        
        return $next($request);
    }
    
    /**
     * 从路径解析路由信息
     */
    private function parseRouteFromPath(Request $request): void
    {
        $path = trim($request->pathinfo(), '/');
        
        // 根据路径推断控制器和方法
        $parts = explode('/', $path);
        
        if (count($parts) >= 2) {
            // 假设路径格式为: app/controller/action
            // 或者: module/controller/action
            
            // 检查是否是应用模块
            $appDirs = ['api', 'admin'];
            
            if (in_array($parts[0], $appDirs)) {
                // 格式: api/login/login
                if (count($parts) >= 3) {
                    $app = $parts[0];
                    $controller = $parts[1];
                    $action = $parts[2];
                    
                    // 设置到请求对象中
                    $request->setController($controller);
                    $request->setAction($action);
                    
                    // 可以设置模块（如果需要）
                    if (method_exists($request, 'setModule')) {
                        $request->setModule($app);
                    }
                }
            } else {
                // 格式: login/login
                if (count($parts) >= 2) {
                    $controller = $parts[0];
                    $action = $parts[1];
                    
                    $request->setController($controller);
                    $request->setAction($action);
                }
            }
        }
    }
}