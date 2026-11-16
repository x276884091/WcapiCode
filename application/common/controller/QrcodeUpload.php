<?php

namespace app\common\controller;

use think\Controller;
use think\Request;

/**
 * 二维码上传解析控制器
 * 用于收款码图片上传、解析二维码URL、重新生成纯净二维码
 */
class QrcodeUpload extends Controller
{
    /**
     * 上传并解析收款码二维码
     *
     * @return \think\Response\Json
     */
    public function upload()
    {
        // 1. 获取参数
        $fieldName = $this->request->param('field_name', '');
        $sid       = $this->request->param('sid', 0);
        $file      = $this->request->file('file');

        if (empty($file)) {
            return json(['code' => 0, 'msg' => '请选择要上传的二维码图片']);
        }

        if (empty($fieldName) || empty($sid)) {
            return json(['code' => 0, 'msg' => '参数错误：缺少字段名或SID']);
        }

        // 2. 验证文件类型
        $ext = strtolower($file->getExtension());
        if (empty($ext)) {
            $originalName = $file->getInfo('name');
            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        }
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'])) {
            return json(['code' => 0, 'msg' => '仅支持 jpg、png、gif、bmp、webp 格式的图片']);
        }

        $tempPath = null;
        try {
            // 3. 将上传文件移动到临时目录
            $tempDir = ROOT_PATH . 'runtime/temp/';
            if (!is_dir($tempDir)) {
                @mkdir($tempDir, 0755, true);
            }
            $tempPath = $tempDir . 'qrcode_' . uniqid() . '.' . $ext;
            $file->move($tempDir, basename($tempPath));

            if (!file_exists($tempPath)) {
                return json(['code' => 0, 'msg' => '文件保存失败']);
            }

            // 4. 压缩图片以防止内存溢出（QR解码不需要高分辨率）
            $compressedPath = $this->compressImage($tempPath, $ext, 800);
            if ($compressedPath && file_exists($compressedPath)) {
                // 如果压缩成功，使用压缩后的图片进行QR解码
                $decodePath = $compressedPath;
            } else {
                // 压缩失败则使用原图
                $decodePath = $tempPath;
            }

            // 5. 使用 qrcode-detector-decoder 解析二维码URL
            // 注意：khanamiryan/qrcode-detector-decoder v1.x 使用全局命名空间的 \QrReader
            $qrcode = new \QrReader($decodePath);
            $qrUrl  = $qrcode->text();

            if (empty($qrUrl)) {
                @unlink($tempPath);
                if ($compressedPath && $compressedPath !== $tempPath) {
                    @unlink($compressedPath);
                }
                return json(['code' => 0, 'msg' => '未能从图片中解析出二维码内容，请上传清晰的收款码图片']);
            }

            // 6. 用 codeImg 重新生成纯净二维码，保存到 /public/mpay/
            $saveName = '/' . $fieldName . '_' . $sid . '.png';
            $savePath = codeImg($qrUrl, 'mpay', $saveName, false);

            // 7. 清理临时文件
            @unlink($tempPath);
            if ($compressedPath && $compressedPath !== $tempPath) {
                @unlink($compressedPath);
            }

            // 8. 返回结果
            return json([
                'code' => 1,
                'msg'  => '二维码解析并生成成功',
                'data' => [
                    'qr_url'    => $qrUrl,       // 原始二维码中的URL
                    'save_path' => $savePath,    // 新生成的纯净二维码路径（如 /mpay/shpar_a_4594.png）
                ]
            ]);

        } catch (\Exception $e) {
            @unlink($tempPath);
            return json(['code' => 0, 'msg' => '处理失败：' . $e->getMessage()]);
        }
    }

    /**
     * 压缩图片以减少内存使用
     * QR解码不需要高分辨率，800px足够
     *
     * @param string $srcPath 原图路径
     * @param string $ext 图片格式
     * @param int $maxSize 最大边长（像素）
     * @return string|false 压缩后的文件路径，失败返回false
     */
    private function compressImage($srcPath, $ext, $maxSize = 800)
    {
        $destPath = ROOT_PATH . 'runtime/temp/qrcode_compressed_' . uniqid() . '.jpg';

        try {
            // 尝试使用 imagick（内存效率更高）
            if (extension_loaded('imagick')) {
                $img = new \Imagick($srcPath);
                $width = $img->getImageWidth();
                $height = $img->getImageHeight();

                // 如果图片已经很小，不需要压缩
                if ($width <= $maxSize && $height <= $maxSize) {
                    $img->clear();
                    return false;
                }

                // 计算缩放比例
                $ratio = min($maxSize / $width, $maxSize / $height);
                $newWidth = (int)($width * $ratio);
                $newHeight = (int)($height * $ratio);

                $img->resizeImage($newWidth, $newHeight, \Imagick::FILTER_LANCZOS, 1);
                $img->setImageFormat('jpeg');
                $img->setImageCompressionQuality(85);
                $img->writeImage($destPath);
                $img->clear();

                return file_exists($destPath) ? $destPath : false;
            }

            // 回退到 GD 库
            if (extension_loaded('gd')) {
                $srcImg = $this->createImageFromFile($srcPath, $ext);
                if (!$srcImg) {
                    return false;
                }

                $width = imagesx($srcImg);
                $height = imagesy($srcImg);

                // 如果图片已经很小，不需要压缩
                if ($width <= $maxSize && $height <= $maxSize) {
                    imagedestroy($srcImg);
                    return false;
                }

                // 计算缩放比例
                $ratio = min($maxSize / $width, $maxSize / $height);
                $newWidth = (int)($width * $ratio);
                $newHeight = (int)($height * $ratio);

                $destImg = imagecreatetruecolor($newWidth, $newHeight);
                imagecopyresampled($destImg, $srcImg, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                imagejpeg($destImg, $destPath, 85);

                imagedestroy($srcImg);
                imagedestroy($destImg);

                return file_exists($destPath) ? $destPath : false;
            }
        } catch (\Exception $e) {
            // 压缩失败，返回false使用原图
            return false;
        }

        return false;
    }

    /**
     * 从文件创建图像资源（GD库）
     *
     * @param string $path 文件路径
     * @param string $ext 文件扩展名
     * @return resource|false GD图像资源
     */
    private function createImageFromFile($path, $ext)
    {
        switch ($ext) {
            case 'jpg':
            case 'jpeg':
                return @imagecreatefromjpeg($path);
            case 'png':
                return @imagecreatefrompng($path);
            case 'gif':
                return @imagecreatefromgif($path);
            case 'bmp':
                return @imagecreatefrombmp($path);
            case 'webp':
                return @imagecreatefromwebp($path);
            default:
                return @imagecreatefromjpeg($path);
        }
    }
}
