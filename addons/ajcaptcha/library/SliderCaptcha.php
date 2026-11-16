<?php
// +----------------------------------------------------------------------
// | 滑动拼图验证码核心服务
// | 使用 PHP GD 库生成拼图 + Cache 存储验证信息
// +----------------------------------------------------------------------
namespace addons\ajcaptcha\library;

use think\facade\Cache;

class SliderCaptcha
{
    protected $config = [];
    protected $imagesPath;

    public function __construct($config = [])
    {
        $this->config = array_merge([
            'tolerance'  => 5,
            'expire'     => 120,
            'width'      => 310,
            'height'     => 155,
            'piece_size' => 44,
        ], $config);
        $this->imagesPath = dirname(__DIR__) . '/public/images/';
    }

    /**
     * 生成滑动拼图验证码
     * @return array {bg_base64, slider_base64, token, y}
     */
    public function generate()
    {
        $width  = (int)$this->config['width'];
        $height = (int)$this->config['height'];
        $size   = (int)$this->config['piece_size'];

        // 加载随机背景图
        $bgImage = $this->loadRandomBackground($width, $height);
        if (!$bgImage) {
            // 如果没有背景图，生成纯色渐变图
            $bgImage = $this->generateGradientImage($width, $height);
        }

        // 随机拼图位置（避免太边缘）
        $x = mt_rand($size + 20, $width - $size - 10);
        $y = mt_rand(10, $height - $size - 10);
        $bump = (int)($size * 0.25); // 凸起半径

        // 生成拼图块
        $sliderImage = $this->createPieceImage($bgImage, $x, $y, $size);

        // 在背景图上绘制空洞
        $this->drawHole($bgImage, $x, $y, $size);

        // 转换为 base64
        $bgBase64     = $this->imageToBase64($bgImage, 'jpeg');
        $sliderBase64 = $this->imageToBase64($sliderImage, 'png');

        // 释放资源
        imagedestroy($bgImage);
        imagedestroy($sliderImage);

        // 存储拼图块左边缘的 X 坐标（前端 piece.style.left 对齐位置）
        $pieceLeftX = $x - $bump;
        // Y 也需要减去 bump 得到拼图块实际显示位置
        $pieceTopY = $y - $bump;

        // 生成 token 并存入缓存
        $token = md5(uniqid(mt_rand(), true));
        $expire = (int)$this->config['expire'];
        Cache::set('ajcaptcha_' . $token, [
            'x'      => $pieceLeftX,
            'time'   => time(),
            'expire' => $expire,
        ], $expire);

        return [
            'bg_base64'     => $bgBase64,
            'slider_base64' => $sliderBase64,
            'token'         => $token,
            'y'             => $pieceTopY,
        ];
    }

    /**
     * 验证滑动位置
     * @param string $token
     * @param int|float $x 用户提交的 X 坐标
     * @return string|false 成功返回 verify_token，失败返回 false
     */
    public function verify($token, $x)
    {
        $data = Cache::get('ajcaptcha_' . $token);
        if (!$data) {
            return false;
        }

        // 一次性消费：立即删除滑动 token
        Cache::rm('ajcaptcha_' . $token);

        // 检查是否过期
        if (time() - $data['time'] > $data['expire']) {
            return false;
        }

        // 检查位置容差
        $tolerance = (int)$this->config['tolerance'];
        if (abs((float)$x - (float)$data['x']) > $tolerance) {
            return false;
        }

        // 生成验证通过 token（供表单提交时最终校验）
        $verifyToken = md5(uniqid(mt_rand(), true) . $token);
        Cache::set('ajcaptcha_verify_' . $verifyToken, [
            'time' => time(),
        ], 300); // 5分钟内有效

        return $verifyToken;
    }

