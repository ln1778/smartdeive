<?php

namespace app\common;
use DateTime;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\Processor\ProcessorInterface;
use think\facade\Env;
use think\facade\Request;

// 自定义 Processor
class CustomProcessor implements ProcessorInterface
{
    private function getCallerInfo() {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 6);
//        exit();
        // 返回调用当前方法的文件和行号
        return [
            'file' => $trace[5]['file'] ?? 'N/A', // 调用方法的文件
            'line' => $trace[5]['line'] ?? 'N/A', // 调用方法的行号
        ];
    }
    public function __invoke(array $record)
    {
        // 动态添加 extra 数据
        $record['extra']['user_id'] = defined('UID') ? strval(UID) : '0'; // 用户ID
        $record['extra']['user_forwarded_ip'] = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
        $record['extra']['user_ip'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $record['extra']['method'] = Request::method();
        $record['extra']['host'] = Request::host();
        $record['extra']['uri'] = Request::url();
        $line_file = $this->getCallerInfo();
        $record['extra']['line'] = $line_file['line'];
        $record['extra']['file'] = $line_file['file'];
        $record['extra']['request_id'] = get_request_id();
        $record['extra']['runtime'] = get_current_runtime();
        $cur_peak = get_current_memory();
        $record['extra']['memory'] = $cur_peak['peak'];
        $record['extra']['timestamp'] = get_current_millisecond();
        $record['extra']['datetime'] = (new DateTime())->format('Y-m-d H:i:s.v'); // 当前时间，例如：2024-12-03 22:45:32.333
        return $record;
    }
}


class LogManager
{
    private static ?LogManager $instance = null; // 单例实例
    private Logger $logger;                      // Monolog 实例

    // 私有构造函数，防止外部实例化
    private function __construct(string $channel = 'log',
        string $logFile = '',
        int $maxFiles = 2,
        int $level = Logger::DEBUG)
    {
        $this->logger = new Logger($channel);

        // 创建处理器并配置日志文件
//        $streamHandler = new StreamHandler($logFile, $level);
        // 配置 RotatingFileHandler，按天分割日志
        $rotatingFileHandler = new RotatingFileHandler(
            "{$logFile}/{$channel}.log", // 日志文件路径及名称模板
            $maxFiles,                   // 最多保留的文件数量
            $level                     // 日志级别
        );

        // 配置为 JSON 格式输出
        $jsonFormatter = new JsonFormatter();
        $jsonFormatter->includeStacktraces(true);       // 可选，是否包含堆栈信息
//        $jsonFormatter->setDateFormat('Y-m-d H:i:s.v'); // 自定义时间格式
        $jsonFormatter->setDateFormat('Y-m-d\TH:i:s.vP');
        $rotatingFileHandler->setFormatter($jsonFormatter);

        // 使用自定义 Processor
        $this->logger->pushProcessor(new CustomProcessor());

        // 添加处理器到 Logger
        $this->logger->pushHandler($rotatingFileHandler);
        // 添加处理器到日志实例
//        $this->logger->pushHandler($streamHandler);
    }

    /**
     * 简化方法 - 记录 ERROR 级别日志
     *
     * @param string $message 日志信息
     * @param array  $context 上下文信息
     */
    public static function error(string $message, array $context = [], string $id = '', string $desc = '', float $float_field =null): void
    {
        $logger = self::getInstance();
        $logger->log('error', $message, $context, $id, $desc, $float_field);
    }

    /**
     * 获取单例实例
     *
     * @param string $channel 日志频道名
     * @param string $logFile 日志文件路径
     * @param int $level 日志级别
     *
     * @return LogManager
     */
    public static function getInstance(string $channel = 'log',
        string $logFile = '',
        int $maxFiles = 2,
        int $level = Logger::DEBUG): LogManager
    {
        if (empty($logFile)) {
            $logFile = Env::get('LOG_PATH', '');
        }
        if (self::$instance === null) {
            self::$instance = new self($channel, $logFile, $maxFiles, $level);
        }
        return self::$instance;
    }

