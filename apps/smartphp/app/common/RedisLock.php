<?php

namespace app\common;


use think\cache\driver\Redis;

/*
 * 暂不启用
 */
class RedisLock
{
    private $redis;

    private function get_redis_conn($redis_conn, $redis_db=16)
    {
        if (empty($redis_conn)){
            $redis_conn = connect_redis($redis_db);
        }
        return $redis_conn;
    }
    public static function getLock($redis_conn, string $lockKey, bool $is_block=false, string $lockValue=null, int $maxWaitTimeSecond=5,  int $lockTimeoutSecond=30, int $redis_db=16): string
    {
        $redis_conn = (new RedisLock)->get_redis_conn($redis_conn, $redis_db);
        if (empty($lockKey)) {
            // 未定义锁名，全局唯一
            $lockKey = 'my_distributed_lock';
        }
        if (empty($lockValue)) {
            $lockValue = uniqid('', true); // 创建一个唯一的标识符作为锁的值
        }

        if (empty($lockTimeoutSecond)) {
            $lockTimeout = 3000; // 锁的超时时间，以毫秒为单位
        }else{
            $lockTimeout = $lockTimeoutSecond * 1000;
        }
        if (empty($maxWaitTimeSecond)) {
            $maxWaitTime = 5000; // 锁的最大等待时间，以毫秒为单位
        }else{
            $maxWaitTime = $maxWaitTimeSecond * 1000;
        }

        $waitInterval = 100; // 每次尝试获取锁之间的等待间隔，以毫秒为单位
        // 开始计时
        $start_time = microtime(true) * 1000;
        // 是否阻塞
        if ($is_block){
            while (true) {
                // 尝试获取锁
                $acquired = $redis_conn->set($lockKey, $lockValue, ['nx', 'px' => $lockTimeout]);
                if ($acquired) {
                    // 锁成功获取，执行临界区代码
//                    echo "Lock acquired successfully.\n";
                    return $lockValue;

                } else {
                    // 锁已被其他客户端持有，检查是否超过了最大等待时间
                    $current_time = microtime(true) * 1000;
                    if ($current_time - $start_time > $maxWaitTime) {
//                        echo "Could not acquire lock within the max wait time.\n";
                        break;
                    }
                    // 等待一段时间再重试
                    usleep($waitInterval * 1000); // usleep 接受微秒为参数
                }
            }
        }else{
            // 尝试获取锁
            $acquired = $redis_conn->set($lockKey, $lockValue, ['nx', 'px' => $lockTimeout]);
            if ($acquired) {
                // 锁成功获取，执行临界区代码
//                echo "Lock acquired successfully.\n";
                return $lockValue;

            } else{
                return false;
            }
        }
        return false;
    }
    public static function releaseLock($redis_conn, string $lockKey, string $lockValue, int $redis_db=16): bool {
        $redis_conn = (new RedisLock)->get_redis_conn($redis_conn, $redis_db);
        // 使用 Lua 脚本确保原子性操作
        $luaScript = <<<LUA
            if redis.call("GET", KEYS[1]) == ARGV[1] then
                return redis.call("DEL", KEYS[1])
            else
                return 0
            end
            LUA;
        $flag = (bool)$redis_conn->eval($luaScript, [$lockKey, $lockValue], 1);
        return $flag;
    }

    public static function getSetLock($redis_conn, $lockKey, $value, $lockTimeoutSecond=30)
    {
        $redis_conn = (new RedisLock)->get_redis_conn($redis_conn);

        //循环插入
        foreach($value as $k => $v){
            $t = $redis_conn->sAdd($lockKey, $v);
            if($t){
                $redis_conn->expire($lockKey, $lockTimeoutSecond); //set集合到期时间
            }else{
                return false;
            }
        }

        return true;
    }

    public static function releaseSetLock($redis_conn, $lockKey, $value)
    {
        $redis_conn = (new RedisLock)->get_redis_conn($redis_conn);

        //循环删除
        foreach($value as $k => $v){
            $redis_conn->sRem($lockKey, $v);
        }
    }

    public static function test($redis_conn)
    {
        $redis_conn = (new RedisLock)->get_redis_conn($redis_conn);

        $t = $redis_conn->sAdd('myset_test', 'A');
        $redis_conn->expire('myset_test', 60); // 60 秒后自动删除
        dump($t);
        $t = $redis_conn->sAdd('myset_test', 'B');
        $redis_conn->expire('myset_test', 80); // 60 秒后自动删除
        dump($t);
        $t = $redis_conn->sAdd('myset_test', 'A');
        $redis_conn->expire('myset_test', 100); // 60 秒后自动删除
        dump($t);

        dump(222);
        exit_reform();


    }


}
