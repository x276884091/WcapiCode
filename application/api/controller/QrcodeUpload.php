<?php

namespace app\api\controller;

use app\common\controller\QrcodeUpload as CommonQrcodeUpload;

/**
 * 二维码上传解析接口代理
 * 继承 common 模块的 QrcodeUpload，提供 URL 可访问的上传端点
 */
class QrcodeUpload extends CommonQrcodeUpload
{
    // 直接继承 common 模块的 upload() 方法
}
