<?php
// app/services/LoginService.php
namespace app\api\services;
 
use app\common\JwtService;
use think\facade\Request;
use think\facade\Validate;
use app\api\model\Users;
use think\facade\Cache; 

class LoginService  
{
    protected $jwtService;

    public function __construct()
    {
        $this->jwtService = new JwtService();
    }

    /**
     * 用户登录
     */
    public function Login()
    { 
        // 验证参数
        $validate = Validate::rule([
            'username|用户名' => 'require|min:3|max:20',
            'password|密码' => 'require|min:6',
        ]);
        $data = Request::param();
        if (!$validate->check($data)) {
            return ['code' => 400, 'msg' => $validate->getError()];
        }

        $username = Request::param('username');
        $password = Request::param('password');

        // 验证用户（这里需要连接数据库）
        $user = $this->verifyUser($username, $password); 
        if (!$user) {
            return ['code' => 401, 'msg' => '用户名或密码错误'];
        } 
        // 生成Token
        $accessTokendata = $this->jwtService->createToken($user);  
        if(!$accessTokendata['access_token']||!$accessTokendata['refresh_token']){
            return ['code'=>401,'msg'=>'获取token失败'];
        }
        $accessToken = $accessTokendata['access_token'];

      $refreshToken=$accessTokendata['refresh_token'];   
   
        // 记录登录日志
        $this->recordLoginLog($user['uid']);
         
        return [
            'code' => 200,
            'msg' => '登录成功',
            'data' => [
                'user' => [
                    'uid' => $user['uid'],
                    'username' => $user['username'],
                    'nickname' => $user['nickname'],
                    'avatar' => $user['avatar'],
                ],
                'token' => [
                    'access_token' => $accessToken,
                    'refresh_token' => $refreshToken,
                    'token_type' => 'Bearer',
                    'expires_in' => 7200,
                ]
            ]
        ];
    }
    /**
     * 获取公开信息 - 不需要Token验证
     * @NoTokenValidation
     */
    public function publicInfo()
    {
        return json([
            'code' => 200,
            'msg' => '公开信息',
            'data' => ['version' => '1.0.0']
        ]);
    }
    /**
     * 刷新Token
     */
    public function refresh()
    {
        $refreshToken = Request::param('refresh_token');

        if (!$refreshToken) {
            return json(['code' => 400, 'msg' => '刷新Token不能为空']);
        }

        // 获取用户信息（需要从refresh token中解析或从数据库获取）
        $userInfo = $this->getUserInfoFromRefreshToken($refreshToken);

        if (!$userInfo) {
            return json(['code' => 401, 'msg' => '刷新Token无效']);
        }

        $result = $this->jwtService->refreshToken($refreshToken, $userInfo);

        return json($result);
    }

    /**
     * 退出登录
     */
    public function logout()
    {
        // 从请求头获取Token
        $token = Request::header('Authorization');

        if ($token && stripos($token, 'Bearer ') === 0) {
            $token = substr($token, 7);

            // 验证Token以获取jti
            $verifyResult = $this->jwtService->verifyToken($token);

            if ($verifyResult['code'] === 200) {
                $jti = $verifyResult['data']['jti'] ?? '';
                if ($jti) {
                    $this->jwtService->revokeToken($jti);
                }
            }
        }

        return ['code' => 200, 'msg' => '退出成功'];
    }

    /**
     * 验证用户
     */
    protected function verifyUser($username, $password)
    {
        $data = Request::only(['username', 'password']);

        $validate = new \app\api\validate\UserValidate;
        if (!$validate->scene('login')->check($data)) {
            echo "fgfdg";
            return json([
                'code' => 400,
                'msg' => $validate->getError(),
                'data' => null
            ]);
        }
        try {
            // 查询用户 
            $user = Users::where('username', $data['username'])
                ->find();
            if (!$user) {
                return false;
            }
            return $user->toArray();


        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * 记录登录日志
     */
    protected function recordLoginLog($userId)
    {
        $logData = [
            'user_id' => $userId,
            'login_time' => time(),
            'login_ip' => Request::ip(),
            'user_agent' => Request::header('user-agent'),
        ];

        // 这里应该写入数据库
        // 示例：写入文件日志
        $logFile = runtime_path() . 'login/' . date('Y-m-d') . '.log';
        $logDir = dirname($logFile);

        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }

        file_put_contents(
            $logFile,
            json_encode($logData, JSON_UNESCAPED_UNICODE) . "\n",
            FILE_APPEND
        );
    }

    /**
     * 从刷新Token获取用户信息
     */
    protected function getUserInfoFromRefreshToken($refreshToken)
    {
        // 这里应该从数据库获取用户信息
        // 示例：返回模拟数据
        return [
            'id' => 1,
            'username' => 'admin',
            'role' => 'admin',
        ];
    }
    // 记录登录失败次数
    private function recordLoginFailed($uid)
    {
        $key = 'login_failed_' . $uid;
        $count = Cache::get($key, 0);
        $count++;
        Cache::set($key, $count, 3600); // 1小时内有效

        // 如果失败次数超过5次，锁定账号30分钟
        if ($count >= 5) {
            Cache::set('account_locked_' . $uid, true, 1800);
        }
    }
}