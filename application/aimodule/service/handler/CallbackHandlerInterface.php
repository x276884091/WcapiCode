<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 回调处理器接口
// | 每种 callback_action 对应一个实现类
// +----------------------------------------------------------------------
namespace app\aimodule\service\handler;

interface CallbackHandlerInterface
{
    /**
     * 执行回调处理
     *
     * @param array  $params    callback_params 解析后的参数数组
     * @param string $aiContent AI 输出的原始内容
     * @param int    $logId     任务日志 ID
     * @return array ['status' => 'success'|'error', 'message' => '...', ...]
     */
    public function handle(array $params, $aiContent, $logId);

    /**
     * 获取回调动作标识（与数据库 callback_action 字段对应）
     */
    public static function getActionName();

    /**
     * 获取回调动作的中文描述（用于后台显示）
     */
    public static function getActionLabel();
}
