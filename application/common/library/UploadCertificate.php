<?php
// +----------------------------------------------------------------------
// | 支付证书上传公共工具类
// | 用途：admin后台、商户后台共用，负责文件校验、目录创建、文件存储
// +----------------------------------------------------------------------
namespace app\common\library;

use think\File;

class UploadCertificate
{
    // 允许上传的证书扩展名
    protected static $allowedExts = ['pem', 'crt', 'key', 'cer'];

    // 最大允许上传大小：500KB
    protected static $maxSize = 512000;

    /**
     * 上传证书文件
     *
     * @param File   $file   ThinkPHP File 对象
     * @param string $type   wechat | alipay
     * @param string $id     微信商户号(mchid) 或 支付宝appid
     * @param string $field  字段标识，用于生成文件名
     * @param string $subdir 自定义子目录（相对 public/certificate/），为空则按默认规则生成
     *
     * @return array ['code'=>1, 'msg'=>'', 'data'=>['path'=>'']] 或 ['code'=>0, 'msg'=>'错误信息']
     */
    public static function upload(File $file, $type, $id, $field, $subdir = '')
    {
        // 参数校验
        if (empty($type) || !in_array($type, ['wechat', 'alipay'])) {
            return ['code' => 0, 'msg' => '参数错误：type 必须是 wechat 或 alipay'];
        }
        if (empty($id)) {
            return ['code' => 0, 'msg' => '参数错误：id（商户号/AppID）不能为空'];
        }
        if (empty($field)) {
            return ['code' => 0, 'msg' => '参数错误：field 不能为空'];
        }

        // 校验文件扩展名（从原始文件名获取，getExtension() 获取的是临时文件扩展名 tmp）
        $ext = strtolower(pathinfo($file->getInfo('name'), PATHINFO_EXTENSION));
        if (!in_array($ext, self::$allowedExts)) {
            return ['code' => 0, 'msg' => '只允许上传证书格式文件（' . implode(', ', self::$allowedExts) . '）'];
        }

        // 校验文件大小（500KB）
        $fileSize = $file->getSize();
        if ($fileSize > self::$maxSize) {
            return ['code' => 0, 'msg' => '文件大小超过限制，最大允许 500KB'];
        }

        // 安全过滤
        $id    = preg_replace('/[^a-zA-Z0-9_-]/', '', $id);
        $field = preg_replace('/[^a-zA-Z0-9_-]/', '', $field);

        // 构建存储路径
        if (!empty($subdir)) {
            $saveDir = 'public/certificate/' . trim($subdir, '/') . '/';
        } else {
            // 兼容旧逻辑：public/certificate/{YYYYMM}/{type}/{id}/
            $month   = date('Ym');
            $saveDir = "public/certificate/{$month}/{$type}/{$id}/";
        }
        $fullDir = ROOT_PATH . str_replace('/', DIRECTORY_SEPARATOR, $saveDir);

        // 递归创建目录
        if (!is_dir($fullDir)) {
            if (!mkdir($fullDir, 0755, true)) {
                return ['code' => 0, 'msg' => '目录创建失败，请检查权限'];
            }
        }

        // 使用安全过滤后的原始文件名，方便用户识别
        $originalName = $file->getInfo('name');
        $safeName     = preg_replace('/[^a-zA-Z0-9._-]/', '', $originalName);
        if (empty($safeName)) {
            $safeName = "{$field}.{$ext}";
        }

        // 移动上传文件（自动覆盖同名文件）
        $info = $file->move($fullDir, $safeName);
        if (!$info) {
            return ['code' => 0, 'msg' => '文件上传失败：' . $file->getError()];
        }

        // 返回相对路径（统一正斜杠）
        $returnPath = '/' . $saveDir . $safeName;

        return [
            'code' => 1,
            'msg'  => '证书上传成功',
            'data' => [
                'path'         => $returnPath,
                'filename'     => $safeName,
                'originalName' => $originalName,
                'size'         => $fileSize,
            ]
        ];
    }

    /**
     * 读取证书文件内容
     *
     * @param string $path 相对路径，如 /public/certificate/admin/wechat/xxx/apiclient_key.pem
     *
     * @return array ['code'=>1, 'msg'=>'', 'data'=>['content'=>'']] 或 ['code'=>0, 'msg'=>'错误信息']
     */
    public static function readContent($path)
    {
        if (empty($path)) {
            return ['code' => 0, 'msg' => '文件路径不能为空'];
        }

        // 只允许读取 public/certificate/ 目录下的文件
        $path = ltrim($path, '/');
        if (strpos($path, 'public/certificate/') !== 0) {
            return ['code' => 0, 'msg' => '只允许读取 public/certificate/ 目录下的文件'];
        }

        // 防止路径遍历
        if (strpos($path, '..') !== false || strpos($path, '\\') !== false) {
            return ['code' => 0, 'msg' => '非法文件路径'];
        }

        $fullPath = ROOT_PATH . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $realPath = realpath($fullPath);
        $baseReal = realpath(ROOT_PATH . 'public' . DIRECTORY_SEPARATOR . 'certificate');
        if ($realPath === false || strpos($realPath, $baseReal) !== 0) {
            return ['code' => 0, 'msg' => '文件路径不合法'];
        }

        if (!file_exists($fullPath)) {
            return ['code' => 0, 'msg' => '文件不存在'];
        }

        if (!is_file($fullPath)) {
            return ['code' => 0, 'msg' => '路径不是文件'];
        }

        $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
        if (!in_array($ext, self::$allowedExts)) {
            return ['code' => 0, 'msg' => '只允许读取证书格式文件'];
        }

        // 限制读取大小（1MB）
        $size = filesize($fullPath);
        if ($size === false || $size > 1048576) {
            return ['code' => 0, 'msg' => '文件大小超过限制，最大允许 1MB'];
        }

        $content = file_get_contents($fullPath);
        if ($content === false) {
            return ['code' => 0, 'msg' => '文件读取失败'];
        }

        return [
            'code' => 1,
            'msg'  => '读取成功',
            'data' => [
                'content' => $content,
                'size'    => $size,
            ]
        ];
    }


}
