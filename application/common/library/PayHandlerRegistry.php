<?php
namespace app\common\library;

/**
 * 支付业务处理器注册表
 * 通过 event 标识自动分发到对应的业务处理器
 */
class PayHandlerRegistry
{
    /**
     * 事件 => Handler 类全路径映射
     */
    private static $map = [
        'addmoney_pay' => \app\pay\handler\AddmoneyHandler::class,
    ];

    /**
     * 根据事件标识获取对应的处理器实例
     * @param string $event 事件标识
     * @return PayHandler|null
     */
    public static function resolve(string $event): ?PayHandler
    {
        if (!isset(self::$map[$event])) {
            return null;
        }
        $class = self::$map[$event];
        if (!class_exists($class)) {
            return null;
        }
        $handler = new $class();
        if (!$handler instanceof PayHandler) {
            return null;
        }
        return $handler;
    }

    /**
     * 动态注册新的事件处理器
     * @param string $event 事件标识
     * @param string $handlerClass Handler类全路径
     */
    public static function register(string $event, string $handlerClass): void
    {
        self::$map[$event] = $handlerClass;
    }

    /**
     * 获取所有已注册的事件列表
     * @return array
     */
    public static function events(): array
    {
        return array_keys(self::$map);
    }
}
