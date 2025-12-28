<?php

namespace app\common;

use app\common\RedisLock;
use think\facade\Request;

class MySettingMultipleSafetyCheckLock
{
    public static string $SettingMultipleSafetyCheckLockName = '';
    public static string $SettingMultipleSafetyCheckLockValue = '';

    public static function getSettingMultipleSafetyCheckLockName(): string
    {
        return self::$SettingMultipleSafetyCheckLockName;
    }

    public static function setSettingMultipleSafetyCheckLockName($value) {
        self::$SettingMultipleSafetyCheckLockName = $value;
    }

    public static function getSettingMultipleSafetyCheckLockValue(): string
    {
        return self::$SettingMultipleSafetyCheckLockValue;
    }

    public static function setSettingMultipleSafetyCheckLockValue($value) {
        self::$SettingMultipleSafetyCheckLockValue = $value;
    }


    // 接口请求过快 开始
    public static function setMultipleSafetyCheckLock()
    {
        // 接口请求过快
        $url = Request::url();
        $token = $_SERVER['HTTP_TOKEN']??'';
        $param = Request::param();
        $key = md5($url . '_'. $token . '_' . json_encode($param));
        $identifier = RedisLock::getLock(null, $key, false);
        if (!$identifier){
            write_json(105,'接口请求过快，请稍后再试', $param);
        }
        self::setSettingMultipleSafetyCheckLockName($key);
        self::setSettingMultipleSafetyCheckLockValue($identifier);
    }

    // 接口请求过快 释放
    public static function releaseMultipleSafetyCheckLock()
    {
        $key = self::getSettingMultipleSafetyCheckLockName();
        $identifier = self::getSettingMultipleSafetyCheckLockValue();
        if (!empty($key) && !empty($identifier)){
            $rs = RedisLock::releaseLock(null, $key, $identifier);
        }
    }

}
