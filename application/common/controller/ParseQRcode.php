<?php

namespace app\common\controller;

use think\Controller;

/**
 * 二维码解析控制器
 * 仅解析上传的二维码图片获取其中的 URL，不再生成或保存任何二维码图片
 */
class ParseQRcode extends Controller
{
    /**
     * 上传并解析收款码二维码，返回 URL 字符串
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

        $tempPath       = null;
        $compressedPath = null;
        try {
            // 3. 将上传文件移动到临时目录（仅用于解析，解析完即删）
            $tempDir = ROOT_PATH . 'runtime/temp/';
            if (!is_dir($tempDir)) {
                @mkdir($tempDir, 0755, true);
            }
            $tempPath = $tempDir . 'qrcode_' . uniqid() . '.' . $ext;
            $file->move($tempDir, basename($tempPath));

            if (!file_exists($tempPath)) {
                return json(['code' => 0, 'msg' => '文件保存失败']);
            }

            // 4. 压缩图片以防止内存溢出（QR 解码不需要高分辨率）
            $compressedPath = $this->compressImage($tempPath, $ext, 800);
            $decodePath     = ($compressedPath && file_exists($compressedPath)) ? $compressedPath : $tempPath;

            // 5. 使用 qrcode-detector-decoder 解析二维码 URL
            $qrcode = new \QrReader($decodePath);
            $qrUrl  = $qrcode->text();

            if (empty($qrUrl)) {
                return json(['code' => 0, 'msg' => '未能从图片中解析出二维码内容，请上传清晰的收款码图片']);
            }

            // 6. 返回解析得到的 URL（不再生成/保存任何二维码图片）
            return json([
                'code' => 1,
                'msg'  => '二维码解析成功',
                'data' => [
                    'qr_url' => $qrUrl, // 原始二维码中的URL
                ],
            ]);

        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '处理失败：' . $e->getMessage()]);
        } finally {
            // 无论成功失败，都清理临时文件，不在服务器上留任何二维码相关图片
            if ($tempPath && file_exists($tempPath)) {
                @unlink($tempPath);
            }
            if ($compressedPath && $compressedPath !== $tempPath && file_exists($compressedPath)) {
                @unlink($compressedPath);
            }
        }
    }

    /**
     * 压缩图片以减少内存使用（仅作为解析前的临时处理，处理完即删）
     *
     * @param string $srcPath 原图路径
     * @param string $ext     图片格式
     * @param int    $maxSize 最大边长（像素）
     * @return string|false 压缩后的临时文件路径，失败返回false
     */
    private function compressImage($srcPath, $ext, $maxSize = 800)
    {
        $destPath = ROOT_PATH . 'runtime/temp/qrcode_compressed_' . uniqid() . '.jpg';

        try {
            // 优先使用 imagick
            if (extension_loaded('imagick')) {
                $img    = new \Imagick($srcPath);
                $width  = $img->getImageWidth();
                $height = $img->getImageHeight();

                if ($width <= $maxSize && $height <= $maxSize) {
                    $img->clear();
                    return false;
                }

                $ratio     = min($maxSize / $width, $maxSize / $height);
                $newWidth  = (int) ($width * $ratio);
                $newHeight = (int) ($height * $ratio);

                $img->resizeImage($newWidth, $newHeight, \Imagick::FILTER_LANCZOS, 1);
                $img->setImageFormat('jpeg');
                $img->setImageCompressionQuality(85);
                $img->writeImage($destPath);
                $img->clear();

                return file_exists($destPath) ? $destPath : false;
            }

            // 回退到 GD
            if (extension_loaded('gd')) {
                $srcImg = $this->createImageFromFile($srcPath, $ext);
                if (!$srcImg) {
                    return false;
                }

                $width  = imagesx($srcImg);
                $height = imagesy($srcImg);

                if ($width <= $maxSize && $height <= $maxSize) {
                    imagedestroy($srcImg);
                    return false;
                }

                $ratio     = min($maxSize / $width, $maxSize / $height);
                $newWidth  = (int) ($width * $ratio);
                $newHeight = (int) ($height * $ratio);

                $destImg = imagecreatetruecolor($newWidth, $newHeight);
                imagecopyresampled($destImg, $srcImg, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                imagejpeg($destImg, $destPath, 85);

                imagedestroy($srcImg);
                imagedestroy($destImg);

                return file_exists($destPath) ? $destPath : false;
            }
        } catch (\Exception $e) {
            return false;
        }

        return false;
    }

    /**
     * 从文件创建 GD 图像资源
     *
     * @param string $path 文件路径
     * @param string $ext  文件扩展名
     * @return resource|false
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
