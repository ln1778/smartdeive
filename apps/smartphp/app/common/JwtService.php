<?php
// app/common/service/JwtService.php
namespace app\common;

use think\facade\Cache;
use think\facade\Config;
use think\facade\Request;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use think\Exception;
use app\api\model\UserModel;


class JwtService
{
    private $config; 

    public function __construct()
    {
        $this->config = Config::get('jwt', []);
        
        // 设置默认配置
        $this->config = array_merge([
            'issuer' => 'smartphp',
            'audience' => 'smartphp',
            'secret_key' => env("JWT_SECRET_KEY"),
            'algorithm' => env("algorithm") ||'HS256',
            'access_expire' => 7200, // 2小时
            'refresh_expire' => 604800, // 7天
            'blacklist_ttl' => 86400, // 黑名单保留24小时
        ], $this->config);
    }

    /**
     * 生成Token
     */
    public function createToken(array $userInfo): array
    { 
        $payload = [
            'iss' => $this->config['issuer'],
            'aud' => $this->config['audience'],
            'iat' => time(),
            'exp' => time() + $this->config['access_expire'],
            'jti' => $this->generateJti(),
            'uid' => $userInfo['uid'],
            'username' => $userInfo['username'] ?? '',
            'email' => $userInfo['email'] ?? '',
            'role' => $userInfo['role'] ?? 'user',
        ];

        $accessToken = JWT::encode($payload, $this->config['secret_key'], $this->config['algorithm']);

        // 保存到缓存
        $this->saveTokenToCache($payload['jti'], $userInfo['uid'], $accessToken, $payload['exp']);

        // 生成刷新Token
        $refreshToken = $this->createRefreshToken($payload['jti'], $userInfo['uid']); 
     
        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_in' => (int)$this->config['access_expire'],
            'token_type' => 'Bearer',
        ];
    }

    /**
     * 撤销令牌
     */
    public function revokeToken(string $jti): bool
    {
        try {
            // 1. 检查token是否存在
            $cacheKey = $this->getTokenCacheKey($jti);
            $tokenInfo = Cache::get($cacheKey);
            
            if (!$tokenInfo) {
                // Token可能已过期，直接返回true
                return true;
            }

            // 2. 获取用户ID和过期时间
            $userId = $tokenInfo['uid'] ?? 0;
            $expireTime = $tokenInfo['exp'] ?? (time() + $this->config['access_expire']);

            // 3. 计算黑名单TTL
            $ttl = $expireTime - time();
            if ($ttl <= 0) {
                $ttl = $this->config['blacklist_ttl'];
            }

            // 4. 加入黑名单
            $blacklistKey = $this->getBlacklistKey($jti);
            Cache::set($blacklistKey, [
                'jti' => $jti,
                'uid' => $userId,
                'revoked_at' => time(),
                'expire_at' => time() + $ttl
            ], $ttl);

            // 5. 从用户token集合中移除
            $this->removeFromUserTokenSet($userId, $jti);

            // 6. 删除token缓存
            Cache::delete($cacheKey);

            // 7. 删除关联的刷新token
            $refreshKey = $this->getRefreshTokenKey($jti, $userId);
            Cache::delete($refreshKey);

            // 8. 记录日志
            $this->logRevocation($jti, $userId);

            return true;

        } catch (\Exception $e) {
            throw new Exception("撤销Token失败: " . $e->getMessage());
        }
    }

    /**
     * 批量撤销用户的所有令牌
     */
    public function revokeAllUserTokens(int $userId): bool
    {
        try {
            $userTokensKey = $this->getUserTokensKey($userId);
            $jtis = Cache::get($userTokensKey, []);
            
            if (empty($jtis)) {
                return true;
            }

            foreach ($jtis as $jti) {
                try {
                    $this->revokeToken($jti);
                } catch (\Exception $e) {
                    // 记录错误但继续处理其他token
                    // 可以记录日志
                }
            }

            // 清空用户token集合
            Cache::delete($userTokensKey);

            return true;

        } catch (\Exception $e) {
            throw new Exception("批量撤销用户Token失败: " . $e->getMessage());
        }
    }

    /**
     * 检查令牌是否被撤销
     */
    public function isTokenRevoked(string $jti): bool
    {
        $blacklistKey = $this->getBlacklistKey($jti);
        return Cache::has($blacklistKey);
    }

    /**
     * 验证Token
     */
    public function verifyToken(string $token): array
    {
        try {
            $decoded = JWT::decode($token, new Key($this->config['secret_key'], $this->config['algorithm']));
            
            // 转换为数组
            $decodedArray = json_decode(json_encode($decoded), true);

            if (!isset($decodedArray['jti']) || !isset($decodedArray['uid'])) {
                return ['code' => 401, 'msg' => 'Token格式错误'];
            }

            // 检查是否在黑名单中
            if ($this->isTokenRevoked($decodedArray['jti'])) {
                return ['code' => 401, 'msg' => 'Token已被撤销'];
            }

            // 检查缓存是否存在（可选）
            $cacheKey = $this->getTokenCacheKey($decodedArray['jti']);
            if (!Cache::has($cacheKey)) {
                return ['code' => 401, 'msg' => 'Token已失效'];
            }

            return [
                'code' => 200,
                'msg' => '验证成功',
                'data' => $decodedArray
            ];

        } catch (\Firebase\JWT\ExpiredException $e) {
            return ['code' => 401, 'msg' => 'Token已过期'];
        } catch (\Exception $e) {
            return ['code' => 401, 'msg' => 'Token验证失败: ' . $e->getMessage()];
        }
    }

    /**
     * 刷新Token
     */
    public function refreshToken(string $refreshToken): array
    {
        try {
            $refreshKey = 'refresh_token:' .  hash('sha256', $refreshToken);
            $refreshData = Cache::get($refreshKey);

            if (!$refreshData) {
                return ['code' => 401, 'msg' => '刷新Token无效'];
            }

            // 检查是否过期
            if (isset($refreshData['expire']) && $refreshData['expire'] < time()) {
                Cache::delete($refreshKey);
                return ['code' => 401, 'msg' => '刷新Token已过期'];
            }

            // 获取用户信息（这里需要您根据实际情况获取）
            $userId = $refreshData['uid'];
            
            // 这里需要您根据userId获取完整的用户信息
            // 示例：
            // $userInfo = UserModel::find($userId)->toArray();
            // 暂时使用refreshData中的信息
             $userInfo =UserModel::where('uid', $userId)->field(['uid','username','created_at','status','role','login_count','nickname','avatar','phone','email'])->toArray(); 
    // 如果有额外的用户信息，也一并返回
        if (isset($refreshData['user_info'])) {
            $userInfo = array_merge($userInfo, $refreshData['user_info']);
        }
            // 撤销旧的token
            if (isset($refreshData['jti'])) {
                $this->revokeToken($refreshData['jti']);
            }

            // 生成新的token
            $newToken = $this->createToken($userInfo);

            // 删除旧的刷新token
            Cache::delete($refreshKey);

            return [
                'code' => 200,
                'msg' => '刷新成功',
                'data' => $newToken
            ];

        } catch (\Exception $e) {
            return ['code' => 500, 'msg' => '刷新Token失败: ' . $e->getMessage()];
        }
    }

    /**
     * 生成唯一的JTI
     */
    private function generateJti(): string
    {
        return md5(uniqid('jwt_', true) . microtime() . random_int(10000, 99999));
    }

    /**
     * 保存Token到缓存
     */
    private function saveTokenToCache(string $jti, int $userId, string $token, int $expireTime): void
    {
        $cacheKey = $this->getTokenCacheKey($jti);
        
        $cacheData = [
            'jti' => $jti,
            'uid' => $userId,
            'token' => $token,
            'exp' => $expireTime,
            'created_at' => time(),
            'ip' => Request::ip() ?? 'unknown',
            'user_agent' => Request::header('user-agent') ?? 'unknown'
        ];

        // 保存token信息
        $ttl = $expireTime - time();
        if ($ttl > 0) {
            Cache::set($cacheKey, $cacheData, $ttl);
        }

        // 将jti添加到用户token集合
        $userTokensKey = $this->getUserTokensKey($userId);
        $userTokens = Cache::get($userTokensKey, []);
        if (!in_array($jti, $userTokens)) {
            $userTokens[] = $jti;
            // 设置集合过期时间略长于token
            Cache::set($userTokensKey, $userTokens, $ttl + 3600);
        }
    }

    /**
     * 创建刷新Token
     */
    private function createRefreshToken(string $jti, int $userId): string
    {
        $refreshToken = $this->generateJti();
        $refreshKey = 'refresh_token:' . hash('sha256', $refreshToken);
     $refresh_expire=$this->config['refresh_expire'];
        $refreshData = [
            'jti' => $jti,
            'uid' => $userId,
            'expire' => time() + (int)$refresh_expire,
            'created_at' => time(),
            'ip' => Request::ip() ?? 'unknown'
        ];
    
        Cache::set($refreshKey, $refreshData, (int)$refresh_expire);  
        return $refreshToken;
    }

    /**
     * 从用户token集合中移除
     */
    private function removeFromUserTokenSet(int $userId, string $jti): void
    {
        $userTokensKey = $this->getUserTokensKey($userId);
        $userTokens = Cache::get($userTokensKey, []);
        
        if (empty($userTokens)) {
            return;
        }

        $index = array_search($jti, $userTokens);
        if ($index !== false) {
            unset($userTokens[$index]);
            $userTokens = array_values($userTokens); // 重新索引
            
            if (empty($userTokens)) {
                Cache::delete($userTokensKey);
            } else {
                Cache::set($userTokensKey, $userTokens, 3600);
            }
        }
    }

    /**
     * 记录撤销日志
     */
    private function logRevocation(string $jti, int $userId): void
    {
        $logData = [
            'jti' => $jti,
            'uid' => $userId,
            'revoked_at' => time(),
            'ip' => Request::ip() ?? 'unknown',
            'user_agent' => Request::header('user-agent') ?? 'unknown',
            'date' => date('Y-m-d H:i:s')
        ];

        // 存储到缓存日志（实际项目中建议存储到数据库或文件）
        $logKey = 'jwt_revocation_log:' . date('Ymd');
        $logs = Cache::get($logKey, []);
        $logs[] = $logData;
        Cache::set($logKey, $logs, 86400 * 7); // 保留7天
    }

    /**
     * 获取token统计信息
     */
    public function getTokenStats(): array
    {
        // 注意：Cache::keys 可能在生产环境中谨慎使用
        $pattern = $this->getTokenCacheKey('*');
        $activeCount = count(Cache::keys($pattern)) ?? 0;

        $blacklistPattern = $this->getBlacklistKey('*');
        $blacklistedCount = count(Cache::keys($blacklistPattern)) ?? 0;

        return [
            'active_tokens' => $activeCount,
            'blacklisted_tokens' => $blacklistedCount,
            'total_users' => $this->countUsersWithTokens(),
        ];
    }

    /**
     * 统计有token的用户数量
     */
    private function countUsersWithTokens(): int
    {
        $pattern = $this->getUserTokensKey('*');
        return count(Cache::keys($pattern)) ?? 0;
    }

    /**
     * 通过Access Token获取用户信息
     */
    public function getUserByToken(string $token): ?array
    {
        $result = $this->verifyToken($token);
        
        if ($result['code'] !== 200) {
            return null;
        }

        return $result['data'];
    }

    // ==================== 辅助方法 ====================

    private function getTokenCacheKey(string $jti): string
    {
        return 'jwt_token:' . $jti;
    }

    private function getBlacklistKey(string $jti): string
    {
        return 'jwt_blacklist:' . $jti;
    }

    private function getUserTokensKey(int $userId): string
    {
        return 'jwt_user_tokens:' . $userId;
    }

    private function getRefreshTokenKey(string $jti, int $userId): string
    {
        return 'jwt_refresh:' . $jti . ':' . $userId;
    }
        /**
     * 获取刷新Token对应的数据
     */
    public function getRefreshTokenData($refreshToken)
    {
        $refreshKey = 'refresh_token:' . hash('sha256', $refreshToken);
        return ["refreshKey"=>$refreshKey,"refreshData"=>Cache::get($refreshKey)];
    }
}