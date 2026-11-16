<?php

namespace app\api\controller;

use app\common\controller\ParseQRcode as CommonParseQRcode;

/**
 * 二维码解析接口代理
 * 继承 common 模块的 ParseQRcode，提供 URL 可访问的解析端点
 */
class ParseQRcode extends CommonParseQRcode
{
    // 直接继承 common 模块的 upload() 方法
}
