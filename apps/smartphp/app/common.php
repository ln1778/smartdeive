<?php
// 应用公共文件 
use app\api\controller\RedisLock;
use app\common\LogManager;
use app\common\MySettingMultipleSafetyCheckLock; 

function write_json($errcode, $msg = '', $datas = null)
{
    if (!$datas) {
        $datas = new \app\extra\EmptyObject();
        $datas = [];
    }
    header("Content-type: application/json");
    if (!empty($GLOBALS['response_request_token'])) {
        header("request_token: $GLOBALS[response_request_token]");
    }
    $rsp = ['errcode' => $errcode, 'msg' => $msg, 'datas'=> $datas];
    echo json_encode($rsp);
    LogManager::info('write_json',['errcode' => $errcode, 'msg' => $msg, 'params'=> request()->param()], '2', '3');
    MySettingMultipleSafetyCheckLock::releaseMultipleSafetyCheckLock();
    die();
}

function exit_reform()
{
    MySettingMultipleSafetyCheckLock::releaseMultipleSafetyCheckLock();
    exit();
}
/**
 * 计算从请求开始到某一点的运行时间
 * @return string
 */
function get_current_runtime() {
    return number_format(microtime(true) -time(), 6) . ' 秒';
}

/**
 * 计算从请求开始到某一点的内存
 * @return string|string[]
 */
function get_current_memory() {
//    dump(App::getBeginMem());
    // App::getBeginMem() 获取框架开始的内存
    $begin_mem =0;
    return [
        'current' => number_format((memory_get_usage() - $begin_mem)/ 1024, 2) . ' KB', // 当前内存使用量
        'peak'    => number_format((memory_get_peak_usage() - $begin_mem) / 1024, 2) . ' KB', // 内存峰值
    ];
}

/**
 * 获取毫秒
 * @return string|string[]
 */
function get_current_millisecond() {
    // 获取当前时间戳（秒+微秒）
    $microtime = microtime(true);
    // 转换为毫秒
    $milliseconds = intval(round($microtime * 1000));
    return $milliseconds;
}


/**
 * 将字符串按 UTF-8 字节长度安全截断
 *
 * @param string $str      输入字符串
 * @param int    $maxBytes 最大允许字节数（如 32766）
 * @param string $encoding 字符编码，默认 UTF-8
 * @return string 截断后的合法字符串
 */
function safeTruncateForES(string $str, int $maxBytes = 32766, string $encoding = 'UTF-8'): string
{
    // 如果本身没超长，直接返回
    if (strlen($str) <= $maxBytes) {
        return $str;
    }

    // 使用 mb_strcut 按字节截断并保持字符完整性
    if (function_exists('mb_strcut')) {
        return mb_strcut($str, 0, $maxBytes, $encoding);
    }

    // 备用方法：仅支持 UTF-8
    if ($encoding !== 'UTF-8') {
        throw new \InvalidArgumentException('Non-UTF-8 encoding requires mbstring extension');
    }

    // 先按字节截取最大可能范围
    $truncated = substr($str, 0, $maxBytes);

    $length = strlen($truncated);
    // 检查是否截断了多字节字符（UTF-8 编码特性）
    // 末尾字节是 10xxxxxx 形式说明属于多字节字符的中间部分，需回退
    while ($length > 0) {
        $lastByte = ord($truncated[$length - 1]);
        // ASCII 字符或字符首字节
        if ($lastByte < 0x80 || $lastByte >= 0xC0) {
            // ASCII 或多字节字符起始字节，可结束
            break;
        }
        // 否则是连续字节（10xxxxxx），需去掉
        $truncated = substr($truncated, 0, --$length);
    }

    return $truncated;
}


function get_request_id()
{
    return defined('REQUEST_ID') ? REQUEST_ID : '';
}

function resp_json($resp)
{
    $resp = json_encode($resp);
    $rs = json_decode($resp, 1);
    return $rs;
} 