    /**
     * 校验最终表单提交的 verify_token（一次性消费）
     * @param string $verifyToken
     * @return bool
     */
    public function checkToken($verifyToken)
    {
        if (empty($verifyToken)) {
            return false;
        }
        $data = Cache::get('ajcaptcha_verify_' . $verifyToken);
        if (!$data) {
            return false;
        }
        // 一次性消费
        Cache::rm('ajcaptcha_verify_' . $verifyToken);

        // 5分钟有效期
        if (time() - $data['time'] > 300) {
            return false;
        }
        return true;
    }

    /**
     * 加载随机背景图并缩放到指定尺寸
     */
    protected function loadRandomBackground($width, $height)
    {
        if (!is_dir($this->imagesPath)) {
            return null;
        }
        $files = glob($this->imagesPath . '*.{jpg,jpeg,png}', GLOB_BRACE);
        if (empty($files)) {
            return null;
        }
        $file = $files[array_rand($files)];
        $info = getimagesize($file);
        if (!$info) {
            return null;
        }

        switch ($info[2]) {
            case IMAGETYPE_JPEG:
                $src = imagecreatefromjpeg($file);
                break;
            case IMAGETYPE_PNG:
                $src = imagecreatefrompng($file);
                break;
            default:
                return null;
        }

        // 缩放到目标尺寸
        $dst = imagecreatetruecolor($width, $height);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
        imagedestroy($src);

        return $dst;
    }

    /**
     * 生成渐变背景（无图片时兜底）
     */
    protected function generateGradientImage($width, $height)
    {
        $img = imagecreatetruecolor($width, $height);
        $colors = [
            [64, 158, 255],
            [103, 194, 58],
            [230, 162, 60],
            [144, 147, 153],
            [54, 167, 144],
        ];
        $c = $colors[array_rand($colors)];

        for ($i = 0; $i < $height; $i++) {
            $ratio = $i / $height;
            $r = (int)($c[0] * (1 - $ratio * 0.5));
            $g = (int)($c[1] * (1 - $ratio * 0.3));
            $b = (int)($c[2] * (1 - $ratio * 0.4));
            $color = imagecolorallocate($img, $r, $g, $b);
            imageline($img, 0, $i, $width, $i, $color);
        }

        // 添加一些随机圆形增加视觉复杂度
        for ($i = 0; $i < 6; $i++) {
            $cx = mt_rand(0, $width);
            $cy = mt_rand(0, $height);
            $cr = mt_rand(20, 60);
            $alpha = imagecolorallocatealpha($img, mt_rand(200, 255), mt_rand(200, 255), mt_rand(200, 255), mt_rand(80, 110));
            imagefilledellipse($img, $cx, $cy, $cr, $cr, $alpha);
        }

        return $img;
    }

    /**
     * 从背景图裁出拼图块（方块+半圆凸起形状）
     */
    protected function createPieceImage($bgImage, $x, $y, $size)
    {
        $bump = (int)($size * 0.25); // 凸起半径
        $pieceW = $size + $bump;
        $pieceH = $size + $bump;

        $piece = imagecreatetruecolor($pieceW, $pieceH);
        // 设置透明背景
        imagesavealpha($piece, true);
        $transparent = imagecolorallocatealpha($piece, 0, 0, 0, 127);
        imagefill($piece, 0, 0, $transparent);

        // 逐像素复制拼图形状区域
        for ($px = 0; $px < $pieceW; $px++) {
            for ($py = 0; $py < $pieceH; $py++) {
                if ($this->isInPieceShape($px, $py, $size, $bump)) {
                    $srcX = $x + $px - $bump;
                    $srcY = $y + $py - $bump;
                    if ($srcX >= 0 && $srcX < imagesx($bgImage) && $srcY >= 0 && $srcY < imagesy($bgImage)) {
                        $color = imagecolorat($bgImage, $srcX, $srcY);
                        imagesetpixel($piece, $px, $py, $color);
                    }
                }
            }
        }

        // 添加边框效果
        $borderColor = imagecolorallocatealpha($piece, 255, 255, 255, 50);
        for ($px = 0; $px < $pieceW; $px++) {
            for ($py = 0; $py < $pieceH; $py++) {
                if ($this->isInPieceShape($px, $py, $size, $bump)) {
                    // 检查是否是边缘像素
                    $isEdge = false;
                    foreach ([[-1,0],[1,0],[0,-1],[0,1]] as $d) {
                        $nx = $px + $d[0];
                        $ny = $py + $d[1];
                        if (!$this->isInPieceShape($nx, $ny, $size, $bump)) {
                            $isEdge = true;
                            break;
                        }
                    }
                    if ($isEdge) {
                        imagesetpixel($piece, $px, $py, $borderColor);
                    }
                }
            }
        }

        return $piece;
    }