    /**
     * 记录日志
     * debug（100）：详细的调试信息。
     * info (200)：有趣的事件。示例：用户登录、SQL 日志。
     * notice（250）：正常但重要的事件。
     * warning(300)：不是错误的异常情况。示例：使用已弃用的 API、不当使用 API、未必是错误的不良情况。
     * error（400）：运行时错误不需要立即采取行动，但通常应该记录和监控。
     * critical (500)：严重情况。例如：应用程序组件不可用，意外异常。
     * alter(550)：必须立即采取行动。例如：整个网站瘫痪、数据库不可用等。这将触发短信警报并唤醒您。
     * emergency（600）：紧急情况：系统无法使用。
     *
     * @param string $level   日志级别（info, debug, error 等）
     * @param string $message 日志信息
     * @param array  $context 上下文信息
     */
    public function log(string $level, string $message, array $context = [], string $id = '', string $desc = '', float $float_field = null): void
    {
        $new_context = [
            'id' => defined('REQUEST_ID') ? REQUEST_ID : $id,
            'desc' => $desc,
            'float_field'=> $float_field,
//            'datas'=> arrayValuesToString($context, 30000)
//            'datas'=> truncateString(json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 30000)
            'datas'=> safeTruncateForES(json_encode($context))
//            'datas'=> $context
        ];
        if (method_exists($this->logger, $level)) {
            $this->logger->{$level}($message, $new_context);
        } else {
            $this->logger->info($message, $new_context);
        }
    }

    /**
     * 简化方法 - 记录 INFO 级别日志
     * 专用与系统日志
     *
     * @param string     $message     日志信息
     * @param array      $context     上下文信息
     * @param string     $id          日志ID
     * @param string     $desc        日志描述
     * @param float|null $float_field 有序数值
     */
    public static function info(string $message, array $context = [], string $id = '', string $desc = '', float $float_field =null): void
    {
        $logger = self::getInstance();
        $logger->log('info', $message, $context, $id, $desc, $float_field);
    }

    /**
     * 简化方法 - 记录 warning 级别日志
     *
     * @param string $message 日志信息
     * @param array $context 上下文信息
     */
    public static function warning(string $message, array $context = [], string $id = '', string $desc = '', float $float_field =null): void
    {
        $logger = self::getInstance();
        $logger->log('warning', $message, $context, $id, $desc, $float_field);
    }

    /**
     * 简化方法 - 记录 notice 级别日志
     * 用于业务主动写入日志
     *
     * @param string $message 日志信息
     * @param array  $context 上下文信息
     * @param string $id      日志ID
     * @param string $desc    日志描述
     */
    public static function notice(string $message, array $context = [], string $id = '', string $desc = '', float $float_field =null): void
    {
        $logger = self::getInstance();
        $logger->log('notice', $message, $context, $id, $desc, $float_field);
    }

    /**
     * 简化方法 - 记录 critical 级别日志
     *
     * @param string $message 日志信息
     * @param array $context 上下文信息
     */
    public static function critical(string $message, array $context = [], string $id = '', string $desc = '', float $float_field =null): void
    {
        $logger = self::getInstance();
        $logger->log('critical', $message, $context, $id, $desc, $float_field);
    }

    /**
     * 简化方法 - 记录 alter 级别日志
     *
     * @param string $message 日志信息
     * @param array $context 上下文信息
     */
    public static function alter(string $message, array $context = [], string $id = '', string $desc = '', float $float_field =null): void
    {
        $logger = self::getInstance();
        $logger->log('alter', $message, $context, $id, $desc, $float_field);
    }

    /**
     * 简化方法 - 记录 emergency 级别日志
     *
     * @param string $message 日志信息
     * @param array $context 上下文信息
     */
    public static function emergency(string $message, array $context = [], string $id = '', string $desc = '', float $float_field =null): void
    {
        $logger = self::getInstance();
        $logger->log('emergency', $message, $context, $id, $desc, $float_field);
    }

    /**
     * 简化方法 - 记录 debug 级别日志
     *
     * @param string $message 日志信息
     * @param array $context 上下文信息
     */
    public static function debug(string $message, array $context = [], string $id = '', string $desc = '', float $float_field =null): void
    {
        $logger = self::getInstance();
        $logger->log('debug', $message, $context, $id, $desc, $float_field);
    }

}