    /**
     * 在背景图上绘制空洞（半透明遮罩）
     */
    protected function drawHole($bgImage, $x, $y, $size)
    {
        $bump = (int)($size * 0.25);
        $pieceW = $size + $bump;
        $pieceH = $size + $bump;

        $shadowColor = imagecolorallocatealpha($bgImage, 0, 0, 0, 80);
        $borderColor = imagecolorallocatealpha($bgImage, 255, 255, 255, 80);

        for ($px = 0; $px < $pieceW; $px++) {
            for ($py = 0; $py < $pieceH; $py++) {
                if ($this->isInPieceShape($px, $py, $size, $bump)) {
                    $srcX = $x + $px - $bump;
                    $srcY = $y + $py - $bump;
                    if ($srcX >= 0 && $srcX < imagesx($bgImage) && $srcY >= 0 && $srcY < imagesy($bgImage)) {
                        imagesetpixel($bgImage, $srcX, $srcY, $shadowColor);
                    }
                }
            }
        }

        // 绘制边框
        for ($px = 0; $px < $pieceW; $px++) {
            for ($py = 0; $py < $pieceH; $py++) {
                if ($this->isInPieceShape($px, $py, $size, $bump)) {
                    $isEdge = false;
                    foreach ([[-1,0],[1,0],[0,-1],[0,1]] as $d) {
                        $nx = $px + $d[0];
                        $ny = $py + $d[1];
                        if (!$this->isInPieceShape($nx, $ny, $size, $bump)) {
                            $isEdge = true;
                            break;
                        }
                    }
                    if ($isEdge) {
                        $srcX = $x + $px - $bump;
                        $srcY = $y + $py - $bump;
                        if ($srcX >= 0 && $srcX < imagesx($bgImage) && $srcY >= 0 && $srcY < imagesy($bgImage)) {
                            imagesetpixel($bgImage, $srcX, $srcY, $borderColor);
                        }
                    }
                }
            }
        }
    }

    /**
     * 判断点是否在拼图形状内（方块 + 右侧半圆凸起 + 底部半圆凸起）
     */
    protected function isInPieceShape($px, $py, $size, $bump)
    {
        // 主体方块区域：[bump, bump] 到 [bump+size, bump+size]
        $inSquare = ($px >= $bump && $px < $bump + $size && $py >= $bump && $py < $bump + $size);

        // 右侧凸起（半圆）
        $rightCx = $bump + $size;
        $rightCy = $bump + (int)($size / 2);
        $inRightBump = (pow($px - $rightCx, 2) + pow($py - $rightCy, 2)) <= pow($bump, 2);

        // 顶部凸起（半圆）
        $topCx = $bump + (int)($size / 2);
        $topCy = $bump;
        $inTopBump = (pow($px - $topCx, 2) + pow($py - $topCy, 2)) <= pow($bump, 2);

        return $inSquare || $inRightBump || $inTopBump;
    }

    /**
     * GD 图像转 base64
     */
    protected function imageToBase64($image, $type = 'png')
    {
        ob_start();
        if ($type === 'jpeg' || $type === 'jpg') {
            imagejpeg($image, null, 80);
            $mime = 'image/jpeg';
        } else {
            imagesavealpha($image, true);
            imagepng($image);
            $mime = 'image/png';
        }
        $data = ob_get_clean();
        return 'data:' . $mime . ';base64,' . base64_encode($data);
    }
}
